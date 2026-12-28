<?php

use App\Enums\BackupKind;
use App\Livewire\Auth\Login;
use App\Livewire\Settings\BackupPage;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\User;
use App\Services\BackupRestorer;
use App\Services\PostgresTools;
use App\Services\ShopBackups;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * A restore replaces a whole database, so these tests make a shop in a database of their own and throw it away.
 */
beforeEach(function () {
    $this->folder = sys_get_temp_dir().'/shop-backup-test-'.Str::random(12);
    $this->original = config('database.default');
    $this->shop = DB::connection()->getDatabaseName().'_backup';
    config([
        'shop.backup.folder' => $this->folder,
        'database.connections.backup_shop' => ['url' => null, ...config("database.connections.{$this->original}"), 'database' => $this->shop],
    ]);
    $this->tools = app(PostgresTools::class);
    $this->tools->run('dropdb', ['-w', '--if-exists', '--force', $this->shop]);
    $this->tools->run('createdb', ['-w', '-T', 'template0', $this->shop]);
    config(['database.default' => 'backup_shop']);
    $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    $this->owner = User::factory()->owner()->create(['password' => 'right-pass']);
    $this->actingAs($this->owner);
    $this->backups = app(ShopBackups::class);
});

afterEach(function () {
    config(['database.default' => $this->original]);
    DB::purge('backup_shop');
    $this->tools->run('dropdb', ['-w', '--if-exists', '--force', $this->shop]);
    File::deleteDirectory($this->folder);
});

it('goes back to a backup, and forward again', function () {
    Customer::factory()->create(['name' => 'Before']);
    $old = $this->backups->create();
    Customer::factory()->create(['name' => 'After']);

    $before = app(BackupRestorer::class)->restore($old);
    expect(Customer::query()->pluck('name')->all())->toBe(['Before'])->and($this->backups->all()->firstWhere('name', $before)['kind'])->toBe(BackupKind::BeforeRestore);

    app(BackupRestorer::class)->restore($before);
    expect(Customer::query()->orderBy('id')->pluck('name')->all())->toBe(['Before', 'After']);
    recordMoney('owner_in', '1000');
    expect(fn () => DB::table('activity_logs')->delete())->toThrow(Exception::class)
        ->and(DB::selectOne('select count(*) as count from pg_database where datname = ?', [$this->shop.'_backup_check'])->count)->toBe(0);
});

it('checks in the given database when the app may not make one, and leaves nothing in it', function () {
    $given = $this->shop.'_given';
    $this->tools->run('dropdb', ['-w', '--if-exists', '--force', $given]);
    $this->tools->run('createdb', ['-w', '-T', 'template0', $given]);
    config(['shop.backup.check' => ['database' => $given, 'username' => null, 'password' => null]]);
    DB::statement('grant usage on schema public to public');
    DB::statement('grant select on users to public');

    try {
        $old = $this->backups->create();
        Customer::factory()->create();
        app(BackupRestorer::class)->restore($old);
        $left = $this->tools->run('psql', ['-w', '-At', '-c', "select count(*) from pg_tables where schemaname = 'public'", '-d', $given]);
        expect(Customer::count())->toBe(0)->and(trim($left))->toBe('0');

        config(['shop.backup.check.database' => $this->shop]);
        expect(fn () => app(BackupRestorer::class)->restore($old))->toThrow(LogicException::class);
    } finally {
        $this->tools->run('dropdb', ['-w', '--if-exists', '--force', $given]);
    }
});

it('makes one nightly backup a day, at half past eleven', function () {
    $this->artisan('shop:backup')->assertSuccessful();
    $this->artisan('shop:backup')->assertSuccessful();
    expect($this->backups->all())->toHaveCount(1)->and($this->backups->all()->sole()['kind'])->toBe(BackupKind::Nightly)->and($this->backups->nightlyIsMissing())->toBeFalse();

    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'shop:backup'));
    expect($event->expression)->toBe('30 23 * * *')->and((string) $event->timezone)->toBe('Asia/Dhaka');
});

