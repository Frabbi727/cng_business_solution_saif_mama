<?php

use App\Actions\Money\CorrectMoneyEntry;
use App\Actions\Money\DeleteMoneyEntry;
use App\Actions\Money\SetMoneyAccountActive;
use App\Enums\AccountCode;
use App\Enums\LogAction;
use App\Exceptions\StalePreviewException;
use App\Livewire\Money\EditEntryPage;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-25 15:00:00');
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::sole();
    $this->bkash = addMoneyAccount();
});

/** @return array<string, mixed> the entry as the form sends it, with changes */
function formOf(MoneyEntry $entry, array $change = []): array
{
    return [
        'date' => $entry->date->toDateString(), 'money_account_id' => $entry->money_account_id, 'to_money_account_id' => $entry->to_money_account_id,
        'amount' => $entry->amount, 'fee' => $entry->fee, 'note' => $entry->note, ...$change,
    ];
}

function correct(MoneyEntry $entry, array $change, string $reason = 'ভুল ছিল', ?int $seen = null): MoneyEntry
{
    return app(CorrectMoneyEntry::class)->handle((string) Str::uuid(), $seen ?? (int) Operation::max('id'), $entry->id, formOf($entry, $change), $reason);
}

function deleteEntry(MoneyEntry $entry, string $reason = 'ভুল ছিল', ?int $seen = null): MoneyEntry
{
    return app(DeleteMoneyEntry::class)->handle((string) Str::uuid(), $seen ?? (int) Operation::max('id'), $entry->id, $reason);
}

/** @return array<string, string> every account's change on every day, without the days that add up to nothing */
function bookSnapshot(): array
{
    return DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')->join('accounts', 'accounts.id', '=', 'account_id')
        ->groupBy('code', 'date')->havingRaw('sum(debit - credit) <> 0')->orderBy('code')->orderBy('date')
        ->selectRaw("code || ' ' || date as place, sum(debit - credit)::text as change")->pluck('change', 'place')->all();
}

it('changes nothing while previewing, and tells the truth', function () {
    recordMoney('owner_in', '5000', ['date' => '2026-11-01']);
    $entry = recordMoney('transfer', '1000', ['to_money_account_id' => $this->bkash->id, 'fee' => '10', 'date' => '2026-11-20']);
    $tables = ['operations', 'journal_entries', 'journal_lines', 'activity_logs', 'money_entries'];
    $count = fn () => array_map(fn (string $table) => DB::table($table)->count(), $tables);
    $before = [$count(), bookSnapshot(), $entry->fresh()->getAttributes()];

    $preview = app(CorrectMoneyEntry::class)->preview($entry->id, formOf($entry, ['amount' => '1500', 'fee' => '30', 'date' => '2026-12-02']), 'ভুল');

    expect([$count(), bookSnapshot(), $entry->fresh()->getAttributes()])->toEqual($before)
        ->and($preview->balances)->toBe([
            ['name' => $this->cash->name, 'before' => '3990.00', 'after' => '3470.00'],
            ['name' => 'bKash', 'before' => '1000.00', 'after' => '1500.00'],
        ])
        ->and($preview->profits)->toBe([
            ['month' => '2026-11', 'before' => '-10.00', 'after' => '0.00'],
            ['month' => '2026-12', 'before' => '0.00', 'after' => '-30.00'],
        ])
        ->and($preview->belowZero)->toBe([]);

    app(CorrectMoneyEntry::class)->handle((string) Str::uuid(), $preview->lastOperationId, $entry->id, formOf($entry, ['amount' => '1500', 'fee' => '30', 'date' => '2026-12-02']), 'ভুল');
    expect($this->cash->balance())->toBe('3470.00')->and($this->bkash->balance())->toBe('1500.00');
});

it('leaves the books as if the right value had been entered first', function (array $change) {
    $change = array_map(fn ($value) => $value === 'THIRD' ? addMoneyAccount('Nagad')->id : $value, $change);
    recordMoney('owner_in', '50000', ['date' => '2026-11-01']);
    $data = ['to_money_account_id' => $this->bkash->id, 'fee' => '10', 'date' => '2026-12-10'];

    DB::beginTransaction();
    recordMoney('transfer', $change['amount'] ?? '1000', [...$data, ...$change]);
    $right = bookSnapshot();
    DB::rollBack();

    correct(recordMoney('transfer', '1000', $data), $change);
    expect(bookSnapshot())->toBe($right);
})->with([
    'amount' => [['amount' => '1250.50']], 'fee' => [['fee' => '']], 'date' => [['date' => '2026-11-15']],
    'from' => [['money_account_id' => 'THIRD']], 'to' => [['to_money_account_id' => 'THIRD']],
]);

it('posts nothing when only the note changes', function () {
    $entry = recordMoney('owner_in', '1000');
    correct($entry, ['note' => 'নতুন নোট']);

    expect(JournalEntry::count())->toBe(1)->and($entry->fresh()->note)->toBe('নতুন নোট');
});

