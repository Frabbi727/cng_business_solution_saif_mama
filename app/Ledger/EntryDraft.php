<?php

namespace App\Ledger;

use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * One balanced entry that has not been posted yet.
 */
final readonly class EntryDraft
{
    /** @var list<EntryLine> */
    public array $lines;

    /**
     * @param  list<EntryLine>  $lines
     */
    public function __construct(public string $event, public CarbonImmutable $date, array $lines)
    {
        $this->lines = array_values(array_filter($lines, fn (EntryLine $line): bool => ! $line->isZero()));
    }

    /**
     * The entries of a document that can turn out to be worth nothing, such as a count that was right. Then there are none.
     *
     * @return list<self>
     */
    public static function unlessEmpty(self $draft): array
    {
        return $draft->lines === [] ? [] : [$draft];
    }

    public function isBalanced(): bool
    {
        return Money::compare(
            Money::sum(array_column($this->lines, 'debit')),
            Money::sum(array_column($this->lines, 'credit')),
        ) === 0;
    }

    /**
     * Two entries with the same signature mean the same thing.
     */
    public function signature(): string
    {
        return self::signatureOf($this->event, $this->date, array_map(
            fn (EntryLine $line): array => [$line->accountId, $line->debit, $line->credit, $line->division->value, $line->customerId, $line->supplierId, $line->staffId, $line->borrowerId, $line->loanId],
            $this->lines,
        ));
    }

    /**
     * @param  list<array{int, string, string, string, ?int, ?int, ?int}>  $lines
     */
    public static function signatureOf(string $event, CarbonImmutable $date, array $lines): string
    {
        $texts = array_map(fn (array $line): string => implode(':', $line), $lines);
        sort($texts);

        return implode('|', [$event, $date->toDateString(), ...$texts]);
    }
}
