<?php

use App\Enums\MoneyEntryType;
use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/** @return array<int, string> */
function translationKeys(string $locale): array
{
    return collect(File::files(lang_path($locale)))
        ->flatMap(fn ($file) => array_keys(Arr::dot([$file->getFilenameWithoutExtension() => require $file->getPathname()])))
        ->sort()->values()->all();
}

it('has the same texts in Bangla and English', function () {
    expect(translationKeys('bn'))->toBe(translationKeys('en'));
});

it('has a translation for every text the code asks for', function () {
    $used = collect([app_path(), resource_path('views'), base_path('bootstrap/app.php')])
        ->flatMap(fn ($path) => is_dir($path) ? File::allFiles($path) : [new SplFileInfo($path)])
        ->flatMap(function ($file) {
            preg_match_all("/(?:__|trans_choice)\(\s*'([a-z_]+\.[a-z_.]*[a-z_])'|'(log\.[a-z_]+\.[a-z_]+)'/", file_get_contents($file->getPathname()), $found);

            return array_filter([...$found[1], ...$found[2]]);
        })->unique()->values();

    expect($used)->not->toBeEmpty()
        ->and($used->diff(translationKeys('en'))->values()->all())->toBe([]);
});

it('starts in Bangla and switches to English', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('home'))->assertSee('<html lang="bn"', false)->assertSee(__('menu.home', locale: 'bn'));
    $this->post(route('language'), ['locale' => 'en'])->assertRedirect();
    $this->get(route('home'))->assertSee('<html lang="en"', false)->assertSee('Home');
});

it('keeps the chosen language after logging out and in again', function () {
    $user = User::factory()->create(['phone' => '01712345678', 'password' => 'right-pass']);

    $this->actingAs($user)->post(route('language'), ['locale' => 'en']);
    $this->post(route('logout'));
    $this->get(route('login'))->assertSee('<html lang="en"', false);
    $this->flushSession();

    Livewire::test(Login::class)->set('phone', '01712345678')->set('password', 'right-pass')->call('login');
    $this->get(route('home'))->assertSee('<html lang="en"', false);
});

it('lets a guest switch the login page', function () {
    $this->from(route('login'))->post(route('language'), ['locale' => 'en'])->assertRedirect(route('login'));
    $this->get(route('login'))->assertSee('Mobile number');
});

it('refuses a language the app does not have', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('language'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
    expect($user->fresh()->locale)->toBe('bn');
});

it('has a name and a question for every kind of money entry', function (string $locale) {
    $keys = collect(MoneyEntryType::cases())->flatMap(fn ($type) => [$type->labelKey(), $type->confirmKey()]);

    expect($keys->diff(translationKeys($locale))->values()->all())->toBe([]);
})->with(['bn', 'en']);

it('says parts only where spare parts are really meant', function (string $locale, string $word) {
    // Everything else on this side of the shop is called Mobil, as in the menu.
    $meantAsSpareParts = [
        'enums.product_kind.spare', 'enums.product_kind_short.spare', 'settings.spare_parts', 'settings.spare_parts_hint',
        'settings.spare_parts_in_stock', 'settings.no_spare_parts', 'validation.attributes.sells_spare_parts',
    ];
    $wrong = collect(glob(lang_path("{$locale}/*.php")))
        ->flatMap(fn (string $file): array => Arr::dot([basename($file, '.php') => require $file]))
        ->filter(fn (mixed $text): bool => is_string($text) && preg_match($word, $text) === 1)
        ->keys()->diff($meantAsSpareParts)->values()->all();

    expect($wrong)->toBe([]);
})->with([['en', '/(?<!:)\bparts\b/i'], ['bn', '/পার্টস/u']]);
