<?php

namespace App\Actions\Loans;

use App\Enums\LoanEntryType;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\LoanCalculator;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveLoanEntry
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private LoanCalculator $calculator,
        private ActivityLogger $logger,
    ) {}

    /**
     * Pay back a loan, take more money on it, or add the interest the lender charged.
     *
     * @param  array<string, mixed>  $data  amount, date, note, lines, and for a repayment principal and interest
     * @param  list<int>|null  $seenRepeats  the same entries the owner was warned about. Null does not look for them.
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, LoanEntryType $type, int $loanId, array $data, bool $acceptBelowZero = false, ?array $seenRepeats = null): LoanEntry
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::LoanEntry, function () use ($type, $loanId, $data, $acceptBelowZero, $seenRepeats): LoanEntry {
            $loan = Loan::query()->findOrFail($loanId);
            $clean = $this->validate($type, $loan, $data);

            if ($seenRepeats !== null && $this->repeats($type, $loan, $clean)->except($seenRepeats)->isNotEmpty()) {
                throw ValidationException::withMessages(['item' => __('loans.same_now')]);
            }

            $entry = new LoanEntry(['loan_id' => $loan->id, 'type' => $type, 'created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($entry, $clean));
            $this->logger->record(LogAction::Created, $entry, 'log.document.created', $entry->logSummary(), [], $entry->logValues());

            return $entry;
        }, [...$data, 'loan_id' => $loanId, 'type' => $type->value])->subject;
    }

    /**
     * The same entry already saved on this loan and day. It can really happen twice, so this only warns.
     *
     * @param  array<string, mixed>  $clean  from validate()
     * @return Collection<int, LoanEntry>
     */
    public function repeats(LoanEntryType $type, Loan $loan, array $clean): Collection
    {
        return LoanEntry::query()->standing()->with('creator')->where('loan_id', $loan->id)->where('type', $type)
            ->where('amount', $clean['amount'])->where('date', $clean['date']->toDateString())->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $clean  from validate()
     *
     * @throws ValidationException when more is paid back than was owed on any day
     */
    public function write(LoanEntry $entry, array $clean): void
    {
        $entry->fill(collect($clean)->except('lines')->all())->save();
        $entry->setLines(PaymentPurpose::Payment, $clean['lines']);
        $this->ledger->sync($entry);
        $this->refuseTooMuchPaid($entry);
    }

    /**
     * @throws ValidationException
     */
    public function refuseTooMuchPaid(LoanEntry $entry): void
    {
        $lowest = $this->calculator->lowestOwed($entry->loan);

        if (Money::compare($lowest, '0') >= 0) {
            return;
        }

        $most = Money::add($entry->principal, $lowest);

        throw ValidationException::withMessages(match (true) {
            $entry->isCancelled() => ['item' => __('loans.needed_by_payments')],
            $entry->type === LoanEntryType::Repaid => ['principal' => __('loans.more_than_owed', ['amount' => Money::format(Money::compare($most, '0') > 0 ? $most : '0')])],
            $entry->type === LoanEntryType::Waived => ['amount' => __('loans.waived_too_much', ['amount' => Money::format(Money::compare($most, '0') > 0 ? $most : '0')])],
            default => ['amount' => __('loans.needed_by_payments')],
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(LoanEntryType $type, Loan $loan, array $data, ?LoanEntry $existing = null): array
    {
        if ($loan->deleted_at !== null) {
            throw ValidationException::withMessages(['item' => __('money.already_deleted')]);
        }

        if ($existing === null && $loan->closed_at !== null && ! in_array($type, [LoanEntryType::Repaid, LoanEntryType::Waived], true)) {
            throw ValidationException::withMessages(['item' => __('loans.open_first')]);
        }

        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        $part = fn (string $field): ?string => Money::parseOrZero(Typed::text($data[$field] ?? null));
        [$principal, $interest] = match ($type) {
            LoanEntryType::Repaid => [$part('principal'), $part('interest')],
            LoanEntryType::Interest => ['0.00', $amount],
            default => [$amount, '0.00'],
        };
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $note = BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null;
        $isRepaid = $type === LoanEntryType::Repaid;
        $owed = ($isRepaid || $type === LoanEntryType::Waived) && $existing === null ? $this->calculator->details($loan)['owed'] : null;
        $errors = array_filter([
            'amount' => match (true) {
                $amount === null => __('money.wrong_amount'),
                $type === LoanEntryType::Waived && $owed !== null && Money::compare($amount, $owed) > 0 => __('loans.waived_too_much', ['amount' => Money::format($owed)]),
                default => null,
            },
            'principal' => match (true) {
                ! $isRepaid || $amount === null || $interest === null => null,
                $principal === null => __('money.wrong_amount'),
                Money::compare(Money::add($principal, $interest), $amount) !== 0 => __('loans.loan_split_differs', ['amount' => Money::format($amount)]),
                $owed !== null && Money::compare($principal, $owed) > 0 => __('loans.more_than_owed', ['amount' => Money::format($owed)]),
                default => null,
            },
            'interest' => $isRepaid && $interest === null ? __('loans.write_interest') : null,
            'date' => Day::problem($date) ?? ($date->lessThan($loan->date) ? __('loans.before_loan', ['date' => $loan->date->format('d/m/Y')]) : null),
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'amount' => $amount, 'principal' => $principal, 'interest' => $interest, 'date' => $date, 'note' => $note,
            'lines' => $type->movesMoney() ? PaymentLines::parse($data['lines'] ?? null, $amount, 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? []) : [],
        ];
    }
}
