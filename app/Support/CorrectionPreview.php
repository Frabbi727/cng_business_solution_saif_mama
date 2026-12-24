<?php

namespace App\Support;

/**
 * What a correction would change, before it is saved.
 */
final readonly class CorrectionPreview
{
    /**
     * @param  list<array{name: string, before: string, after: string}>  $balances
     * @param  list<array{month: string, before: string, after: string}>  $profits
     * @param  list<string>  $belowZero  names of money accounts that go below zero on some day
     * @param  list<array{date: string, name: string, before: string, after: string}>  $closes  day closes whose short or over amount changes
     * @param  list<array{label: string, old: string, new: string}>  $details  the fields of the document itself that change
     */
    public function __construct(
        public array $balances,
        public array $profits,
        public array $belowZero,
        public array $closes,
        public array $details,
        public int $lastOperationId,
    ) {}
}
