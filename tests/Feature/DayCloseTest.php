<?php

use App\Actions\Money\CloseDay;
use App\Actions\Money\CorrectMoneyEntry;
use App\Actions\Money\ReopenDay;
use App\Actions\Money\SetMoneyAccountActive;
use App\Enums\AccountCode;
use App\Enums\LogAction;
use App\Exceptions\BelowZeroException;
use App\Exceptions\StalePreviewException;
use App\Livewire\Money\DayClosePage;
use App\Livewire\Money\OwnerMoneyPage;
use App\Models\ActivityLog;
use App\Models\DayClose;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Operation;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\DayCloseService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-25 15:00:00');
    $this->actingAs($this->owner = User::factory()->owner()->create());
    $this->cash = MoneyAccount::sole();
});

/** @param array<int, string> $counts */
function closeDay(string $date, array $counts, ?int $seen = null, bool $acceptBelowZero = true): DayClose
{
    return app(CloseDay::class)->handle((string) Str::uuid(), $seen ?? (int) Operation::max('id'), $date, $counts, $acceptBelowZero);
}

function reopenDay(DayClose $close, bool $acceptBelowZero = true): void
{
    app(ReopenDay::class)->handle((string) Str::uuid(), $close->id, $acceptBelowZero);
}

function correctEntry(MoneyEntry $entry, array $change): void
{
    app(CorrectMoneyEntry::class)->handle((string) Str::uuid(), (int) Operation::max('id'), $entry->id, [
        'date' => $entry->date->toDateString(), 'money_account_id' => $entry->money_account_id, 'to_money_account_id' => $entry->to_money_account_id,
        'amount' => $entry->amount, 'fee' => $entry->fee, 'note' => $entry->note, ...$change,
    ], 'ভুল ছিল');
}

/** @return list<string> differences of a close, in account order */
function differences(DayClose $close): array
{
    return $close->counts()->orderBy('money_account_id')->pluck('difference')->all();
}

it('posts what is short or over on that day', function (string $counted, string $difference, string $lost) {
    recordMoney('owner_in', '1000', ['date' => '2026-12-10']);
    $close = closeDay('2026-12-10', [$this->cash->id => $counted]);

    expect(differences($close))->toBe([$difference])
        ->and(balanceOf(AccountCode::CashShortOver))->toBe($lost)
        ->and($this->cash->balance(CarbonImmutable::parse('2026-12-09')))->toBe('0.00')
        ->and($this->cash->balance(CarbonImmutable::parse('2026-12-10')))->toBe($difference === '0.00' ? '1000.00' : Money::add('1000', $difference));
})->with(['short' => ['৯৫০', '-50.00', '50.00'], 'over' => ['1,020.50', '20.50', '-20.50'], 'right' => ['1000', '0.00', '0.00'], 'empty drawer' => ['0', '-1000.00', '1000.00']]);

it('refuses a wrong day', function (string $date) {
    closeDay('2026-12-10', [$this->cash->id => '0']);

    expect(fn () => closeDay($date, [$this->cash->id => '0']))->toThrow(ValidationException::class)->and(DayClose::count())->toBe(1);
})->with(['same day' => ['2026-12-10'], 'before the last close' => ['2026-12-09'], 'tomorrow' => ['2026-12-26'], 'no such day' => ['2026-02-30']]);

it('needs every cash account counted, but not the bank', function () {
    $second = addMoneyAccount('Drawer 2', 'cash');
    addMoneyAccount('bKash');

    expect(fn () => closeDay('2026-12-10', [$this->cash->id => '0', $second->id => '']))->toThrow(ValidationException::class)
        ->and(fn () => closeDay('2026-12-10', [$this->cash->id => '-5', $second->id => '0']))->toThrow(ValidationException::class);

    expect(closeDay('2026-12-10', [$this->cash->id => '0', $second->id => '0'])->counts()->count())->toBe(2);
});

it('covers skipped days', function () {
    recordMoney('owner_in', '100', ['date' => '2026-12-08']);
    closeDay('2026-12-08', [$this->cash->id => '100']);
    recordMoney('owner_in', '30', ['date' => '2026-12-09']);

    expect(differences(closeDay('2026-12-11', [$this->cash->id => '130'])))->toBe(['0.00']);
});

