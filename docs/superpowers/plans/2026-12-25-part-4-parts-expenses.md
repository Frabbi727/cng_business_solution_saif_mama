# Part 4 Parts, Expenses and Staff Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The shop can buy, sell and take back mobil and parts, collect parts baki, count its stock, and enter expenses, salaries and staff advances, with every entry correctable by the owner.

**Architecture:** The same shape as part 3. Every document implements `Document` and posts through `LedgerService::sync`. Quantity, stock value and the cost of each sale are never edited by hand: `PartReplay` works them out from the documents, in the order they were first entered, after every save and correction. A parts purchase is a `Purchase` with division `parts`, and a parts payment is a `CustomerPayment` with `part_sale_id`, so suppliers, receipts and payment lines are reused.

**Tech Stack:** Laravel 13, Livewire 4 class components, Tailwind 4, Pest, PostgreSQL, bcmath.

**Spec:** `docs/superpowers/specs/2026-12-25-cng-shop-app-design.md` sections 5 to 7, 9 to 16; `documents/01-business.md`, `03-database.md`, `04-accounting.md`, `05-screens.md`. The design wins.

## Global Constraints

- Money is a decimal string through `App\Support\Money`, `numeric(14,2)` in the database. Never float.
- Every write goes through an Action: authorize, `OperationRunner::run` with a request id and the typed input, post, log. Only `LedgerService` writes to the books.
- Every important action asks for confirmation, with the token from `ConfirmsActions`. Corrections use `PreviewsCorrections` and need a reason.
- Owner only: buy, supplier pages and payments, edit, delete, maf, settle, late fee, reschedule, CNG ferot, cost, profit. Salesman: sell, add a customer, receive money, print, view stock, customers and contracts.
- A salesman writes only on today and only while the day is open (`DayCloseService::refuseIfClosed`).
- No page, Livewire property or error sent to a salesman contains a cost, profit, shortfall or account balance.
- Salesman below cost: refused with "This price is too low, the owner must make this sale". Exactly at cost is allowed.
- Chassis and engine numbers are mandatory and unique, ignoring capitals, spaces and dashes. Customer name, phone and NID are mandatory; NID is 10, 13 or 17 digits and unique; a repeated phone only warns.
- Tenure 1 to 120 months. Kisti are whole taka, the last takes the difference, and the rows add up to the due.
- All texts in `lang/bn` and `lang/en` with the same keys. Dates dd/mm/yyyy, 25 rows a page, shared filter bar, totals over all pages.
- Everyday screens never say debit, credit, journal or ledger.

## Decisions made in this plan

- Quantity is `numeric(12,3)`, so 1.5 litre works. It is never negative: selling more than the stock is refused for everyone.
- Never below cost, for a salesman, is checked on each line after its own and its share of the bill discount. The owner is asked and can go on. The refusal shows no cost and is logged.
- A salesman may change the price of a line, but not below cost. A walk-in cash sale needs no customer. Any baki needs one, and is refused when `parts_credit_allowed` is off.
- An expense belongs to a month. Rent for December paid in January is a December expense with a January payment.
- A salary is an expense with a staff member. The advance used cannot be more than the advance that is open.
- Replays follow the order of first entry (`document_sequence`), as in part 3. Parts sales are numbered `B-00001`; purchases keep `P-`, receipts `R-`.
- Opening stock and old parts baki come in part 5.
- "Khoroch" pages are for the owner only, as in the role table.

## Review Focus

- Two people selling the last piece at the same moment: one sale, and the other is told that there is not enough stock.
- Correcting an old purchase price or quantity after many sales, a return and a count: the same stock value and profit as entering it right at first.
- Selling the last of a product: stock value ends at exactly 0, with no paisa left over.
- Tapping "Dilam" twice for the same rent or salary: it is entered once.
- A salesman reading the page source, Livewire snapshot, bill or a refused sale: no cost or profit anywhere.

