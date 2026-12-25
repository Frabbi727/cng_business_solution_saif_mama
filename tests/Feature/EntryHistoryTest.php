<?php

use App\Actions\Parts\CorrectPartsPurchase;
use App\Enums\LogAction;
use App\Livewire\ActivityLogPage;
use App\Livewire\Parts\EditPartsPurchasePage;
use App\Livewire\Parts\SalePage;
use App\Models\ActivityLog;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ActivityHistory;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:00');
    $this->owner = User::factory()->owner()->create(['name' => 'Saif']);
    $this->actingAs($this->owner);
    recordMoney('owner_in', '100000', ['date' => '2026-12-01']);
    $this->supplier = Supplier::factory()->create();
    $this->part = Part::factory()->create();
    $this->form = fn (string $total): array => partsPurchaseForm([partRow($this->part, '10', $total)], ['date' => '2026-12-05', 'supplier_id' => $this->supplier->id]);
    $this->purchase = buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-05', 'supplier_id' => $this->supplier->id]);
    $this->effects = function (LogAction $action): array {
        $log = ActivityLog::query()->where('subject_type', 'purchase')->where('action', $action)->sole();

        return collect(app(ActivityHistory::class)->effects(collect([$log]))[$log->id] ?? [])->map(fn (array $row): array => [$row['code'], $row['debit'], $row['credit']])->all();
    };
});

it('shows which accounts an entry, its correction and its deletion moved', function () {
    correctDocument(CorrectPartsPurchase::class, $this->purchase, ($this->form)('6000'));
    correctDocument(CorrectPartsPurchase::class, $this->purchase->fresh(), null);

    expect(($this->effects)(LogAction::Created))->toBe([['1210', '5000.00', '0.00'], ['2000', '0.00', '5000.00']])
        ->and(($this->effects)(LogAction::Updated))->toBe([['1210', '1000.00', '0.00'], ['2000', '0.00', '1000.00']])
        ->and(($this->effects)(LogAction::Deleted))->toBe([['1210', '0.00', '6000.00'], ['2000', '6000.00', '0.00']]);
});

it('counts every entry of the books once, under the item it belongs to', function () {
    correctDocument(CorrectPartsPurchase::class, $this->purchase, ($this->form)('6000'));
    $logs = ActivityLog::query()->get();
    $rows = collect(app(ActivityHistory::class)->effects($logs))->flatten(1);

    expect((string) $rows->where('code', '1210')->sum('debit'))->toBe('6000')
        ->and((string) $rows->sum('debit'))->toBe((string) $rows->sum('credit'));
});

it('says on the first row that the entry was corrected or deleted later', function () {
    $created = ActivityLog::query()->where('subject_type', 'purchase')->sole();
    $later = fn (): ?LogAction => app(ActivityHistory::class)->later(collect([$created]))[$created->id] ?? null;
    expect($later())->toBeNull();

    correctDocument(CorrectPartsPurchase::class, $this->purchase, ($this->form)('6000'));
    expect($later())->toBe(LogAction::Updated);

    correctDocument(CorrectPartsPurchase::class, $this->purchase->fresh(), null);
    expect($later())->toBe(LogAction::Deleted);

    $deleted = ActivityLog::query()->where('action', LogAction::Deleted)->sole();
    expect(app(ActivityHistory::class)->later(collect([$deleted])))->toBe([]);
});

it('shows the accounts, the later change and a link in the activity log', function () {
    correctDocument(CorrectPartsPurchase::class, $this->purchase, ($this->form)('6000'));

    Livewire::test(ActivityLogPage::class)->set('itemType', 'purchase')
        ->assertSee(__('filters.accounts_moved'))->assertSee(__('accounts.1210'))->assertSee('৳1,000')
        ->assertSee(__('filters.later_updated'))->assertSee($this->purchase->correctionUrl());
});

it('shows the whole story on the page of the entry, also after it is deleted', function () {
    correctDocument(CorrectPartsPurchase::class, $this->purchase, ($this->form)('6000'));
    correctDocument(CorrectPartsPurchase::class, $this->purchase->fresh(), null);
    buyParts([partRow($this->part, '1', '77')], ['date' => '2026-12-06', 'supplier_id' => $this->supplier->id]);

    Livewire::test(EditPartsPurchasePage::class, ['purchase' => $this->purchase->fresh()])
        ->assertSeeInOrder([__('filters.history'), __('enums.log_action.deleted'), __('enums.log_action.updated'), __('enums.log_action.created')])
        ->assertSee('Saif')->assertDontSee('৳77');
});

it('hides the history of a sale from a salesman, because it shows costs', function () {
    $sale = sellParts([saleRow($this->part, '1', '900')], ['date' => '2026-12-10', 'paid_now' => '900']);
    Livewire::test(SalePage::class, ['partSale' => $sale])->assertSee(__('filters.history'))->assertSee(__('accounts.5010'));

    $this->actingAs(User::factory()->salesman()->create());
    Livewire::test(SalePage::class, ['partSale' => $sale])->assertDontSee(__('filters.history'))->assertDontSee(__('accounts.5010'));
});

it('does not repeat the note of a new entry as its reason', function () {
    $log = fn (array $new): ActivityLog => ActivityLog::create([
        'action' => LogAction::Created, 'summary_key' => 'log.user.created', 'summary_data' => ['name' => 'x'], 'old_values' => [], 'new_values' => $new, 'reason' => 'Old stock',
    ]);

    $this->blade('<x-activity-rows :$logs />', ['logs' => collect([$log(['note' => 'Old stock'])])])->assertSee('Old stock')->assertDontSee(__('filters.reason').':');
    $this->blade('<x-activity-rows :$logs />', ['logs' => collect([$log(['note' => 'Another'])])])->assertSee(__('filters.reason').':');
});