it('reopens only the last close, and can close again', function () {
    recordMoney('owner_in', '1000', ['date' => '2026-12-09']);
    $first = closeDay('2026-12-09', [$this->cash->id => '900']);
    $second = closeDay('2026-12-10', [$this->cash->id => '850']);

    expect(fn () => reopenDay($first))->toThrow(ValidationException::class);
    reopenDay($second);
    expect($this->cash->balance())->toBe('900.00')->and($second->fresh()->reopened_by)->toBe($this->owner->id);
    expect(fn () => reopenDay($second))->toThrow(ValidationException::class);

    recordMoney('owner_in', '10', ['date' => '2026-12-10']);
    expect(differences(closeDay('2026-12-10', [$this->cash->id => '910'])))->toBe(['0.00'])
        ->and(ActivityLog::where('action', LogAction::DayReopened)->count())->toBe(1)
        ->and(ActivityLog::where('action', LogAction::DayClosed)->count())->toBe(3);
});

it('does not count a missed entry twice', function () {
    recordMoney('owner_in', '5000', ['date' => '2026-12-10']);
    $close = closeDay('2026-12-10', [$this->cash->id => '6000']);
    $later = closeDay('2026-12-12', [$this->cash->id => '5900']);

    recordMoney('other_income', '1000', ['date' => '2026-12-10']);

    expect(differences($close))->toBe(['0.00'])->and(differences($later))->toBe(['-100.00'])
        ->and($this->cash->balance(CarbonImmutable::parse('2026-12-10')))->toBe('6000.00')
        ->and($this->cash->balance())->toBe('5900.00')
        ->and($close->fresh()->corrected_at)->not->toBeNull()->and($later->fresh()->corrected_at)->toBeNull();
});

it('corrects every close an edit moves across', function () {
    $entry = recordMoney('owner_in', '500', ['date' => '2026-12-05']);
    $first = closeDay('2026-12-05', [$this->cash->id => '500']);
    $second = closeDay('2026-12-10', [$this->cash->id => '500']);
    correctEntry($entry, ['date' => '2026-12-08']);

    expect(differences($first))->toBe(['500.00'])->and(differences($second))->toBe(['-500.00'])->and($this->cash->balance())->toBe('500.00');
});

it('corrects the first later close that counted the account', function () {
    $bkash = addMoneyAccount();
    $entry = recordMoney('owner_in', '700', ['date' => '2026-12-05', 'money_account_id' => $bkash->id]);
    $first = closeDay('2026-12-05', [$this->cash->id => '0']);
    $second = closeDay('2026-12-06', [$this->cash->id => '0', $bkash->id => '700']);
    $third = closeDay('2026-12-07', [$this->cash->id => '0', $bkash->id => '700']);
    correctEntry($entry, ['amount' => '650']);

    expect(differences($first))->toBe(['0.00'])->and(differences($second))->toBe(['0.00', '50.00'])->and(differences($third))->toBe(['0.00', '0.00'])
        ->and($bkash->balance())->toBe('700.00');
});

it('leaves a reopened close alone', function () {
    $entry = recordMoney('owner_in', '500', ['date' => '2026-12-05']);
    $close = closeDay('2026-12-05', [$this->cash->id => '400']);
    reopenDay($close);
    correctEntry($entry, ['amount' => '450']);

    expect(differences($close))->toBe(['-100.00'])->and($this->cash->balance())->toBe('450.00');
});

it('keeps the first expected amount in the log', function () {
    recordMoney('owner_in', '5000', ['date' => '2026-12-10']);
    closeDay('2026-12-10', [$this->cash->id => '6000']);
    recordMoney('other_income', '1000', ['date' => '2026-12-10']);

    $closed = ActivityLog::firstWhere('action', LogAction::DayClosed);
    expect($closed->new_values['counts'][0])->toMatchArray(['expected' => '5000.00', 'counted' => '6000.00', 'difference' => '1000.00'])
        ->and(collect($closed->changes())->pluck('new')->join(' '))->toContain('৳5,000')
        ->and(ActivityLog::where('summary_key', 'log.day_close.corrected')->sole()->old_values['counts'][0]['expected'])->toBe('5000.00');
});

