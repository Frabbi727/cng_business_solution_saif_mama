<?php

namespace App\Services;

use App\Enums\AccountCode;
use App\Ledger\EntryDraft;
use App\Ledger\HasEntries;
use App\Models\Account;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Staff;
use App\Models\Supplier;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The only code that writes to the books.
 */
class LedgerService
{
    public function __construct(private OperationRunner $operations) {}

    /**
     * Make the live entries of a business row match what the row says now.
     *
     * An entry that is no longer right is reversed on its own date. Returns false when nothing had to change.
     */
    public function sync(Model&HasEntries $source): bool
    {
        if ($this->operations->current() === null) {
            throw new LogicException('Entries can only be posted inside an operation.');
        }

        $wanted = $source->entryDrafts();
        $outdated = [];

        foreach ($this->liveEntries($source) as $entry) {
            $match = array_find_key($wanted, fn (EntryDraft $draft): bool => $draft->signature() === $this->signature($entry));

            if ($match === null) {
                $outdated[] = $entry;
            } else {
                unset($wanted[$match]);
            }
        }

        foreach ($outdated as $entry) {
            $this->reverse($entry);
        }

        foreach ($wanted as $draft) {
            $this->post($source, $draft);
        }

        return $outdated !== [] || $wanted !== [];
    }

    /**
     * The balance on the account's own side, up to and including a day.
     */
    public function balance(Account $account, ?CarbonImmutable $asOf = null): string
    {
        $sum = (string) JournalLine::query()
            ->where('account_id', $account->id)
            ->when($asOf, fn ($query) => $query->whereHas('entry', fn ($entry) => $entry->where('date', '<=', $asOf->toDateString())))
            ->selectRaw('coalesce(sum(debit - credit), 0)::text as balance')
            ->value('balance');

        return $account->type->growsWithDebit() ? Money::add($sum, '0') : Money::negate($sum);
    }

    /**
     * Balances on the debit side at the end of each asked day, in one query.
     *
     * @param  list<int>  $accountIds
     * @param  list<string>  $days  such as 2026-12-25
     * @return array<int, array<string, string>> by account id and day
     */
    public function balancesOn(array $accountIds, array $days): array
    {
        $days = array_unique($days);
        sort($days);
        $changes = JournalLine::query()->toBase()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')
            ->whereIn('account_id', $accountIds)
            ->groupBy('account_id', 'date')->orderBy('date')
            ->selectRaw('account_id, date::text as day, sum(debit - credit)::text as change')
            ->get()->groupBy('account_id');
        $balances = [];

        foreach ($accountIds as $id) {
            $balance = '0.00';
            $rows = ($changes[$id] ?? collect())->all();

            foreach ($days as $day) {
                while ($rows !== [] && reset($rows)->day <= $day) {
                    $balance = Money::add($balance, array_shift($rows)->change);
                }

                $balances[$id][$day] = $balance;
            }
        }

        return $balances;
    }

    /**
     * What a customer owes the shop.
     */
    public function customerBalance(Customer $customer): string
    {
        return $this->customerBalances([$customer->id])[$customer->id];
    }

    /**
     * What the shop owes a supplier. Below zero it is an advance.
     */
    public function supplierBalance(Supplier $supplier): string
    {
        return $this->supplierBalances([$supplier->id])[$supplier->id];
    }

    /**
     * The advance a member of staff has not worked off yet.
     */
    public function staffBalance(Staff $staff): string
    {
        return $this->staffBalances([$staff->id])[$staff->id];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> by staff id
     */
    public function staffBalances(array $ids): array
    {
        return $this->partyBalances('staff_id', AccountCode::StaffAdvance, 'debit - credit', $ids);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> by customer id
     */
    public function customerBalances(array $ids): array
    {
        return $this->partyBalances('customer_id', AccountCode::CustomerBaki, 'debit - credit', $ids);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> by supplier id
     */
    public function supplierBalances(array $ids): array
    {
        return $this->partyBalances('supplier_id', AccountCode::SupplierDena, 'credit - debit', $ids);
    }

    /**
     * What each of these borrowers still has of the money lent.
     *
     * @param  list<int>  $ids
     * @return array<int, string> by borrower id
     */
    public function borrowerBalances(array $ids): array
    {
        return $this->partyBalances('borrower_id', AccountCode::MoneyLent, 'debit - credit', $ids);
    }

    /**
     * What is owed on each of these loans.
     *
     * @param  list<int>  $ids
     * @return array<int, string> by loan id
     */
    public function loanBalances(array $ids): array
    {
        return $this->partyBalances('loan_id', AccountCode::LoansTaken, 'credit - debit', $ids);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function partyBalances(string $column, AccountCode $code, string $amount, array $ids): array
    {
        $sums = JournalLine::query()->toBase()
            ->where('account_id', Account::fixed($code)->id)->whereIn($column, $ids)
            ->groupBy($column)->selectRaw("{$column} as party, sum({$amount})::text as balance")
            ->pluck('balance', 'party');

        return array_combine($ids, array_map(fn (int $id): string => Money::add($sums[$id] ?? '0', '0'), $ids));
    }

    /**
     * @return Collection<int, JournalEntry>
     */
    public function liveEntries(Model&HasEntries $source): Collection
    {
        return JournalEntry::query()->live()->with('lines')
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->orderBy('id')
            ->get();
    }

    public function signature(JournalEntry $entry): string
    {
        return EntryDraft::signatureOf($entry->event, $entry->date, $entry->lines->map(
            fn (JournalLine $line): array => [$line->account_id, $line->debit, $line->credit, $line->division->value, $line->customer_id, $line->supplier_id, $line->staff_id, $line->borrower_id, $line->loan_id],
        )->all());
    }

    private function post(Model&HasEntries $source, EntryDraft $draft): void
    {
        if ($draft->lines === [] || ! $draft->isBalanced()) {
            throw new LogicException("The entry \"{$draft->event}\" is empty or not balanced.");
        }

        $entry = JournalEntry::query()->create([
            'operation_id' => $this->operations->current()->id,
            'date' => $draft->date->toDateString(),
            'event' => $draft->event,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
        ]);

        foreach ($draft->lines as $line) {
            $entry->lines()->create([
                'account_id' => $line->accountId,
                'debit' => $line->debit,
                'credit' => $line->credit,
                'division' => $line->division,
                'customer_id' => $line->customerId,
                'supplier_id' => $line->supplierId,
                'staff_id' => $line->staffId,
                'borrower_id' => $line->borrowerId,
                'loan_id' => $line->loanId,
            ]);
        }
    }

    private function reverse(JournalEntry $entry): void
    {
        $reversal = JournalEntry::query()->create([
            'operation_id' => $this->operations->current()->id,
            'date' => $entry->date->toDateString(),
            'event' => $entry->event,
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'reverses_id' => $entry->id,
        ]);

        foreach ($entry->lines as $line) {
            $reversal->lines()->create([
                'account_id' => $line->account_id,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'division' => $line->division,
                'customer_id' => $line->customer_id,
                'supplier_id' => $line->supplier_id,
                'staff_id' => $line->staff_id,
                'borrower_id' => $line->borrower_id,
                'loan_id' => $line->loan_id,
            ]);
        }
    }
}
