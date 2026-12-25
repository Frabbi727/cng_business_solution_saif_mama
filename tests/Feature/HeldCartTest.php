<?php

use App\Actions\Parts\HoldCart;
use App\Enums\LogAction;
use App\Livewire\Parts\SellPage;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\HeldCart;
use App\Models\JournalEntry;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\User;
use App\Services\AccountsChecker;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
    $this->shell = Part::factory()->create(['name' => 'Shell Helix', 'sale_price' => '650']);
    $this->gear = Part::factory()->create(['name' => 'Gear 90', 'sale_price' => '400']);
    buyParts([partRow($this->shell, '10', '5000'), partRow($this->gear, '5', '1500')]);
    $this->customer = Customer::factory()->create(['name' => 'Karim Mia']);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

function cartWith(Part ...$parts): Testable
{
    $page = Livewire::test(SellPage::class);
    collect($parts)->each(fn (Part $part) => $page->call('addPart', $part->id));

    return $page;
}

function heldCart(Part ...$parts): HeldCart
{
    cartWith(...$parts)->set('holdName', 'Blue CNG')->call('hold')->assertHasNoErrors();

    return HeldCart::query()->latest('id')->first();
}

it('holds a cart without touching the books or the stock, and logs it', function () {
    $entries = JournalEntry::count();
    cartWith($this->shell, $this->gear)->call('chooseCustomer', $this->customer->id)->set('holdName', ' Blue  CNG ')->call('hold')
        ->assertHasNoErrors()->assertCount('form.items', 0)->assertSet('form.customer_id', '')->assertSet('holdName', '')->assertSee('Blue CNG');

    expect(HeldCart::sole())->name->toBe('Blue CNG')->total->toBe('1050.00')->created_by->toBe($this->owner->id)
        ->and(JournalEntry::count())->toBe($entries)->and($this->shell->fresh()->qty_on_hand)->toBe('10.000')
        ->and(ActivityLog::latest('id')->first())->summary_key->toBe('log.held_cart.held')->action->toBe(LogAction::Created);
});

it('does not hold an empty cart or a name that is too long', function () {
    Livewire::test(SellPage::class)->call('hold')->assertHasErrors('holdName');
    cartWith($this->shell)->set('holdName', str_repeat('x', 61))->call('hold')->assertHasErrors('holdName')->assertCount('form.items', 1);
    expect(HeldCart::count())->toBe(0);
});

it('lets another seller resume it, with the agreed price and today as the date', function () {
    cartWith($this->shell)->call('chooseCustomer', $this->customer->id)->set('form.items.0.unit_price', '620')->set('form.note', 'Later')->call('hold');
    $this->shell->update(['sale_price' => '700']);
    $this->travel(1)->days();
    $this->actingAs(User::factory()->create());

    $page = Livewire::test(SellPage::class)->call('resume', HeldCart::sole()->id)->assertSet('form.items.0.unit_price', '620')
        ->assertSet('form.date', '2026-12-21')->assertSet('form.customer_id', (string) $this->customer->id)->assertSet('form.note', 'Later');
    expect(HeldCart::count())->toBe(1);

    $page->call('payAll')->call('save')->confirmNow()->assertHasNoErrors();
    expect(PartSale::sole())->total->toBe('620.00')->and(HeldCart::count())->toBe(0);
});

it('says which products are gone or short when a cart is resumed', function () {
    $held = heldCart($this->shell, $this->gear);
    $this->gear->update(['is_active' => false]);
    sellParts([saleRow($this->shell, '10', '650')], ['paid_now' => '6500']);

    Livewire::test(SellPage::class)->call('resume', $held->id)->assertCount('form.items', 1)
        ->assertSee(__('parts.taken_out', ['names' => $this->gear->fullName()]))->assertSee(__('parts.not_enough', ['left' => '0']))
        ->call('payAll')->call('save')->assertHasErrors('form.items.0.qty');
});

it('saves only the first sale when two people resume one cart', function () {
    $held = heldCart($this->shell);
    $first = Livewire::test(SellPage::class)->call('resume', $held->id)->call('payAll')->call('save');
    $second = Livewire::test(SellPage::class)->call('resume', $held->id)->call('payAll')->call('save');
    $first->confirmNow()->assertHasNoErrors();
    $second->confirmNow()->assertHasErrors('item');
    $second->call('save')->confirmNow()->assertHasErrors('item');
    $second->call('hold')->assertHasErrors('holdName');

    expect(PartSale::count())->toBe(1)->and(HeldCart::count())->toBe(0)->and($this->shell->fresh()->qty_on_hand)->toBe('9.000');
    Livewire::test(SellPage::class)->call('resume', $held->id)->assertHasErrors('item')->assertCount('form.items', 0);
});

