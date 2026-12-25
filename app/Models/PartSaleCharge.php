<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One charge on a bill. It is never discounted and does not go back with the goods.
 */
class PartSaleCharge extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<ChargeType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ChargeType::class, 'charge_type_id');
    }

    /**
     * For the activity log, such as "Labour ৳100".
     */
    public function describe(): string
    {
        return "{$this->type->name} ".Money::format($this->amount);
    }
}
