<?php

namespace App\Models;

use App\Enums\InterestMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * The shop's details and money rules. The table holds exactly one row.
 */
#[Fillable(['name', 'address', 'phone', 'second_phone', 'email', 'bill_footer', 'logo_path', 'show_logo', 'interest_rate', 'interest_mode', 'parts_credit_allowed', 'sells_spare_parts'])]
class ShopSetting extends Model
{
    public $incrementing = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'show_logo' => 'boolean',
            'interest_rate' => 'decimal:2',
            'interest_mode' => InterestMode::class,
            'parts_credit_allowed' => 'boolean',
            'sells_spare_parts' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk('public')->url($this->logo_path);
    }
}
