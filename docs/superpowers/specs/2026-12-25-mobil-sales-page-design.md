# Mobil and Parts sales page: design

Status: waiting for approval.

Marks: **[Decided]** the owner said it. **[Call]** the designer's choice, open to correction.

This is the first of five pieces of work. The others are the app-wide design, menu and wording; separate create and list pages; the Trial Balance and missing reports; supplier returns and the audit trail. Rules in `documents/` and the approved app design still apply unless this file changes them.

## 1. Why

Selling Mobil is the shop's most frequent job, and today it is one long form that grows with every product. Staff who are not technical should be able to sell by tapping products, always see the total, and check the whole sale before it is saved.

## 2. Goals and limits

**Goals**
- The layout and all selling features of the reference project's sales screen. **[Decided]**
- Mobil first, and Parts optional. **[Decided]**
- Mobil means all fluids: engine oil, gear oil, brake oil, coolant and grease. **[Decided]**
- A review with every item and amount before saving. **[Decided]**

**Not in this piece**
- CNG sales, purchases and reports, except where a new kind of money must appear in the books.
- The delivery slip (challan) and salesman commission. They are not on the reference sales page.

**It has failed if**
- a salesman can see a cost price or a profit;
- the page shows a total different from the one saved;
- an old bill, balance or journal entry changes;
- a shop that sells no spare parts still has to deal with Parts.

## 3. The page

```
 New sale   [ Mobil ] [ Parts ]     Held (2)  Cash in/out  Keys  25/12/2026
+----------------------------------+-----------------------------+
| Search product, grade, size      | Customer: Walk-in    Change |
| Frequent  All  Engine oil  Gear  | Shell 20W-50 1L          x  |
| +-----------+  +-----------+     | [-] 2 [+]  x 650     1,300  |
| | Shell     |  | Mobil 1   |     | Price and discount          |
| | 20W-50    |  | 5W-30     |     +-----------------------------+
| | 3 sizes   |  | 4L  3,200 |     | Subtotal             1,300  |
| | 24 left   |  | 3 left    |     | Discount              -100  |
| +-----------+  +-----------+     | Total                1,200  |
|                                  | Received [1,000] [Full]     |
|                                  | Due                    200  |
|                                  | [Hold]  [ Review sale ]     |
+----------------------------------+-----------------------------+
```

- Computer: only the products and the cart lines scroll. The total and Review button stay in view.
- Phone: products fill the screen. A bottom bar shows the item count and total, and opens the cart.
- It keeps the app's green, its font and its large touch targets. Icons come from the existing icon component, not emoji. **[Call]**
- `/parts/sell` and its route name stay, so links keep working. **[Call]**

## 4. Features from the reference

| Feature | Here today | Stage |
|---|---|---|
| Product tiles, category tabs, search, out-of-stock mark | Search only | 1 |
| Frequent products first | No | 1 |
| Choose a size from one tile | No | 1 |
| Barcode or code, and `5*code` for five | No | 1 |
| Plus and minus, typed decimal quantity, remove, clear cart | Partly | 1 |
| Price change, item discount, bill discount (taka or percent) | Yes | 1, new look |
| Walk-in, customer search, quick add | Yes | 1, new look |
| Customer's current due | No | 1 |
| Partial payment and due | Yes | 1, new look |
| Payment split over several accounts | Yes | 1, new look |
| Note on each split payment | No | 1 |
| Exact amount, fill the remainder, change to give back | Partly | 1 |
| Below-cost warning on the line | On saving | 1, owner only |
| Review before saving | One sentence | 1 |
| Hold a cart and resume it | No | 1 |
| Recover an unsaved cart | No | 1 |
| Keyboard shortcuts and their help window | No | 1 |
| Cash in and out from the page | Separate pages | 1 |
| Extra charges (labour, carrying) | No | 2 |
| Customer advance: use it, or keep extra money as advance | No | 2 |
| Credit limit | No | 2 |
| Loyalty points: earn and use | No | 3 |
| Combos | No | 3 |

Each stage is finished, tested and usable before the next begins. Stage 1 adds no new kind of accounting entry. Stages 2 and 3 do, which is why they are separate.

## 5. Approaches

| Approach | Trade-off |
|---|---|
| **1. Livewire cart, server works out every amount (picked)** | One set of money rules, already tested. Each tap makes a short trip to the server. |
| 2. Cart in the browser, like the reference | Fastest taps, but discounts, rounding and dues would be written a second time in JavaScript and could disagree with the books. |
| 3. Restyle the present form | Cheapest, but it stays a growing form. |

The owner chose the result, not the technique, so this is a **[Call]**. Alpine, which Livewire already includes, handles only what holds no money rules: opening the cart, shortcuts and draft recovery. No new package is needed.

## 6. Mobil and Parts

- A main category gets a `kind`: `mobil` or `spare`. A sub-category always follows its main category.
- Existing categories become `mobil`. The only main category in the local data is LUBRICANT, which is correct. The owner can change a kind in Settings, Lists. **[Call]**
- Settings, Money rules gets "We sell spare parts". It starts off, unless a spare category has products. While it is off, the Parts tab and the choice of kind are hidden. It cannot be switched off while spare parts are in stock. **[Call]**
- One bill may hold both kinds. **[Call]**
- Old journal lines are not touched. Both kinds stay in the existing `parts` division. A separate Mobil profit can be worked out from the products sold, in the reports piece.

