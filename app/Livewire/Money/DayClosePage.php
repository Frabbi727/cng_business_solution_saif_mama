<?php

namespace App\Livewire\Money;

use App\Actions\Money\CloseDay;
use App\Actions\Money\ReopenDay;
use App\Enums\MoneyAccountType;
use App\Enums\MoneyEntryType;
use App\Exceptions\BelowZeroException;
use App\Exceptions\StalePreviewException;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\DayClose;
use App\Models\DayCloseCount;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Services\CorrectionService;
use App\Services\DayCloseService;
use App\Services\ReportService;
use App\Support\Day;
use App\Support\Money;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Component;

class DayClosePage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly, WithFilters;

    /** @var array{date: string, counts: array<int, string>} */
    public array $form = ['date' => '', 'counts' => []];

    public function mount(): void
    {
        $this->form['date'] = today()->toDateString();
    }

    public function close(): void
    {
        $this->resetErrorBag();
        $this->askToClose((string) Str::uuid(), Typed::text($this->form['date'] ?? null), (array) ($this->form['counts'] ?? []));
    }

    /**
     * @param  array<int|string, mixed>  $counts
     */
    private function askToClose(string $requestId, string $date, array $counts, bool $refreshed = false): void
    {
        // Read this first: anything saved while the figures are worked out then counts as newer.
        $seen = app(CorrectionService::class)->lastOperationId();
        $rows = $this->withFormErrors(fn (): array => app(DayCloseService::class)->compare($date, $counts));
        $notCounted = MoneyAccount::inUse()->whereKeyNot(array_column($rows, 'money_account_id'))->orderBy('id')->pluck('name');
        $hasDifference = array_filter($rows, fn (array $row): bool => ! Money::isZero($row['difference'])) !== [];

        $this->askToReview([
            'title' => __('money.close_day'),
            'warnings' => [
                ...($refreshed ? [__('money.preview_refreshed')] : []),
                __('money.confirm_close_day', ['date' => CarbonImmutable::parse($date)->format('d/m/Y')]),
            ],
            'facts' => [
                ['label' => __('money.which_day'), 'value' => CarbonImmutable::parse($date)->format('d/m/Y')],
                ...($notCounted->isEmpty() ? [] : [['label' => __('money.not_counted'), 'value' => $notCounted->join(', ')]]),
            ],
            'items' => array_map(fn (array $row): array => [
                'name' => $row['name'],
                'detail' => __('money.should_have').' '.Money::format($row['expected']).', '.__('money.counted').' '.Money::format($row['counted']),
                'discount' => null,
                'total' => DayCloseCount::inWords($row['difference']),
                'tone' => match (Money::compare($row['difference'], '0')) {
                    -1 => 'bad', 1 => 'warn', default => 'good'
                },
            ], $rows),
            'sums' => [],
            'footnote' => $hasDifference ? __('money.difference_is_saved') : null,
            'confirm' => __('money.close_day'),
        ], 'store', [$requestId, $seen, $date, $counts]);
    }

    /**
     * @param  array<int|string, mixed>  $counts
     */
    protected function store(string $requestId, int $seen, string $date, array $counts, bool $acceptBelowZero = false): void
    {
        try {
            $this->withFormErrors(fn (): DayClose => app(CloseDay::class)->handle($requestId, $seen, $date, $counts, $acceptBelowZero));
        } catch (StalePreviewException) {
            $this->askToClose($requestId, $date, $counts, refreshed: true);

            return;
        } catch (BelowZeroException $exception) {
            $this->askToConfirm($exception->question(), 'store', [$requestId, $seen, $date, $counts, true]);

            return;
        }

        $this->form['counts'] = [];
        $this->notify(__('settings.saved'));
    }

    public function askToReopen(int $id): void
    {
        $close = DayClose::query()->findOrFail($id);
        $this->askToConfirm(__('money.confirm_reopen_day', ['date' => $close->date->format('d/m/Y')]), 'reopen', [(string) Str::uuid(), $id]);
    }

    protected function reopen(string $requestId, int $id, bool $acceptBelowZero = false): void
    {
        try {
            app(ReopenDay::class)->handle($requestId, $id, $acceptBelowZero);
        } catch (BelowZeroException $exception) {
            $this->askToConfirm($exception->question(), 'reopen', [$requestId, $id, true]);

            return;
        }

        $this->notify(__('settings.saved'));
    }

    /**
     * What happened in each open account on the day, for the owner to compare with the drawer, and how far a typed count is from it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function accountsOn(CarbonImmutable $day): Collection
    {
        return MoneyAccount::inUse()->with('account')->orderBy('id')->get()->map(function (MoneyAccount $account) use ($day): array {
            $statement = app(ReportService::class)->statement($account, $day, $day);
            $counted = Money::parseOrZero(Typed::text($this->form['counts'][$account->id] ?? null));

            return [
                'account' => $account,
                'mustCount' => $account->type === MoneyAccountType::Cash,
                'difference' => $counted === null ? null : Money::sub($counted, $statement['closing']),
                ...$statement,
            ];
        });
    }

    /**
     * The day of all accounts together. Money moved between them is shown apart, and only its charge was paid.
     *
     * @param  Collection<int, array<string, mixed>>  $accounts  from accountsOn()
     * @param  Collection<int, JournalLine>  $movements
     * @return array{opening: string, received: string, paid: string, moved: string, closing: string}
     */
    private function dayTotals(Collection $accounts, Collection $movements): array
    {
        [$transfers, $others] = $movements->whereIn('account_id', $accounts->pluck('account.account_id'))->partition($this->isTransfer(...));
        $moved = Money::sum($transfers->pluck('debit'));

        return [
            'opening' => Money::sum($accounts->pluck('opening')),
            'received' => Money::sum($others->pluck('debit')),
            'paid' => Money::add(Money::sum($others->pluck('credit')), Money::sub(Money::sum($transfers->pluck('credit')), $moved)),
            'moved' => $moved,
            'closing' => Money::sum($accounts->pluck('closing')),
        ];
    }

    private function isTransfer(JournalLine $line): bool
    {
        return $line->entry->source instanceof MoneyEntry && $line->entry->source->type === MoneyEntryType::Transfer;
    }

    public function render(DayCloseService $days, ReportService $reports): View
    {
        $day = Day::parse(Typed::text($this->form['date'] ?? null));
        $problem = $days->problemWith($day);
        $accounts = $problem === null ? $this->accountsOn($day) : new Collection;
        $movements = $day === null ? new Collection : $reports->movementsOn($day);
        $closes = DayClose::query()->with(['closer', 'counts.moneyAccount']);
        $this->filterDates($closes, 'date');

        return view('livewire.money.day-close-page', [
            'problem' => $problem,
            'day' => $day,
            'accounts' => $accounts,
            'totals' => $problem === null ? $this->dayTotals($accounts, $movements) : null,
            'movements' => $movements,
            'transferLines' => $movements->filter($this->isTransfer(...))->pluck('id')->all(),
            'closes' => $this->page($closes, 'date'),
            'latestId' => $days->latest()?->id,
        ])->title(__('menu.money_day_close'));
    }
}
