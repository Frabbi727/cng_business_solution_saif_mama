<?php

namespace App\Models;

use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product that came back. Its cost, and its share of the discounts, are worked out by PartReplay.
 */
class PartReturnItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /** Cost is for the owner, so it never leaves the server with the model. */
    protected $hidden = ['cost'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'value' => 'decimal:2', 'discount' => 'decimal:2', 'cost' => 'decimal:2', 'back_to_stock' => 'boolean'];
    }

    /**
     * @return BelongsTo<PartReturn, $this>
     */
    public function return(): BelongsTo
    {
        return $this->belongsTo(PartReturn::class, 'part_return_id');
    }

    /**
     * @return BelongsTo<Part, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function document(): PartReturn
    {
        return $this->return;
    }

    /**
     * For the activity log, such as "Super 4T 2 Bottle = ৳1,300 (Damaged)".
     */
    public function describe(): string
    {
        return "{$this->part->fullName()} ".Quantity::format($this->qty)." {$this->part->unit->name} = ".Money::format($this->value).($this->back_to_stock ? '' : ' ('.__('parts.damaged').')');
    }
}
