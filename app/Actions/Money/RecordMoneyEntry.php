<?php

namespace App\Actions\Money;

use App\Enums\LogAction;
use App\Enums\MoneyEntryType;
use App\Enums\OperationType;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Services\ActivityLogger;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Money;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RecordMoneyEntry
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  type, date, money_account_id, to_money_account_id, amount, fee, note
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false): MoneyEntry
    {
        Gate::authorize('owner');

        $operation = $this->operations->run($requestId, OperationType::MoneyEntry, function () use ($data, $acceptBelowZero): MoneyEntry {
            $entry = new MoneyEntry([...$this->validate($data), 'created_by' => Auth::id()]);
            $this->posting->save($entry, $acceptBelowZero);
            $this->logger->record(LogAction::Created, $entry, 'log.money_entry.created', $entry->logSummary(), [], $entry->logValues());

            return $entry;
        }, $data);

        return $operation->subject;
    }

    /**
     * Check typed data and return it ready to save. An existing entry may keep an account that is now switched off.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?MoneyEntry $existing = null): array
    {
        $errors = [];
        $type = MoneyEntryType::tryFrom(Typed::text($data['type'] ?? null));
        $isTransfer = $type === MoneyEntryType::Transfer;
        $typedFee = Typed::text($data['fee'] ?? null);
        $note = BanglaText::normalize(Typed::text($data['note'] ?? null));

        $clean = [
            'type' => $type,
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'money_account_id' => $this->accountId($data['money_account_id'] ?? null, $existing?->money_account_id),
            'to_money_account_id' => $isTransfer ? $this->accountId($data['to_money_account_id'] ?? null, $existing?->to_money_account_id) : null,
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
            'fee' => match (true) {
                ! $isTransfer => '0.00',
                is_array($data['fee'] ?? null) => null,
                $typedFee === '' => '0.00',
                default => Money::parseOrZero($typedFee),
            },
            'note' => $note === '' ? null : $note,
        ];

        if ($type === null) {
            $errors['type'] = __('money.choose_type');
        }
        if ($clean['date'] === null) {
            $errors['date'] = __('money.wrong_date');
        } elseif ($clean['date']->isFuture()) {
            $errors['date'] = __('money.future_date');
        }
        if ($clean['money_account_id'] === null) {
            $errors['money_account_id'] = __('money.choose_account');
        }
        if ($isTransfer && $clean['to_money_account_id'] === null) {
            $errors['to_money_account_id'] = __('money.choose_account');
        } elseif ($isTransfer && $clean['to_money_account_id'] === $clean['money_account_id']) {
            $errors['to_money_account_id'] = __('money.same_account');
        }
        if ($clean['amount'] === null) {
            $errors['amount'] = __('money.wrong_amount');
        }
        if ($clean['fee'] === null) {
            $errors['fee'] = __('money.wrong_amount');
        }
        if (mb_strlen($note) > 300) {
            $errors['note'] = __('money.note_too_long');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    private function accountId(mixed $id, ?int $current): ?int
    {
        if (! is_numeric($id)) {
            return null;
        }

        $account = MoneyAccount::query()->find((int) $id);

        return $account !== null && ($account->is_active || $account->id === $current) ? $account->id : null;
    }
}
