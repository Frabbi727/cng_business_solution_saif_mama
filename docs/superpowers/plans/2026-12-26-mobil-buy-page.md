# Mobil Buy Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Buy one Mobil product at a time while seeing its old stock, new average cost and profit, and set its selling price in the same save.

**Architecture:** `PartReplay` stays the only place that works out cost. A read-only service, `PurchasePreview`, works out what the page shows, and `SellingPrice` turns the owner's choice into one price. The page sends that final price to `BuyParts`, which saves it through `SavePart` in the purchase's own transaction.

**Tech Stack:** PHP 8.5, Laravel 13, Livewire 4, Tailwind 4, PostgreSQL, Pest. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-26-mobil-buy-page-design.md`

## Global Constraints

- No migration, no new ledger posting, no new package.
- Money and quantities are bcmath strings through `Money` and `Quantity`, never floats.
- Every text is in both `lang/bn/parts.php` and `lang/en/parts.php`. Everyday words only: never debit, credit, journal or ledger.
- Only the owner can open the page or see a cost, profit or buying price.
- Warnings never stop a save.
- The correction page and `<x-parts-purchase-fields>` keep working for purchases with several products.
- The working tree holds unfinished kisti work. Do not touch, stage or revert those files. **Do not commit unless the owner asks.**
- After each task: `vendor/bin/pint --dirty --format agent`, then the task's tests.

## Review Focus

- Bangla digits (`২০`, `৮,৬০০`) in quantity, price and profit boxes: read the same as English ones (Task 4).
- Half-typed or wrong values such as `1.` or `abc`: the page shows a dash and does not crash (Task 4).
- A bill is sold between the review and the confirm: the price saved is the one reviewed, and stock counts both (Task 4).
- The selling price is changed elsewhere while "Keep" is chosen: the purchase does not overwrite it (Task 2).
- A part quantity with transport cost, such as 1.5 litre: preview equals the saved cost to the paisa (Task 1).

---

### Task 1: What the purchase does to stock and cost

**Files:**
- Create: `app/Services/PurchasePreview.php`
- Modify: `app/Services/PartReplay.php` (`comesLast`)
- Test: `tests/Feature/PurchasePreviewTest.php`

**Interfaces:**
- Produces:
  - `PartReplay::hasEntriesAfter(Part $part, CarbonImmutable $day): bool`, taken out of `comesLast`, which then calls it.
  - `PurchasePreview::earlier(Part $part, int $most = 5): Collection` of `PurchaseItem` with `purchase.supplier`, standing purchases only, newest first by date, then sequence.
  - `PurchasePreview::after(Part $part, ?CarbonImmutable $day, ?string $qty, ?string $total, ?string $extra): ?array{qty: string, value: string, average: string}`. Null when a value is missing or `hasEntriesAfter` is true.
  - `PurchasePreview::warnings(string $salePrice, ?string $average, string $qty, string $total, string $extra, ?PurchaseItem $last): list<string>` of translated texts.

- [ ] **Step 1: Write the failing tests.** Set up as in `BuyPartsTest.php`: owner, `recordMoney`, and one `Part::factory()` product with sale price 480.

```php
it('shows the same cost as is saved', function (string $qty, string $total, string $extra, string $average) {
    buyParts([partRow($this->mobil, '10', '4000')]);
    $after = app(PurchasePreview::class)->after($this->mobil->refresh(), today()->toImmutable(), bcadd($qty, '0', 3), $total, $extra);
    buyParts([partRow($this->mobil, $qty, $total)], ['extra_cost' => $extra]);

    expect($after['average'])->toBe($average)
        ->and([$after['qty'], $after['value']])->toBe(stockOf($this->mobil))
        ->and($this->mobil->averageCost())->toBe($average);
})->with([
    'dearer' => ['20', '8600.00', '0.00', '420.00'],
    'cheaper' => ['20', '7400.00', '0.00', '380.00'],
    'with transport' => ['20', '8600.00', '300.00', '430.00'],
    'part of a litre' => ['1.5', '900.00', '12.00', '427.13'],
]);
```

  `stockOf()` is declared in `BuyPartsTest.php`; move it to `tests/Pest.php` so both files can use it. Further tests, by name and assertion:
  - `starts from nothing`: with no stock, 20 for 8600 gives average `430.00`, and `earlier()` is empty.
  - `does not guess for a past date`: a purchase dated today exists, so `after()` for yesterday is null. For today it is not null.
  - `lists the last five standing purchases`: of 7 purchases with the newest cancelled, 5 come back, newest first, without the cancelled one.
  - `warns about a loss`: price 400, average 420 returns only `parts.warn_loss`.
  - `warns that buying again costs more`: price 480, average 460, 20 for 9800 returns `parts.warn_restock`. With price 495 and 200 transport (500 each) it also returns it.
  - `asks to check an unusual price`: last 400 each. New 480 and 320 each return `parts.warn_unusual`; 479 does not. No last purchase never returns it.
  - `leaves out the loss warning without an average`: average null, price 480, new cost 430 returns `[]`.

- [ ] **Step 2:** `php artisan test --compact tests/Feature/PurchasePreviewTest.php`. Expected: FAIL, class not found.
- [ ] **Step 3: Implement.** Averages and prices each use `Money::share`. The unusual test compares `|new − last| × 100` with `last × 20`, using supplier prices without transport. Texts:

| Key | English | Bangla |
|---|---|---|
| `warn_loss` | You will sell at a loss: the average cost is :cost. | লোকসানে বিক্রি হবে: গড় খরচ :cost। |
| `warn_restock` | Buying this again costs :cost, more than your selling price. | আবার কিনতে :cost লাগবে, যা বিক্রির দামের চেয়ে বেশি। |
| `warn_unusual` | Last time it was :last each. Please check the price. | গতবার প্রতিটি :last ছিল। দামটা আরেকবার দেখুন। |

- [ ] **Step 4:** Run the same command, then `--filter=Part`. Expected: PASS.

### Task 2: Save the selling price with the purchase

**Files:**
- Create: `app/Enums/PriceMode.php`, `app/Support/SellingPrice.php`
- Modify: `app/Actions/Parts/SavePart.php`, `app/Actions/Parts/BuyParts.php`
- Test: `tests/Unit/SellingPriceTest.php`, `tests/Feature/BuyPartsTest.php`

**Interfaces:**
- Produces:
  - `enum PriceMode: string { Keep = 'keep'; Profit = 'profit'; Percent = 'percent'; Typed = 'typed'; }`
  - `SellingPrice::from(PriceMode $mode, string $typed, string $current, ?string $average): ?string`. Null when the typed value is wrong or an average is needed and missing.
  - `SavePart::changePrice(int $partId, string $price): Part`: owner only, locks the row, and saves through the existing private `store()`, so the change is logged.
  - `BuyParts::handle()` accepts an optional `sale_price` in `$data`. Left out means keep.

- [ ] **Step 1: Write the failing tests.**

```php
it('works out the selling price', function (PriceMode $mode, string $typed, ?string $average, ?string $price) {
    expect(SellingPrice::from($mode, $typed, '480.00', $average))->toBe($price);
})->with([
    'keep' => [PriceMode::Keep, '', '420.00', '480.00'],
    'taka' => [PriceMode::Profit, '80', '420.00', '500.00'],
    'percent' => [PriceMode::Percent, '20', '420.00', '504.00'],
    'rounded up' => [PriceMode::Percent, '20', '419.50', '504.00'],
    'no profit' => [PriceMode::Profit, '0', '420.00', '420.00'],
    'typed as it is' => [PriceMode::Typed, '499.50', null, '499.50'],
    'bangla digits' => [PriceMode::Profit, '৮০', '420.00', '500.00'],
    'typed zero' => [PriceMode::Typed, '0', '420.00', null],
    'below zero' => [PriceMode::Profit, '-5', '420.00', null],
    'no average' => [PriceMode::Percent, '20', null, null],
]);
```

  In `BuyPartsTest.php`:
  - `saves the new selling price with the purchase`: `sale_price` 500 gives `sale_price` `500.00`, and the product's latest `ActivityLog` has old `480.00` and new `500.00`.
  - `keeps a price that was changed meanwhile`: update the product to 490 and buy without `sale_price`; it stays `490.00` and no price change is logged.
  - `saves neither when one fails`: `sale_price` 500 with a payment above the cash balance and `acceptBelowZero: false` throws `BelowZeroException`; price is `480.00` and `Purchase::count()` is unchanged.
  - `refuses a wrong price, or one price for two products`: `'0'`, `'abc'`, and `'500'` with two rows each throw `ValidationException` on `sale_price`.
  - `leaves earlier bills and the price alone`: sell 1 at 480, buy with `sale_price` 500, then cancel the purchase after buying more stock; the sale line still has `480.00` and the product still `500.00`.

- [ ] **Step 2:** Run both files. Expected: FAIL.
- [ ] **Step 3: Implement.** Round up with `bcceil`, then pass through `Money::parse` for the upper limit. `BuyParts::validate()` returns `sale_price` as `?string` and checks it only when `$existing === null`. `handle()` calls `changePrice()` after `posting->apply()`, inside the operation. `write()` does not touch it, so corrections never change a price. Error texts: `money.wrong_amount`, and `parts.one_product` ("Buy one product at a time." / "একবারে একটি পণ্য কিনুন।").
- [ ] **Step 4:** Run both files plus `tests/Feature/PartsCorrectionTest.php`. Expected: PASS.

### Task 3: Section and option components

**Files:**
- Create: `resources/views/components/buy-section.blade.php`, `resources/views/components/price-option.blade.php`, `resources/views/components/before-after.blade.php`

**Interfaces:**
- Produces:
  - `<x-buy-section tone="stock|buy|price" icon="parts" :title>`: white box, `border-line`, `rounded-lg`. Header band and icon colours: stock `bg-act-receive/10` with `text-act-receive`, buy `bg-brand-pale` with `text-act-buy`, price `bg-act-sell/10` with `text-act-sell`. The heading itself is `text-ink`.
  - `<x-price-option :mode :chosen :price :profit :label>`: a `<label>` around a real radio bound to `form.price.mode` with `wire:model.live`. Its slot holds the amount box. Chosen: `border-act-sell bg-act-sell/10` and the price in `text-2xl font-bold`. Otherwise `border-line bg-white`. A negative profit reads "Loss :amount" in `text-act-pay`. Null price shows a dash.
  - `<x-before-after :label :before :after large>`: `dt` with the label; `dd` with old value, an arrow marked `aria-hidden` with screen-reader text "becomes", and the new value. For the `bg-brand-dark` panel, so text is white and the old value `text-white/80`. `large` sets the new value to `text-3xl font-bold`.

- [ ] **Step 1:** Create the three components with Tailwind classes written out in full, since Tailwind cannot see names joined at run time.
- [ ] **Step 2:** They are proven by the page tests and screenshots in Tasks 4 and 5.

### Task 4: The page

**Files:**
- Modify: `app/Livewire/Parts/BuyPage.php`, `resources/views/livewire/parts/buy-page.blade.php`, `lang/bn/parts.php`, `lang/en/parts.php`
- Create: `resources/views/components/part-buy-form.blade.php`, `resources/views/components/part-buy-result.blade.php`
- Test: `tests/Feature/BuyMobilPageTest.php`, `tests/Feature/BuyPartsTest.php`

**Interfaces:**
- Consumes: everything produced above, plus `askToReview()`, `savedAndOpen()`, `purchaseQuestion()`'s closed-day check, and `<x-review-dialog>`.
- Produces: `form.price = ['mode' => 'keep', 'profit' => '', 'percent' => '', 'typed' => '']`. `BuyPage::addPart(int $id): void` replaces the product and resets quantity, total and `form.price`.

- [ ] **Step 1: Write the failing tests** in `BuyMobilPageTest.php`. Each starts with 10 in stock at 400 and a selling price of 480.
  - `shows what is in stock before buying`: after `addPart`, see `10`, `৳400`, `৳4,000`, `৳480`, profit `৳80`, and the supplier of the last purchase.
  - `shows cost and profit after`: quantity 20, total 8600; see `৳420` and `৳60`, and "৳30 more than last time (+7.5%)".
  - `saves the chosen price`: dataset keep `480.00`, profit 80 `500.00`, percent 20 `504.00`, typed 499.50 `499.50`. Set, `save`, `confirmNow`; assert the product's price, stock `['30.000', '12600.00']` and a redirect to `parts.stock.show`.
  - `reads Bangla digits`: `২০`, `৮,৬০০`, profit `৮০` saves `500.00`.
  - `does not crash on half-typed values`: dataset `''`, `'1.'`, `'abc'`, `[]` in quantity, total and `price.profit`; `assertOk`, and no "after" figures.
  - `shows the whole purchase in the review`: `confirmReview` contains the product, supplier, `৳8,600`, `৳400`, `৳420`, `৳480` and `৳500`. With total 9800 and Keep, `warnings` contains `parts.warn_restock` and the save still works.
  - `saves the reviewed price when a bill comes in between`: review 500, sell 1, confirm; price `500.00`, stock quantity `29.000`.
  - `offers only keep and typed for a past date with later entries`: with a purchase today and the date set to yesterday, see `parts.after_unknown`, do not see the taka and percent options, and a forced `price.mode` of `percent` gives an error on `form.price.percent`.
  - `replaces the product`: adding a second product leaves one item with empty quantity, total and Keep.
  - `has nothing to compare for a new product`: see `parts.no_stock` and `parts.never_bought`.
  - `keeps the price through the below-zero question`: pay more than the cash, confirm the review, confirm the question; the price is `500.00`.
  - `is for the owner only`: a salesman gets 403.

  In `BuyPartsTest.php`, change `is filled in on the page by searching for products`: a second `addPart` now replaces the first, and saving redirects. Its amounts stay the same. Read them from `confirmReview` instead of `confirmMessage`.

- [ ] **Step 2:** Run both files. Expected: FAIL.
- [ ] **Step 3: Implement the class.** `save()` refuses more than one item with `parts.one_product` on `form.items`, validates through `BuyParts::validate()`, and works out the price with `SellingPrice`. A null price is an error on the box of the chosen mode. It then calls `askToReview` with `store` and `[$requestId, $payload]`. The payload is the form without `price`, plus `sale_price` unless the mode is Keep. An unknown mode or a `price` that is not an array counts as Keep.
- [ ] **Step 4: Implement the views.** Grid `lg:grid-cols-[minmax(0,1fr)_22rem]`; the right column is `lg:sticky lg:top-18`. Page order: product, In stock now, This purchase, After, Selling price, Note, Save. Before a product is picked, show only the search. Reuse `<x-part-picker>`, `<x-money-field>`, `<x-payment-lines>` and `<x-field>`. The After panel is `bg-brand-dark` with `aria-live="polite"`, average cost `large`. Earlier purchases sit in a `<details wire:ignore.self>`. Texts:

| Key | English | Bangla |
|---|---|---|
| `stock_now` | In stock now | এখন স্টকে আছে |
| `this_purchase` | This purchase | এবারের কেনা |
| `after_purchase` | After this purchase | কেনার পর |
| `price_for_all` | Selling price, for all :qty | বিক্রির দাম, সব :qty এর জন্য |
| `price_keep` | Keep :amount | আগের দাম :amount থাকবে |
| `price_profit` | Profit in taka | লাভ টাকায় |
| `price_percent` | Profit in % of cost | লাভ খরচের % হিসাবে |
| `price_typed` | Type a price | নিজে দাম লিখব |
| `profit_each` | Profit on each | প্রতিটিতে লাভ |
| `loss_each` | Loss on each | প্রতিটিতে লোকসান |
| `last_bought` | Last bought | শেষ কেনা |
| `earlier_purchases` | Earlier purchases | আগের কেনা |
| `never_bought` | Not bought before | আগে কেনা হয়নি |
| `no_stock` | None in stock | স্টকে নেই |
| `dearer` | :amount more than last time (+:percent%) | গতবারের চেয়ে :amount বেশি (+:percent%) |
| `cheaper` | :amount less than last time (-:percent%) | গতবারের চেয়ে :amount কম (-:percent%) |
| `after_unknown` | There are later entries for this product, so its cost will be worked out again from this date when you save. | এই তারিখের পরে এই পণ্যের আরও হিসাব আছে, তাই সেভ করলে এই তারিখ থেকে খরচ আবার হিসাব হবে। |
| `change_product` | Change product | পণ্য বদলান |
| `review_purchase` | Review purchase | কেনা মিলিয়ে দেখুন |
| `confirm_purchase` | Confirm purchase | কেনা নিশ্চিত করুন |

- [ ] **Step 5:** Run both files. Expected: PASS.

### Task 5: See it, and prove nothing else broke

- [ ] **Step 1:** `npm run build`, then open the page in the browser as the owner at 390 px and 1280 px wide, in Bangla and English. Check these states: no product, dearer, cheaper, loss, past date, and the review. Do not confirm a purchase in the owner's local data.
- [ ] **Step 2:** Check against "Look and highlighting": the new average cost is the first thing noticed, nothing overflows at 390 px, text contrast is at least 4.5:1, and the whole form works from the keyboard. Fix what fails.
- [ ] **Step 3:** `php artisan test --parallel --processes=6 --compact`. Expected: no failures beyond any present before Task 1. Record that baseline before starting.
