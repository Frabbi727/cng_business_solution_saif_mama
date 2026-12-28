<?php

namespace App\Services;

use App\Enums\BackupKind;
use App\Enums\UserRole;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Takes the whole shop back to a backup. The backup is loaded and checked in a separate database first,
 * and the live data is replaced in one transaction, so it happens completely or not at all.
 */
class BackupRestorer
{
    private const CHECK_CONNECTION = 'backup_check';

    private const EMPTY_DATABASE = ['-c', 'drop schema if exists public cascade', '-c', 'create schema public'];

    public function __construct(private ShopBackups $backups, private PostgresTools $postgres) {}

    /**
     * @return string the backup of the data as it was just before
     *
     * @throws ValidationException when the backup cannot be used
     */
    public function restore(string $name): string
    {
        $path = $this->backups->path($name);
        $this->backups->inspect($path);
        set_time_limit(0);

        $live = DB::connection();
        $database = $live->getDatabaseName();
        $given = array_filter((array) config('shop.backup.check'));
        $check = $given['database'] ?? $database.'_backup_check';

        if ($check === $database) {
            throw new LogicException('The database to check backups in must not be the one of the shop.');
        }

        $sql = tempnam(sys_get_temp_dir(), 'shop-restore');
        config(['database.connections.'.self::CHECK_CONNECTION => [...$live->getConfig(), 'url' => null, 'name' => self::CHECK_CONNECTION, ...$given, 'database' => $check]]);
        DB::purge(self::CHECK_CONNECTION);

        try {
            if ($given === []) {
                $this->postgres->run('dropdb', ['-w', '--if-exists', '--force', $check]);
                $this->postgres->run('createdb', ['-w', '-T', 'template0', $check]);
            }

            $this->emptyCheck($check);
            $this->postgres->run('pg_restore', ['-w', '--no-owner', '--no-acl', '--exit-on-error', '--single-transaction', '-d', $check, $path], self::CHECK_CONNECTION);
            $this->prepare();
            $this->postgres->run('pg_dump', ['-w', '--no-owner', '--no-acl', '-f', $sql, $check], self::CHECK_CONNECTION);

            // From here nobody can save money or stock until the old data is back.
            OperationRunner::holdShop();
            $before = $this->backups->create(BackupKind::BeforeRestore);
            $this->postgres->run('psql', ['-w', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '--single-transaction',
                '-c', "set lock_timeout = '15s'", ...self::EMPTY_DATABASE, '-f', $sql, '-d', $database]);

            return $before;
        } finally {
            // Also lets go of the shop, because the hold ends with the connection.
            DB::purge($live->getName());
            DB::purge(self::CHECK_CONNECTION);
            File::delete($sql);
            // No second copy of the shop is left behind.
            rescue(fn () => $given === [] ? $this->postgres->run('dropdb', ['-w', '--if-exists', '--force', $check]) : $this->emptyCheck($check));
        }
    }

    private function emptyCheck(string $check): void
    {
        $this->postgres->run('psql', ['-w', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '--single-transaction', ...self::EMPTY_DATABASE, '-d', $check], self::CHECK_CONNECTION);
    }

    /**
     * Bring the data in the check database up to date with the app, and make sure someone can log in to it.
     */
    private function prepare(): void
    {
        $check = DB::connection(self::CHECK_CONNECTION);
        $known = array_keys(app('migrator')->getMigrationFiles(database_path('migrations')));

        if ($check->table('migrations')->pluck('migration')->diff($known)->isNotEmpty()) {
            throw ValidationException::withMessages(['backup' => __('backup.newer')]);
        }

        Artisan::call('migrate', ['--database' => self::CHECK_CONNECTION, '--force' => true]);

        if ($check->table('users')->where('role', UserRole::SuperAdmin->value)->where('is_active', true)->doesntExist()) {
            throw ValidationException::withMessages(['backup' => __('backup.no_owner')]);
        }

        // Everyone logs in again, and nothing half done in the old data goes on.
        foreach (['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches'] as $table) {
            $check->table($table)->delete();
        }

        $check->table('users')->update(['remember_token' => null]);
    }
}
