<?php

namespace App\Console\Commands;

use App\Services\AccountsChecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('accounts:check')]
#[Description('Check that every account matches its documents')]
class CheckAccounts extends Command
{
    public function handle(AccountsChecker $checker): int
    {
        $check = $checker->record();

        if ($check->passed) {
            $this->info('All accounts match.');

            return self::SUCCESS;
        }

        foreach ($check->sentences() as $problem) {
            $this->error($problem);
        }

        return self::FAILURE;
    }
}
