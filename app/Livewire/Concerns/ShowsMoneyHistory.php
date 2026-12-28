<?php

namespace App\Livewire\Concerns;

use App\Enums\DatePreset;
use App\Enums\PaymentPurpose;
use App\Models\CustomerPayment;
use App\Models\PaymentLine;
use App\Models\SupplierPayment;
use App\Support\BanglaText;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

/**
 * What was entered before, beside the form that adds more. Pair with <x-money-history>.
 */
trait ShowsMoneyHistory
{
    use WithFilters;

    #[Url]
    public string $search = '';

    /**
     * Old entries are found without choosing a period first.
     */
    public function mountShowsMoneyHistory(): void
    {
        if (! request()->query->has('preset')) {
            $this->preset = DatePreset::All->value;
        }
    }

    public function clearHistoryFilters(): void
    {
        $this->reset('search');
        $this->preset = DatePreset::All->value;
        $this->resetPage();
    }

    /**
     * One page of entries as rows. An exact amount always matches, and the page adds what else can be searched.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  Closure(Builder<TModel>, string, string): mixed  $orMatches  adds "or" conditions for the typed words, also given as a LIKE pattern
     * @param  Closure(TModel): array<string, mixed>  $row
     */
    private function historyRows(Builder $query, Closure $orMatches, Closure $row): LengthAwarePaginator
    {
        $this->filterDates($query, $query->qualifyColumn('date'));
        $words = BanglaText::normalize(trim($this->search));

        if ($words !== '') {
            $query->where(function (Builder $query) use ($words, $orMatches): void {
                $query->where('amount', Money::parse($words) ?? '-1');
                $orMatches($query, $words, '%'.addcslashes($words, '%_\\').'%');
            });
        }

        return $this->page($query->with('creator'), 'date')->through(fn (Model $entry): array => [
            'id' => $entry->id,
            'date' => $entry->date,
            'amount' => Money::format($entry->amount),
            'deleted' => $entry->isCancelled(),
            'by' => $entry->creator->name.', '.$this->writtenAt($entry->created_at->toImmutable(), $entry->date),
            ...$row($entry),
        ]);
    }

    /**
     * The money accounts of a payment, with what was put in each when there are more than one.
     */
    private function accountsOf(CustomerPayment|SupplierPayment $payment, PaymentPurpose $purpose): string
    {
        $lines = $payment->linesFor($purpose);

        return $lines->count() > 1
            ? (string) $payment->linesInWords($purpose)
            : $lines->map(fn (PaymentLine $line): string => $line->moneyAccount->name.($line->note === null ? '' : " ({$line->note})"))->implode('');
    }

    /**
     * The time alone when it was written on its own day.
     */
    private function writtenAt(CarbonImmutable $written, CarbonImmutable $date): string
    {
        return $written->format($written->isSameDay($date) ? 'H:i' : 'd/m/Y H:i');
    }
}
