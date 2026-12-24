# Part 3 CNG and Kisti Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The shop can buy CNGs, sell them for cash or on kisti, collect kisti, settle, forgive, reschedule, take a CNG back and pay suppliers, with every entry correctable by the owner.

**Architecture:** Every document implements `HasEntries` and posts through `LedgerService::sync`, as in part 2. What depends on order (interest split, open or closed, unit cost) is never edited by hand: `ContractReplay` and `UnitReplay` work it out again from the documents, in the order they were first made, after every save and every correction. Preview and save use the same code through `CorrectionService`.

**Tech Stack:** Laravel 13, Livewire 4 class components, Tailwind 4, Pest, PostgreSQL, bcmath.

**Spec:** `docs/superpowers/specs/2026-12-25-cng-shop-app-design.md` sections 5 to 7, 9 to 16, 21; `documents/01-business.md`, `03-database.md`, `04-accounting.md`, `05-screens.md`. The design wins.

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

## Decisions made here

- **Order of events:** payments, maf, late fees, reschedules and returns take a number from one PostgreSQL sequence, `document_sequence`, when first saved. Replay uses that number, so a corrected entry keeps its place. In a settlement the maf comes before the payment.
- **Dates:** no document on a contract may be dated before its sale, and no sale before the purchase of its unit.
- **First kisti [Decided by the user]:** it varies per sale, in the same month or a later one. The owner and the salesman choose any date from the sale date up to 12 months after it. Two quick buttons fill the date: "This month" (last day of the sale's month) and "Next month" (one month after the sale, filled in at the start). The date can always be typed over. Later kisti follow monthly from the chosen date. A date like 31 becomes the last day of a shorter month and returns to 31 after it.
- **Several contracts in one payment:** one row and one receipt number per contract, all in one operation and printed on one receipt. Money accounts are used up in the order typed.
- **Extra cost** can be added while the unit is in stock. A cost forgotten until after the sale is added by correcting the purchase, which also corrects the profit of the sale.
- **Interest:** the salesman's interest is always recalculated on the server from the rate in settings. The owner may type any amount from 0 up.
- **Customers and suppliers:** a salesman can add a customer but not change one. Only the owner sees suppliers.
- **Numbers:** contracts `K-00001`, receipts `R-00001`, purchases `P-00001`. Rows are never erased, so a number is never reused.
- **Opening balances** (`is_opening`, units without a purchase) come in part 5.
- **Left over from part 2,** fixed in Task 1 because this part adds many more entries: slow checks when there are many day closes, `1500,50` read as 1,50,050, no warning when a day close pushes a later day below zero, impossible years, tampered values and huge amounts giving an error page, and a rollback that stops halfway.

## Review Focus

- Two phones selling the same CNG at the same moment: one sale, and the other is told that it is already sold.
- A kisti received twice by a double tap, or two payments that together exceed the baki: one is saved, the other refused.
- Correcting the sale price, interest or months after several payments, a maf and a reschedule: the same result as entering it right at first.
- A CNG that was returned and sold again: correcting its purchase or first sale leaves both sales and both profits right.
- A salesman reading the page source, Livewire snapshot or a refused sale: no cost anywhere.

## Tasks

### Task 1: Part 2 leftovers
- Modify: `app/Support/Money.php`, `app/Services/MoneyWarnings.php`, `DayCloseService.php`, `AccountsChecker.php`, `PostingService.php`, `app/Actions/Money/*.php`, `app/Livewire/Money/*.php`; Create: migration `2026_12_26_000100_guard_posted_books.php`; Test: the matching existing test files
- Produces:
  - `PostingService::apply(CarbonImmutable $from, bool $acceptBelowZero, Closure $work): mixed`: runs work that saves and syncs any number of documents, then recalculates day closes from `$from` and checks deposit and below zero. `save()` uses it.
  - `LedgerService::balancesOn(list<int> $accountIds, list<string> $dates): array<int, array<string, string>>` in one query
- [ ] Tests first: `parse('1500,50')` and `parse('12,5')` are null, `parse('1,20,000')` and `parse('120,000')` still work; amounts above 99,99,99,999.99 are refused with a message; dates before 2000 are refused; an array as amount, note or count gives a validation message; closing the 10th with 900 of 1,000 when 1,000 went out on the 12th asks first; reopening does the same; the full check and a correction preview with 60 closes stay under 60 queries each; the newest migration refuses to roll back while journal entries exist.
- [ ] Run, expect FAIL. Implement. Run the whole suite, expect PASS. Commit.

### Task 2: Customers and suppliers
- Create: migration for `customers` (`name`, `phone`, `nid` unique, `address`, `guarantor_name`, `guarantor_phone`, `is_active`), `suppliers` (`name`, `phone`, `address`, `is_active`) and nullable `customer_id`, `supplier_id` on `journal_lines`; models and factories; `app/Actions/People/SaveCustomer.php`, `SaveSupplier.php`, `DeletePerson.php`, `SetPersonActive.php`; `app/Support/Nid.php`; `app/Livewire/People/CustomersPage.php` (`/customers`), `CustomerPage.php` (`/customers/{customer}`), `SuppliersPage.php` (`/suppliers`), `SupplierPage.php` (`/suppliers/{supplier}`); Test: `tests/Feature/CustomersTest.php`, `SuppliersTest.php`
- Modify: `EntryLine::debit/credit(..., ?Customer $customer = null, ?Supplier $supplier = null)`, `EntryDraft` signature, `LedgerService` (store and reverse both)
- Produces: `LedgerService::customerBalance(Customer): string`, `supplierBalance(Supplier): string` (positive is dena, negative is advance), `SaveCustomer::handle(array $data, ?int $id = null, bool $acceptSamePhone = false): Customer`
- Checks: a line on 1100 must name a customer and a line on 2000 a supplier, enforced in `EntryDraft`.
- [ ] Tests first: NID in Bangla digits and with spaces is stored as digits; 9, 11 and 16 digits refused; repeated NID refused; repeated phone asks, then saves; search by name, phone and NID; used people cannot be deleted, only switched off; a salesman adds a customer but cannot edit one and gets 403 on supplier pages; reversal keeps the customer on the line; every change is logged.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 3: Buying CNGs
- Create: migration for `document_sequence`, `purchases` (T: `purchase_no`, `supplier_id`, `division`, `invoice_no`, `goods_total`, `extra_cost`), `cng_units` (`purchase_id`, `brand_id`, `model_id`, `color_id`, `chassis_no`, `chassis_key`, `engine_no`, `engine_key`, `purchase_price`, `extra_share`, `total_cost`, `status`), `cng_unit_costs` (T: `cng_unit_id`, `name`, `amount`), `payment_lines` (`source_type`, `source_id`, `purpose`, `money_account_id`, `amount`); enums `UnitStatus` (`in_stock`, `sold`, `cancelled`), `PaymentPurpose` (`payment`, `extra_cost`, `refund`); `app/Services/UnitReplay.php`; `app/Actions/Cng/BuyCng.php`, `AddUnitCost.php`, `CorrectPurchase.php`, `DeletePurchase.php`, `CorrectUnitCost.php`, `DeleteUnitCost.php`; component `x-payment-lines` with trait `HasPaymentLines`; `app/Livewire/Cng/BuyPage.php` (`/cng/buy`), `StockPage.php` (`/cng/stock`), `UnitPage.php` (`/cng/stock/{cngUnit}`), `EditPurchasePage.php`; Test: `tests/Feature/BuyCngTest.php`
- Produces:
  - `HasPaymentLines` on a page gives one account by default and "add another"; `PaymentLines::parse(array $typed, string $total): list<array{money_account_id: int, amount: string}>` refuses lines that do not add up or repeat an account
  - `UnitReplay::run(CngUnit $unit): void`: sets `total_cost` and `status` from purchase, extra costs, sales and returns in order, and the `unit_cost` of each contract
- Entries: debit 1200 goods and extra cost; credit 2000 goods; debit 2000 and credit money for what was paid now; credit money for the extra cost. Extra cost is split equally, editable, last unit takes the rounding.
- [ ] Tests first: golden step 2 (price 4,40,000, paid 3,00,000, transport 10,000: unit cost 4,50,000, dena 1,40,000, cash 6,90,000); three units share 100 as 33.33, 33.33, 33.34; paid from cash and bank together; paying more than the goods asks and leaves an advance; `AB-12 34` and `ab1234` are the same chassis; a chassis freed by a deleted purchase can be used again; a purchase cannot be deleted or lose a unit while it is sold; correcting price, split and supplier equals the clean result; stock page shows a salesman no cost.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 4: Paying suppliers
- Create: migration for `supplier_payments` (T: `supplier_id`, `type` `paid` or `refunded`, `amount`); enum `SupplierPaymentType`; `app/Actions/Suppliers/PaySupplier.php`, `CorrectSupplierPayment.php`, `DeleteSupplierPayment.php`; `app/Livewire/Money/PayPage.php` (`/money/pay`), `EditSupplierPaymentPage.php`; Test: `tests/Feature/SupplierPaymentsTest.php`
- [ ] Tests first: pay in full, in part, before any purchase; an advance is used up by the next purchase with no extra entry; paying above the dena asks "this amount will stay as advance"; an advance returned; a refund above the advance refused; correcting a purchase below what was paid leaves an advance; supplier page lists purchases and payments with the running balance; edit and delete equal the clean result.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 5: Contract maths
- Create: `app/Support/KistiSchedule.php`, `InterestSuggestion.php`, `Discount.php`; enum `DiscountType` (`flat`, `percent`); Test: `tests/Unit/KistiScheduleTest.php`, `InterestSuggestionTest.php`, `DiscountTest.php`
- Produces:
  - `KistiSchedule::build(string $due, int $months, CarbonImmutable $first): list<array{number: int, due_date: string, amount: string}>`
  - `KistiSchedule::respread(string $due, list<string> $dates): list<array{...}>`
  - `KistiSchedule::cover(list<array> $rows, string $credits, CarbonImmutable $today): list<array{..., covered: string, state: 'paid'|'part'|'due'|'overdue'}>`
  - `InterestSuggestion::for(InterestMode $mode, string $rate, string $principal, int $months): string`
  - `Discount::amount(?DiscountType $type, string $value, string $base): string`
- [ ] Tests first: 3,30,000 over 12 is 12 rows of 27,500; 1,00,000 over 3 is 33,333, 33,333, 33,334; a due of 5 over 12 months gives no zero or negative row; first date 31/01 gives 28/02 then 31/03; per year 10% of 3,00,000 for 12 months is 30,000 and for 18 is 45,000; whole contract ignores months; a kisti due today is not overdue, yesterday is; 12.5% of 999.99 is 125.00; a percentage above 100 or a flat amount above the price is refused.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 6: Selling a CNG
- Create: migration for `contracts` (T: `contract_no`, `customer_id`, `cng_unit_id`, `sale_price`, `discount_type`, `discount_value`, `discount_amount`, `unit_cost`, `down_payment`, `principal`, `interest_rate`, `interest_mode`, `interest_total`, `tenure_months`, `first_due_date`, `schedule_base`, `status`, `closed_at`, `below_cost`) and `contract_installments`, with the partial unique index on `cng_unit_id` for active and closed; enum `ContractStatus`; `app/Services/ContractCalculator.php`, `ContractReplay.php`; `app/Actions/Cng/SellCng.php`; `app/Exceptions/BelowCostException.php`; `app/Livewire/Cng/SellPage.php` (`/cng/sell`), `ContractsPage.php` (`/cng/contracts`), `ContractPage.php` (`/cng/contracts/{contract}`); Test: `tests/Feature/SellCngTest.php`
- Produces:
  - `ContractCalculator::due(Contract): string`, `interestRemaining(Contract): string`, `schedule(Contract): list<array>`
  - `ContractReplay::run(Contract): void`: sets splits, schedule, `schedule_base`, status and `closed_at`, then syncs every document of the contract
  - `SellCng::handle(string $requestId, array $data, bool $acceptBelowCost = false, bool $acceptBelowZero = false): Contract`
- Entries: debit money (down payment), 1100 (principal and interest) and 4090 (discount); credit 4000 (full price) and 2100 (interest); debit 5000 and credit 1200 (unit cost). Division `cng`.
- [ ] Tests first: golden step 3; a cash sale closes at once with no kisti; down payment above the price refused; discount flat and percentage change principal and kisti; the salesman's typed interest is ignored; below cost through price and through discount refused for a salesman, logged, and without cost in the response or snapshot; at cost passes; the owner is asked, then it is marked in the log and on Home; two real processes selling one unit give one sale; a sale dated before the purchase refused; a new customer can be added inside the form; the first kisti can be on the sale date, later in the same month, next month or 12 months later, and the rest follow monthly from it; a first kisti before the sale or more than 12 months after it is refused; both quick buttons fill the right date and it can be typed over; a closed day refuses a salesman.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 7: Receiving kisti
- Create: migration for `customer_payments` (T: `receipt_no`, `contract_id`, `amount`, `interest_part`, `settlement_id`, `sequence`); `app/Actions/Customers/ReceivePayment.php`; `app/Livewire/Money/ReceivePage.php` (`/money/receive`); Test: `tests/Feature/ReceivePaymentTest.php`
- Produces: `ReceivePayment::handle(string $requestId, int $customerId, string $date, array $amountsByContract, array $paymentLines, ?string $note = null): Operation`
- Interest split: `round(amount × interest remaining ÷ due, 2)`; a payment that clears the due takes all interest remaining.
- [ ] Tests first: golden step 4 (27,500 with interest 2,500); pay less, more and early, oldest kisti first; above the baki refused; clearing the due closes the contract; two contracts in one tap give two receipt numbers and one operation; paid by cash and bKash together; the page suggests overdue amounts, oldest first; the salesman may receive today only; double tap saves once; many odd amounts always end with interest remaining exactly 0.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 8: Settle, maf, late fee, new dates
- Create: migration for `contract_adjustments` (T: `type` `waiver` or `charge`, `amount`, `interest_part`, `loss_part`, `due_date`, `settlement_id`, `sequence`) and `contract_reschedules` (T: `months`, `first_due_date`, `dates` jsonb, `sequence`); enum `AdjustmentType`; `app/Actions/Cng/SettleContract.php`, `WaiveAmount.php`, `ChargeLateFee.php`, `RescheduleContract.php`; Test: `tests/Feature/ContractChangesTest.php`
- Entries: maf debits 2100 (interest part) and 6900 (the rest), credits 1100. Late fee debits 1100, credits 4200.
- [ ] Tests first: golden step 5; the settle example (baki 3,20,000, received 3,00,000: maf 20,000, interest earned 10,000, loss 0) and with 40,000 maf (interest 0, loss 10,000); settle with 0 received; maf above the baki refused; a late fee adds its own kisti row; reschedule makes new rows for the present due and earlier payments no longer cover them; only the owner; each needs a reason and confirmation; the settle box shows interest and loss before saving.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 9: CNG ferot
- Create: migration for `contract_returns` (T: `contract_id`, `agreed_value`, `refund`, `sequence`, `due_before`, `interest_before`); `app/Actions/Cng/ReturnCng.php`; Test: `tests/Feature/CngReturnTest.php`
- Loss = due + refund − interest remaining − agreed value. Entries as in `04-accounting.md`.
- [ ] Tests first: due 3,02,500, interest 27,500, value 2,50,000, refund 0 gives a loss of 25,000; a higher value gives income instead; a refund leaves the chosen account; the contract is `returned` with due 0; the unit is in stock at the agreed value and can be sold again with the right profit; a closed contract can be returned; `accounts:check` stays clean.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 10: Correct and delete everything on a contract
- Create: `app/Actions/Cng/CorrectContract.php`, `DeleteContract.php`, `CorrectContractEvent.php`, `DeleteContractEvent.php`; `app/Livewire/Cng/EditContractPage.php`, `EditContractEventPage.php`; Test: `tests/Feature/ContractCorrectionTest.php`
- Rules: section 11 of the design. A settlement is corrected and deleted as one; its received amount stays and its maf is worked out again. A reschedule keeps its dates and row count. Deleting a sale lists its payments in the preview, deletes them with it, and points to CNG ferot if money was really given back. Refused with a link to what must be fixed first: payments above the new baki, or a return whose unit was sold again.
- [ ] Tests first: for price, discount, down payment, interest, months, customer, unit and date of a sale, for amount, date and account of a payment, and for maf, late fee, settlement, reschedule and return: correcting equals a clean database, comparing every account by day and party, every split, the schedule and the status. The same for deleting each. A closed contract opens again when a payment is deleted. Contract and receipt numbers stay. The preview shows changed baki and profit.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 11: Bills, Home and checks
- Create: `app/Http/Controllers/PrintController.php` with `/print/contracts/{contract}` and `/print/receipts/{operation}`, print layout; Test: `tests/Feature/CngBillsTest.php`, `CngChecksTest.php`, `RandomCngTest.php`, `GoldenScenarioTest.php`
- Modify: `AccountsChecker` (sum of contract due = 1100 and per customer; interest remaining = 2100; cost of in-stock units = 1200; stored splits, schedules and unit costs equal a fresh replay), `Home` (today's sales, money in and out; kisti due today and overdue with a call button; for the owner also customer baki, supplier dena and recent below-cost sales), `Menu`, `ReportService` source loading
- [ ] Tests first: bills show shop details, logo by its setting, numbers, received, baki, kisti schedule and maker, never cost; "Corrected" with the date after an edit; printing is logged; each new check finds its own planted fault; golden steps 1 to 5 end with cash 12,00,000 and CNG profit 60,000; three random runs of 150 purchases, sales, payments, changes, returns, corrections and deletions stay clean and match an independent plain calculation.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 12: Final check
- [ ] Update `documents/03-database.md`, `04-accounting.md` and `05-screens.md`.
- [ ] Run Pint, `npm run build` and the whole suite in parallel, expect all to pass.
- [ ] On a separate demo database, check every new page at 360px and 1280px in both languages, sell and collect as owner and as salesman, and print both bills. Drop the demo database.
- [ ] One fresh reviewer checks the whole branch. Fix Critical and Important findings test-first. List the rest for the user.
