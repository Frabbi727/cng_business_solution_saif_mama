<?php

namespace App\Actions\Expenses;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Staff;
use App\Models\StaffAdvance;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Gives staff a part of their salary ahead.
 */
class GiveAdvance
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  staff_id, amount, date, lines, note
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false): StaffAdvance
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::StaffAdvance, function () use ($data, $acceptBelowZero): StaffAdvance {
            $clean = $this->validate($data);
            $advance = new StaffAdvance(['created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($advance, $clean));
            $this->logger->record(LogAction::Created, $advance, 'log.document.created', $advance->logSummary(), [], $advance->logValues());

            return $advance;
        }, $data)->subject;
    }

    /**
     * Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(StaffAdvance $advance, array $clean): void
    {
        $staffBefore = $advance->staff_id;
        $advance->fill(collect($clean)->except('lines')->all())->save();
        $advance->unsetRelation('staff');
        $advance->setLines(PaymentPurpose::Payment, $clean['lines']);
        $this->ledger->sync($advance);
        $this->refuseOverused([$staffBefore, $advance->staff_id]);
    }

    /**
     * @param  list<?int>  $staffIds
     *
     * @throws ValidationException when salaries took off more than was given ahead
     */
    public function refuseOverused(array $staffIds): void
    {
        foreach ($this->ledger->staffBalances(array_values(array_unique(array_filter($staffIds)))) as $id => $balance) {
            if (Money::compare($balance, '0') < 0) {
                throw ValidationException::withMessages(['item' => __('expenses.advance_overused', [
                    'name' => Staff::query()->whereKey($id)->value('name'), 'amount' => Money::format(Money::negate($balance)),
                ])]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  StaffAdvance|null  $existing  the advance being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?StaffAdvance $existing = null): array
    {
        $clean = [
            'staff_id' => Choice::active(Staff::query(), $data['staff_id'] ?? null, $existing?->staff_id),
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $errors = array_filter([
            'staff_id' => $clean['staff_id'] === null ? __('expenses.choose_staff') : null,
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
            'date' => Day::problem($clean['date']),
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$clean, 'lines' => PaymentLines::parse($data['lines'] ?? null, $clean['amount'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }
}
