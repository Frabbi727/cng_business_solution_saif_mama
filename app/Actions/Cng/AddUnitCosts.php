<?php

namespace App\Actions\Cng;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Enums\UnitCostType;
use App\Enums\UnitStatus;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Services\UnitReplay;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What was spent on a CNG after buying it. Several can be saved at once, and each becomes a cost of its own.
 */
class AddUnitCosts
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private UnitReplay $replay,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, note, lines, and costs with a type, name and amount each
     * @return CngUnitCost the first of them
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $unitId, array $data, bool $acceptBelowZero = false): CngUnitCost
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::UnitCost, function () use ($unitId, $data, $acceptBelowZero): CngUnitCost {
            $unit = CngUnit::query()->findOrFail($unitId);

            if ($unit->status !== UnitStatus::InStock) {
                throw ValidationException::withMessages(['item' => __('cng.cost_only_in_stock')]);
            }

            $cleaned = $this->validateAll($data, $unit);
            $costs = array_map(fn (): CngUnitCost => new CngUnitCost(['cng_unit_id' => $unit->id, 'created_by' => Auth::id()]), $cleaned);
            $this->posting->apply($cleaned[0]['date'], $acceptBelowZero, fn () => array_map($this->write(...), $costs, $cleaned));

            foreach ($costs as $cost) {
                $this->logger->record(LogAction::Created, $cost, 'log.document.created', $cost->logSummary(), [], $cost->logValues());
            }

            return $costs[0];
        }, ['unit' => $unitId, ...$data])->subject;
    }

    /**
     * @param  array<string, mixed>  $clean  from validate() or validateAll()
     */
    public function write(CngUnitCost $cost, array $clean): void
    {
        $cost->fill(collect($clean)->except('lines')->all())->save();
        $cost->setLines(PaymentPurpose::ExtraCost, $clean['lines']);
        $this->ledger->sync($cost);
        $this->replay->run($cost->unit);
    }

    /**
     * One saved cost, when it is corrected.
     *
     * @param  array<string, mixed>  $data  type, name, amount, date, note, lines
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, CngUnit $unit, CngUnitCost $existing): array
    {
        [$shared, $errors] = $this->readShared($data, $unit);
        [$cost, $costErrors] = $this->readCost($data);
        $errors += $costErrors;

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$shared, ...$cost, 'lines' => PaymentLines::parse($data['lines'] ?? null, $cost['amount'], 'lines', $existing->paymentLines->pluck('money_account_id')->all())];
    }

    /**
     * Several costs of one day. Their one payment is divided over them.
     *
     * @param  array<string, mixed>  $data  date, note, lines, and costs with a type, name and amount each
     * @return non-empty-list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function validateAll(array $data, CngUnit $unit): array
    {
        [$shared, $errors] = $this->readShared($data, $unit);
        $costs = [];

        foreach (array_values(array_filter((array) ($data['costs'] ?? []), is_array(...))) as $index => $row) {
            [$costs[], $costErrors] = $this->readCost($row);

            foreach ($costErrors as $field => $message) {
                $errors["costs.{$index}.{$field}"] = $message;
            }
        }

        if ($costs === []) {
            $errors['costs'] = __('cng.no_cost_typed');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $lines = PaymentLines::parse($data['lines'] ?? null, Money::sum(array_column($costs, 'amount')), 'lines');

        return array_map(function (array $cost) use ($shared, &$lines): array {
            return [...$shared, ...$cost, 'lines' => PaymentLines::take($lines, $cost['amount'])];
        }, $costs);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>, array<string, string>} the date and note, and messages by field
     */
    private function readShared(array $data, CngUnit $unit): array
    {
        $clean = [
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];

        return [$clean, array_filter([
            'date' => Day::problem($clean['date'])
                ?? ($unit->purchase !== null && $clean['date']->lessThan($unit->purchase->date) ? __('cng.cost_before_purchase') : null),
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>, array<string, string>} the cost, and messages by field
     */
    private function readCost(array $data): array
    {
        $type = UnitCostType::tryFrom(Typed::text($data['type'] ?? null));
        $clean = [
            'type' => $type,
            'name' => Str::squish(BanglaText::normalize(Typed::text($data['name'] ?? null))) ?: null,
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
        ];

        return [$clean, array_filter([
            'type' => $type === null ? __('cng.choose_cost_type') : null,
            'name' => match (true) {
                $clean['name'] === null && $type === UnitCostType::Other => __('cng.cost_name_missing'),
                mb_strlen((string) $clean['name']) > 80 => __('money.note_too_long'),
                default => null,
            },
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
        ])];
    }
}