it('refuses a correction that changes nothing', function () {
    $entry = recordMoney('owner_in', '1000');

    expect(fn () => correct($entry, ['amount' => '1,000']))->toThrow(ValidationException::class, __('money.nothing_changed'));
});

it('never changes the kind of an entry', function () {
    $entry = recordMoney('owner_in', '1000');
    correct($entry, ['type' => 'owner_out', 'amount' => '900']);

    expect($entry->fresh()->type->value)->toBe('owner_in');
});

it('hides a deleted entry and puts the money back', function () {
    recordMoney('owner_in', '1000', ['date' => '2026-12-01']);
    $before = bookSnapshot();
    $entry = recordMoney('owner_out', '300');
    deleteEntry($entry, 'দুইবার লেখা');

    expect(bookSnapshot())->toBe($before)
        ->and($entry->fresh())->cancel_reason->toBe('দুইবার লেখা')->cancelled_by->toBe(auth()->id())->cancelled_at->not->toBeNull()
        ->and(MoneyEntry::count())->toBe(2);
});

it('needs a reason', function (string $reason) {
    $entry = recordMoney('owner_in', '1000');

    expect(fn () => correct($entry, ['amount' => '5'], $reason))->toThrow(ValidationException::class)
        ->and(fn () => deleteEntry($entry, $reason))->toThrow(ValidationException::class)
        ->and(fn () => app(DeleteMoneyEntry::class)->preview($entry->id, $reason))->toThrow(ValidationException::class)
        ->and($entry->fresh())->amount->toBe('1000.00')->cancelled_at->toBeNull();
})->with(['', '   ', str_repeat('ক', 301)]);

it('does not touch a deleted entry again', function () {
    $entry = recordMoney('owner_in', '1000');
    deleteEntry($entry);

    expect(fn () => correct($entry, ['amount' => '5']))->toThrow(ValidationException::class, __('money.already_deleted'))
        ->and(fn () => deleteEntry($entry))->toThrow(ValidationException::class, __('money.already_deleted'));
});

it('refuses when something was saved after the preview', function () {
    $entry = recordMoney('owner_in', '1000');
    $seen = (int) Operation::max('id');
    recordMoney('owner_in', '50');

    expect(fn () => correct($entry, ['amount' => '5'], seen: $seen))->toThrow(StalePreviewException::class)
        ->and(fn () => deleteEntry($entry, seen: $seen))->toThrow(StalePreviewException::class)
        ->and($this->cash->balance())->toBe('1050.00');
});

it('corrects once when the same request arrives twice', function () {
    $entry = recordMoney('owner_in', '1000');
    $id = (string) Str::uuid();
    $seen = (int) Operation::max('id');

    foreach ([1, 2] as $ignored) {
        app(CorrectMoneyEntry::class)->handle($id, $seen, $entry->id, formOf($entry, ['amount' => '700']), 'ভুল');
    }

    expect($this->cash->balance())->toBe('700.00')->and(ActivityLog::where('action', LogAction::Updated)->count())->toBe(1);
});

it('logs old and new values with the reason', function () {
    $entry = recordMoney('owner_in', '1000', ['note' => 'ক']);
    correct($entry, ['amount' => '700', 'note' => ''], 'গুনতে ভুল');

    expect(ActivityLog::latest('id')->first())->action->toBe(LogAction::Updated)->reason->toBe('গুনতে ভুল')
        ->old_values->toEqual(['amount' => '1000.00', 'note' => 'ক'])->new_values->toEqual(['amount' => '700.00', 'note' => null]);

    deleteEntry($entry->fresh(), 'লাগবে না');
    expect(ActivityLog::latest('id')->first())->action->toBe(LogAction::Deleted)->reason->toBe('লাগবে না')->old_values->toMatchArray(['amount' => '700.00']);
});

it('will not leave more deposit back than given', function () {
    $given = recordMoney('deposit_paid', '5000', ['date' => '2026-12-01']);
    recordMoney('deposit_back', '4000', ['date' => '2026-12-10']);

    expect(fn () => correct($given, ['amount' => '3999']))->toThrow(ValidationException::class)
        ->and(fn () => correct($given, ['date' => '2026-12-11']))->toThrow(ValidationException::class)
        ->and(fn () => deleteEntry($given))->toThrow(ValidationException::class)
        ->and(balanceOf(AccountCode::SecurityDeposit))->toBe('1000.00');
});

it('keeps an account that is now switched off, but offers no other one', function () {
    $entry = recordMoney('owner_in', '500', ['money_account_id' => $this->bkash->id]);
    recordMoney('transfer', '500', ['money_account_id' => $this->bkash->id, 'to_money_account_id' => $this->cash->id]);
    app(SetMoneyAccountActive::class)->handle($this->bkash->id, false);

    correct($entry, ['note' => 'ঠিক']);
    expect($entry->fresh()->note)->toBe('ঠিক');
    expect(fn () => correct(recordMoney('owner_in', '5'), ['money_account_id' => $this->bkash->id]))->toThrow(ValidationException::class);
});

