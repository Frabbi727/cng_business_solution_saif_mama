<?php

use App\Enums\InterestMode;
use App\Enums\LogAction;
use App\Livewire\Settings\MoneyRulesPage;
use App\Livewire\Settings\ShopPage;
use App\Models\ActivityLog;
use App\Models\ShopSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->owner()->create());
});

/** A real picture full of noise, so it compresses badly, padded to an exact size. */
function noisyPicture(string $type, int $width, int $height, ?int $bytes = null): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);

    for ($y = 0; $y < $height; $y += 3) {
        for ($x = 0; $x < $width; $x += 3) {
            imagefilledrectangle($image, $x, $y, $x + 2, $y + 2, imagecolorallocatealpha($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), 0));
        }
    }
    imagefilledrectangle($image, 0, 0, intdiv($width, 4), intdiv($height, 4), imagecolorallocatealpha($image, 0, 0, 0, 127));

    ob_start();
    $type === 'png' ? imagepng($image, null, 1) : imagejpeg($image, null, 90);
    $contents = ob_get_clean();

    return UploadedFile::fake()->createWithContent("logo.{$type}", $bytes ? str_pad($contents, $bytes, "\0") : $contents);
}

function saveLogo(UploadedFile $file)
{
    return Livewire::test(ShopPage::class)->set('logo', $file)->call('save')->call('confirmed');
}

it('shrinks a 10 MB photo to 200 KB or less', function () {
    saveLogo(noisyPicture('jpg', 2400, 1800, 10 * 1024 * 1024))->assertHasNoErrors();

    $path = ShopSetting::current()->logo_path;
    $contents = Storage::disk('public')->get($path);
    [$width, $height] = getimagesizefromstring($contents);

    expect(strlen($contents))->toBeLessThanOrEqual(200 * 1024)
        ->and($width)->toBeGreaterThanOrEqual(300)
        ->and($width / $height)->toEqualWithDelta(4 / 3, 0.02)
        ->and(Storage::disk('public')->allFiles('logos'))->toBe([$path]);
});

it('keeps a transparent PNG transparent', function () {
    saveLogo(noisyPicture('png', 1200, 1200))->assertHasNoErrors();

    $contents = Storage::disk('public')->get(ShopSetting::current()->logo_path);
    $image = imagecreatefromstring($contents);

    expect(strlen($contents))->toBeLessThanOrEqual(200 * 1024)
        ->and(imagecolorsforindex($image, imagecolorat($image, 5, 5))['alpha'])->toBeGreaterThan(120);
});

it('refuses a file that is too big or not a real picture and keeps the old logo', function (Closure $file) {
    saveLogo(noisyPicture('png', 300, 300));
    $old = ShopSetting::current()->logo_path;

    saveLogo($file())->assertHasErrors('logo');

    expect(ShopSetting::current()->logo_path)->toBe($old);
    Storage::disk('public')->assertExists($old);
})->with([
    'over 10 MB' => [fn () => UploadedFile::fake()->createWithContent('logo.jpg', str_repeat('x', 10 * 1024 * 1024 + 1024))],
    'svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')],
    'renamed text' => [fn () => UploadedFile::fake()->createWithContent('logo.png', 'just some text')],
    'broken picture' => [fn () => UploadedFile::fake()->createWithContent('logo.png', substr(noisyPicture('png', 200, 200)->getContent(), 0, 60))],
]);

it('removes the old file when the logo is replaced or taken away', function () {
    saveLogo(noisyPicture('png', 300, 300));
    saveLogo(noisyPicture('png', 300, 300));
    expect(Storage::disk('public')->allFiles('logos'))->toBe([ShopSetting::current()->logo_path]);

    Livewire::test(ShopPage::class)->call('askToRemoveLogo')->call('confirmed');
    expect(ShopSetting::current()->logo_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles('logos'))->toBe([]);
});

it('shows the logo on bills only when there is one and it is switched on', function () {
    $header = fn () => (string) $this->blade('<x-bill-header />');
    expect($header())->not->toContain('<img');

    saveLogo(noisyPicture('png', 300, 300));
    expect($header())->toContain('<img');

    Livewire::test(ShopPage::class)->set('form.show_logo', false)->call('save')->call('confirmed');
    expect($header())->not->toContain('<img');
});

it('saves shop details only after confirming, and logs old and new', function () {
    $page = Livewire::test(ShopPage::class)
        ->set('form.name', 'মামা সিএনজি')
        ->set('form.address', 'Mirpur 10, Dhaka')
        ->set('form.phone', '01712345678')
        ->set('form.bill_footer', 'ধন্যবাদ')
        ->call('save')->assertHasNoErrors();
    expect(ShopSetting::current()->name)->not->toBe('মামা সিএনজি');

    $oldName = ShopSetting::current()->name;
    $page->call('confirmed');

    $log = ActivityLog::sole();
    expect(ShopSetting::current())->name->toBe('মামা সিএনজি')->address->toBe('Mirpur 10, Dhaka')
        ->and($log->action)->toBe(LogAction::Updated)
        ->and($log->old_values)->toMatchArray(['name' => $oldName, 'phone' => null])
        ->and($log->new_values)->toMatchArray(['name' => 'মামা সিএনজি', 'phone' => '01712345678'])
        ->and($log->new_values)->not->toHaveKey('email');
    $this->blade('<x-bill-header />')->assertSee('মামা সিএনজি')->assertSee('Mirpur 10, Dhaka')->assertSee('01712345678');
});

it('needs a shop name', function () {
    Livewire::test(ShopPage::class)->set('form.name', '  ')->call('save')->assertHasErrors('form.name');
});

it('saves the money rules', function () {
    Livewire::test(MoneyRulesPage::class)
        ->assertSet('form.interest_mode', 'per_year')->assertSet('form.parts_credit_allowed', true)
        ->set('form.interest_rate', '12.5')->set('form.interest_mode', 'whole_contract')->set('form.parts_credit_allowed', false)
        ->call('save')->assertHasNoErrors()->call('confirmed');

    expect(ShopSetting::current())->interest_rate->toBe('12.50')
        ->interest_mode->toBe(InterestMode::WholeContract)
        ->parts_credit_allowed->toBeFalse();
});

it('refuses an impossible interest rate', function (string $rate) {
    Livewire::test(MoneyRulesPage::class)->set('form.interest_rate', $rate)->call('save')->assertHasErrors('form.interest_rate');
})->with(['-1', '101', '12.345', 'abc']);

it('refuses a salesman', function (string $page, string $route) {
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route($route))->assertForbidden();
    Livewire::test($page)->assertForbidden();
})->with([[ShopPage::class, 'settings.shop'], [MoneyRulesPage::class, 'settings.money']]);

it('stops a page the owner left open after they lose the role', function () {
    $page = Livewire::test(ShopPage::class)->set('form.name', 'New')->call('save');
    auth()->user()->forceFill(['role' => 'salesman'])->save();

    $page->call('confirmed')->assertForbidden();
    expect(ShopSetting::current()->name)->not->toBe('New');
});

it('keeps exactly one settings row', function () {
    expect(fn () => DB::table('shop_settings')->insert(['id' => 2, 'name' => 'Second', 'interest_mode' => 'per_year']))->toThrow(QueryException::class);
});

it('links the logo from whatever address the app was opened with', function () {
    Storage::forgetDisk('public');
    config(['app.url' => 'http://somewhere-else.test']);

    $settings = ShopSetting::current()->forceFill(['logo_path' => 'logos/a.webp']);
    expect($settings->logoUrl())->toBe('/storage/logos/a.webp');
});
