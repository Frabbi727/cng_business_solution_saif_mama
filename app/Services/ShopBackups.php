<?php

namespace App\Services;

use App\Enums\BackupKind;
use Carbon\CarbonImmutable;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The backup files of the shop. The nightly job on the computer writes into the same folder, one file a day.
 */
class ShopBackups
{
    /** How many of each kind are kept. */
    public const KEEP = 10;

    private const NEEDED_TABLES = ['migrations', 'users', 'shop_settings', 'journal_entries', 'journal_lines', 'activity_logs'];

    /** What a backup of this app is made of. Anything else did not come from here. */
    private const KNOWN_PARTS = '/^\d+; \d+ \d+ (TABLE|TABLE DATA|SEQUENCE|SEQUENCE OWNED BY|SEQUENCE SET|DEFAULT|CONSTRAINT|FK CONSTRAINT|INDEX|FUNCTION|TRIGGER|COMMENT|SCHEMA|ACL) /';

    public function __construct(private PostgresTools $postgres) {}

    /**
     * Every backup, the newest first.
     *
     * @return Collection<int, array{name: string, kind: BackupKind, made_at: CarbonImmutable, size: int}>
     */
    public function all(): Collection
    {
        $pattern = '/^'.preg_quote($this->database(), '/').'-(\d{8})(?:-(\d{6})-(manual|uploaded|before-restore))?\.dump$/';

        return collect(File::isDirectory($this->folder()) ? File::files($this->folder()) : [])->map(function ($file) use ($pattern): ?array {
            if (preg_match($pattern, $file->getFilename(), $parts) !== 1) {
                return null;
            }

            return [
                'name' => $file->getFilename(), 'kind' => BackupKind::from($parts[3] ?? ''), 'size' => $file->getSize(),
                'made_at' => isset($parts[2]) ? CarbonImmutable::createFromFormat('YmdHis', $parts[1].$parts[2]) : CarbonImmutable::createFromTimestamp($file->getMTime(), config('app.timezone')),
            ];
        })->filter()->sortByDesc('made_at')->values();
    }

    /**
     * @throws ValidationException when there is no such backup any more
     */
    public function path(string $name): string
    {
        // Only a name from the list, so nobody can ask for another file.
        if (! $this->all()->contains('name', $name)) {
            throw ValidationException::withMessages(['backup' => __('backup.gone')]);
        }

        return $this->folder().'/'.$name;
    }

    public function create(BackupKind $kind = BackupKind::Manual): string
    {
        return $this->keep($kind, CarbonImmutable::now(), fn (string $file) => $this->postgres->run('pg_dump', ['-w', '-Fc', '-f', $file, $this->database()]));
    }

    /**
     * Put a file from outside in the list, under the day it was made.
     *
     * @throws ValidationException when it is not a backup of this app
     */
    public function add(string $path): string
    {
        $madeAt = $this->inspect($path);

        return $this->keep(BackupKind::Uploaded, $madeAt, fn (string $file) => File::copy($path, $file));
    }

    /**
     * @return CarbonImmutable when it was made
     *
     * @throws ValidationException when it is not a readable backup of this app
     */
    public function inspect(string $path): CarbonImmutable
    {
        $refuse = fn () => throw ValidationException::withMessages(['backup' => __('backup.not_ours')]);

        try {
            $contents = $this->postgres->run('pg_restore', ['--list', $path]);
            $this->postgres->run('pg_restore', ['-f', '/dev/null', $path]);
        } catch (ProcessFailedException) {
            $refuse();
        }

        $parts = array_filter(explode("\n", $contents), fn (string $line): bool => $line !== '' && ! str_starts_with($line, ';'));
        $isKnown = array_all($parts, fn (string $line): bool => preg_match(self::KNOWN_PARTS, $line) === 1);
        $hasTables = array_all(self::NEEDED_TABLES, fn (string $table): bool => str_contains($contents, " TABLE DATA public {$table} "));

        if (! $isKnown || ! $hasTables || preg_match('/^;\s+Archive created at (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)/m', $contents, $made) !== 1) {
            $refuse();
        }

        return CarbonImmutable::parse($made[1]);
    }

    /**
     * Whether the nightly job has not worked for two days.
     */
    public function nightlyIsMissing(): bool
    {
        $last = $this->all()->firstWhere('kind', BackupKind::Nightly);

        return $last === null || $last['made_at']->lessThan(now()->subDays(2));
    }

    /**
     * Write a backup under another name first, so a broken file never looks like a good one. Then drop the oldest of its kind.
     *
     * @param  callable(string): mixed  $write
     */
    private function keep(BackupKind $kind, CarbonImmutable $madeAt, callable $write): string
    {
        File::ensureDirectoryExists($this->folder(), 0700);
        $name = $this->database().'-'.($kind === BackupKind::Nightly ? $madeAt->format('Ymd') : $madeAt->format('Ymd-His').'-'.$kind->value).'.dump';
        $file = $this->folder().'/'.$name;

        try {
            $write($file.'.part');
            File::chmod($file.'.part', 0600);
            $this->postgres->run('pg_restore', ['-f', '/dev/null', $file.'.part']);
            File::move($file.'.part', $file);
        } finally {
            File::delete($file.'.part');
        }

        // By when it was saved here, so an old backup that was just uploaded is not the first to go.
        touch($file);
        $this->all()->where('kind', $kind)->sortByDesc(fn (array $backup): array => [File::lastModified($this->folder().'/'.$backup['name']), $backup['name'] === $name])
            ->skip(self::KEEP)->each(fn (array $backup) => File::delete($this->folder().'/'.$backup['name']));

        return $name;
    }

    private function folder(): string
    {
        return rtrim((string) config('shop.backup.folder'), '/');
    }

    private function database(): string
    {
        return DB::connection()->getDatabaseName();
    }
}
