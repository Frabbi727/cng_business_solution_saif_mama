<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\PartSale;
use App\Models\PartSaleWaiver;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PartSaleCalculator;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Money;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Maf on a parts bill, always with a reason.
 */
class WaivePartSale
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private PartSaleCalculator $calculator,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, amount, reason
     *
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $saleId, array $data): PartSaleWaiver
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::PartSaleWaiver, function () use ($saleId, $data): PartSaleWaiver {
            $sale = PartSale::query()->findOrFail($saleId);
            $clean = $this->validate($data, $sale);
            $waiver = new PartSaleWaiver(['part_sale_id' => $sale->id, 'created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], true, fn () => $this->write($waiver, $clean));
            $this->logger->record(LogAction::Created, $waiver, 'log.document.created', $waiver->logSummary(), [], $waiver->logValues(), $clean['note']);

            return $waiver;
        }, ['sale' => $saleId, ...$data])->subject;
    }

    /**
     * Save it, post it, and refuse it when more would be forgiven than is owed. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(PartSaleWaiver $waiver, array $clean): void
    {
        $waiver->fill($clean)->save();
        $this->calculator->refuseOverpaid($waiver->partSale);
        $this->ledger->sync($waiver);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  PartSaleWaiver|null  $existing  the maf being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, PartSale $sale, ?PartSaleWaiver $existing = null): array
    {
        $sale->refuseIfCancelled();
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        // While correcting, "reason" is why it is corrected. The reason of the maf itself is its note.
        $noteField = $existing === null ? 'reason' : 'note';
        $note = BanglaText::normalize(Typed::text($data[$noteField] ?? null)) ?: null;
        $most = Money::add($this->calculator->due($sale), $existing->amount ?? '0');
        $errors = array_filter([
            'date' => Day::problem($date) ?? ($date->lessThan($sale->date) ? __('cng.before_sale') : null),
            'amount' => match (true) {
                $amount === null => __('money.wrong_amount'),
                Money::compare($amount, $most) > 0 => __('people.above_baki', ['due' => Money::format($most)]),
                default => null,
            },
            $noteField => match (true) {
                $note === null => __('money.reason_missing'),
                mb_strlen($note) > 300 => __('money.note_too_long'),
                default => null,
            },
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['date' => $date, 'amount' => $amount, 'note' => $note];
    }
}
