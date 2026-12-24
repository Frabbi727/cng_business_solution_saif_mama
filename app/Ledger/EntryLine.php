<?php

namespace App\Ledger;

use App\Enums\Division;
use App\Models\Account;
use App\Support\Money;
use InvalidArgumentException;

final readonly class EntryLine
{
    private function __construct(
        public int $accountId,
        public string $debit,
        public string $credit,
        public Division $division,
    ) {
        if (Money::compare($debit, '0') < 0 || Money::compare($credit, '0') < 0) {
            throw new InvalidArgumentException('An entry line cannot be negative.');
        }
    }

    public static function debit(Account $account, string $amount, Division $division = Division::Common): self
    {
        return new self($account->id, Money::add($amount, '0'), '0.00', $division);
    }

    public static function credit(Account $account, string $amount, Division $division = Division::Common): self
    {
        return new self($account->id, '0.00', Money::add($amount, '0'), $division);
    }

    public function isZero(): bool
    {
        return Money::isZero($this->debit) && Money::isZero($this->credit);
    }
}
