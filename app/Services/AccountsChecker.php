<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Ledger\EntryDraft;
use App\Ledger\HasEntries;
use App\Models\AccountCheck;
use App\Models\DayClose;
use App\Models\JournalEntry;
use App\Models\Operation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Checks that the books agree with themselves and with every document.
 */
class AccountsChecker
{
    private const CHUNK = 200;

    public function __construct(private LedgerService $ledger, private DayCloseService $days) {}

    /**
     * Every problem found, as text keys with their values. Empty when all is well.
     *
     * @param  Operation|null  $only  Check just what this operation touched.
     * @return list<array{key: string, data: array<string, string>}>
     */
    public function run(?Operation $only = null): array
    {
        return [
            ...$this->unbalancedEntries($only),
            ...($only === null ? $this->unbalancedSheet() : []),
            ...$this->differingDocuments($only),
            ...($only === null ? $this->entriesWithoutDocument() : []),
            ...$this->differingCloses($only),
        ];
    }

    /**
     * Check everything and keep the result.
     */
    public function record(): AccountCheck
    {
        // One moment for all checks, so a sale saved in between is not mistaken for a problem.
        return DB::transaction(function (): AccountCheck {
            OperationRunner::lock();
            $problems = $this->run();

            return AccountCheck::query()->create(['passed' => $problems === [], 'problems' => $problems]);
        });
    }

    /**
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function unbalancedEntries(?Operation $only): array
    {
        return DB::table('journal_entries')->leftJoin('journal_lines', 'journal_entry_id', '=', 'journal_entries.id')
            ->when($only, fn ($query) => $query->where('operation_id', $only->id))
            ->groupBy('journal_entries.id')->havingRaw('count(journal_lines.id) = 0 or sum(debit) <> sum(credit)')
            ->orderBy('journal_entries.id')->pluck('journal_entries.id')
            ->map(fn (int $id): array => $this->problem('money.check_entry_unbalanced', ['id' => (string) $id]))->all();
    }

    /**
     * What the shop has must equal what it owes, the owner's share and the profit.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function unbalancedSheet(): array
    {
        $sums = DB::table('journal_lines')->join('accounts', 'accounts.id', '=', 'account_id')
            ->groupBy('type')->selectRaw('type, sum(debit - credit)::text as balance')->pluck('balance', 'type');
        $has = $sums[AccountType::Asset->value] ?? '0';
        $owes = Money::negate(Money::sum($sums->except(AccountType::Asset->value)));

        return Money::compare($has, $owes) === 0 ? [] : [
            $this->problem('money.check_sheet_unbalanced', ['has' => Money::format($has), 'owes' => Money::format($owes)]),
        ];
    }

    /**
     * Documents whose entries in the books are not what the document says.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingDocuments(?Operation $only): array
    {
        $problems = [];

        foreach ($this->documentTypes() as $type => $class) {
            $class::query()->with($class::entryRelations())
                ->when($only, fn (Builder $query) => $query->whereIn('id',
                    JournalEntry::query()->where('operation_id', $only->id)->where('source_type', $type)->select('source_id')
                        ->union(Operation::query()->whereKey($only->id)->where('subject_type', $type)->select('subject_id')->toBase()),
                ))
                ->chunkById(self::CHUNK, function (Collection $documents) use ($type, &$problems): void {
                    $live = JournalEntry::query()->live()->with('lines')->where('source_type', $type)->whereIn('source_id', $documents->modelKeys())->get()->groupBy('source_id');

                    foreach ($documents as $document) {
                        $inBooks = ($live[$document->getKey()] ?? collect())->map(fn (JournalEntry $entry): string => $this->ledger->signature($entry))->sort()->values()->all();
                        $wanted = collect($document->entryDrafts())->map(fn (EntryDraft $draft): string => $draft->signature())->sort()->values()->all();

                        if ($inBooks !== $wanted) {
                            $problems[] = $this->problem('money.check_document_differs', ['type' => 'trans:enums.item_type.'.$type, 'id' => (string) $document->getKey()]);
                        }
                    }
                });
        }

        return $problems;
    }

    /**
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function entriesWithoutDocument(): array
    {
        $query = JournalEntry::query()->live();

        foreach ($this->documentTypes() as $type => $class) {
            $query->whereNot(fn (Builder $query) => $query->where('source_type', $type)->whereIn('source_id', $class::query()->select('id')));
        }

        return $query->orderBy('id')->pluck('id')->map(fn (int $id): array => $this->problem('money.check_document_missing', ['id' => (string) $id]))->all();
    }

    /**
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingCloses(?Operation $only): array
    {
        $from = $only === null ? null : JournalEntry::query()->where('operation_id', $only->id)->min('date');

        if ($only !== null && $from === null) {
            return [];
        }

        $problems = [];

        $closes = DayClose::query()->standing()->when($from, fn (Builder $query) => $query->where('date', '>=', $from))->orderBy('date')->get();
        $expected = $this->days->expectedFor($closes);

        foreach ($closes as $close) {
            foreach ($close->counts as $count) {
                if (Money::compare($expected[$count->id], $count->expected) !== 0) {
                    $problems[] = $this->problem('money.check_close_differs', ['date' => $close->date->format('d/m/Y'), 'name' => $count->moneyAccount->name]);
                }
            }
        }

        return $problems;
    }

    /**
     * @return array<string, class-string<Model&HasEntries>>
     */
    private function documentTypes(): array
    {
        return array_filter(Relation::morphMap(), fn (string $class): bool => is_subclass_of($class, HasEntries::class));
    }

    /**
     * @param  array<string, string>  $data
     * @return array{key: string, data: array<string, string>}
     */
    private function problem(string $key, array $data): array
    {
        return ['key' => $key, 'data' => $data];
    }
}
