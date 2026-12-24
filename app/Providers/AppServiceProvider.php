<?php

namespace App\Providers;

use App\Models\ShopSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::define('owner', fn (User $user): bool => $user->isOwner());

        Relation::enforceMorphMap([
            'shop_setting' => ShopSetting::class,
            'user' => User::class,
        ]);
    }
}