it('previews and saves a correction through the page', function () {
    $entry = recordMoney('owner_in', '1000');
    $page = Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])
        ->assertSet('form.amount', '1000.00')->set('form.amount', '700')->call('previewChange')->assertHasErrors('form.reason')
        ->set('form.reason', 'ভুল ছিল')->call('previewChange')->assertHasNoErrors()
        ->assertSeeHtmlInOrder(['<dialog', $this->cash->name, '৳1,000', '৳700']);
    expect($entry->fresh()->amount)->toBe('1000.00');

    $page->confirmPreviewNow()->assertHasNoErrors()->assertSet('preview', null);
    expect($entry->fresh()->amount)->toBe('700.00');
});

it('warns in the preview about an account going below zero', function () {
    $entry = recordMoney('owner_in', '1000', ['date' => '2026-12-01']);
    recordMoney('owner_out', '900', ['date' => '2026-12-05']);
    recordMoney('owner_in', '900', ['date' => '2026-12-06']);

    Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->set('form.amount', '500')->set('form.reason', 'ভুল')->call('previewChange')
        ->assertSee(__('money.preview_below_zero', ['accounts' => $this->cash->name]));
});

it('shows a fresh preview when something changed in between', function () {
    $entry = recordMoney('owner_in', '1000');
    $page = Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->set('form.amount', '700')->set('form.reason', 'ভুল')->call('previewChange');
    recordMoney('owner_in', '50');

    $page->confirmPreviewNow()->assertSee(__('money.preview_refreshed'))->assertSee('৳750');
    expect($entry->fresh()->amount)->toBe('1000.00');

    $page->confirmPreviewNow();
    expect($this->cash->balance())->toBe('750.00');
});

it('drops the preview when the form changes', function () {
    $entry = recordMoney('owner_in', '1000');

    Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->set('form.amount', '700')->set('form.reason', 'ভুল')->call('previewChange')
        ->set('form.amount', '800')->assertSet('preview', null)->confirmPreviewNow();
    expect($entry->fresh()->amount)->toBe('1000.00');
});

it('deletes through the page', function () {
    $entry = recordMoney('owner_in', '1000');

    Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->set('form.reason', 'ভুল')->call('previewDelete')->assertHasNoErrors()
        ->confirmPreviewNow()->assertSee(__('money.already_deleted'))->assertSee('ভুল');
    expect($entry->fresh()->isCancelled())->toBeTrue();
});

it('links the entries list to the correction page', function () {
    $entry = recordMoney('owner_in', '1000');

    $this->get(route('money.entries'))->assertSee(route('money.entries.edit', $entry));
    $this->get(route('money.entries.edit', $entry))->assertOk();
    $this->get('/money/entries/999999')->assertNotFound();
});

it('refuses a salesman', function () {
    $entry = recordMoney('owner_in', '1000');
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route('money.entries.edit', $entry))->assertForbidden();
    Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->assertForbidden();
    expect(fn () => correct($entry, ['amount' => '5']))->toThrow(AuthorizationException::class)
        ->and(fn () => deleteEntry($entry))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteMoneyEntry::class)->preview($entry->id, 'x'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CorrectMoneyEntry::class)->preview($entry->id, formOf($entry), 'x'))->toThrow(AuthorizationException::class);
});

it('keeps what another tab corrected while this form was open', function () {
    $entry = recordMoney('owner_in', '1000', ['note' => 'পুরনো']);
    $page = Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry]);
    correct($entry, ['amount' => '700']);

    $page->set('form.note', 'নতুন')->set('form.reason', 'ভুল')->call('previewChange')
        ->assertSee(__('money.preview_refreshed'))->assertSet('form.amount', '700.00')->confirmPreviewNow();
    expect($entry->fresh())->amount->toBe('700.00')->note->toBe('নতুন');
});

it('keeps what another tab corrected after this preview', function () {
    $entry = recordMoney('owner_in', '1000', ['note' => 'পুরনো']);
    $page = Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->set('form.amount', '800')->set('form.reason', 'ভুল')->call('previewChange');
    correct($entry, ['note' => 'নতুন']);

    $page->confirmPreviewNow()->assertSee(__('money.preview_refreshed'))->confirmPreviewNow();
    expect($entry->fresh())->amount->toBe('800.00')->note->toBe('নতুন');
});

it('previews a changed note, date and account, not only amounts', function () {
    $entry = recordMoney('owner_in', '1000', ['note' => 'পুরনো']);

    Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->set('form.note', 'নতুন')->set('form.date', '2026-12-19')->set('form.reason', 'ভুল')
        ->call('previewChange')->assertSeeHtmlInOrder(['<dialog', '20/12/2026', '19/12/2026', 'পুরনো', 'নতুন']);
});

it('ignores a tap meant for an earlier preview', function () {
    $entry = recordMoney('owner_in', '1000');
    $page = Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->set('form.amount', '700')->set('form.reason', 'ভুল')->call('previewChange');
    $firstTap = $page->get('correctionId');
    recordMoney('owner_in', '50');

    $page->call('confirmPreview', $firstTap)->call('confirmPreview', $firstTap);
    expect($entry->fresh()->amount)->toBe('1000.00')->and($page->get('preview'))->not->toBeNull();
});
