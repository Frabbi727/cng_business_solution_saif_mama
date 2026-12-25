<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Part;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PartReplay;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Quantity;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Gives products back to a supplier. Their value is taken off the dena, and money can come back at once.
 */
class ReturnToSupplier
{
    private const MOST_ITEMS = 100;

    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private PartReplay $replay,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, supplier_id, items, refund, lines, note
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false): SupplierReturn
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::SupplierReturn, function () use ($data, $acceptBelowZero): SupplierReturn {
            $clean = $this->validate($data);
            $return = new SupplierReturn(['created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($return, $clean));
            $this->logger->record(LogAction::Created, $return, 'log.document.created', $return->logSummary(), [], $return->logValues(), $return->note);

            return $return;
        }, $data)->subject;
    }

    /**
     * @param  array<string, mixed>  $clean  from validate()
     *
     * @throws ValidationException when there was not enough in stock on that day or later
     */
    public function write(SupplierReturn $return, array $clean): void
    {
        $return->fill(collect($clean)->except('items', 'lines')->all())->save();
        $return->setLines(PaymentPurpose::Refund, $clean['lines']);

        // A product taken off the return needs a new count too.
        $before = $return->items()->pluck('part_id');
        $return->items()->delete();
        $return->items()->createMany($clean['items']);

        $this->replay->run($before->merge(array_column($clean['items'], 'part_id')), $return);
        $this->ledger->sync($return->load(SupplierReturn::entryRelations()));
        $return->unsetRelation('supplier');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  SupplierReturn|null  $existing  the return being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?SupplierReturn $existing = null): array
    {
        $typedRefund = Typed::text($data['refund'] ?? null);
        [$items, $errors] = $this->items($data['items'] ?? null, $existing);
        $clean = [
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            // Goods can go back to someone who is switched off.
            'supplier_id' => Choice::any(Supplier::query(), $data['supplier_id'] ?? null),
            'value' => Money::sum(array_column($items, 'value')),
            'refund' => $typedRefund === '' ? '0.00' : Money::parseOrZero($typedRefund),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
            'items' => $items,
        ];
        $errors += array_filter([
            'date' => Day::problem($clean['date']),
            'supplier_id' => $clean['supplier_id'] === null ? __('people.choose_supplier') : null,
            'refund' => match (true) {
                $clean['refund'] === null => __('money.wrong_amount'),
                $errors === [] && Money::compare($clean['refund'], $clean['value']) > 0 => __('parts.supplier_refund_too_much', ['most' => Money::format($clean['value'])]),
                default => null,
            },
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$clean, 'lines' => PaymentLines::parse($data['lines'] ?? null, $clean['refund'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }

    /**
     * What a quantity was last bought for from this supplier, or what it costs in stock when it never was.
     */
    public function suggestedValue(?int $supplierId, int $partId, string $qty): ?string
    {
        $bought = PurchaseItem::query()->where('part_id', $partId)
            ->join('purchases', 'purchases.id', '=', 'purchase_id')->whereNull('cancelled_at')->where('supplier_id', $supplierId)
            ->orderByDesc('date')->orderByDesc('sequence')->first(['purchase_items.*']);

        if ($bought !== null) {
            return Money::share($bought->line_total, $qty, $bought->qty);
        }

        $part = Part::query()->find($partId);

        return $part === null || Quantity::isZero($part->qty_on_hand) ? null : Money::share($part->stock_value, $qty, $part->qty_on_hand);
    }

    /**
     * @return array{list<array{part_id: int, qty: string, value: string}>, array<string, string>} rows and messages by field
     */
    private function items(mixed $typed, ?SupplierReturn $existing): array
    {
        $rows = is_array($typed) ? array_values(array_filter($typed, is_array(...))) : [];

        if ($rows === [] || count($rows) > self::MOST_ITEMS) {
            return [[], ['items' => __('parts.items_missing', ['most' => self::MOST_ITEMS])]];
        }

        $own = $existing?->items->pluck('qty', 'part_id')->all() ?? [];
        $items = $errors = [];

        foreach ($rows as $index => $row) {
            $typedId = Typed::text($row['part_id'] ?? null);
            $item = [
                'part_id' => Choice::active(Part::query(), $typedId, isset($own[(int) $typedId]) ? (int) $typedId : null),
                'qty' => Quantity::parse(Typed::text($row['qty'] ?? null)),
                'value' => Money::parse(Typed::text($row['value'] ?? null)),
            ];
            $left = bcadd((string) Part::query()->whereKey($item['part_id'])->value('qty_on_hand'), $own[$item['part_id']] ?? '0', 3);
            $problems = array_filter([
                'part_id' => match (true) {
                    $item['part_id'] === null => __('parts.choose_part'),
                    in_array($item['part_id'], array_column($items, 'part_id'), true) => __('parts.part_twice'),
                    default => null,
                },
                'qty' => match (true) {
                    $item['qty'] === null => __('parts.wrong_quantity'),
                    $item['part_id'] !== null && bccomp($item['qty'], $left, 3) > 0 => __('parts.can_give_back', ['left' => Quantity::format($left)]),
                    default => null,
                },
                'value' => $item['value'] === null ? __('money.wrong_amount') : null,
            ]);

            foreach ($problems as $field => $message) {
                $errors["items.{$index}.{$field}"] = $message;
            }

            $items[] = $item;
        }

        return [$errors === [] ? $items : [], $errors];
    }
}
