<?php

namespace App\Actions\Parts;

use App\Actions\Suppliers\ReadsPurchase;
use App\Enums\Division;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Part;
use App\Models\Purchase;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PartReplay;
use App\Services\PostingService;
use App\Support\Choice;
use App\Support\DocumentNumber;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BuyParts
{
    use ReadsPurchase;

    private const MOST_ITEMS = 100;

    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private PartReplay $replay,
        private ActivityLogger $logger,
        private SavePart $parts,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, supplier_id, invoice_no, note, items, extra_cost, extra_lines, paid_now, paid_lines, and sale_price to change the selling price of the one product bought
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false): Purchase
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::Purchase, function () use ($data, $acceptBelowZero): Purchase {
            $clean = $this->validate($data);
            $purchase = new Purchase([
                'purchase_no' => DocumentNumber::next(Purchase::class, 'purchase_no', 'P'),
                'division' => Division::Parts,
                'created_by' => Auth::id(),
            ]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($purchase, $clean));

            if ($clean['sale_price'] !== null) {
                $this->parts->changePrice($clean['items'][0]['part_id'], $clean['sale_price']);
            }

            $this->logger->record(LogAction::Created, $purchase, 'log.document.created', $purchase->logSummary(), [], $purchase->logValues());

            return $purchase;
        }, $data)->subject;
    }

    /**
     * Save the purchase with its products and money, and post it. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(Purchase $purchase, array $clean): void
    {
        $purchase->fill([
            'date' => $clean['date'],
            'supplier_id' => $clean['supplier_id'],
            'invoice_no' => $clean['invoice_no'],
            'note' => $clean['note'],
            'goods_total' => Money::sum(array_column($clean['items'], 'line_total')),
            'extra_cost' => $clean['extra_cost'],
        ])->save();
        $purchase->setLines(PaymentPurpose::Payment, $clean['paid_lines']);
        $purchase->setLines(PaymentPurpose::ExtraCost, $clean['extra_lines']);

        // A product taken off the bill needs a new count too.
        $before = $purchase->items()->pluck('part_id');
        $purchase->items()->delete();
        $purchase->items()->createMany($clean['items']);
        $purchase->unsetRelation('items');

        $this->replay->run($before->merge(array_column($clean['items'], 'part_id')), $purchase);
        $this->ledger->sync($purchase);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Purchase|null  $existing  the purchase being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?Purchase $existing = null): array
    {
        [$clean, $errors] = $this->readPurchase($data, $existing);
        [$clean['items'], $itemErrors] = $this->items($data['items'] ?? null, $existing);
        $errors += $itemErrors;

        // Correcting a purchase never changes the selling price.
        $typedPrice = $existing === null ? Typed::text($data['sale_price'] ?? null) : '';
        $clean['sale_price'] = Money::parse($typedPrice);

        if ($typedPrice !== '') {
            $errors += array_filter(['sale_price' => match (true) {
                $clean['sale_price'] === null => __('money.wrong_amount'),
                count($clean['items']) > 1 => __('parts.one_product'),
                default => null,
            }]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        foreach (Money::splitBy($clean['extra_cost'], array_column($clean['items'], 'line_total')) as $index => $share) {
            $clean['items'][$index]['extra_share'] = $share;
        }

        return $this->withPaymentLines($clean, $data, $existing);
    }

    /**
     * @return array{list<array<string, mixed>>, array<string, string>} clean rows, and messages by field
     */
    private function items(mixed $typed, ?Purchase $existing): array
    {
        $rows = is_array($typed) ? array_values(array_filter($typed, is_array(...))) : [];

        if ($rows === [] || count($rows) > self::MOST_ITEMS) {
            return [[], ['items' => __('parts.items_missing', ['most' => self::MOST_ITEMS])]];
        }

        $own = $existing?->items()->pluck('part_id')->all() ?? [];
        $items = $errors = [];

        foreach ($rows as $index => $row) {
            $typedId = Typed::text($row['part_id'] ?? null);
            $item = [
                'part_id' => Choice::active(Part::query(), $typedId, in_array((int) $typedId, $own, true) ? (int) $typedId : null),
                'qty' => Quantity::parse(Typed::text($row['qty'] ?? null)),
                'line_total' => Money::parse(Typed::text($row['total'] ?? null)),
            ];
            $problems = [
                'part_id' => match (true) {
                    $item['part_id'] === null => __('parts.choose_part'),
                    in_array($item['part_id'], array_column($items, 'part_id'), true) => __('parts.part_twice'),
                    default => null,
                },
                'qty' => $item['qty'] === null ? __('parts.wrong_quantity') : null,
                'total' => $item['line_total'] === null ? __('money.wrong_amount') : null,
            ];

            foreach (array_filter($problems) as $field => $message) {
                $errors["items.{$index}.{$field}"] = $message;
            }

            $items[] = $item;
        }

        return [$items, $errors];
    }
}