it('keeps the held cart when its sale is refused, and one row when it is held again', function () {
    $held = heldCart($this->shell);
    Livewire::test(SellPage::class)->call('resume', $held->id)->set('form.items.0.qty', '11')->call('payAll')->call('save')->assertHasErrors();
    expect(HeldCart::count())->toBe(1);

    Livewire::test(SellPage::class)->call('resume', $held->id)->assertSet('holdName', 'Blue CNG')->call('addPart', $this->gear->id)->call('hold')->assertHasNoErrors();
    expect(HeldCart::sole())->id->toBe($held->id)->total->toBe('1050.00');
});

it('asks before it replaces a cart that has products', function () {
    $held = heldCart($this->shell);
    $page = cartWith($this->gear)->call('resume', $held->id)->assertSet('form.items.0.part_id', (string) $this->gear->id)->assertSee(__('parts.confirm_replace_cart'));
    $page->confirmNow()->assertCount('form.items', 1)->assertSet('form.items.0.part_id', (string) $this->shell->id);
});

it('discards a held cart after asking, and logs it', function () {
    $held = heldCart($this->shell);
    $page = Livewire::test(SellPage::class)->call('askToDiscard', $held->id);
    expect(HeldCart::count())->toBe(1);
    $page->confirmNow();

    expect(HeldCart::count())->toBe(0)->and(ActivityLog::latest('id')->first())->summary_key->toBe('log.held_cart.discarded')->action->toBe(LogAction::Deleted);
    $page->call('askToDiscard', $held->id)->assertHasNoErrors();
});

it('keeps only the known fields of a cart', function () {
    $cart = app(HoldCart::class)->handle([
        ...partSaleForm([[...saleRow($this->shell, '1', '650'), 'cost_total' => '1'], 'x', ['part_id' => ['a']]]), 'total' => '1', 'created_by' => 9, 'date' => '2020-01-01',
    ], null);

    expect(array_keys($cart->form))->not->toContain('total', 'created_by', 'date')->and($cart->form['items'][0])->not->toHaveKey('cost_total');
});

it('brings back an unsaved cart, but not one that was saved already', function () {
    $page = cartWith($this->shell)->call('payAll');
    $draft = $page->get('form');
    $request = $page->get('requestId');

    $again = Livewire::test(SellPage::class)->call('loadCart', $draft, null, $request)->assertCount('form.items', 1)->assertSet('requestId', $request);
    $page->call('save')->confirmNow()->assertHasNoErrors()->assertDispatched('sale-saved');
    $again->call('save')->confirmNow();
    expect(PartSale::count())->toBe(1);

    Livewire::test(SellPage::class)->call('loadCart', $draft, null, $request)->assertCount('form.items', 0)->assertDispatched('draft-gone');
});

it('survives a broken draft', function (mixed $form) {
    Livewire::test(SellPage::class)->call('loadCart', $form, 999, 'not-an-id')->assertCount('form.items', 0)->assertOk();
})->with([[[]], [['items' => 'x', 'lines' => 5, 'new_customer' => 'x']], [['items' => [['part_id' => '99999999999999999999']]]]]);

it('forgets a money account and a customer that were switched off', function () {
    $bank = MoneyAccount::query()->create([...MoneyAccount::query()->first()->only('type'), 'name' => 'Old', 'is_active' => false, 'account_id' => Account::query()->create(['code' => '1999', 'name' => 'Old', 'type' => 'asset'])->id]);
    $this->customer->update(['is_active' => false]);
    $form = partSaleForm([saleRow($this->shell, '1', '650')], ['customer_id' => (string) $this->customer->id, 'lines' => [['money_account_id' => (string) $bank->id, 'amount' => '']]]);

    Livewire::test(SellPage::class)->call('loadCart', $form)->assertSet('form.customer_id', '')
        ->assertSet('form.lines.0.money_account_id', (string) MoneyAccount::query()->where('is_active', true)->orderBy('id')->value('id'));
});
