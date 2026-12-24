<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One monthly kisti. Whether it is paid is worked out, never stored.
 */
class ContractInstallment extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['due_date' => 'immutable_date', 'amount' => 'decimal:2'];
    }
}
