<?php

namespace App\Services;

use App\Models\CngUnitCost;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Purchase;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Every total the owner sees comes from here, and from the books.
 */
class ReportService
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * What came into and went out of a money account, first and last day included.
     *
     * Each row has date, debit (in), credit (out) and balance, the running balance after it.
     *
     * @return array{opening: string, in: string, out: string, closing: string, rows: Builder<JournalLine>}
     */
    public function statement(MoneyAccount $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $opening = $this->ledger->balance($account->account, $from->subDay());
        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->account_id)
            ->whereBetween('journal_entries.date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('entry', fn (Builder $entry) => $entry->live());

        $sums = (clone $lines)->toBase()->selectRaw('coalesce(sum(debit), 0)::text as money_in, coalesce(sum(credit), 0)::text as money_out')->first();
        $in = Money::add($sums->money_in, '0');
        $out = Money::add($sums->money_out, '0');

        $lines->select('journal_lines.*', 'journal_entries.date')->selectRaw(
            '(?::numeric + sum(debit - credit) over (order by journal_entries.date, journal_lines.id))::numeric(14,2) as balance',
            [$opening],
        );

        return [
            'opening' => $opening,
            'in' => $in,
            'out' => $out,
            'closing' => Money::sub(Money::add($opening, $in), $out),
            'rows' => JournalLine::query()->fromSub($lines, 'journal_lines')
                ->withCasts(['date' => 'immutable_date'])
                ->with(['entry.source' => $this->loadSources(...)]),
        ];
    }

    /**
     * Everything that came into or went out of any money account on a day, newest first, without the day close itself.
     *
     * @return Collection<int, JournalLine>
     */
    public function movementsOn(CarbonImmutable $day): Collection
    {
        return JournalLine::query()
            ->whereIn('account_id', MoneyAccount::query()->select('account_id'))
            ->whereHas('entry', fn (Builder $entry) => $entry->live()->where('date', $day->toDateString())->where('event', '<>', 'day_close'))
            ->with(['account', 'entry.source' => $this->loadSources(...)])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Load what each kind of document needs to describe itself.
     */
    private function loadSources(MorphTo $source): void
    {
        $source->morphWith([
            MoneyEntry::class => ['moneyAccount', 'toMoneyAccount'],
            Purchase::class => ['supplier'],
            CngUnitCost::class => ['unit'],
        ]);
    }
}
