<?php

namespace App\Services;

use App\Enums\AccountCode;
use App\Enums\AccountType;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\StalePreviewException;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\DayCloseCount;
use App\Models\Operation;
use App\Support\BanglaText;
use App\Support\CorrectionPreview;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Runs a correction twice: once to show what it would do, and once for real. Both runs use the same work.
 */
class CorrectionService
{
    public function __construct(private OperationRunner $operations, private MoneyWarnings $warnings, private AccountsChecker $checker) {}

    /**
     * Do the work, note what it changed, and undo all of it.
     *
     * @param  Closure(): mixed  $work  Must load the rows it changes itself.
     */
    public function preview(OperationType $type, Closure $work): CorrectionPreview
    {
        DB::beginTransaction();

        try {
            OperationRunner::lock();
            $lastOperationId = $this->lastOperationId();
            $firstDay = CarbonImmutable::create(1900);
            [$balances, $profits, $dayEnds, $closes] = [$this->balances(), $this->profits(), $this->warnings->dayEnds($firstDay), $this->closes()];

            $operation = $this->operations->run((string) Str::uuid(), $type, fn (): mixed => $this->checked($work));

            return new CorrectionPreview(
                $this->changedBalances($balances, $this->balances()),
                $this->changedProfits($profits, $this->profits()),
                $this->warnings->newlyBelowZero($dayEnds, $this->warnings->dayEnds($firstDay)),
                $this->changedCloses($closes, $this->closes()),
                $this->changedDetails($operation),
                $lastOperationId,
            );
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Do the work for real, if nothing was saved since the preview.
     *
     * @param  Closure(): mixed  $work
     *
     * @throws StalePreviewException
     */
    public function commit(string $requestId, int $seenOperationId, OperationType $type, Closure $work): Operation
    {
        return $this->operations->run($requestId, $type, function () use ($seenOperationId, $work): mixed {
            if ($this->lastOperationId(except: $this->operations->current()->id) !== $seenOperationId) {
                throw new StalePreviewException;
            }

            return $this->checked($work);
        });
    }

    /**
     * Do the work, then make sure the accounts still match. Otherwise nothing of it is kept.
     *
     * @param  Closure(): mixed  $work
     */
    private function checked(Closure $work): mixed
    {
        $result = $work();
        $operation = $this->operations->current();

        if ($result instanceof Model) {
            // The check looks at the subject even when nothing was posted for it.
            $operation->subject()->associate($result)->save();
        }

        if ($this->checker->run($operation) !== []) {
            throw ValidationException::withMessages(['item' => __('money.check_stopped_save')]);
        }

        return $result;
    }

    /**
     * Every correction needs a reason.
     *
     * @throws ValidationException
     */
    public function reason(string $typed): string
    {
        $reason = trim(BanglaText::normalize($typed));

        if ($reason === '' || mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason' => __($reason === '' ? 'money.reason_missing' : 'money.note_too_long')]);
        }

        return $reason;
    }

    /**
     * The newest operation, to tell whether anything was saved since a page was shown.
     */
    public function lastOperationId(int $except = 0): int
    {
        return (int) Operation::query()->whereKeyNot($except)->max('id');
    }

    /**
     * Balances of everything except income and expense, on the account's own side.
     *
     * @return array<int, string>
     */
    private function balances(): array
    {
        return DB::table('accounts')->leftJoin('journal_lines', 'journal_lines.account_id', '=', 'accounts.id')
            ->whereNotIn('type', [AccountType::Income->value, AccountType::Expense->value])
            ->groupBy('accounts.id')->orderBy('accounts.code')
            ->selectRaw('accounts.id, coalesce(sum(debit - credit), 0)::numeric(14,2)::text as balance')
            ->pluck('balance', 'id')->all();
    }

    /**
     * @return array<string, string> profit per month, such as "2026-12"
     */
    private function profits(): array
    {
        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('type', [AccountType::Income->value, AccountType::Expense->value])
            ->groupByRaw('1')
            ->selectRaw("to_char(journal_entries.date, 'YYYY-MM') as month, sum(credit - debit)::numeric(14,2)::text as profit")
            ->pluck('profit', 'month')->all();
    }

    /**
     * @param  array<int, string>  $before
     * @param  array<int, string>  $after
     * @return list<array{name: string, before: string, after: string}>
     */
    private function changedBalances(array $before, array $after): array
    {
        $changed = array_filter(array_keys($after), fn (int $id): bool => Money::compare($before[$id] ?? '0', $after[$id]) !== 0);

        return Account::query()->whereKey($changed)->orderBy('code')->get()->map(function (Account $account) use ($before, $after): array {
            // Money the owner took is kept as minus capital in the books, but people read it as an amount taken.
            $asIs = $account->type->growsWithDebit() || $account->code === AccountCode::OwnerDrawings->value;
            $show = fn (string $amount): string => $asIs ? Money::add($amount, '0') : Money::negate($amount);

            return ['name' => $account->label(), 'before' => $show($before[$account->id] ?? '0'), 'after' => $show($after[$account->id])];
        })->all();
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     * @return list<array{month: string, before: string, after: string}>
     */
    private function changedProfits(array $before, array $after): array
    {
        $months = array_keys($before + $after);
        sort($months);
        $rows = array_map(fn (string $month): array => [
            'month' => $month, 'before' => Money::add($before[$month] ?? '0', '0'), 'after' => Money::add($after[$month] ?? '0', '0'),
        ], $months);

        return array_values(array_filter($rows, fn (array $row): bool => $row['before'] !== $row['after']));
    }

    /**
     * What the log says about the document itself. A deletion changes no field.
     *
     * @return list<array{label: string, old: string, new: string}>
     */
    private function changedDetails(Operation $operation): array
    {
        return ActivityLog::query()
            ->where('operation_id', $operation->id)
            ->where('action', LogAction::Updated)
            ->where('subject_type', $operation->subject_type)
            ->where('subject_id', $operation->subject_id)
            ->first()?->changes() ?? [];
    }

    /**
     * @return array<int, array{date: string, name: string, difference: string}>
     */
    private function closes(): array
    {
        return DayCloseCount::query()->with(['dayClose', 'moneyAccount'])
            ->whereHas('dayClose', fn ($close) => $close->standing())
            ->orderBy('day_close_id')->orderBy('money_account_id')->get()
            ->mapWithKeys(fn (DayCloseCount $count): array => [$count->id => [
                'date' => $count->dayClose->date->toDateString(), 'name' => $count->moneyAccount->name, 'difference' => $count->difference,
            ]])->all();
    }

    /**
     * @param  array<int, array{date: string, name: string, difference: string}>  $before
     * @param  array<int, array{date: string, name: string, difference: string}>  $after
     * @return list<array{date: string, name: string, before: string, after: string}>
     */
    private function changedCloses(array $before, array $after): array
    {
        $changed = array_filter($after, fn (array $close, int $id): bool => $close['difference'] !== $before[$id]['difference'], ARRAY_FILTER_USE_BOTH);

        return array_values(array_map(fn (array $close, int $id): array => [
            'date' => $close['date'], 'name' => $close['name'], 'before' => $before[$id]['difference'], 'after' => $close['difference'],
        ], $changed, array_keys($changed)));
    }
}
