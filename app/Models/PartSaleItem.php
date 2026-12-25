<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product on a parts bill. Its cost is worked out by PartReplay.
 */
class PartSaleItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /** Cost is for the owner, so it never leaves the server with the model. */
    protected $hidden = ['cost_total'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3', 'unit_price' => 'decimal:2', 'discount_type' => DiscountType::class, 'discount_value' => 'decimal:2', 'discount_amount' => 'decimal:2',
            'bill_discount_share' => 'decimal:2', 'line_total' => 'decimal:2', 'cost_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PartSale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(PartSale::class, 'part_sale_id');
    }

    /**
     * @return BelongsTo<Part, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function document(): PartSale
    {
        return $this->sale;
    }

    /**
     * Quantity × price, before any discount.
     */
    public function gross(): string
    {
        return Money::sum([$this->line_total, $this->discount_amount, $this->bill_discount_share]);
    }

    /**
     * For the activity log, such as "Super 4T 10 Bottle × ৳650 - ৳650".
     */
    public function describe(): string
    {
        $discount = Money::isZero($this->discount_amount) ? '' : ' - '.Money::format($this->discount_amount);

        return "{$this->part->fullName()} ".Quantity::format($this->qty)." {$this->part->unit->name} × ".Money::format($this->unit_price).$discount;
    }
}
