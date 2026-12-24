<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the app expected in one money account at the end of a day, and what was counted.
 */
class DayCloseCount extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expected' => 'decimal:2', 'counted' => 'decimal:2', 'difference' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<DayClose, $this>
     */
    public function dayClose(): BelongsTo
    {
        return $this->belongsTo(DayClose::class);
    }

    /**
     * @return BelongsTo<MoneyAccount, $this>
     */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /**
     * A difference in words: so much short, so much over, or right.
     */
    public static function inWords(string $difference): string
    {
        return match (Money::compare($difference, '0')) {
            -1 => __('money.short_by', ['amount' => Money::format(Money::negate($difference))]),
            1 => __('money.over_by', ['amount' => Money::format($difference)]),
            default => __('money.count_right'),
        };
    }
}
