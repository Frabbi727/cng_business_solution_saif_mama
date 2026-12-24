<?php

namespace App\Ledger;

use App\Enums\AccountCode;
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
        public ?int $customerId,
        public ?int $supplierId,
    ) {
        if (Money::compare($debit, '0') < 0 || Money::compare($credit, '0') < 0) {
            throw new InvalidArgumentException('An entry line cannot be negative.');
        }
    }

    public static function debit(Account $account, string $amount, Division $division = Division::Common, ?int $customerId = null, ?int $supplierId = null): self
    {
        self::requireParty($account, $customerId, $supplierId);

        return new self($account->id, Money::add($amount, '0'), '0.00', $division, $customerId, $supplierId);
    }

    public static function credit(Account $account, string $amount, Division $division = Division::Common, ?int $customerId = null, ?int $supplierId = null): self
    {
        self::requireParty($account, $customerId, $supplierId);

        return new self($account->id, '0.00', Money::add($amount, '0'), $division, $customerId, $supplierId);
    }

    /**
     * Baki always belongs to a customer and dena to a supplier, so what each of them owes can be added up from the books.
     */
    private static function requireParty(Account $account, ?int $customerId, ?int $supplierId): void
    {
        $isMissing = match ($account->code) {
            AccountCode::CustomerBaki->value => $customerId === null,
            AccountCode::SupplierDena->value => $supplierId === null,
            default => false,
        };

        if ($isMissing) {
            throw new InvalidArgumentException("A line on account {$account->code} must name its customer or supplier.");
        }
    }

    public function isZero(): bool
    {
        return Money::isZero($this->debit) && Money::isZero($this->credit);
    }
}
