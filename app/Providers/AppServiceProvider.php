<?php

namespace App\Providers;

use App\Models\Borrower;
use App\Models\Brand;
use App\Models\ChargeType;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractReschedule;
use App\Models\ContractReturn;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\DayClose;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpensePayment;
use App\Models\HeldCart;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Models\PartCategory;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Models\PartSaleWaiver;
use App\Models\Purchase;
use App\Models\RecurringExpense;
use App\Models\ShopSetting;
use App\Models\Staff;
use App\Models\StaffAdvance;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\Unit;
use App\Models\User;
use App\Services\OperationRunner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use LogicException;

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
        Event::listen(MigrationsStarted::class, $this->protectBooks(...));
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::define('owner', fn (User $user): bool => $user->isOwner());
        Gate::define('sell', fn (User $user): bool => $user->is_active);

        Relation::enforceMorphMap([
            'brand' => Brand::class,
            'cng_color' => CngColor::class,
            'charge_type' => ChargeType::class,
            'cng_model' => CngModel::class,
            'expense_category' => ExpenseCategory::class,
            'customer' => Customer::class,
            'supplier' => Supplier::class,
            'purchase' => Purchase::class,
            'cng_unit' => CngUnit::class,
            'contract' => Contract::class,
            'customer_payment' => CustomerPayment::class,
            'contract_adjustment' => ContractAdjustment::class,
            'contract_reschedule' => ContractReschedule::class,
            'contract_return' => ContractReturn::class,
            'supplier_payment' => SupplierPayment::class,
            'supplier_return' => SupplierReturn::class,
            'cng_unit_cost' => CngUnitCost::class,
            'day_close' => DayClose::class,
            'money_account' => MoneyAccount::class,
            'money_entry' => MoneyEntry::class,
            'part' => Part::class,
            'staff' => Staff::class,
            'staff_advance' => StaffAdvance::class,
            'expense' => Expense::class,
            'expense_payment' => ExpensePayment::class,
            'recurring_expense' => RecurringExpense::class,
            'borrower' => Borrower::class,
            'lending' => Lending::class,
            'lending_collection' => LendingCollection::class,
            'loan' => Loan::class,
            'loan_entry' => LoanEntry::class,
            'part_return' => PartReturn::class,
            'part_adjustment' => PartAdjustment::class,
            'part_sale' => PartSale::class,
            'part_sale_waiver' => PartSaleWaiver::class,
            'held_cart' => HeldCart::class,
            'part_category' => PartCategory::class,
            'unit' => Unit::class,
            'shop_setting' => ShopSetting::class,
            'user' => User::class,
        ]);
    }

    /**
     * Undoing migrations would drop documents and leave their entries behind, so it stops before it starts.
     */
    private function protectBooks(MigrationsStarted $event): void
    {
        if ($event->method === 'down' && Schema::hasTable('journal_entries') && DB::table('journal_entries')->exists()) {
            throw new LogicException('The books already hold entries, so migrations cannot be rolled back.');
        }
    }
}
