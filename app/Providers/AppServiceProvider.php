<?php

namespace App\Providers;

use App\Models\Brand;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Models\DayClose;
use App\Models\ExpenseCategory;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\PartCategory;
use App\Models\ShopSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\OperationRunner;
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
        // One per request, so everything in it sees the same running operation.
        $this->app->scoped(OperationRunner::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::define('owner', fn (User $user): bool => $user->isOwner());

        Relation::enforceMorphMap([
            'brand' => Brand::class,
            'cng_color' => CngColor::class,
            'cng_model' => CngModel::class,
            'expense_category' => ExpenseCategory::class,
            'day_close' => DayClose::class,
            'money_account' => MoneyAccount::class,
            'money_entry' => MoneyEntry::class,
            'part_category' => PartCategory::class,
            'unit' => Unit::class,
            'shop_setting' => ShopSetting::class,
            'user' => User::class,
        ]);
    }
}
