<?php

namespace App\Livewire\Concerns;

use App\Models\Staff;

/**
 * The boxes of a staff advance, for a new one and for correcting one.
 */
trait HasAdvanceForm
{
    use HasPaymentLines;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * @return array<int|string, string>
     */
    private function staffOptions(?int $used = null): array
    {
        return ['' => __('expenses.choose_staff')] + Staff::query()->where('is_active', true)->orWhere('id', $used)->orderBy('name')->pluck('name', 'id')->all();
    }
}
