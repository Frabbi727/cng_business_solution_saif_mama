<?php

use App\Livewire\Money\DayClosePage;
use App\Livewire\Money\OwnerMoneyPage;
use App\Livewire\Money\PayPage;
use App\Livewire\Money\ReceivePage;
use App\Livewire\Money\TransferPage;
use App\Models\CustomerPayment;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
});

/** @return list<string> the amounts in the history, newest first */
function historyAmounts(Testable $page, string $rows): array
{
    return collect($page->viewData($rows)->items())->pluck('amount')->all();
}

it('finds old owner money by kind, account, note or amount, without choosing a period', function (string $words, array $amounts) {
    recordMoney('owner_in', '9000', ['date' => '2025-01-05', 'note' => 'Opening']);
    recordMoney('owner_out', '150', ['date' => '2026-12-19', 'note' => '100% bazar']);
    recordMoney('transfer', '70', ['to_money_account_id' => addMoneyAccount()->id]);

    app()->setLocale('en');
    expect(historyAmounts(Livewire::test(OwnerMoneyPage::class)->set('search', $words), 'entries'))->toBe($amounts);
})->with([
    'nothing typed' => ['', ['৳150', '৳9,000']],
    'note' => ['opening', ['৳9,000']],
    'a percent sign is only a sign' => ['0%', ['৳150']],
    'kind' => ['took', ['৳150']],
    'amount with a comma' => ['9,000', ['৳9,000']],
    'Bangla digits' => ['১৫০', ['৳150']],
    'a transfer is not here' => ['70', []],
]);

it('narrows the history to a period, and shows everything again', function () {
    recordMoney('owner_in', '9000', ['date' => '2025-01-05']);
    recordMoney('owner_in', '20', ['date' => '2026-12-20']);

    $page = Livewire::test(OwnerMoneyPage::class)->set('preset', 'today');
    expect(historyAmounts($page, 'entries'))->toBe(['৳20']);

    $page->set('search', 'nothing like this')->assertSee(__('money.none_match', ['words' => 'nothing like this']))->call('clearHistoryFilters');
    expect(historyAmounts($page, 'entries'))->toBe(['৳20', '৳9,000']);
});

it('shows a transfer from one account to the other before saving', function () {
    recordMoney('owner_in', '1000');
    $bkash = addMoneyAccount();
    $page = Livewire::test(TransferPage::class)->set('form.to_money_account_id', (string) $bkash->id)->set('form.amount', '400')->set('form.fee', '5')->call('save');

    $review = $page->get('confirmReview');
    expect($review['route'])->toBe(['from' => $this->cash->name, 'to' => $bkash->name, 'amount' => '৳400'])
        ->and(array_column($review['sums'], 'value'))->toBe(['৳5', '৳1,000', '৳595', '৳0', '৳400'])
        ->and(MoneyEntry::query()->where('type', 'transfer')->exists())->toBeFalse();

    $page->confirmNow();
    expect($bkash->balance())->toBe('400.00')->and(historyAmounts($page, 'entries'))->toBe(['৳400']);
});

it('does not keep the same account on both sides of a transfer', function () {
    $bkash = addMoneyAccount();

    Livewire::test(TransferPage::class)->set('form.to_money_account_id', (string) $bkash->id)
        ->set('form.money_account_id', (string) $bkash->id)->assertSet('form.to_money_account_id', '');
});

it('shows only the chosen supplier in the history', function () {
    recordMoney('owner_in', '10000');
    [$first, $second] = [Supplier::factory()->create(['name' => 'Bajaj House']), Supplier::factory()->create(['name' => 'Oil Mart'])];
    foreach ([[$first, '100'], [$second, '200']] as [$supplier, $amount]) {
        Livewire::test(PayPage::class)->set('form.supplier_id', (string) $supplier->id)->set('form.amount', $amount)->call('save')->confirmNow()->assertHasNoErrors();
    }

    $page = Livewire::test(PayPage::class);
    expect(historyAmounts($page, 'payments'))->toBe(['৳200', '৳100'])
        ->and(historyAmounts($page->set('search', 'bajaj'), 'payments'))->toBe(['৳100'])
        ->and(historyAmounts($page->set('search', '')->set('form.supplier_id', (string) $second->id), 'payments'))->toBe(['৳200']);
});

it('finds a customer payment by receipt, bill, customer, account or amount', function () {
    $contract = goldenSale();
    receiveKisti($contract, '27500');

    foreach (['', 'r-00001', $contract->contract_no, $contract->customer->name, $contract->customer->phone, $this->cash->name, '27,500'] as $words) {
        expect(historyAmounts(Livewire::test(ReceivePage::class)->set('search', $words), 'payments'))->toBe(['৳27,500'], $words);
    }
    expect(historyAmounts(Livewire::test(ReceivePage::class)->set('search', 'R-00009'), 'payments'))->toBe([]);
});

it('shows a salesman payments of one customer at a time, without private notes or links to correct', function () {
    $contract = goldenSale();
    $payment = receiveKisti($contract, '27500');
    // Only a settlement has a private note.
    CustomerPayment::query()->whereKey($payment->id)->update(['note' => 'secret reason', 'settlement_id' => (string) Str::uuid()]);
    $this->actingAs(User::factory()->salesman()->create());

    $page = Livewire::test(ReceivePage::class)->assertViewHas('payments', null)->call('chooseCustomer', $contract->customer_id)
        ->assertSee('R-00001')->assertDontSee('secret reason')->assertDontSee($payment->correctionUrl());
    expect(historyAmounts($page->set('search', 'secret'), 'payments'))->toBe([]);
});

it('adds up the day, with money moved between accounts kept apart', function () {
    $bkash = addMoneyAccount();
    recordMoney('owner_in', '1000', ['date' => '2026-12-19']);
    recordMoney('other_income', '300', ['date' => '2026-12-20']);
    recordMoney('owner_out', '100', ['date' => '2026-12-20']);
    recordMoney('transfer', '500', ['date' => '2026-12-20', 'to_money_account_id' => $bkash->id, 'fee' => '10']);

    $page = Livewire::test(DayClosePage::class);
    expect($page->viewData('totals'))->toBe(['opening' => '1000.00', 'received' => '300.00', 'paid' => '110.00', 'moved' => '500.00', 'closing' => '1190.00']);

    $page->set("form.counts.{$this->cash->id}", '680')->assertSee(__('money.short_by', ['amount' => '৳10']))->call('close');
    expect($page->get('confirmReview')['facts'][1]['value'])->toBe($bkash->name)->and($page->get('confirmReview')['footnote'])->not->toBeNull();
});
