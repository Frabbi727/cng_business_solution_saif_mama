<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Runs the programs that come with PostgreSQL, against the server the app itself uses.
 */
class PostgresTools
{
    /**
     * @param  list<string>  $arguments
     * @param  string|null  $connection  whose server and login to use, null for the app's own
     * @return string what the program wrote
     */
    public function run(string $program, array $arguments, ?string $connection = null): string
    {
        $connection = DB::connection($connection)->getConfig();
        $folder = (string) config('shop.backup.programs');

        return Process::timeout(600)
            ->env(array_filter([
                'PGHOST' => $connection['host'] ?? null, 'PGPORT' => (string) ($connection['port'] ?? ''),
                'PGUSER' => $connection['username'] ?? null, 'PGPASSWORD' => $connection['password'] ?? null,
            ]))
            ->run([$folder === '' ? $program : rtrim($folder, '/').'/'.$program, ...$arguments])
            ->throw()->output();
    }
}
