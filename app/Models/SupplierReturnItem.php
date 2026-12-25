<?php

namespace App\Models;

use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product that went back to a supplier. Its cost is worked out by PartReplay.
 */
class SupplierReturnItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /** Costs are for the owner, so they never leave the server with the model. */
    protected $hidden = ['value', 'cost'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'value' => 'decimal:2', 'cost' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<SupplierReturn, $this>
     */
    public function return(): BelongsTo
    {
        return $this->belongsTo(SupplierReturn::class, 'supplier_return_id');
    }

    /**
     * @return BelongsTo<Part, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function document(): SupplierReturn
    {
        return $this->return;
    }

    /**
     * For lists and the activity log, such as "Super 4T 2 Bottle = ৳1,000".
     */
    public function describe(): string
    {
        return "{$this->part->fullName()} ".Quantity::format($this->qty)." {$this->part->unit->name} = ".Money::format($this->value);
    }
}
