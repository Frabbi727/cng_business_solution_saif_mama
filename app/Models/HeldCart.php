<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cart put aside for later. It holds only what was typed, never a sale.
 */
class HeldCart extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['form' => 'array', 'total' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    public function logSummary(): array
    {
        return ['name' => $this->name ?? '#'.$this->id, 'amount' => Money::format($this->total)];
    }
}