## Tasks

### Task 1: Products
- Create: migration for `parts` (`name`, `category_id`, `brand_id` nullable, `unit_id`, `grade`, `size`, `sale_price`, `min_stock`, `qty_on_hand`, `stock_value`, `is_active`; check both stock columns `>= 0`); `app/Models/Part.php` (cost hidden), factory; `app/Support/Quantity.php` with `parse(string): ?string` and `format(string): string`; `app/Actions/Parts/SavePart.php`, `SetPartActive.php`, `DeletePart.php`; `app/Livewire/Parts/StockPage.php` (`/parts/stock`), `PartPage.php`; `routes/parts.php`; Test: `tests/Feature/PartsTest.php`, `tests/Unit/QuantityTest.php`
- [ ] Tests first: same name, brand, grade and size is refused; a sub-category can be chosen; low stock is listed first and filtered; Bangla digits and `1.5` are read, `1.2345` and `-1` refused; used product can only be switched off; the salesman sees price and quantity but no cost and no edit.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 2: Buying parts and the stock replay
- Create: migration for `purchase_items` (`purchase_id`, `part_id`, `qty`, `line_total`, `extra_share`); `app/Services/PartReplay.php` with `run(Part $part): void`; `app/Actions/Parts/BuyParts.php`, `CorrectPartsPurchase.php`; `app/Livewire/Parts/BuyPage.php` (`/parts/buy`), `EditPartsPurchasePage.php`; Test: `tests/Feature/BuyPartsTest.php`
- Modify: `Purchase` (entries by division: debit 1210 for parts), supplier history, unpaid bills on `PayPage`
- [ ] Tests first: golden step 6 (100 at 500 cash); extra cost is shared by line value with the last line taking the rest; paid in full, in part, not at all, and from an advance; correcting quantity and price; a deletion that leaves too little stock is refused and names the sale.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 3: Selling parts
- Create: migration for `part_sales` (T: `sale_no` `B-00001`, `customer_id` nullable, `sequence`, bill discount type, value and amount, `total`) and `part_sale_items` (`qty`, `unit_price`, line discount type, value and amount, `bill_discount_share`, `line_total`, `cost_total`); `customer_payments.contract_id` becomes nullable with `part_sale_id` and the check that exactly one is set; `app/Support/BillTotals.php` with `for(array $lines, ?DiscountType $type, string $value): array`; `app/Actions/Parts/SellParts.php`; `app/Livewire/Parts/SellPage.php` (`/parts/sell`), `SalesPage.php`, `SalePage.php`; Test: `tests/Feature/SellPartsTest.php`, `tests/Unit/BillTotalsTest.php`
- [ ] Tests first: 10 x 650 with 10% and then flat 50 is 5,800; golden step 7 (40 at 650, 20,000 received, 6,000 baki, cost 20,000); discount shares add up to the paisa; not enough stock; the last piece takes all remaining value; walk-in, baki without a customer, credit switched off; below cost by role; two sales at once; double tap.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 4: Collecting and forgiving parts baki
- Create: migration for `part_sale_waivers` (T: `part_sale_id`, `amount`); `app/Services/PartSaleCalculator.php` with `due(PartSale): string` and `sums(?array $ids): array`; `app/Actions/Parts/WaivePartSale.php`
- Modify: `ReceivePayment` and `ReceivePage` (contracts and parts baki together, oldest first), customer page and history, Home; Test: `tests/Feature/PartsBakiTest.php`
- [ ] Tests first: one tap pays a kisti and a parts bill with one receipt; above the due is refused; maf is a parts loss; customer baki in the books equals contracts plus parts sales.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 5: Parts return and stock count
- Create: migrations for `part_returns` (T: `part_sale_id` nullable, `value`, `refund`), `part_return_items` (`part_id`, `part_sale_item_id` nullable, `qty`, `value`, `cost`, `back_to_stock`) and `part_adjustments` (T: `part_id`, `qty_change`, `value_change`, `reason`); `app/Actions/Parts/ReturnParts.php`, `AdjustStock.php`; `app/Livewire/Parts/ReturnPage.php` (`/parts/returns`), `CountPage.php`; Test: `tests/Feature/PartsReturnTest.php`, `StockCountTest.php`
- [ ] Tests first: the suggested value is after both discounts; value lowers the baki first and the rest is refunded; not more than sold, less earlier returns; back to stock at its original cost; damaged stays a loss; a return without a sale uses the average cost; a count up or down and damage post the right entry; owner only.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 6: Correcting and deleting everything on parts
- Create: `CorrectPartSale.php`, `CorrectPartSaleWaiver.php`, `CorrectPartReturn.php`, `CorrectPartAdjustment.php` and their edit pages; extend `CorrectCustomerPayment`; Test: `tests/Feature/PartsCorrectionTest.php`
- [ ] Tests first: each document entered wrong and corrected equals entering it right, for stock, cost of later sales, baki and profit; deleting a sale lists and deletes its payments and maf, and is refused while a return stands on it; an old day's close is updated and shown in the preview.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 7: Expenses
- Create: migration for `expenses` and `expense_payments` as in `03-database.md`, with payment lines; `app/Actions/Expenses/RecordExpense.php`, `PayExpense.php`, `CorrectExpense.php`, `CorrectExpensePayment.php`; `app/Livewire/Expenses/NewPage.php` (`/expenses/new`), `UnpaidPage.php` (`/expenses/unpaid`), `ExpensesPage.php`; Test: `tests/Feature/ExpensesTest.php`
- [ ] Tests first: paid at once, in part, and later; unpaid equals account 2200; the expense counts in its own month and the money on the day it is paid; division CNG, parts or common; paying more than is owed is refused; every edit and delete; owner only.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 8: Staff, advances and monthly expenses
- Create: migration for `staff` (`name`, `phone`, `is_active`), `journal_lines.staff_id`, `staff_advances` (T), `recurring_expenses`; `app/Actions/Expenses/GiveAdvance.php`, `CorrectAdvance.php`, `SaveRecurringExpense.php`, `PayRecurringExpense.php`; `app/Livewire/Expenses/MonthlyPage.php` (`/expenses/monthly`), `StaffPage.php` (`/expenses/staff`); Test: `tests/Feature/StaffTest.php`, `MonthlyExpensesTest.php`
- [ ] Tests first: salary less advance is what is paid; an advance is not an expense; using more advance than is open is refused, also after a correction; "Dilam" and "Baki thaklo" for this month, with a changed amount for one month only; the same month twice is refused; a start and end month; day 31 in a short month; Home reminds about what is not entered yet.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 9: Bills and checks
- Create: `/print/part-sales/{partSale}` and `/print/part-returns/{partReturn}`; Test: `tests/Feature/PartsBillsTest.php`, `PartsChecksTest.php`, `RandomPartsTest.php`
- Modify: `AccountsChecker` (parts baki in 1100, stock value = 1210, unpaid expenses = 2200, advance by staff member, a fresh parts replay changes nothing), `Home` (parts sales, low stock), `GoldenScenarioTest` (steps 6 to 12)
- [ ] Tests first: bills show each discount only when there is one, and never cost; each check finds its own planted fault; the golden scenario passes in full; three random runs of 150 mixed steps match an independent plain calculation.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 10: Documents, browser check and review
- [ ] Update `documents/01` and `03` to `06`.
- [ ] Run Pint, `npm run build` and the whole suite in parallel, expect all to pass.
- [ ] Browser check on a demo database: both roles, both languages, 360 and 1280 wide, and two sales of the last piece at once.
- [ ] One fresh reviewer for the whole branch. Fix Critical and Important findings test-first. Final report with all rulings and deferred minors.
