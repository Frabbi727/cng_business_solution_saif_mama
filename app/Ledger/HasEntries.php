<?php

namespace App\Ledger;

/**
 * A business row that knows which entries the books should hold for it.
 */
interface HasEntries
{
    /**
     * The entries as they should be now. Empty for a cancelled row.
     *
     * @return list<EntryDraft>
     */
    public function entryDrafts(): array;
}
