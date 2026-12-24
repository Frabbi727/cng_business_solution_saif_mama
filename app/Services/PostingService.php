<?php

namespace App\Services;

use App\Enums\AccountCode;
use App\Exceptions\BelowZeroException;
use App\Ledger\HasEntries;
use App\Models\Account;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a business row together with its entries, and checks what follows from them.
 */
class PostingService
{
    public function __construct(private LedgerService $ledger, private MoneyWarnings $warnings, private DayCloseService $days) {}

    /**
     * Call it inside an operation. The row must have a "date".
     *
     * @throws BelowZeroException when an account goes below zero and the owner has not agreed yet
     * @throws ValidationException when more deposit would come back than was given
     */
    public function save(Model&HasEntries $source, bool $acceptBelowZero): void
    {
        $dates = array_filter([$source->getOriginal('date'), $source->getAttribute('date')]);
        $from = CarbonImmutable::parse(min(array_map(fn ($date): string => CarbonImmutable::parse($date)->toDateString(), $dates)));

        $this->apply($from, $acceptBelowZero, function () use ($source): void {
            $source->save();
            $this->ledger->sync($source);
        });
    }

    /**
     * Run work that saves and posts any number of documents, then bring closed days up to date and check the money accounts.
     *
     * @template T
     *
     * @param  CarbonImmutable  $from  The earliest day the work touches.
     * @param  Closure(): T  $work
     * @return T
     *
     * @throws BelowZeroException when an account goes below zero and the owner has not agreed yet
     * @throws ValidationException when more deposit would come back than was given
     */
    public function apply(CarbonImmutable $from, bool $acceptBelowZero, Closure $work): mixed
    {
        $before = $this->warnings->dayEnds($from);
        $result = $work();
        $this->days->recalculateFrom($from);
        $this->refuseNegativeDeposit();

        $belowZero = $acceptBelowZero ? [] : $this->warnings->newlyBelowZero($before, $this->warnings->dayEnds($from));

        if ($belowZero !== []) {
            throw new BelowZeroException($belowZero);
        }

        return $result;
    }

    private function refuseNegativeDeposit(): void
    {
        $lowest = DB::selectOne(<<<'SQL'
            select coalesce(min(balance), 0)::text as amount from (
                select sum(sum(l.debit - l.credit)) over (order by e.date) as balance
                from journal_lines l join journal_entries e on e.id = l.journal_entry_id
                where l.account_id = ? group by e.date
            ) days
        SQL, [Account::fixed(AccountCode::SecurityDeposit)->id])->amount;

        if (Money::compare($lowest, '0') < 0) {
            throw ValidationException::withMessages(['amount' => __('money.deposit_too_much')]);
        }
    }
}
