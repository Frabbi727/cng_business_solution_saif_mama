<?php

namespace App\Models;

/**
 * New kisti dates for what was still owed. No money moves.
 */
class ContractReschedule extends ContractEvent
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'first_due_date' => 'immutable_date', 'dates' => 'array'];
    }

    public function shownAmount(): string
    {
        return '0.00';
    }

    public function entryDrafts(): array
    {
        return [];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.contract_reschedule');
    }

    public function logValues(): array
    {
        return $this->withoutEmpty(['months' => (string) $this->months, 'first_due_date' => $this->first_due_date->toDateString()]);
    }
}
