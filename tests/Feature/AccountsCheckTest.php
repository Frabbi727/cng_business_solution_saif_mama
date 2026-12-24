<?php

use App\Actions\Money\CloseDay;
use App\Actions\Money\CorrectMoneyEntry;
use App\Livewire\Home;
use App\Models\AccountCheck;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-25 15:00:00');
    $this->actingAs($this->owner = User::factory()->owner()->create());
    $this->cash = MoneyAccount::sole();
    recordMoney('owner_in', '1000', ['date' => '2026-12-05']);
    $this->entry = recordMoney('owner_out', '300', ['date' => '2026-12-08']);
    app(CloseDay::class)->handle((string) Str::uuid(), (int) Operation::max('id'), '2026-12-10', [$this->cash->id => '650']);
});

/** @return list<string> */
function foundProblems(): array
{
    return array_column(app(AccountsChecker::class)->run(), 'key');
}

/** Change the books behind the app's back. */
function breakBooks(string $sql): void
{
    DB::statement('set constraints all immediate');
    DB::statement('alter table journal_lines disable trigger user');
    DB::statement($sql);
    DB::statement('alter table journal_lines enable trigger user');
}

it('finds nothing wrong in clean accounts', function () {
    expect(foundProblems())->toBe([]);
    $this->artisan('accounts:check')->assertSuccessful();
    expect(AccountCheck::sole())->passed->toBeTrue()->problems->toBe([]);
});

it('finds an entry that does not balance', function () {
    breakBooks('update journal_lines set debit = debit + 1 where id = (select min(id) from journal_lines where debit > 0)');

    expect(foundProblems())->toContain('money.check_entry_unbalanced', 'money.check_sheet_unbalanced');
});

it('finds a document whose amount no longer matches the books', function () {
    DB::table('money_entries')->where('id', $this->entry->id)->update(['amount' => '301']);

    expect(foundProblems())->toBe(['money.check_document_differs']);
});

it('finds entries without a document', function () {
    DB::table('money_entries')->where('id', $this->entry->id)->delete();

    expect(foundProblems())->toBe(['money.check_document_missing']);
});

it('finds a day close that no longer matches', function () {
    DB::table('day_close_counts')->update(['counted' => '640', 'difference' => '-60']);

    expect(foundProblems())->toContain('money.check_close_differs');
});

it('reports a failure from the command', function () {
    DB::table('money_entries')->where('id', $this->entry->id)->update(['amount' => '301']);

    $this->artisan('accounts:check')->assertFailed();
    expect(AccountCheck::sole()->passed)->toBeFalse();
});

it('is planned for every night', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'accounts:check'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 2 * * *');
});

it('checks once on the first owner visit of a day', function () {
    $this->get(route('home'))->assertOk();
    $this->get(route('home'));
    expect(AccountCheck::count())->toBe(1);

    $this->travelTo('2026-12-26 09:00:00');
    $this->get(route('home'));
    expect(AccountCheck::count())->toBe(2);
});

it('shows a failure to the owner until it is fixed, and never to a salesman', function () {
    DB::table('money_entries')->where('id', $this->entry->id)->update(['amount' => '301']);
    $page = Livewire::test(Home::class)->assertSee(__('money.check_failed'));

    $this->actingAs(User::factory()->salesman()->create());
    $this->get(route('home'))->assertOk()->assertDontSee(__('money.check_failed'));
    Livewire::test(Home::class)->call('checkAgain')->assertForbidden();

    $this->actingAs($this->owner);
    DB::table('money_entries')->where('id', $this->entry->id)->update(['amount' => '300']);
    $page->call('checkAgain')->assertDontSee(__('money.check_failed'));
});

it('does not check or show money for a salesman', function () {
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route('home'))->assertOk()->assertDontSee('৳');
    expect(AccountCheck::count())->toBe(0);
});

it('shows the owner the money in hand', function () {
    $this->get(route('home'))->assertSee($this->cash->name)->assertSee('৳650')->assertSee(route('money.owner'));
});

it('undoes a correction that would leave the accounts wrong', function () {
    $this->mock(LedgerService::class, function ($mock) {
        $mock->makePartial();
        $mock->shouldReceive('sync')->andReturn(true);
        $mock->shouldReceive('balance')->andReturn('0.00');
        $mock->shouldReceive('liveEntries')->passthru();
    });
    $form = [...$this->entry->only(['money_account_id', 'fee', 'note']), 'date' => '2026-12-20', 'amount' => '400'];

    expect(fn () => app(CorrectMoneyEntry::class)->handle((string) Str::uuid(), (int) Operation::max('id'), $this->entry->id, $form, 'ভুল'))
        ->toThrow(ValidationException::class, __('money.check_stopped_save'));
    expect($this->entry->fresh()->amount)->toBe('300.00');
});

it('refuses to undo the tables while the books hold entries', function () {
    expect(fn () => $this->artisan('migrate:rollback', ['--force' => true]))->toThrow(LogicException::class);
    expect(Schema::hasTable('journal_entries'))->toBeTrue()->and(Schema::hasColumn('operations', 'input_hash'))->toBeTrue();
});
