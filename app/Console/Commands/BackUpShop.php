<?php

namespace App\Console\Commands;

use App\Enums\BackupKind;
use App\Services\ShopBackups;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('shop:backup')]
#[Description('Make the backup of tonight and drop the oldest ones')]
class BackUpShop extends Command
{
    public function handle(ShopBackups $backups): int
    {
        $this->info('Backup made: '.$backups->create(BackupKind::Nightly));

        return self::SUCCESS;
    }
}
