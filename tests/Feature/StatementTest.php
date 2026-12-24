<?php

use App\Enums\OperationType;
use App\Livewire\Money\EntriesPage;
use App\Livewire\Money\StatementPage;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\User;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-25 15:00:00');
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::sole();
});

/** @return array<string, mixed> */
function statement(MoneyAccount $account, string $from, string $to): array
{
    return app(ReportService::class)->statement($account, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
}

function cancelDirectly(MoneyEntry $entry): void
{
    app(OperationRunner::class)->run((string) Str::uuid(), OperationType::Deletion, function () use ($entry) {
        app(PostingService::class)->save($entry->fill(['cancelled_at' => now(), 'cancelled_by' => auth()->id(), 'cancel_reason' => 'ভুল']), true);
    });
}

it('adds up from the opening to the closing balance', function () {
    $bkash = addMoneyAccount();
    recordMoney('owner_in', '1000', ['date' => '2026-11-10']);
    recordMoney('owner_in', '500', ['date' => '2026-12-01']);
    recordMoney('transfer', '300', ['to_money_account_id' => $bkash->id, 'fee' => '10']);

    $statement = statement($this->cash, '2026-12-01', '2026-12-25');

    expect($statement)->toMatchArray(['opening' => '1000.00', 'in' => '500.00', 'out' => '310.00', 'closing' => '1190.00'])
        ->and($statement['closing'])->toBe($this->cash->balance())
        ->and($statement['rows']->count())->toBe(2)
        ->and(statement($bkash, '2026-12-01', '2026-12-25'))->toMatchArray(['opening' => '0.00', 'in' => '300.00', 'out' => '0.00', 'closing' => '300.00']);
});

it('closes one period where the next one opens', function () {
    recordMoney('owner_in', '1000', ['date' => '2026-11-30']);
    recordMoney('owner_out', '200', ['date' => '2026-12-01']);

    expect(statement($this->cash, '2026-11-01', '2026-11-30')['closing'])->toBe('1000.00')
        ->and(statement($this->cash, '2026-12-01', '2026-12-25')['opening'])->toBe('1000.00');
});

it('keeps the running balance right across pages and within one day', function () {
    recordMoney('owner_in', '1000', ['date' => '2026-11-30']);
    foreach (range(1, 30) as $number) {
        recordMoney('owner_in', '10', ['date' => $number <= 3 ? '2026-12-19' : '2026-12-20']);
    }

    $page = Livewire::test(StatementPage::class, ['moneyAccount' => $this->cash]);
    $first = $page->viewData('rows')->pluck('balance')->all();
    $second = $page->call('setPage', 2)->viewData('rows')->pluck('balance')->all();

    expect([...$first, ...$second])->toBe(array_map(fn (int $number): string => (1000 + $number * 10).'.00', range(30, 1)));
});

it('shows a corrected entry once and a deleted one not at all', function () {
    $entry = recordMoney('owner_in', '1000');
    app(OperationRunner::class)->run((string) Str::uuid(), OperationType::Correction, fn () => app(PostingService::class)->save($entry->fill(['amount' => '700']), true));
    expect(statement($this->cash, '2026-12-01', '2026-12-25'))->in->toBe('700.00')->out->toBe('0.00')
        ->and(statement($this->cash, '2026-12-01', '2026-12-25')['rows']->count())->toBe(1);

    cancelDirectly($entry);
    expect(statement($this->cash, '2026-12-01', '2026-12-25'))->closing->toBe('0.00')
        ->and(statement($this->cash, '2026-12-01', '2026-12-25')['rows']->count())->toBe(0);
});

it('shows what each movement was', function () {
    $bkash = addMoneyAccount();
    recordMoney('owner_in', '5000', ['note' => 'শুরুর টাকা']);
    recordMoney('transfer', '1200', ['to_money_account_id' => $bkash->id]);

    $this->get(route('money.accounts.statement', $this->cash))->assertOk()
        ->assertSeeInOrder([__('enums.money_entry_type.transfer'), '৳3,800', __('enums.money_entry_type.owner_in'), 'শুরুর টাকা', '৳5,000'])
        ->assertSee($this->cash->name.' → bKash');
});

it('gives a message instead of wrong figures for a wrong date', function () {
    recordMoney('owner_in', '1000');

    Livewire::test(StatementPage::class, ['moneyAccount' => $this->cash])->set('from', '2026-12-30')->set('to', '2026-12-01')
        ->assertSee(__('filters.start_after_end'))->assertDontSee('৳1,000');
});

it('combines the filters of the entries page', function () {
    $bkash = addMoneyAccount();
    $match = recordMoney('transfer', '400', ['to_money_account_id' => $bkash->id, 'note' => 'বড় বাজার']);
    recordMoney('transfer', '400', ['to_money_account_id' => $bkash->id, 'note' => 'অন্য']);
    recordMoney('transfer', '400', ['to_money_account_id' => $bkash->id, 'note' => 'বড় বাজার', 'date' => '2026-11-20']);
    recordMoney('owner_in', '400', ['note' => 'বড় বাজার']);
    recordMoney('owner_in', '400', ['note' => 'বড় বাজার', 'money_account_id' => $bkash->id]);

    $page = Livewire::test(EntriesPage::class)->set('type', 'transfer')->set('accountId', (string) $bkash->id)->set('search', 'বড় ');

    expect($page->viewData('entries')->pluck('id')->all())->toBe([$match->id]);
    expect($page->set('search', '৪০০')->viewData('entries')->total())->toBe(2);
});

it('hides deleted entries until asked for', function () {
    $kept = recordMoney('owner_in', '400');
    $deleted = recordMoney('owner_in', '900', ['note' => 'মুছে ফেলা']);
    cancelDirectly($deleted);

    $page = Livewire::test(EntriesPage::class);
    $ids = fn (string $status) => $page->set('status', $status)->viewData('entries')->pluck('id')->sort()->values()->all();

    expect($ids(''))->toBe([$kept->id])->and($ids('deleted'))->toBe([$deleted->id])->and($ids('all'))->toBe([$kept->id, $deleted->id]);
    expect($page->viewData('totals')['in'])->toBe('400.00');
});

it('totals every page of the filtered entries', function () {
    $bkash = addMoneyAccount();
    foreach (range(1, 30) as $ignored) {
        recordMoney('owner_in', '100.10');
    }
    recordMoney('owner_out', '50');
    recordMoney('transfer', '200', ['to_money_account_id' => $bkash->id, 'fee' => '5']);

    $page = Livewire::test(EntriesPage::class);
    expect($page->viewData('entries')->total())->toBe(32)->and($page->viewData('entries')->count())->toBe(25)
        ->and($page->viewData('totals'))->toBe(['in' => '3003.00', 'out' => '55.00', 'moved' => '200.00']);
});

it('ignores nonsense in the address', function () {
    recordMoney('owner_in', '400');

    $this->get(route('money.entries', ['type' => 'x', 'accountId' => 'abc', 'status' => 'zzz', 'preset' => 'q']))->assertOk()->assertSee('৳400');
    $this->get('/money/accounts/abc')->assertNotFound();
});

it('refuses a salesman', function () {
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route('money.entries'))->assertForbidden();
    $this->get(route('money.accounts.statement', $this->cash))->assertForbidden();
    Livewire::test(EntriesPage::class)->assertForbidden();
    Livewire::test(StatementPage::class, ['moneyAccount' => $this->cash])->assertForbidden();
});
