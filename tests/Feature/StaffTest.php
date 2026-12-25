<?php

use App\Actions\Expenses\CorrectAdvance;
use App\Actions\Expenses\CorrectExpense;
use App\Enums\AccountCode;
use App\Livewire\Expenses\AdvancePage;
use App\Livewire\Expenses\EditAdvancePage;
use App\Livewire\Expenses\NewPage;
use App\Livewire\Expenses\StaffFormPage;
use App\Livewire\Expenses\StaffMemberPage;
use App\Livewire\Expenses\StaffPage;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Staff;
use App\Models\StaffAdvance;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '100000', ['date' => '2026-11-01']);
    $this->staff = Staff::factory()->create(['name' => 'Jamal']);
    $this->open = fn (): string => app(LedgerService::class)->staffBalance($this->staff);
    $this->salary = fn (string $advance, array $data = []) => recordExpense('12000', ['staff_id' => (string) $this->staff->id, 'advance_used' => $advance, ...$data]);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('takes the advance off the salary, and does not count the advance as an expense', function () {
    giveAdvance($this->staff, '3000');
    expect(($this->open)())->toBe('3000.00')->and(balanceOf(AccountCode::StaffAdvance))->toBe('3000.00')
        ->and(JournalLine::query()->whereHas('account', fn ($account) => $account->where('type', 'expense'))->count())->toBe(0);

    $salary = ($this->salary)('3000');
    expect(($this->open)())->toBe('0.00')->and($salary->payments->sole()->amount)->toBe('9000.00')->and($this->cash->balance())->toBe('88000.00');
});

it('refuses more advance than is open, than the salary, or without a name', function () {
    giveAdvance($this->staff, '3000');
    expect(fn () => ($this->salary)('3000.01'))->toThrow(ValidationException::class)
        ->and(fn () => ($this->salary)('3000', ['amount' => '2999']))->toThrow(ValidationException::class)
        ->and(fn () => ($this->salary)('100', ['staff_id' => '']))->toThrow(ValidationException::class);
});

it('keeps the advance open enough after a correction', function () {
    $advance = giveAdvance($this->staff, '3000');
    $salary = ($this->salary)('2500');
    $lines = [['money_account_id' => $this->cash->id, 'amount' => '']];
    $form = fn (string $amount, ?Staff $staff = null): array => ['date' => '2026-12-20', 'staff_id' => (string) ($staff ?? $this->staff)->id, 'amount' => $amount, 'note' => '', 'lines' => $lines];

    expect(fn () => correctDocument(CorrectAdvance::class, $advance, $form('2499')))->toThrow(ValidationException::class, 'Jamal')
        ->and(fn () => correctDocument(CorrectAdvance::class, $advance, $form('3000', Staff::factory()->create())))->toThrow(ValidationException::class, 'Jamal')
        ->and(fn () => correctDocument(CorrectAdvance::class, $advance, null))->toThrow(ValidationException::class, 'Jamal');
    correctDocument(CorrectAdvance::class, $advance, $form('2500'));
    expect(($this->open)())->toBe('0.00');

    correctDocument(CorrectExpense::class, $salary, null);
    correctDocument(CorrectAdvance::class, $advance->fresh(), null);
    expect(($this->open)())->toBe('0.00')->and($this->cash->balance())->toBe('100000.00');
});

it('adds staff, gives an advance and shows it on the page', function () {
    Livewire::test(StaffFormPage::class)->set('form.name', 'Kamal')->set('form.phone', '01711000001')->call('save')->confirmNow()->assertHasNoErrors();
    Livewire::test(StaffPage::class)->assertSee('Kamal');
    $page = Livewire::test(AdvancePage::class, ['staff' => (string) $this->staff->id])->set('form.amount', '500')->call('save');
    expect($page->get('confirmMessage'))->toContain('৳500')->toContain('Jamal');
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('expenses.staff.show', $this->staff));
    Livewire::test(StaffMemberPage::class, ['staff' => $this->staff])->assertSee('৳500')->assertSee(route('expenses.advances.edit', StaffAdvance::sole()));
    Livewire::test(EditAdvancePage::class, ['staffAdvance' => StaffAdvance::sole()])->set('form.amount', '600')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect(($this->open)())->toBe('600.00');
});

it('fills in the open advance when a salary is typed', function () {
    giveAdvance($this->staff, '3000');
    Livewire::test(NewPage::class)->set('form.amount', '12000')->set('form.staff_id', (string) $this->staff->id)->assertSet('form.advance_used', '3000.00')->assertSee('৳9,000');
});

it('is deleted only when unused, otherwise switched off', function () {
    Livewire::test(StaffMemberPage::class, ['staff' => Staff::factory()->create()])->call('askToDelete')->confirmNow()->assertRedirect(route('expenses.staff'));
    giveAdvance($this->staff, '1');
    Livewire::test(StaffMemberPage::class, ['staff' => $this->staff])->call('askToDelete')->confirmNow()->assertHasErrors('item')->call('askToToggle')->confirmNow();
    expect(Staff::count())->toBe(1)->and($this->staff->fresh()->is_active)->toBeFalse()->and(fn () => giveAdvance($this->staff->fresh(), '1'))->toThrow(ValidationException::class);
});

it('is only for the owner', function () {
    $advance = giveAdvance($this->staff, '1');
    $this->actingAs(User::factory()->create());
    expect(fn () => giveAdvance($this->staff, '1'))->toThrow(AuthorizationException::class);
    $this->get(route('expenses.staff.show', $this->staff))->assertForbidden();
    $this->get(route('expenses.advances.edit', $advance))->assertForbidden();
});