it('refuses to close on figures that changed after they were shown', function () {
    $seen = (int) Operation::max('id');
    recordMoney('owner_in', '5');

    expect(fn () => closeDay('2026-12-25', [$this->cash->id => '0'], $seen))->toThrow(StalePreviewException::class)->and(DayClose::count())->toBe(0);
});

it('lets a salesman write only on an open today', function () {
    $service = app(DayCloseService::class);
    $salesman = User::factory()->salesman()->create();
    $today = CarbonImmutable::today();

    $service->refuseIfClosed($salesman, $today);
    expect(fn () => $service->refuseIfClosed($salesman, $today->subDay()))->toThrow(ValidationException::class);

    closeDay('2026-12-25', [$this->cash->id => '0']);
    expect(fn () => $service->refuseIfClosed($salesman, $today))->toThrow(ValidationException::class, __('money.day_is_closed'));
    $service->refuseIfClosed($this->owner, $today);
    $service->refuseIfClosed($this->owner, $today->subDays(5));
});

it('closes and reopens through the page', function () {
    recordMoney('owner_in', '1000', ['date' => '2026-12-25', 'note' => 'সকালে দেওয়া']);

    $page = Livewire::test(DayClosePage::class)->assertSee('সকালে দেওয়া')->call('close')->assertHasErrors("form.counts.{$this->cash->id}")
        ->set("form.counts.{$this->cash->id}", '900')->call('close')->assertHasNoErrors();
    expect($page->get('confirmReview')['items'][0])->toMatchArray(['name' => $this->cash->name, 'total' => __('money.short_by', ['amount' => '৳100'])])->and(DayClose::count())->toBe(0);

    $page->confirmNow()->assertSee(__('money.day_already_closed'));
    $close = DayClose::sole();
    expect(differences($close))->toBe(['-100.00']);

    $page->call('askToReopen', $close->id)->confirmNow();
    expect($close->fresh()->reopened_at)->not->toBeNull()->and($this->cash->balance())->toBe('1000.00');
});

it('asks again with new figures when something was saved in between', function () {
    $page = Livewire::test(DayClosePage::class)->set("form.counts.{$this->cash->id}", '900')->call('close');
    recordMoney('owner_in', '1000', ['date' => '2026-12-25']);

    $page->confirmNow();
    expect(DayClose::count())->toBe(0)->and($page->get('confirmReview')['items'][0]['total'])->toContain('৳100')->and($page->get('confirmReview')['warnings'])->toContain(__('money.preview_refreshed'));
    $page->confirmNow();
    expect(differences(DayClose::sole()))->toBe(['-100.00']);
});

it('shows that a close was corrected later', function () {
    closeDay('2026-12-10', [$this->cash->id => '100']);
    Livewire::test(DayClosePage::class)->assertDontSee(__('money.corrected_later'));
    recordMoney('other_income', '100', ['date' => '2026-12-10']);

    Livewire::test(DayClosePage::class)->assertSee(__('money.corrected_later'));
});

it('says that an entry on a closed day was missed before the count', function () {
    closeDay('2026-12-10', [$this->cash->id => '0']);
    $page = Livewire::test(OwnerMoneyPage::class)->set('form.type', 'owner_in')->set('form.amount', '5');

    expect($page->set('form.date', '2026-12-10')->call('save')->get('confirmReview')['warnings'])->toContain(__('money.missed_before_count'))
        ->and($page->call('cancelConfirmation')->set('form.date', '2026-12-11')->call('save')->get('confirmReview')['warnings'])->not->toContain(__('money.missed_before_count'));
});

it('shows changed closes in the correction preview', function () {
    $entry = recordMoney('owner_in', '500', ['date' => '2026-12-05']);
    closeDay('2026-12-05', [$this->cash->id => '500']);

    $preview = app(CorrectMoneyEntry::class)->preview($entry->id, [...$entry->only(['money_account_id', 'fee', 'note']), 'date' => '2026-12-05', 'amount' => '450'], 'ভুল');
    expect($preview->closes)->toBe([['date' => '2026-12-05', 'name' => $this->cash->name, 'before' => '0.00', 'after' => '50.00']]);
});

