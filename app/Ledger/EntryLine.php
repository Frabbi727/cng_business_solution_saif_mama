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
        public ?int $staffId,
        public ?int $borrowerId,
        public ?int $loanId,
    ) {
        if (Money::compare($debit, '0') < 0 || Money::compare($credit, '0') < 0) {
            throw new InvalidArgumentException('An entry line cannot be negative.');
        }
    }

    public static function debit(Account $account, string $amount, Division $division = Division::Common, ?int $customerId = null, ?int $supplierId = null, ?int $staffId = null, ?int $borrowerId = null, ?int $loanId = null): self
    {
        self::requireParty($account, $customerId, $supplierId, $staffId, $borrowerId, $loanId);

        return new self($account->id, Money::add($amount, '0'), '0.00', $division, $customerId, $supplierId, $staffId, $borrowerId, $loanId);
    }

    public static function credit(Account $account, string $amount, Division $division = Division::Common, ?int $customerId = null, ?int $supplierId = null, ?int $staffId = null, ?int $borrowerId = null, ?int $loanId = null): self
    {
        self::requireParty($account, $customerId, $supplierId, $staffId, $borrowerId, $loanId);

        return new self($account->id, '0.00', Money::add($amount, '0'), $division, $customerId, $supplierId, $staffId, $borrowerId, $loanId);
    }

    /**
     * Baki always belongs to a customer, dena to a supplier and an advance to staff, so what each of them owes can be added up from the books.
     */
    private static function requireParty(Account $account, ?int $customerId, ?int $supplierId, ?int $staffId, ?int $borrowerId, ?int $loanId): void
    {
        $isMissing = match ($account->code) {
            AccountCode::CustomerBaki->value => $customerId === null,
            AccountCode::SupplierDena->value => $supplierId === null,
            AccountCode::StaffAdvance->value => $staffId === null,
            AccountCode::MoneyLent->value => $borrowerId === null,
            AccountCode::LoansTaken->value => $loanId === null,
            default => false,
        };

        if ($isMissing) {
            throw new InvalidArgumentException("A line on account {$account->code} must name its customer, supplier, member of staff, borrower or loan.");
        }
    }

    public function isZero(): bool
    {
        return Money::isZero($this->debit) && Money::isZero($this->credit);
    }
}
