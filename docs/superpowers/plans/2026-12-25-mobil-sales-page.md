# New Mobil sales page: plan for stage 1

**Goal:** sell Mobil by tapping products, with the total always in view and a full review before saving.

**Approach:** the new page sits on top of the existing `SellParts` action, which still works out every amount. Livewire holds the cart. Alpine handles only opening panels, shortcuts and draft recovery.

**Tech:** Laravel 13, Livewire 4, Tailwind 4, PostgreSQL, Pest 5. No new packages.

**Design:** `docs/superpowers/specs/2026-12-25-mobil-sales-page-design.md`. Charges, advance, credit limit, points and combos are stages 2 and 3.

**How to build it:** superpowers:executing-plans, in this session, one task at a time.

## Rules for every task

- Write the test first, see it fail, build, see it pass. Then run Pint and `php artisan test --parallel --processes=6 --compact`. Today's baseline is 963 passing.
- No new kind of journal entry, and no change to old entries or bills.
- A salesman's page and responses never contain a cost.
- Every text is in both `lang/bn` and `lang/en`. This page says Due, never "baki", in English.
- Route `parts.sell` and its address stay the same.
- Nothing is committed to git unless you ask.

## 1. Mobil and spare parts

- [ ] Test in `tests/Feature/ProductKindTest.php`: old categories become Mobil; a sub-category follows its main one; with spare parts off, Mobil can be bought, sold, returned and counted; switching off is refused while spare parts are in stock.
- [ ] Migration: `part_categories.kind` on main categories only, existing ones set to `mobil`; `shop_settings.sells_spare_parts`, default false.
- [ ] Add enum `App\Enums\ProductKind` (`Mobil = 'mobil'`, `Spare = 'spare'`), `PartCategory::kind(): ProductKind`, and scopes `Part::ofKind(ProductKind $kind)` and `Part::offered()` (active, and not spare while spare parts are off).
- [ ] Use `offered()` in `PicksParts`. Add the kind to Settings, Lists and the switch to Money rules, both saved through the existing actions and logged.

## 2. Product code

- [ ] Test in `PartsTest.php`: a code is optional, unique ignoring case, and saved and logged with the product.
- [ ] Migration: `parts.code`, 40 characters, nullable, unique on `lower(code)`. Add it to `SavePart`, the product form and `Part::search()`.

## 3. Product tiles

- [ ] Test in `tests/Feature/SellPageTest.php`: Mobil shows first; the Parts tab is absent while spare parts are off; frequent products come first; sizes share one tile; `5*CODE` adds five; tapping again adds one more; no cost in a salesman's response.
- [ ] Create `App\Services\ProductTiles::for(ProductKind $kind, ?int $categoryId, string $search, int $limit = 60): Collection`. Each tile holds its sizes. Frequent means the 20 products on the most standing bills in the last 90 days. "Show more" raises the limit by 60.
- [ ] Add `enterCode(): void` to the page. An exact code adds the product; otherwise a single search result is added.
- [ ] Create `<x-product-tiles>`, with out-of-stock and few-left marks.

## 4. Cart and payment

- [ ] Test in `SellPageTest.php`: full, partial, walk-in and split payment; ৳1,000 received on a ৳650 bill saves ৳650 and shows ৳350 change; split payments above the total are refused; the change is right after a product is removed; Bangla digits work; the below-cost mark is only for the owner.
- [ ] Create `<x-sale-cart>`: plus and minus, typed quantity, price and discounts on demand, remove, clear cart, customer with current total due, subtotal, discount, total, received, due or change.
- [ ] Add `payable(array $form): array` to `HasPartSaleForm`. It limits `paid_now` to the total for a new sale paid into one account. Corrections keep today's strict check.
- [ ] Add a nullable `note` (100 characters) to `payment_lines`, read by `PaymentLines::parse()` and shown on the bill.
- [ ] Add `SellParts::linesBelowCost(array $clean): array` from the existing check, called for the owner only.
- [ ] Use the same cart on `EditPartSalePage`, keeping its preview, reason and reversal. On a phone, a bottom bar opens the cart.

## 5. Review before saving

- [ ] Test in `tests/Feature/SaleReviewTest.php`: every product, discount, payment, change and due is shown; the figures equal the saved sale and its journal entry; warnings share the same window; confirming twice saves once; Go back keeps the cart.
- [ ] Create `App\Support\SaleReview::from(array $checked, string $received): array`, built only from `SellParts::check()`.
- [ ] Add `askToReview(array $review, string $action, array $arguments = []): void` to `ConfirmsActions`, and a shared `<x-review-dialog>`. Other pages keep their current question for now.
- [ ] After saving, open the bill with Print and New sale.

## 6. Held carts and draft recovery

- [ ] Test in `tests/Feature/HeldCartTest.php`: hold, resume and discard; no journal entry or stock change; a sold-out or switched-off product is explained; the agreed price stays and the date becomes today; if two people resume one cart, only the first sale is saved; holding and discarding are logged.
- [ ] Create the `held_carts` table and model, plus actions `HoldCart` and `DiscardHeldCart`. `SellParts` removes the held cart in the same database transaction as the sale.
- [ ] Add `loadCart(array $form): void`, used for held carts and drafts. It accepts known fields only and checks every product again.
- [ ] Keep the draft in this browser, per user. Offer it back, and clear it after a sale or logout.

## 7. Shortcuts, cash in/out and words

- [ ] Keys: F1 help, F2 or / search, F4 customer, F6 hold, F7 held carts, F8 payment, F9 exact amount, F10 or Ctrl+Enter review, Esc close. Each also has a button.
- [ ] Cash in/out, owner only, links to the existing owner money and new expense pages. The draft brings the cart back afterwards.
- [ ] Correct the Bangla and English words on this page, the review, the bill, the sales list and their menu items. Test that no English text there contains "baki".

## 8. Final check

- [ ] Run the migrations on a copy of your local data. Every account balance must match before and after, and `accounts:check` must be clean. Then remove only that copy.
- [ ] Back up your local database, then migrate it and run `accounts:check` again.
- [ ] Try the page in a browser at phone and computer width, in both languages, as owner and as salesman. Test sales go into the copy, not your real data.
- [ ] Compare it with the reference sales page feature by feature, and report anything missing.

## Most likely to go wrong, so tested on purpose

- Received stays typed while the cart changes: the change and due must follow (task 4).
- A held or recovered cart is out of date: stock and products are checked again (task 6).
- Two people sell the same held cart: only one sale is saved (task 6).
- Bangla digits in quantity, money or code (tasks 3 and 4).
- A cost reaching a salesman through page data rather than visible text (tasks 3 to 5).
