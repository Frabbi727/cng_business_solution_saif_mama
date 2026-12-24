<?php

namespace App\Livewire\Money;

use App\Enums\MoneyEntryType;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Support\BanglaText;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;

class EntriesPage extends Component
{
    use OwnerOnly, WithFilters;

    #[Url]
    public string $type = '';

    #[Url]
    public string $accountId = '';

    #[Url]
    public string $search = '';

    /** Empty for entries that count, "deleted" or "all". */
    #[Url]
    public string $status = '';

    /**
     * @return Builder<MoneyEntry>
     */
    private function query(): Builder
    {
        $query = MoneyEntry::query();
        $this->filterDates($query, 'date');

        $type = MoneyEntryType::tryFrom($this->type);
        $words = BanglaText::normalize(trim($this->search));

        return $query
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->when(ctype_digit($this->accountId), fn (Builder $query) => $query->whereAny(['money_account_id', 'to_money_account_id'], (int) $this->accountId))
            ->when($words !== '', function (Builder $query) use ($words): void {
                $amount = Money::parse($words);
                $query->where(fn (Builder $query) => $query
                    ->whereLike('note', '%'.addcslashes($words, '%_\\').'%')
                    ->when($amount !== null, fn (Builder $query) => $query->orWhere('amount', $amount)));
            })
            ->when($this->status === 'deleted', fn (Builder $query) => $query->whereNotNull('cancelled_at'))
            ->when(! in_array($this->status, ['deleted', 'all'], true), fn (Builder $query) => $query->whereNull('cancelled_at'));
    }

    /**
     * Totals of every page together. Deleted entries never count.
     *
     * @return array{in: string, out: string, moved: string}
     */
    private function totals(): array
    {
        $sums = $this->query()->whereNull('cancelled_at')->toBase()
            ->groupBy('type')->selectRaw('type, sum(amount)::text as amount, sum(fee)::text as fee')->get()->keyBy('type');
        $sum = fn (bool $comesIn): string => Money::sum(
            collect(MoneyEntryType::cases())
                ->filter(fn (MoneyEntryType $type): bool => $type !== MoneyEntryType::Transfer && $type->comesIn() === $comesIn)
                ->map(fn (MoneyEntryType $type): string => $sums[$type->value]->amount ?? '0'),
        );
        $moved = $sums[MoneyEntryType::Transfer->value] ?? null;

        return ['in' => $sum(true), 'out' => Money::add($sum(false), $moved->fee ?? '0'), 'moved' => Money::add($moved->amount ?? '0', '0')];
    }

    public function render(): View
    {
        return view('livewire.money.entries-page', [
            'entries' => $this->page($this->query()->with(['moneyAccount', 'toMoneyAccount']), 'date'),
            'totals' => $this->totals(),
            'types' => ['' => __('filters.all')] + collect(MoneyEntryType::cases())->mapWithKeys(fn (MoneyEntryType $type): array => [$type->value => $type->label()])->all(),
            'accounts' => ['' => __('filters.all')] + MoneyAccount::query()->orderBy('id')->pluck('name', 'id')->all(),
            'statuses' => ['' => __('money.not_deleted'), 'deleted' => __('money.only_deleted'), 'all' => __('filters.all')],
        ])->title(__('menu.money_entries'));
    }
}
