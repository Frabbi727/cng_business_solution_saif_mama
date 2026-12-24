<?php

namespace App\Services;

use App\Ledger\EntryDraft;
use App\Ledger\HasEntries;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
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
            fn (JournalLine $line): array => [$line->account_id, $line->debit, $line->credit, $line->division->value],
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
            ]);
        }
    }
}
