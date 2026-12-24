<?php

namespace App\Livewire\Money;

use App\Actions\Money\CloseDay;
use App\Actions\Money\ReopenDay;
use App\Enums\MoneyAccountType;
use App\Exceptions\BelowZeroException;
use App\Exceptions\StalePreviewException;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\DayClose;
use App\Models\DayCloseCount;
use App\Models\MoneyAccount;
use App\Services\CorrectionService;
use App\Services\DayCloseService;
use App\Services\ReportService;
use App\Support\Day;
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
        $differences = array_map(fn (array $row): string => $row['name'].': '.DayCloseCount::inWords($row['difference']).'.', $rows);

        $this->askToConfirm(implode(' ', [
            ...($refreshed ? [__('money.preview_refreshed')] : []),
            ...$differences,
            __('money.confirm_close_day', ['date' => CarbonImmutable::parse($date)->format('d/m/Y')]),
        ]), 'store', [$requestId, $seen, $date, $counts]);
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
     * What happened in each open account on the day, for the owner to compare with the drawer.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function accountsOn(CarbonImmutable $day): Collection
    {
        return MoneyAccount::inUse()->with('account')->orderBy('id')->get()->map(fn (MoneyAccount $account): array => [
            'account' => $account,
            'mustCount' => $account->type === MoneyAccountType::Cash,
            ...app(ReportService::class)->statement($account, $day, $day),
        ]);
    }

    public function render(DayCloseService $days, ReportService $reports): View
    {
        $day = Day::parse(Typed::text($this->form['date'] ?? null));
        $problem = $days->problemWith($day);
        $closes = DayClose::query()->with(['closer', 'counts.moneyAccount']);
        $this->filterDates($closes, 'date');

        return view('livewire.money.day-close-page', [
            'problem' => $problem,
            'accounts' => $problem === null ? $this->accountsOn($day) : collect(),
            'movements' => $day === null ? collect() : $reports->movementsOn($day),
            'closes' => $this->page($closes, 'date'),
            'latestId' => $days->latest()?->id,
        ])->title(__('menu.money_day_close'));
    }
}
