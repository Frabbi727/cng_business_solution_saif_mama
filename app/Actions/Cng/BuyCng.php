<?php

namespace App\Actions\Cng;

use App\Enums\BrandUse;
use App\Enums\Division;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Enums\UnitStatus;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Brand;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Models\CngUnit;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Services\UnitReplay;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\DocumentNumber;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use App\Support\VehicleNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BuyCng
{
    private const MOST_UNITS = 50;

    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private UnitReplay $replay,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, supplier_id, invoice_no, note, units, extra_cost, extra_lines, paid_now, paid_lines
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
                'division' => Division::Cng,
                'created_by' => Auth::id(),
            ]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($purchase, $clean));
            $this->logger->record(LogAction::Created, $purchase, 'log.document.created', $purchase->logSummary(), [], $purchase->logValues());

            return $purchase;
        }, $data)->subject;
    }

    /**
     * Save the purchase with its CNGs and money, and post it. Also used to correct one.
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
            'goods_total' => Money::sum(array_column($clean['units'], 'purchase_price')),
            'extra_cost' => $clean['extra_cost'],
        ])->save();
        $purchase->setLines(PaymentPurpose::Payment, $clean['paid_lines']);
        $purchase->setLines(PaymentPurpose::ExtraCost, $clean['extra_lines']);

        $kept = array_filter(array_column($clean['units'], 'id'));
        $purchase->units()->whereKeyNot($kept)->update(['status' => UnitStatus::Cancelled]);
        // Free the old numbers first, so two CNGs can swap theirs.
        $purchase->units()->whereKey($kept)->toBase()->update(['chassis_key' => $purchase->getConnection()->raw("'~' || id"), 'engine_key' => $purchase->getConnection()->raw("'~' || id")]);

        foreach ($clean['units'] as $values) {
            $unit = $values['id'] === null
                ? $purchase->units()->make(['status' => UnitStatus::InStock, 'total_cost' => '0.00'])
                : $purchase->units()->findOrFail($values['id']);
            $unit->fill(collect($values)->except('id')->all())->save();
            $this->replay->run($unit);
        }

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
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $typedExtra = Typed::text($data['extra_cost'] ?? null);
        $typedPaid = Typed::text($data['paid_now'] ?? null);
        $clean = [
            'date' => $date,
            'supplier_id' => $this->offered(Supplier::query(), $data['supplier_id'] ?? null, $existing?->supplier_id),
            'invoice_no' => BanglaText::normalize(Typed::text($data['invoice_no'] ?? null)) ?: null,
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
            'extra_cost' => $typedExtra === '' ? '0.00' : Money::parseOrZero($typedExtra),
            'paid_now' => $typedPaid === '' ? '0.00' : Money::parseOrZero($typedPaid),
        ];
        $errors = array_filter([
            'date' => Day::problem($date),
            'supplier_id' => $clean['supplier_id'] === null ? __('people.choose_supplier') : null,
            'invoice_no' => mb_strlen((string) $clean['invoice_no']) > 60 ? __('money.note_too_long') : null,
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
            'extra_cost' => $clean['extra_cost'] === null ? __('money.wrong_amount') : null,
            'paid_now' => $clean['paid_now'] === null ? __('money.wrong_amount') : null,
        ]);
        [$clean['units'], $unitErrors] = $this->units($data['units'] ?? null, $existing);
        $errors += $unitErrors;

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $clean['units'] = $this->shareExtraCost($clean['units'], $clean['extra_cost']);
        $used = $existing?->paymentLines->pluck('money_account_id')->all() ?? [];
        $clean['extra_lines'] = PaymentLines::parse($data['extra_lines'] ?? null, $clean['extra_cost'], 'extra_lines', $used);
        $clean['paid_lines'] = PaymentLines::parse($data['paid_lines'] ?? null, $clean['paid_now'], 'paid_lines', $used);

        return $clean;
    }

    /**
     * @return array{list<array<string, mixed>>, array<string, string>} clean rows, and messages by field
     */
    private function units(mixed $typed, ?Purchase $existing): array
    {
        $rows = is_array($typed) ? array_values(array_filter($typed, is_array(...))) : [];

        if ($rows === [] || count($rows) > self::MOST_UNITS) {
            return [[], ['units' => __('cng.units_missing', ['most' => self::MOST_UNITS])]];
        }

        /** @var array<int, CngUnit> $own */
        $own = $existing?->units()->where('status', '<>', UnitStatus::Cancelled)->get()->keyBy('id')->all() ?? [];
        $units = $errors = [];

        foreach ($rows as $index => $row) {
            $old = $own[(int) Typed::text($row['id'] ?? null)] ?? null;
            unset($own[$old?->id]);
            $text = fn (string $field): string => Str::squish(BanglaText::normalize(Typed::text($row[$field] ?? null)));
            $brandId = $this->offered(Brand::query()->whereIn('used_for', [BrandUse::Cng, BrandUse::Both]), $row['brand_id'] ?? null, $old?->brand_id);
            $unit = [
                'id' => $old?->id,
                'brand_id' => $brandId,
                'model_id' => $this->offered(CngModel::query()->where('brand_id', $brandId), $row['model_id'] ?? null, $old?->model_id),
                'color_id' => $this->offered(CngColor::query(), $row['color_id'] ?? null, $old?->color_id),
                'chassis_no' => $text('chassis_no'),
                'chassis_key' => VehicleNumber::key($text('chassis_no')),
                'engine_no' => $text('engine_no'),
                'engine_key' => VehicleNumber::key($text('engine_no')),
                'purchase_price' => Money::parse($text('price')),
                'extra_share' => $text('extra_share') === '' ? '' : Money::parseOrZero($text('extra_share')),
            ];
            $problems = [
                'brand_id' => $unit['brand_id'] === null ? __('cng.choose_brand') : null,
                'model_id' => $unit['model_id'] === null ? __('cng.choose_model') : null,
                'color_id' => $unit['color_id'] === null && $text('color_id') !== '' ? __('cng.choose_color') : null,
                'chassis_no' => $this->numberProblem('chassis', $unit['chassis_key'], array_column($units, 'chassis_key'), $existing),
                'engine_no' => $this->numberProblem('engine', $unit['engine_key'], array_column($units, 'engine_key'), $existing),
                'price' => $unit['purchase_price'] === null ? __('money.wrong_amount') : null,
                'extra_share' => $unit['extra_share'] === null ? __('money.wrong_amount') : null,
            ];

            foreach (array_filter($problems) as $field => $message) {
                $errors["units.{$index}.{$field}"] = $message;
            }

            $units[] = $unit;
        }

        return [$units, $errors];
    }

    /**
     * @param  list<string>  $before  keys typed in earlier rows
     */
    private function numberProblem(string $kind, string $key, array $before, ?Purchase $existing): ?string
    {
        if ($key === '' || mb_strlen($key) > 40 || preg_match('/^[\p{L}\p{N}\/.]+$/u', $key) !== 1) {
            return $kind === 'chassis' ? __('cng.chassis_missing') : __('cng.engine_missing');
        }

        $isTaken = in_array($key, $before, true) || CngUnit::query()->where("{$kind}_key", $key)
            ->where('status', '<>', UnitStatus::Cancelled)
            ->when($existing, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('purchase_id')->orWhere('purchase_id', '<>', $existing->id)))
            ->exists();

        return $isTaken ? ($kind === 'chassis' ? __('cng.chassis_taken') : __('cng.engine_taken')) : null;
    }

    /**
     * Typed shares stay. What is left is divided equally over the other CNGs, and the last one takes the rounding.
     *
     * @param  list<array<string, mixed>>  $units
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function shareExtraCost(array $units, string $extraCost): array
    {
        $open = array_keys(array_filter($units, fn (array $unit): bool => $unit['extra_share'] === ''));
        $left = Money::sub($extraCost, Money::sum(array_diff(array_column($units, 'extra_share'), [''])));

        if (Money::compare($left, '0') < 0 || ($open === [] && ! Money::isZero($left))) {
            throw ValidationException::withMessages(['extra_cost' => __('cng.shares_differ')]);
        }

        foreach (array_combine($open, Money::split($left, count($open))) as $index => $share) {
            $units[$index]['extra_share'] = $share;
        }

        return $units;
    }

    /**
     * The id when it is switched on, or when the document already had it.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    private function offered(Builder $query, mixed $id, ?int $current): ?int
    {
        $id = Typed::text($id);

        return ctype_digit($id) && strlen($id) < 19
            ? $query->whereKey((int) $id)->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $current))->value('id')
            : null;
    }
}
