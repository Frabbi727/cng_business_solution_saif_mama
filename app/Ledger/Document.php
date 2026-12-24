<?php

namespace App\Ledger;

use Illuminate\Validation\ValidationException;

/**
 * Something the owner can correct or delete later, with a date and a place in the activity log.
 */
interface Document extends HasEntries
{
    /**
     * The document as the activity log keeps it, with names instead of ids. Empty fields are left out.
     *
     * @return array<string, string>
     */
    public function logValues(): array;

    /**
     * @return array{type: string, name: string, amount: string}
     */
    public function logSummary(): array;

    /**
     * The page where the owner corrects or deletes it.
     */
    public function correctionUrl(): string;

    /**
     * @throws ValidationException
     */
    public function refuseIfCancelled(): void;
}
