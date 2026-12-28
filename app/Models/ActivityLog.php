<?php

namespace App\Models;

use App\Enums\LogAction;
use App\Http\Middleware\SetLocale;
use App\Support\Money;
use App\Support\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Append-only. The database refuses updates and deletes.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /** Fields that hold an enum value, and the texts that name it. */
    private const ENUM_FIELDS = ['role' => 'user_role', 'interest_mode' => 'interest_mode', 'used_for' => 'brand_use', 'kind' => 'product_kind', 'division' => 'division', 'loan_kind' => 'loan_kind'];

    private const MONEY_FIELDS = ['amount', 'fee', 'goods_total', 'extra_cost', 'carrying_cost', 'decoration_cost', 'sale_price', 'down_payment', 'interest_total', 'received', 'agreed_value', 'refund', 'total', 'paid_now', 'advance_used', 'principal', 'interest', 'approved_amount', 'installment_amount'];

    private const QUANTITY_FIELDS = ['min_stock', 'counted_qty', 'qty_change'];

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => LogAction::class,
            'summary_data' => 'array',
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The sentence for this row, in the reader's language. A value starting with "trans:" is a text key.
     */
    public function summary(): string
    {
        return __($this->summary_key, array_map(
            fn (mixed $value): mixed => is_string($value) && str_starts_with($value, 'trans:') ? __(substr($value, 6)) : $value,
            $this->summary_data,
        ));
    }

    /**
     * Old and new values with readable names.
     *
     * @return list<array{label: string, old: string, new: string}>
     */
    public function changes(): array
    {
        return array_map(fn (string $field): array => [
            'label' => Lang::has("validation.attributes.{$field}") ? Str::ucfirst(__("validation.attributes.{$field}")) : $field,
            'old' => $this->readable($field, $this->old_values[$field] ?? null),
            'new' => $this->readable($field, $this->new_values[$field] ?? null),
        ], array_keys($this->old_values + $this->new_values));
    }

    private function readable(string $field, mixed $value): string
    {
        $enum = $field === 'type' ? $this->subject_type.'_type' : (self::ENUM_FIELDS[$field] ?? null);
        $enumText = is_string($value) && $enum !== null ? "enums.{$enum}.{$value}" : null;

        return match (true) {
            $value === null, $value === '' => __('common.none'),
            is_bool($value) => __($value ? 'common.yes' : 'common.no'),
            $field === 'counts' && is_array($value) => collect($value)->map(fn (array $count): string => __('money.count_line', [
                'name' => $count['name'], 'expected' => Money::format($count['expected']), 'counted' => Money::format($count['counted']), 'difference' => DayCloseCount::inWords($count['difference']),
            ]))->join('; '),
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $enumText !== null && Lang::has($enumText) => __($enumText),
            in_array($field, self::MONEY_FIELDS, true) => Money::format((string) $value),
            in_array($field, self::QUANTITY_FIELDS, true) => Quantity::format((string) $value),
            $field === 'date' || $field === 'first_due_date' || $field === 'due_date' || $field === 'return_date' || $field === 'end_date' => CarbonImmutable::parse($value)->format('d/m/Y'),
            $field === 'locale' => SetLocale::LOCALES[$value] ?? $value,
            default => (string) $value,
        };
    }
}
