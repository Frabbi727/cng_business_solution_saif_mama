<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PartAdjustmentReason;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PartReplay;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Quantity;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Writes down a stock count, or damaged stock.
 */
class AdjustStock
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private PartReplay $replay,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, part_id, kind (count or damage), qty (what was counted, or what is damaged), note
     *
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data): PartAdjustment
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::PartAdjustment, function () use ($data): PartAdjustment {
            $clean = $this->validate($data);
            $adjustment = new PartAdjustment(['created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], true, fn () => $this->write($adjustment, $clean));
            $this->logger->record(LogAction::Created, $adjustment, 'log.document.created', $adjustment->logSummary(), [], $adjustment->logValues(), $adjustment->note);

            return $adjustment;
        }, $data)->subject;
    }

    /**
     * Save it, then work out what it changes and post that. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(PartAdjustment $adjustment, array $clean): void
    {
        $before = $adjustment->part_id;
        $adjustment->fill($clean)->save();
        $this->replay->run(array_filter([$before, $adjustment->part_id]), $adjustment);
        $this->ledger->sync($adjustment->refresh());
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  PartAdjustment|null  $existing  the one being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?PartAdjustment $existing = null): array
    {
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $note = BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null;
        $part = Part::query()->find(Choice::active(Part::query(), $data['part_id'] ?? null, $existing?->part_id));
        $reason = PartAdjustmentReason::tryFrom(Typed::text($data['kind'] ?? null));
        $isCount = $reason === PartAdjustmentReason::Count;
        $typed = Typed::text($data['qty'] ?? null);
        $qty = $isCount ? Quantity::parseOrZero($typed) : Quantity::parse($typed);
        $errors = array_filter([
            'date' => Day::problem($date),
            'part_id' => $part === null ? __('parts.choose_part') : null,
            'kind' => $reason === null ? __('parts.choose_kind') : null,
            'qty' => match (true) {
                $qty === null => __('parts.wrong_quantity'),
                // For an earlier day or a correction the replay looks at the stock on every day.
                ! $isCount && $existing === null && $part !== null && $date?->isToday() && bccomp($qty, $part->qty_on_hand, 3) > 0 => __('parts.not_enough', ['left' => Quantity::format($part->qty_on_hand)]),
                default => null,
            },
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'date' => $date, 'part_id' => $part->id, 'reason' => $reason, 'note' => $note,
            'counted_qty' => $isCount ? $qty : null, 'qty_change' => $isCount ? '0.000' : bcsub('0', $qty, 3), 'value_change' => '0.00',
        ];
    }
}
