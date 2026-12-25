<?php

use App\Actions\Money\SaveMoneyAccount;
use App\Enums\AccountCode;
use App\Livewire\Parts\SalePage;
use App\Livewire\Parts\SellPage;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
    app()->setLocale('en');
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->bkash = app(SaveMoneyAccount::class)->handle(['type' => 'mobile', 'name' => 'bKash']);
    $this->shell = Part::factory()->create(['name' => 'Shell Helix', 'sale_price' => '650']);
    $this->gear = Part::factory()->create(['name' => 'Gear 90', 'sale_price' => '400']);
    buyParts([partRow($this->shell, '100', '50000'), partRow($this->gear, '50', '15000')]);
    $this->customer = Customer::factory()->create(['name' => 'Karim Mia']);
    sellParts([saleRow($this->shell, '1', '650')], ['customer_id' => (string) $this->customer->id]);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

/** @return array<string, string> the sums of the open review, by label */
function reviewSums(Testable $page): array
{
    return collect($page->get('confirmReview')['sums'])->pluck('value', 'label')->all();
}

it('shows everything about a sale before it is saved, with the same figures as the books', function () {
    $page = Livewire::test(SellPage::class)->set('form', partSaleForm([
        saleRow($this->shell, '2', '650', ['discount_type' => 'flat', 'discount_value' => '100']), saleRow($this->gear, '1.5', '400'),
    ], [
        'customer_id' => (string) $this->customer->id, 'discount_type' => 'percent', 'discount_value' => '10', 'note' => 'Call first',
        'lines' => [['money_account_id' => (string) $this->cash->id, 'amount' => '500'], ['money_account_id' => (string) $this->bkash->id, 'amount' => '300', 'note' => 'TrxID 9X1']],
    ]))->call('save')->assertHasNoErrors();

    // 1,300 - 100 + 600 = 1,800, less 10% = 1,620. Paid 800, so 820 is due, and 650 was owed before.
    $page->assertSee(['20/12/2026', 'Karim Mia', 'Shell Helix', '2 Piece × ৳650', '−৳100', '৳1,200', 'Gear 90', '1.5 Piece × ৳400', 'Call first', __('parts.confirm_sale_button'), __('parts.go_back')]);
    expect(reviewSums($page))->toBe([
        __('parts.subtotal') => '৳1,800', __('parts.bill_discount') => '−৳180', __('parts.total') => '৳1,620',
        __('parts.received').': '.$this->cash->name => '৳500', __('parts.received').': bKash (TrxID 9X1)' => '৳300', __('parts.due') => '৳820', __('parts.due_after') => '৳1,470',
    ]);

    $page->confirmNow()->assertHasNoErrors();
    $sale = PartSale::query()->latest('id')->first();
    $lines = JournalLine::query()->with('account')->whereHas('entry', fn ($entry) => $entry->where('source_type', 'part_sale')->where('source_id', $sale->id))->get();
    expect($sale)->total->toBe('1620.00')->discount_amount->toBe('180.00')->paid_now->toBe('800.00')
        ->and($lines->firstWhere('account.code', AccountCode::CustomerBaki->value)->debit)->toBe('820.00')
        ->and(app(LedgerService::class)->customerBalance($this->customer))->toBe('1470.00');
});

it('shows what a walk-in customer handed over and the change', function () {
    $page = Livewire::test(SellPage::class)->call('addPart', $this->shell->id)->set('form.paid_now', '1000')->call('save')->assertSee(__('parts.walk_in'));

    expect(reviewSums($page))->toMatchArray([__('parts.total') => '৳650', __('parts.received').': '.$this->cash->name => '৳1,000', __('parts.give_back_change') => '৳350'])
        ->not->toHaveKey(__('parts.due'))->not->toHaveKey(__('parts.due_after'));
});

it('shows every warning in the same window', function () {
    Customer::factory()->create(['name' => 'Same Phone', 'phone' => '01712345678']);
    $page = Livewire::test(SellPage::class)->set('form', partSaleForm([saleRow($this->shell, '1', '450')], ['new_customer' => ['name' => 'New Buyer', 'phone' => '01712345678', 'address' => '', 'nid' => '9999999999', 'guarantor_name' => '', 'guarantor_phone' => ''], 'paid_now' => '450']))->call('save');

    expect($page->get('confirmReview')['warnings'])->toHaveCount(2)->and($page->get('confirmMessage'))->toBeNull();
    $page->assertSee(['৳50', 'Same Phone', 'New Buyer']);
});

it('saves once when Confirm is tapped twice, and keeps the cart when going back', function () {
    $page = Livewire::test(SellPage::class)->call('addPart', $this->shell->id)->call('payAll')->call('save');
    $token = $page->get('confirmToken');
    $page->call('cancelConfirmation')->assertSet('confirmReview', null)->assertCount('form.items', 1);
    $page->call('confirmed', $token);
    expect(PartSale::count())->toBe(1);

    $page->call('save');
    $token = $page->get('confirmToken');
    $page->call('confirmed', $token)->call('confirmed', $token);
    expect(PartSale::count())->toBe(2);
});

it('cannot be changed from the browser', function () {
    Livewire::test(SellPage::class)->call('addPart', $this->shell->id)->call('payAll')->call('save')->set('confirmReview.sums', []);
})->throws(CannotUpdateLockedPropertyException::class);

it('offers the next sale and the print on the saved bill', function () {
    Livewire::test(SalePage::class, ['partSale' => PartSale::sole()])->assertSeeHtml(route('parts.sell'))->assertSeeHtml(route('print.part-sales', PartSale::sole()));
});
