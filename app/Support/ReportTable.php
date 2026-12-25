<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as ArrayPaginator;

/**
 * One report as columns, rows and totals. The page, the print and the Excel file all show this same table.
 */
class ReportTable
{
    /** More rows than this take more memory than the server gives one page. */
    public const int MOST_PRINTED = 20000;

    /** Columns that are clear without their label. */
    private const array CLEAR_ALONE = ['about', 'customer', 'date', 'for', 'low', 'phone', 'section', 'unit'];

    /**
     * @param  array<string, array{label: string, type: 'text'|'date'|'money'|'quantity'}>  $columns  by key, "name" names the row
     * @param  list<array<string, ?string>>|Builder<*>  $rows  values by column key. A row may have a "url" too. A query is for a list that grows without end.
     * @param  array<string, string>  $totals  by column key
     * @param  (Closure(mixed): array<string, ?string>)|null  $toRow  makes a row of what the query gives
     */
    public function __construct(public array $columns, public array|Builder $rows, public array $totals = [], private ?Closure $toRow = null, public ?string $hint = null) {}

    /**
     * Every row, a few at a time when they come from a query.
     *
     * @return iterable<int, array<string, ?string>>
     */
    public function all(): iterable
    {
        return $this->rows instanceof Builder ? (clone $this->rows)->lazy(4000)->map($this->toRow) : $this->rows;
    }

    public function page(int $page, int $size = 25): LengthAwarePaginator
    {
        if ($this->rows instanceof Builder) {
            $rows = (clone $this->rows)->paginate($size, page: $page);

            return ($rows->isEmpty() && $page > 1 ? (clone $this->rows)->paginate($size, page: $rows->lastPage()) : $rows)->through($this->toRow);
        }

        $page = max(1, min($page, (int) ceil(count($this->rows) / $size)));

        return new ArrayPaginator(array_slice($this->rows, ($page - 1) * $size, $size), count($this->rows), $size, $page);
    }

    public function isTooLongToPrint(): bool
    {
        return ($this->rows instanceof Builder ? (clone $this->rows)->toBase()->getCountForPagination() : count($this->rows)) > self::MOST_PRINTED;
    }

    /**
     * What stands under the name of a row on the screen: everything that is not a number.
     *
     * @param  array<string, ?string>  $row
     */
    public function details(array $row): string
    {
        return collect($this->columns)->except(['code', $this->rowName()])->reject(fn (array $about, string $column): bool => $this->isNumber($column) || ($row[$column] ?? '') === '')
            ->map(fn (array $about, string $column): string => (in_array($column, self::CLEAR_ALONE, true) ? '' : $about['label'].' ').$this->show($column, $row[$column]))->join(', ');
    }

    /**
     * A value for the screen or paper.
     */
    public function show(string $column, ?string $value): string
    {
        return match (true) {
            $value === null || $value === '' => '',
            $this->columns[$column]['type'] === 'money' => Money::format($value),
            $this->columns[$column]['type'] === 'quantity' => Quantity::format($value),
            $this->columns[$column]['type'] === 'date' => CarbonImmutable::parse($value)->format('d/m/Y'),
            default => $value,
        };
    }

    /**
     * The column that names each row on the screen.
     */
    public function rowName(): string
    {
        return isset($this->columns['name']) ? 'name' : array_key_first($this->columns);
    }

    public function isNumber(string $column): bool
    {
        return in_array($this->columns[$column]['type'], ['money', 'quantity'], true);
    }
}