## 7. How stage 1 behaves

**Products**
- A tile shows brand, name, grade, size, selling price and stock with its unit. It never shows cost.
- Active products with the same brand, name and grade share one tile, which asks for the size when tapped.
- Frequent means the 20 products on the most bills in the last 90 days. With no sales yet, the page opens on All.
- Tapping a product already in the cart adds one more. Stock limits stay as they are now.
- A product gets an optional, unique `code`. A scanner types it and presses Enter.

**Money**
- Received may be more than the total. The page then shows the change, and only the total is saved as paid. Too much in a split payment is refused.
- Less than the total leaves a due, which needs a customer. The owner's existing setting for allowing dues still applies.

**Review**
- It replaces the one-sentence question for this page. It shows the date, customer, every product with quantity, price, discount and line total, then subtotal, discount, total, paid by account, change, this bill's due, the customer's total due afterwards, and the note.
- Due is highlighted. Warnings about cost, a closed day or a repeated phone number appear in the same window.
- The figures come from `SellParts::check()`, the same code that saves. The buttons are "Confirm sale" and "Go back".
- After saving, the bill opens with Print and New sale.
- The review window is a shared component, so other transactions can use it in later pieces.

**Held carts**
- Stored in a new `held_carts` table with who held it, an optional name and the typed form. Nothing is posted and no stock is reserved.
- Everyone who can sell sees all held carts. Resuming reads the products and stock again and keeps the agreed prices. Holding and discarding are written in the activity log. **[Call]**
- A resumed cart is removed only when its sale is saved or it is held again.

**Draft recovery**: the unsaved cart is kept in this browser, per user, and is offered back. It is cleared after saving or logging out.

**Shortcuts**: the reference's keys for search, customer, hold, held carts, payment and review. Every action also has a visible button.

**Cash in and out**: opens the app's existing money entries for owner money, other income and expenses. It stays owner only, as the approved permissions say. **[Call]**

**Correcting a bill** uses the same cart, and keeps the existing preview, reason and reversal.

## 8. Stage 2: charges, advance, credit limit

**Extra charges**: the owner manages the list, starting with labour and carrying. Charges are added after discounts and never discounted. They post to a new income account, and are not returned with goods.

**Customer advance**
- Money held for a customer is a debt of the shop, so it gets its own liability account and never makes a due negative.
- Keeping extra money: debit cash, credit customer advance. It needs a named customer and a fully paid bill.
- Using it on a bill: debit customer advance, credit the customer's due.
- One bill cannot both use and keep an advance.
- An advance can also be received or given back from the customer's page.
- A sale whose kept advance has been spent cannot be deleted until that is corrected.
- `accounts:check` gains a check of advances against the books.

**Credit limit**: an optional amount on the customer. It counts Mobil and Parts dues less advance, not CNG instalments, or every instalment customer would be blocked. A salesman is stopped at the limit. The owner is warned and may continue. **[Call]**

## 9. Stage 3: points and combos

**Loyalty points**
- Starting values come from the reference: 1 point for each ৳100 of goods after discount, and 1 point is worth ৳1. Settings hold both values and an on/off switch, which starts off. **[Call]**
- Used points post as a discount in the sale entry. Earned points post nothing until used.
- The balance is the sum of a points history. Returns, corrections and deletions add opposite rows, so nothing is erased.

**Combos**
- A name, products with quantities, and an optional price. Tapping one adds its products under a heading.
- A combo price is spread over its products as line discounts, so stock, cost and returns still work for each product.
- The rule of one line per product on a bill is relaxed, so a combo and the same loose product can be sold together.

## 10. Words

- Stage 1 changes all text on this page, its review, the bill and the sales list. English uses Due, Received, Customer and Discount, never "baki". Bangla uses বাকি, গ্রহণ, ক্রেতা and ছাড়.
- Every text exists in both languages, and the existing language test must pass.

## 11. Testing

Each stage is tested before it is called finished.

- Existing sale, correction, return, random and golden-scenario tests still pass, with changes only where wording changed.
- Full, partial, split and walk-in payment; change; several products; both discount types together; decimal quantities; not enough stock; closed day; repeated tap.
- The amounts in the review equal the saved sale and its journal entry.
- A salesman's page and responses contain no cost, including after a below-cost refusal.
- With "We sell spare parts" off, buying, selling, returning and counting Mobil all work.
- Held carts: stock that has gone, a product switched off, two people resuming the same cart.
- Migrations run on a copy of the present data, with every account balance the same before and after.
- Stages 2 and 3: every new entry balances, trial balance totals are equal, and `accounts:check` is clean after sale, correction, return and deletion.
- The page is checked in a browser at phone and computer width, in Bangla and English.

## 12. Left to the builder

Class and component names, account codes, table details, tile sizes and index choices.
