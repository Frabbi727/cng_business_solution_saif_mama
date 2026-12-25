<?php

namespace App\Actions\Parts;

use App\Enums\BrandUse;
use App\Enums\LogAction;
use App\Models\Brand;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Digits;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\Typed;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SavePart
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Add a product, or change the one with this id.
     *
     * @param  array<string, mixed>  $data  name, category_id, brand_id, unit_id, grade, size, sale_price, min_stock, code
     *
     * @throws ValidationException
     */
    public function handle(array $data, ?int $id = null): Part
    {
        Gate::authorize('owner');

        try {
            return DB::transaction(function () use ($data, $id): Part {
                $part = $id === null ? new Part(['is_active' => true]) : Part::query()->lockForUpdate()->findOrFail($id);

                return $this->store($part, $this->validate($data, $id));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(str_contains($exception->getMessage(), 'parts_code_unique') ? ['code' => __('parts.code_taken')] : ['name' => __('parts.taken')]);
        }
    }

    /**
     * Change only the selling price. Earlier bills keep theirs.
     *
     * @param  string  $price  a checked amount
     */
    public function changePrice(int $partId, string $price): Part
    {
        Gate::authorize('owner');

        return DB::transaction(fn (): Part => $this->store(Part::query()->lockForUpdate()->findOrFail($partId), ['sale_price' => $price]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?int $id = null): array
    {
        $old = $id === null ? null : Part::query()->findOrFail($id);
        $typed = fn (string $field): string => Typed::text($data[$field] ?? null);
        $text = fn (string $field): ?string => Str::squish(BanglaText::normalize($typed($field))) ?: null;

        $clean = [
            'name' => $text('name'),
            'category_id' => Choice::active(PartCategory::query(), $data['category_id'] ?? null, $old?->category_id),
            'brand_id' => Choice::active(Brand::query()->whereIn('used_for', [BrandUse::Parts, BrandUse::Both]), $data['brand_id'] ?? null, $old?->brand_id),
            'unit_id' => Choice::active(Unit::query(), $data['unit_id'] ?? null, $old?->unit_id),
            'grade' => $text('grade'),
            'size' => $text('size'),
            'code' => ($code = $text('code')) === null ? null : Digits::western($code),
            'sale_price' => Money::parse($typed('sale_price')),
            'min_stock' => $typed('min_stock') === '' ? '0.000' : Quantity::parseOrZero($typed('min_stock')),
        ];

        Validator::make($clean, ['name' => ['required', 'max:80'], 'grade' => ['nullable', 'max:40'], 'size' => ['nullable', 'max:40'], 'code' => ['nullable', 'max:40']])->validate();

        $errors = array_filter([
            'category_id' => $clean['category_id'] === null ? __('parts.choose_category') : null,
            'brand_id' => $clean['brand_id'] === null && $typed('brand_id') !== '' ? __('parts.choose_brand') : null,
            'unit_id' => $clean['unit_id'] === null ? __('parts.choose_unit') : null,
            'code' => str_contains((string) $clean['code'], '*') ? __('parts.code_has_star') : null,
            'sale_price' => $clean['sale_price'] === null ? __('money.wrong_amount') : null,
            'min_stock' => $clean['min_stock'] === null ? __('parts.wrong_quantity') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /**
     * Save the values and log only what changed.
     *
     * @param  array<string, mixed>  $clean
     */
    private function store(Part $part, array $clean): Part
    {
        $isNew = ! $part->exists;
        $before = $isNew ? [] : $part->logValues();
        $part->fill($clean);

        if (! $part->isDirty()) {
            return $part;
        }

        $part->save();

        if ($part->code === null) {
            $part->update(['code' => $part->freeCode()]);
        }

        $after = $part->refresh()->logValues();
        $this->logger->record(
            $isNew ? LogAction::Created : LogAction::Updated, $part, $isNew ? 'log.person.created' : 'log.person.updated', ['name' => $part->fullName()],
            array_diff_assoc($before, $after), array_diff_assoc($after, $before),
        );

        return $part;
    }
}
