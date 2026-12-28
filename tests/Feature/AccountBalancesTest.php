<?php

use App\Livewire\Cng\BuyPage as BuyCngPage;
use App\Livewire\Expenses\AdvancePage;
use App\Livewire\Expenses\NewPage;
use App\Livewire\Money\EditEntryPage;
use App\Livewire\Money\OwnerMoneyPage;
use App\Livewire\Money\PayPage;
use App\Livewire\Money\ReceivePage;
use App\Livewire\Money\TransferPage;
use App\Livewire\Parts\BuyPage as BuyPartsPage;
use App\Livewire\Parts\NewSupplierReturnPage;
use App\Livewire\Parts\SellPage;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Part;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '7531.50');
});

it('shows the owner what is in each account wherever one is picked', function (string $page) {
    $bkash = addMoneyAccount();

    expect(Livewire::test($page)->viewData('accounts'))->toBe([
        $this->cash->id => $this->cash->name.' (৳7,531.50)',
        $bkash->id => 'bKash (৳0)',
    ]);
})->with([ReceivePage::class, PayPage::class, OwnerMoneyPage::class, TransferPage::class, NewPage::class, AdvancePage::class, BuyCngPage::class, BuyPartsPage::class, NewSupplierReturnPage::class, SellPage::class]);

it('never sends a balance to a salesman', function (string $page) {
    $this->actingAs(User::factory()->salesman()->create());
    $shown = Livewire::test($page);

    expect($shown->viewData('accounts'))->toBe([$this->cash->id => $this->cash->name])
        ->and($shown->html())->not->toContain('7,531')->not->toContain('7531')->not->toContain('balanceAfter(');
})->with([ReceivePage::class, SellPage::class]);

it('shows what an account will hold after a new entry', function (string $page) {
    Livewire::test($page)->assertSeeHtml('balanceAfter(')->assertSeeHtml('7531.50');
})->with([PayPage::class, OwnerMoneyPage::class, NewPage::class, AdvancePage::class, BuyCngPage::class]);

it('counts both costs of a purchase in one line, because they may leave the same account', function () {
    $html = Livewire::test(BuyPartsPage::class)->call('addPart', Part::factory()->create()->id)->html();

    expect(substr_count($html, 'balanceAfter('))->toBe(1);
});

it('shows only the balance when an old entry is corrected, because its money is already counted', function () {
    $entry = MoneyEntry::query()->firstOrFail();
    $page = Livewire::test(EditEntryPage::class, ['moneyEntry' => $entry])->assertDontSeeHtml('balanceAfter(');

    expect($page->viewData('accounts'))->toBe([$this->cash->id => $this->cash->name.' (৳7,531.50)']);
});
