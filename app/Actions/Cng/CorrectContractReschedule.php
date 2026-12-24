<?php

namespace App\Actions\Cng;

use App\Models\ContractEvent;
use App\Models\ContractReschedule;

class CorrectContractReschedule extends CorrectContractEvent
{
    protected function find(int $id): ContractReschedule
    {
        return ContractReschedule::query()->findOrFail($id);
    }

    protected function maker(ContractEvent $event): ContractChange
    {
        return app(RescheduleContract::class);
    }
}
