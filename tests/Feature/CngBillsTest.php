<?php

use App\Actions\Cng\ChargeLateFee;
use App\Actions\Cng\CorrectContract;
use App\Actions\Cng\SettleContract;
use App\Actions\Customers\CorrectCustomerPayment;
use App\Enums\LogAction;
use App\Models\ActivityLog;
use App\Models\MoneyAccount;
use App\Models\ShopSetting;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create(['name' => 'Saif']);
    $this->actingAs($this->owner);
    ShopSetting::current()->update(['name' => 'Mama CNG', 'address' => 'Mirpur 10', 'phone' => '01712345678', 'bill_footer' => 'Thank you', 'logo_path' => 'logo/x.png', 'show_logo' => true]);
    $this->contract = goldenSale();
    $this->contract->customer->update(['name' => 'Karim Mia']);
});

it('prints a contract with its kisti', function () {
    $this->actingAs(User::factory()->create());
    receiveKisti($this->contract, '27500');
    $response = $this->get(route('print.contracts', $this->contract))->assertOk()
        ->assertSee('Mama CNG')->assertSee('Mirpur 10')->assertSee('01712345678')->assertSee('Thank you')->assertSee('logo/x.png')
        ->assertSee('K-00001')->assertSee('20/12/2026')->assertSee('Karim Mia')->assertSee($this->contract->unit->chassis_no)->assertSee($this->contract->unit->engine_no)
        ->assertSee('৳5,00,000')->assertSee('৳2,00,000')->assertSee('৳27,500')->assertSee('৳3,02,500')->assertSee('20/12/2027')->assertSee('Saif')
        ->assertDontSee('4,50,000')->assertDontSee('450000')->assertDontSee(__('cng.corrected_on', ['date' => '20/12/2026']));
    expect(substr_count($response->getContent(), 'data-kisti'))->toBe(12);
});

it('leaves the logo out when it is switched off', function () {
    ShopSetting::current()->update(['show_logo' => false]);
    $this->get(route('print.contracts', $this->contract))->assertOk()->assertDontSee('logo/x.png')->assertSee('Mama CNG');
});

it('prints a cash sale without kisti', function () {
    $sale = sellCng(buyCng([cngRow()])->units->sole(), ['sale_price' => '2000', 'down_payment' => '2000']);
    $this->get(route('print.contracts', $sale))->assertOk()->assertSee('৳2,000')->assertDontSee('data-kisti', false)->assertDontSee(__('cng.schedule'));
});

it('prints a receipt for every contract paid together', function () {
    receiveKisti($this->contract, '27500');
    $payment = receiveKisti($this->contract, '1000');
    $this->get(route('print.receipts', $payment->operation_id))->assertOk()
        ->assertSee('Mama CNG')->assertSee('R-00002')->assertDontSee('R-00001')->assertSee('K-00001')->assertSee('Karim Mia')
        ->assertSee('৳1,000')->assertSee('৳3,01,500')->assertSee('Saif')->assertSee('Thank you');
});

it('shows the maf on the receipt of a settlement', function () {
    $waiver = changeContract(SettleContract::class, $this->contract, ['received' => '300000']);
    $this->get(route('print.receipts', $waiver->settlementPayment()->operation_id))->assertOk()->assertSee('৳3,00,000')->assertSee('৳30,000')->assertSee(__('enums.adjustment_type.waiver'));
});

it('says when a bill was corrected', function () {
    $payment = receiveKisti($this->contract, '27500');
    changeContract(ChargeLateFee::class, $this->contract, ['amount' => '500', 'due_date' => '2027-01-25']);
    $this->travelTo(CarbonImmutable::parse('2026-12-24 11:00', 'Asia/Dhaka'));
    $line = [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']];
    correctDocument(CorrectCustomerPayment::class, $payment, ['date' => '2026-12-20', 'amount' => '27000', 'lines' => $line]);
    $text = __('cng.corrected_on', ['date' => '24/12/2026']);

    $this->get(route('print.receipts', $payment->operation_id))->assertSee($text)->assertSee('R-00001')->assertSee('৳27,000');
    $this->get(route('print.contracts', $this->contract))->assertDontSee($text);
    correctDocument(CorrectContract::class, $this->contract, [...saleForm($this->contract->unit->fresh(), ['customer_id' => (string) $this->contract->customer_id]), 'sale_price' => '510000', 'date' => '2026-12-20']);
    $this->get(route('print.contracts', $this->contract))->assertSee($text)->assertSee('K-00001')->assertSee('৳5,10,000');
});

it('logs every print', function () {
    $payment = receiveKisti($this->contract, '27500');
    $this->get(route('print.contracts', $this->contract));
    $this->get(route('print.receipts', $payment->operation_id));
    $logs = ActivityLog::where('action', LogAction::Printed)->orderBy('id')->get();
    expect($logs->pluck('subject_type')->all())->toBe(['contract', 'customer_payment'])->and($logs[0]->user_id)->toBe($this->owner->id);
});

it('prints nothing that was deleted, and nothing for a guest', function () {
    $payment = receiveKisti($this->contract, '27500');
    correctDocument(CorrectContract::class, $this->contract, null);
    $this->get(route('print.contracts', $this->contract))->assertNotFound();
    $this->get(route('print.receipts', $payment->operation_id))->assertNotFound();
    auth()->logout();
    $this->get(route('print.contracts', $this->contract))->assertRedirect(route('login'));
});

it('offers the bill after a sale and the receipt after a payment', function () {
    $payment = receiveKisti($this->contract, '27500');
    $this->get(route('cng.contracts.show', $this->contract))->assertSee(route('print.contracts', $this->contract))->assertSee(route('print.receipts', $payment->operation_id));
});
