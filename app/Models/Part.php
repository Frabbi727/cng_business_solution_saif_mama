<?php

namespace App\Models;

use App\Support\BanglaText;
use App\Support\Money;
use Database\Factories\PartFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product, such as a mobil or a brake shoe. Its quantity and stock value are never typed by hand.
 */
class Part extends Model
{
    /** @use HasFactory<PartFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    /** Costs are for the owner, so they never leave the server with the model. */
    protected $hidden = ['stock_value'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sale_price' => 'decimal:2', 'min_stock' => 'decimal:3', 'qty_on_hand' => 'decimal:3', 'stock_value' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<PartCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PartCategory::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Name, brand, grade and size, which together name one product.
     */
    public function fullName(): string
    {
        return collect([$this->name, $this->brand?->name, $this->grade, $this->size])->filter()->join(' ');
    }

    public function isLow(): bool
    {
        return bccomp($this->qty_on_hand, $this->min_stock, 3) <= 0;
    }

    /**
     * What one costs now, for the owner. Null when there is none in stock.
     */
    public function averageCost(): ?string
    {
        return bccomp($this->qty_on_hand, '0', 3) === 0 ? null : Money::share($this->stock_value, '1', $this->qty_on_hand);
    }

    /**
     * For the activity log: names instead of ids. Quantity and cost follow from other entries, so they are left out.
     *
     * @return array<string, string|bool>
     */
    public function logValues(): array
    {
        $this->loadMissing(['category', 'brand', 'unit']);

        return array_filter([
            'name' => $this->name, 'category' => $this->category->name, 'brand' => $this->brand?->name, 'grade' => $this->grade, 'size' => $this->size,
            'unit' => $this->unit->name, 'sale_price' => $this->sale_price, 'min_stock' => $this->min_stock, 'is_active' => $this->is_active,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Products offered in new entries.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * At or below the level the owner set. One that ran out is always low.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function low(Builder $query): void
    {
        $query->whereColumn('qty_on_hand', '<=', 'min_stock');
    }

    /**
     * Every typed word must be in the name, brand, grade or size.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $typed): void
    {
        foreach (preg_split('/\s+/u', BanglaText::normalize($typed), flags: PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder $query) => $query->whereLike('name', $like)->orWhereLike('grade', $like)->orWhereLike('size', $like)
                ->orWhereHas('brand', fn (Builder $brand) => $brand->whereLike('name', $like)));
        }
    }
}
