<?php

namespace App\Models;

use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product on a parts purchase.
 */
class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /** Costs are for the owner, so they never leave the server with the model. */
    protected $hidden = ['line_total', 'extra_share'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'line_total' => 'decimal:2', 'extra_share' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<Part, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function document(): Purchase
    {
        return $this->purchase;
    }

    /**
     * For the owner's activity log, such as "Super 4T 10 Bottle ৳5,000 + ৳50".
     */
    public function describe(): string
    {
        $cost = Money::format($this->line_total).(Money::isZero($this->extra_share) ? '' : ' + '.Money::format($this->extra_share));

        return "{$this->part->fullName()} ".Quantity::format($this->qty)." {$this->part->unit->name} {$cost}";
    }
}
