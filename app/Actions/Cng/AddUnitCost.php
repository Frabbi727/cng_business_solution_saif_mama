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

class AddUnitCost
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private UnitReplay $replay,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  type, name, amount, date, note, lines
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

            $clean = $this->validate($data, $unit);
            $cost = new CngUnitCost(['cng_unit_id' => $unit->id, 'created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($cost, $clean));
            $this->logger->record(LogAction::Created, $cost, 'log.document.created', $cost->logSummary(), [], $cost->logValues());

            return $cost;
        }, ['unit' => $unitId, ...$data])->subject;
    }

    /**
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(CngUnitCost $cost, array $clean): void
    {
        $cost->fill(collect($clean)->except('lines')->all())->save();
        $cost->setLines(PaymentPurpose::ExtraCost, $clean['lines']);
        $this->ledger->sync($cost);
        $this->replay->run($cost->unit);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, CngUnit $unit, ?CngUnitCost $existing = null): array
    {
        $type = UnitCostType::tryFrom(Typed::text($data['type'] ?? null));
        $clean = [
            'type' => $type,
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'name' => Str::squish(BanglaText::normalize(Typed::text($data['name'] ?? null))) ?: null,
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $errors = array_filter([
            'type' => $type === null ? __('cng.choose_cost_type') : null,
            'date' => Day::problem($clean['date'])
                ?? ($unit->purchase !== null && $clean['date']->lessThan($unit->purchase->date) ? __('cng.cost_before_purchase') : null),
            'name' => match (true) {
                $clean['name'] === null && $type === UnitCostType::Other => __('cng.cost_name_missing'),
                mb_strlen((string) $clean['name']) > 80 => __('money.note_too_long'),
                default => null,
            },
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$clean, 'lines' => PaymentLines::parse($data['lines'] ?? null, $clean['amount'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }
}
