<?php

use App\Actions\Users\SaveUser;
use App\Enums\LogAction;
use App\Livewire\ActivityLogPage;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-25 15:00:00');
    $this->owner = User::factory()->owner()->create(['name' => 'Saif']);
    $this->actingAs($this->owner);
});

function addLog(string $name, string $time = '2026-12-25 10:00:00', array $extra = []): ActivityLog
{
    return ActivityLog::create([
        'action' => LogAction::Created, 'summary_key' => 'log.user.created', 'summary_data' => ['name' => $name], 'created_at' => $time, ...$extra,
    ]);
}

/** @return array<int, string> */
function shownNames($page): array
{
    return collect($page->viewData('logs')->items())->map(fn ($log) => $log->summary_data['name'])->all();
}

it('includes both midnight edges of each period', function (string $preset, string $first, string $last) {
    addLog('before', date('Y-m-d H:i:s', strtotime("$first 00:00:00") - 1));
    addLog('first', "$first 00:00:00");
    addLog('last', "$last 23:59:59");
    addLog('after', date('Y-m-d', strtotime("$last +1 day")).' 00:00:00');

    expect(shownNames(Livewire::test(ActivityLogPage::class)->set('preset', $preset)))->toBe(['last', 'first']);
})->with([
    ['today', '2026-12-25', '2026-12-25'],
    ['seven_days', '2026-12-19', '2026-12-25'],
    ['this_month', '2026-12-01', '2026-12-25'],
    ['last_month', '2026-11-01', '2026-11-30'],
    ['this_year', '2026-01-01', '2026-12-25'],
]);

it('includes both midnight edges of the owner\'s own dates', function () {
    addLog('before', '2026-03-09 23:59:59');
    addLog('first', '2026-03-10 00:00:00');
    addLog('last', '2026-03-12 23:59:59');
    addLog('after', '2026-03-13 00:00:00');

    $page = Livewire::test(ActivityLogPage::class)->set('from', '2026-03-10')->set('to', '2026-03-12');
    expect(shownNames($page))->toBe(['last', 'first']);
    $page->assertSet('preset', 'own');
});

it('finds last month correctly on the 31st', function () {
    $this->travelTo('2026-12-31 12:00:00');

    Livewire::test(ActivityLogPage::class)->set('preset', 'last_month')->assertSet('from', '2026-11-01')->assertSet('to', '2026-11-30');
});

it('shows every row once across pages when all share one time', function () {
    foreach (range(1, 60) as $number) {
        addLog("row-{$number}");
    }

    $page = Livewire::test(ActivityLogPage::class);
    $seen = [];
    foreach ([1, 2, 3] as $number) {
        $names = shownNames($page->call('gotoPage', $number));
        expect($names)->toHaveCount($number === 3 ? 10 : 25);
        $seen = [...$seen, ...$names];
    }

    expect(array_unique($seen))->toHaveCount(60);
});

it('returns to page 1 when a filter changes', function (string $filter, string $value) {
    foreach (range(1, 60) as $number) {
        addLog("row-{$number}");
    }

    Livewire::test(ActivityLogPage::class)->call('gotoPage', 3)->set($filter, $value)->assertSet('paginators.page', 1);
})->with([['preset', 'today'], ['from', '2026-12-02'], ['search', 'row'], ['action', 'created'], ['userId', 'none'], ['itemType', 'user']]);

it('shows the last page when the address asks for one that does not exist', function () {
    foreach (range(1, 30) as $number) {
        addLog("row-{$number}");
    }

    expect(shownNames(Livewire::withQueryParams(['page' => 99])->test(ActivityLogPage::class)))->toHaveCount(5);
});

it('combines the user, action, item and search filters', function () {
    $karim = User::factory()->salesman()->create();
    $match = ['user_id' => $karim->id, 'action' => LogAction::Updated, 'subject_type' => 'user', 'subject_id' => $karim->id];
    addLog('Bajaj', extra: $match);
    addLog('Bajaj', extra: [...$match, 'user_id' => $this->owner->id]);
    addLog('Bajaj', extra: [...$match, 'action' => LogAction::Deleted]);
    addLog('Bajaj', extra: [...$match, 'subject_type' => 'unit']);
    addLog('Mobil', extra: $match);

    $page = Livewire::test(ActivityLogPage::class)
        ->set('userId', (string) $karim->id)->set('action', 'updated')->set('itemType', 'user')->set('search', 'bajaj');

    expect(shownNames($page))->toBe(['Bajaj'])->and($page->viewData('logs')->total())->toBe(1);
});

