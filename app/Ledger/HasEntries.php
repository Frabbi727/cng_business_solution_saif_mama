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

    /**
     * What this row is, for a statement. In the reader's language.
     */
    public function entryTitle(): string;

    /**
     * One more line about it, such as the accounts and the note.
     */
    public function entryDetail(): ?string;

    /**
     * Relations to load first when entryDrafts() runs for many rows.
     *
     * @return list<string>
     */
    public static function entryRelations(): array;
}
