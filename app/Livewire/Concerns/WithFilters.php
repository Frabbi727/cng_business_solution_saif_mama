<?php

namespace App\Livewire\Concerns;

use App\Enums\DatePreset;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Date range, page address and paging shared by every list and report.
 */
trait WithFilters
{
    use WithPagination;

    #[Url]
    public string $preset = 'this_month';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public ?string $dateError = null;

    public function updatedWithFilters(string $property): void
    {
        if (in_array($property, ['from', 'to'], true)) {
            $this->preset = DatePreset::Own->value;
        }

        if (! str_starts_with($property, 'paginators')) {
            $this->resetPage();
        }
    }

    /**
     * Keep rows inside the chosen days, first and last day included. Wrong dates give no rows and a message.
     *
     * @param  Builder<*>  $query
     */
    protected function filterDates(Builder $query, string $column): void
    {
        $days = $this->chosenDays();

        if ($days === null) {
            $query->whereRaw('false');

            return;
        }

        $query->where($column, '>=', $days[0])->where($column, '<', $days[1]->addDay());
    }

    /**
     * One page of 25, newest first. The id decides between rows with the same time.
     *
     * @param  Builder<*>  $query
     */
    protected function page(Builder $query, string $column): LengthAwarePaginator
    {
        $query->orderByDesc($column)->orderByDesc($query->qualifyColumn('id'));
        $rows = (clone $query)->paginate(25);

        if ($rows->isEmpty() && $rows->total() > 0) {
            $this->setPage($rows->lastPage());
            $rows = $query->paginate(25);
        }

        return $rows;
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    private function chosenDays(): ?array
    {
        $this->dateError = null;
        $preset = DatePreset::tryFrom($this->preset) ?? DatePreset::ThisMonth;
        $this->preset = $preset->value;
        $days = $preset->days();

        if ($days !== null) {
            $this->from = $days[0]->toDateString();
            $this->to = $days[1]->toDateString();

            return $days;
        }

        $from = $this->parseDay($this->from);
        $to = $this->parseDay($this->to);

        if ($from === null || $to === null) {
            $this->dateError = __('filters.wrong_date');
        } elseif ($from->greaterThan($to)) {
            $this->dateError = __('filters.start_after_end');
        }

        return $this->dateError === null ? [$from, $to] : null;
    }

    private function parseDay(string $day): ?CarbonImmutable
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($day);
    }
}
