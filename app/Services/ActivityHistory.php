<?php

namespace App\Services;

use App\Enums\LogAction;
use App\Ledger\Document;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ContractAdjustment;
use App\Models\ContractReschedule;
use App\Models\ContractReturn;
use App\Models\CustomerPayment;
use App\Models\JournalEntry;
use App\Models\MoneyEntry;
use App\Models\Operation;
use App\Models\PartReturn;
use App\Models\PartSaleWaiver;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;

/**
 * What the activity log can tell about an entry beyond its own row: the accounts it moved and what happened to it later.
 */
class ActivityHistory
{
    /**
     * Everything that was done to one entry, newest first.
     *
     * @return Collection<int, ActivityLog>
     */
    public function of(Model $subject): Collection
    {
        return ActivityLog::query()->with('user')->whereMorphedTo('subject', $subject)->latest('id')->get();
    }

    /**
     * How much each account moved with each row. A correction shows only the difference it made.
     *
     * Every entry of the books is shown under its own item. One whose item has no row of its own in the same
     * operation, such as a sale whose cost changed with a purchase, is shown under the item that was worked on.
     *
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<int, list<array{code: string, name: string, debit: string, credit: string}>> by the id of the row
     */
    public function effects(Collection $logs): array
    {
        $ids = $logs->pluck('operation_id')->filter()->unique();

        if ($ids->isEmpty()) {
            return [];
        }

        $rowOf = ActivityLog::query()->whereIn('operation_id', $ids)->whereNotNull('subject_id')->orderByDesc('id')
            ->get(['id', 'operation_id', 'subject_type', 'subject_id'])
            ->mapWithKeys(fn (ActivityLog $log): array => ["{$log->operation_id}/{$log->subject_type}/{$log->subject_id}" => $log->id]);
        $operations = Operation::query()->findMany($ids)->keyBy('id');
        $net = [];

        foreach (JournalEntry::query()->with('lines')->whereIn('operation_id', $ids)->get() as $entry) {
            $operation = $operations[$entry->operation_id];
            $row = $rowOf["{$operation->id}/{$entry->source_type}/{$entry->source_id}"] ?? $rowOf["{$operation->id}/{$operation->subject_type}/{$operation->subject_id}"] ?? null;

            foreach ($row === null ? [] : $entry->lines as $line) {
                $net[$row][$line->account_id] = Money::add($net[$row][$line->account_id] ?? '0', Money::sub($line->debit, $line->credit));
            }
        }

        $net = array_intersect_key($net, $logs->keyBy('id')->all());
        $accounts = Account::query()->whereKey(array_unique(array_merge(...array_map(array_keys(...), array_values($net)))))->orderBy('code')->get();

        return array_map(fn (array $moved): array => $accounts
            ->reject(fn (Account $account): bool => Money::isZero($moved[$account->id] ?? '0'))
            ->map(fn (Account $account): array => [
                'code' => $account->code,
                'name' => $account->label(),
                'debit' => Money::compare($moved[$account->id], '0') > 0 ? $moved[$account->id] : '0.00',
                'credit' => Money::compare($moved[$account->id], '0') < 0 ? Money::negate($moved[$account->id]) : '0.00',
            ])->values()->all(), $net);
    }

    /**
     * Whether the entry of each row was corrected or deleted after it. Deleted wins.
     *
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<int, LogAction> by the id of the row
     */
    public function later(Collection $logs): array
    {
        $entries = $logs->whereNotNull('operation_id')->whereNotNull('subject_id');

        if ($entries->isEmpty()) {
            return [];
        }

        $changes = ActivityLog::query()->whereIn('action', [LogAction::Updated, LogAction::Deleted])->whereNotNull('operation_id')
            ->where(function ($query) use ($entries): void {
                foreach ($entries->groupBy('subject_type') as $type => $rows) {
                    $query->orWhere(fn ($query) => $query->where('subject_type', $type)->whereIn('subject_id', $rows->pluck('subject_id')->unique()));
                }
            })
            ->orderBy('id')->get(['id', 'action', 'subject_type', 'subject_id'])
            ->groupBy(fn (ActivityLog $log): string => "{$log->subject_type}/{$log->subject_id}");

        return $entries->mapWithKeys(fn (ActivityLog $log): array => [
            $log->id => $changes->get("{$log->subject_type}/{$log->subject_id}")?->where('id', '>', $log->id)->last()?->action,
        ])->filter()->all();
    }

    /**
     * The page of the entry behind each row, for the rows that have one.
     *
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<int, string> by the id of the row
     */
    public function links(Collection $logs): array
    {
        $logs->loadMissing(['subject' => fn (MorphTo $subject) => $subject->morphWith([
            CustomerPayment::class => ['contract', 'partSale'],
            ContractAdjustment::class => ['contract'],
            ContractReschedule::class => ['contract'],
            ContractReturn::class => ['contract'],
            PartReturn::class => ['partSale'],
            PartSaleWaiver::class => ['partSale'],
        ])]);

        return $logs->mapWithKeys(fn (ActivityLog $log): array => [$log->id => match (true) {
            $log->subject instanceof Document => $log->subject->correctionUrl(),
            $log->subject instanceof MoneyEntry => route('money.entries.edit', $log->subject),
            default => null,
        }])->filter()->all();
    }
}
