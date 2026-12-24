<?php

namespace App\Actions\Cng;

use App\Enums\ContractStatus;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Services\ActivityLogger;
use App\Services\ContractCalculator;
use App\Services\ContractReplay;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Services\UnitReplay;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Something the owner decides about a contract after the sale, always with a reason.
 */
abstract class ContractChange
{
    public function __construct(
        protected OperationRunner $operations,
        protected PostingService $posting,
        protected ContractCalculator $calculator,
        protected ContractReplay $contracts,
        protected UnitReplay $units,
        protected ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, reason, and what this change needs
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $contractId, array $data, bool $acceptBelowZero = false): ContractEvent
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::ContractChange, function () use ($contractId, $data, $acceptBelowZero): ContractEvent {
            $contract = Contract::query()->findOrFail($contractId);
            $clean = $this->validate($data, $contract);
            $event = $this->posting->apply($clean['date'], $acceptBelowZero, fn (): ContractEvent => $this->write($contract, $clean))->refresh();
            $this->logger->record(LogAction::Created, $event, 'log.document.created', $event->logSummary(), [], $event->logValues(), $clean['note']);

            return $event;
        }, ['change' => static::class, 'contract' => $contractId, ...$data])->subject;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  ContractEvent|null  $existing  the event being corrected. ContractReplay then checks the amounts.
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, Contract $contract, ?ContractEvent $existing = null): array
    {
        if ($existing === null && ! in_array($contract->status, $this->allowedOn(), true)) {
            throw ValidationException::withMessages(['item' => __('cng.contract_not_open')]);
        }

        $date = Day::parse(Typed::text($data['date'] ?? null));
        // While correcting, "reason" is why it is corrected. The reason of the change itself is its note.
        $noteField = $existing === null ? 'reason' : 'note';
        $note = BanglaText::normalize(Typed::text($data[$noteField] ?? null)) ?: null;
        [$values, $errors] = $this->read($data, $contract, $existing, ['date' => $date]);
        $errors = array_filter([
            'date' => Day::problem($date) ?? ($date->lessThan($contract->date) ? __('cng.before_sale') : null),
            $noteField => match (true) {
                $note === null => __('money.reason_missing'),
                mb_strlen($note) > 300 => __('money.note_too_long'),
                default => null,
            },
            ...$errors,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['date' => $date, 'note' => $note, ...$this->finish($values, $data, $existing)];
    }

    /**
     * @return list<ContractStatus>
     */
    protected function allowedOn(): array
    {
        return [ContractStatus::Active];
    }

    /**
     * Read the values of this change.
     *
     * @param  array<string, mixed>  $data
     * @param  array{date: ?CarbonImmutable}  $common
     * @return array{array<string, mixed>, array<string, ?string>} values and messages
     */
    abstract protected function read(array $data, Contract $contract, ?ContractEvent $existing, array $common): array;

    /**
     * Read what can only be read when everything else is right, such as payment lines.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function finish(array $values, array $data, ?ContractEvent $existing): array
    {
        return $values;
    }

    /**
     * Save the event and bring the contract up to date. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean
     */
    abstract public function write(Contract $contract, array $clean, ?ContractEvent $existing = null): ContractEvent;

    /**
     * @param  array<string, mixed>  $values
     */
    protected function save(ContractEvent $event, Contract $contract, array $values): void
    {
        $event->fill([...$values, 'contract_id' => $contract->id, 'created_by' => $event->created_by ?? Auth::id()])->save();
    }
}