it('goes back on the page after the password, and everyone logs in again', function () {
    $name = $this->backups->create();
    Customer::factory()->create(['name' => 'After']);

    $page = Livewire::test(BackupPage::class)->call('start', $name)->assertSee(__('backup.restore_button'))
        ->set('password', 'wrong-pass')->call('restore')->assertHasErrors('password');
    expect(Customer::count())->toBe(1);

    $page->set('password', 'right-pass')->call('restore')->assertHasNoErrors()->assertRedirect(route('login'));
    expect(Customer::count())->toBe(0)->and(auth()->check())->toBeFalse()
        ->and(ActivityLog::query()->latest('id')->first()->summary_key)->toBe('log.backup.restored');
    Livewire::test(Login::class)->assertSee(__('backup.restored', ['date' => $this->backups->all()->firstWhere('name', $name)['made_at']->format('d/m/Y H:i')]));
});

it('leaves the shop as it is when the backup cannot be used', function (string $change, string $message) {
    DB::statement($change);
    $name = $this->backups->create();
    DB::table('users')->update(['is_active' => true]);
    Customer::factory()->create(['name' => 'Kept']);

    expect(fn () => app(BackupRestorer::class)->restore($name))->toThrow(ValidationException::class, __($message))
        ->and(Customer::query()->pluck('name')->all())->toBe(['Kept']);
})->with([
    'no owner who can log in' => ['update users set is_active = false', 'backup.no_owner'],
    'a newer app' => ["insert into migrations (migration, batch) values ('2099_01_01_000000_later', 99)", 'backup.newer'],
]);

it('takes a good uploaded file and refuses anything else', function () {
    $good = File::get($this->backups->path($this->backups->create()));
    Livewire::test(BackupPage::class)->set('upload', UploadedFile::fake()->createWithContent('shop.dump', $good))->assertHasNoErrors();
    expect($this->backups->all()->where('kind', BackupKind::Uploaded))->toHaveCount(1);

    foreach (['hello', substr($good, 0, intdiv(strlen($good), 2))] as $bad) {
        Livewire::test(BackupPage::class)->set('upload', UploadedFile::fake()->createWithContent('shop.dump', $bad))->assertHasErrors('backup');
    }

    expect($this->backups->all())->toHaveCount(2);
});

it('keeps the newest 10 of a kind and leaves the nightly ones alone', function () {
    File::ensureDirectoryExists($this->folder);
    foreach (range(1, 11) as $day) {
        File::put($file = sprintf('%s/%s-202611%02d-120000-manual.dump', $this->folder, $this->shop, $day), 'x');
        touch($file, CarbonImmutable::parse("2026-11-{$day}")->getTimestamp());
    }
    File::put("{$this->folder}/{$this->shop}-20261101.dump", 'x');
    File::put("{$this->folder}/another-20261101.dump", 'x');

    $new = $this->backups->create();
    $manual = $this->backups->all()->where('kind', BackupKind::Manual);
    expect($manual)->toHaveCount(10)->and($manual->first()['name'])->toBe($new)->and($manual->last()['name'])->toContain('20261103')
        ->and(File::exists("{$this->folder}/{$this->shop}-20261101.dump"))->toBeTrue()->and(File::exists("{$this->folder}/another-20261101.dump"))->toBeTrue();
});

it('gives out only files from the list, and only to the owner', function () {
    $name = $this->backups->create();
    Livewire::test(BackupPage::class)->call('download', $name)->assertFileDownloaded($name);
    Livewire::test(BackupPage::class)->call('download', '../../.env')->assertHasErrors('backup');

    $this->actingAs(User::factory()->create());
    $this->get(route('settings.backup'))->assertForbidden();
    Livewire::test(BackupPage::class)->assertForbidden();
});