it('finds rows that belong to nobody, such as a failed login', function () {
    addLog('owner row', extra: ['user_id' => $this->owner->id]);
    addLog('nobody row');

    expect(shownNames(Livewire::test(ActivityLogPage::class)->set('userId', 'none')))->toBe(['nobody row']);
});

it('searches names, changed values, reasons and the words on the screen', function (string $search) {
    addLog('মোবিল', extra: ['old_values' => ['phone' => '01711111111'], 'reason' => 'ভুল দাম']);
    addLog('other', extra: ['summary_key' => 'log.auth.login']);

    expect(shownNames(Livewire::test(ActivityLogPage::class)->set('search', $search)))->toBe(['মোবিল']);
})->with(['মোবিল', '0171111', 'ভুল দাম', 'নতুন ইউজার']);

it('treats % in a search as an ordinary sign', function () {
    addLog('plain');

    expect(shownNames(Livewire::test(ActivityLogPage::class)->set('search', '%')))->toBe([]);
});

it('shows a message and no rows for wrong dates', function (string $from, string $to, string $message) {
    addLog('row');

    $page = Livewire::test(ActivityLogPage::class)->set('from', $from)->set('to', $to)->assertSee(__($message));
    expect(shownNames($page))->toBe([]);
})->with([
    ['2026-12-20', '2026-12-10', 'filters.start_after_end'],
    ['rubbish', '2026-12-10', 'filters.wrong_date'],
    ['2026-02-31', '2026-12-10', 'filters.wrong_date'],
    ['', '2026-12-10', 'filters.wrong_date'],
]);

it('keeps filters in the address and survives a broken address', function () {
    addLog('last month', '2026-11-15 10:00:00');
    addLog('this month');

    expect(shownNames(Livewire::withQueryParams(['preset' => 'last_month'])->test(ActivityLogPage::class)))->toBe(['last month']);
    $this->get('/activity-log?preset=junk&userId=abc&action=junk&itemType=junk&page=-4')->assertOk();
    $this->get('/settings/lists?tab=junk&page=abc')->assertSuccessful();
});

it('shows old and new values, reason and device in plain words', function () {
    ActivityLog::create([
        'user_id' => $this->owner->id, 'action' => LogAction::Updated, 'subject_type' => 'user', 'subject_id' => 1,
        'summary_key' => 'log.user.updated', 'summary_data' => ['name' => '<b>Karim</b>'],
        'old_values' => ['role' => 'salesman', 'is_active' => true], 'new_values' => ['role' => 'super_admin', 'is_active' => false],
        'reason' => 'Promotion', 'ip_address' => '10.1.2.3', 'user_agent' => 'Test Phone',
    ]);

    Livewire::test(ActivityLogPage::class)
        ->assertSeeInOrder([Str::ucfirst(__('validation.attributes.role')), __('enums.user_role.salesman'), __('enums.user_role.super_admin')])
        ->assertSeeInOrder([__('common.yes'), __('common.no')])
        ->assertSee('Promotion')->assertSee('10.1.2.3')->assertSee('Test Phone')->assertSee('25/12/2026')
        ->assertDontSeeHtml('<b>Karim</b>');
});

it('has a name in both languages for every kind of item and action', function () {
    foreach (['bn', 'en'] as $locale) {
        foreach (array_keys(Relation::morphMap()) as $type) {
            expect(Lang::hasForLocale("enums.item_type.{$type}", $locale))->toBeTrue($type);
        }
        foreach (LogAction::cases() as $action) {
            expect(Lang::hasForLocale("enums.log_action.{$action->value}", $locale))->toBeTrue($action->value);
        }
    }
});

it('refuses a salesman', function () {
    $this->actingAs(User::factory()->salesman()->create());

    $this->get('/activity-log')->assertForbidden();
    Livewire::test(ActivityLogPage::class)->assertForbidden();
});

it('finds Bangla names whichever way they were typed', function (string $saved, string $typed) {
    app(SaveUser::class)->handle(['name' => $saved, 'phone' => '01712345678', 'role' => 'salesman', 'password' => 'long-enough']);

    expect(shownNames(Livewire::test(ActivityLogPage::class)->set('search', $typed)))->toHaveCount(1);
})->with([["বড়\u{09DC}", "\u{09A1}\u{09BC}"], ["ব\u{09A1}\u{09BC}", "ব\u{09DC}"], ["ব\u{09DC}", "ব\u{09DC}"]]);