it('refuses a salesman', function () {
    $close = closeDay('2026-12-10', [$this->cash->id => '0']);
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route('money.day-close'))->assertForbidden();
    Livewire::test(DayClosePage::class)->assertForbidden();
    expect(fn () => closeDay('2026-12-25', [$this->cash->id => '0']))->toThrow(AuthorizationException::class)
        ->and(fn () => reopenDay($close))->toThrow(AuthorizationException::class);
});

it('still shows and counts a switched-off account that holds money again', function () {
    $bkash = addMoneyAccount();
    recordMoney('owner_in', '50', ['date' => '2026-12-05', 'money_account_id' => $bkash->id]);
    $close = closeDay('2026-12-05', [$this->cash->id => '0', $bkash->id => '0']);
    app(SetMoneyAccountActive::class)->handle($bkash->id, false);
    $this->get(route('home'))->assertDontSee('bKash');

    reopenDay($close);
    $this->get(route('home'))->assertSee('bKash')->assertSee('৳50');
    Livewire::test(DayClosePage::class)->set('form.date', '2026-12-05')->assertSee('bKash');

    expect(differences(closeDay('2026-12-05', [$this->cash->id => '0', $bkash->id => '0'])))->toBe(['0.00', '-50.00'])
        ->and($bkash->balance())->toBe('0.00');
});

it('asks before a close or a reopening leaves a later day below zero', function () {
    recordMoney('owner_in', '1000', ['date' => '2026-12-10']);
    recordMoney('owner_out', '1000', ['date' => '2026-12-12']);

    expect(fn () => closeDay('2026-12-10', [$this->cash->id => '900'], acceptBelowZero: false))->toThrow(BelowZeroException::class)
        ->and(DayClose::count())->toBe(0);

    $page = Livewire::test(DayClosePage::class)->set('form.date', '2026-12-10')->set("form.counts.{$this->cash->id}", '900')->call('close')->confirmNow();
    expect(DayClose::count())->toBe(0)->and($page->get('confirmMessage'))->toContain(__('money.confirm_below_zero', ['accounts' => $this->cash->name]));
    $page->confirmNow();
    expect($this->cash->balance())->toBe('-100.00');
});

it('asks before reopening takes back money that was found', function () {
    $close = closeDay('2026-12-10', [$this->cash->id => '500']);
    recordMoney('owner_out', '500', ['date' => '2026-12-12']);

    $page = Livewire::test(DayClosePage::class)->call('askToReopen', $close->id)->confirmNow();
    expect($close->fresh()->reopened_at)->toBeNull()->and($page->get('confirmMessage'))->toContain($this->cash->name);
    $page->confirmNow();
    expect($close->fresh()->reopened_at)->not->toBeNull();
});

it('needs no more queries when more days are closed', function () {
    $bkash = addMoneyAccount();
    $first = recordMoney('owner_in', '5000', ['date' => '2026-10-01']);
    $closeDays = function (int $from, int $to) use ($bkash): void {
        foreach (range($from, $to) as $day) {
            closeDay(CarbonImmutable::parse('2026-10-05')->addDays($day)->toDateString(), [$this->cash->id => (string) (5000 + $day), $bkash->id => '10']);
        }
    };
    $queries = function (Closure $work): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $check = fn (): int => $queries(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));
    $preview = fn (): int => $queries(fn () => app(CorrectMoneyEntry::class)->preview($first->id, ['date' => '2026-10-01', 'amount' => '4000', 'money_account_id' => $this->cash->id], 'ভুল'));

    $closeDays(0, 9);
    [$checkWithFew, $previewWithFew] = [$check(), $preview()];
    $closeDays(10, 59);

    expect($check())->toBeLessThanOrEqual($checkWithFew)->and($preview())->toBeLessThanOrEqual($previewWithFew);
});

it('gives a message for values of the wrong kind', function () {
    Livewire::test(DayClosePage::class)->set('form.counts', [$this->cash->id => ['1']])->call('close')->assertHasErrors("form.counts.{$this->cash->id}")
        ->set('form', [])->assertOk()->call('close')->assertHasErrors('form.date');
});
