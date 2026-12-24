# CNG & Parts Shop App: design

Status: approved on 25/12/2026.

This design sits on top of the files in `documents/` (01 to 06). Those files still hold the business rules, accounting entries, screens and golden scenario. **Where this design and those files disagree, this design wins.** The differences are listed in "Changes to the existing documents".

Marks: **[Decided]** the user said it. **[Call]** the designer's choice, open to correction.

## 1. Intent

A CNG and parts shop in Bangladesh sells vehicles for cash or on kisti, and sells mobil and parts. The owner wants to run it with a few big buttons and always know the true baki, stock, cash and profit. Complete double-entry accounting runs behind the buttons.

Success: the owner can do daily work on a phone without accounting knowledge, fix any mistake alone, see who did what, and trust that every report agrees.

## 2. Goals, non-goals, anti-goals

**Goals [Decided]**
- Modern, colourful, easy screens; toggleable left menu; addresses grouped by feature.
- Bangla and English.
- Shop details and optional logo on bills.
- Owner-managed brands, categories, sub-categories and other lists.
- Owner can edit or delete any entry, with correct accounts afterwards.
- Day close, bank accounts, transfers.
- Parts returns, supplier advances and part payments.
- Discount per product and on the whole bill, flat or percentage.
- Confirmation before every important action.
- Every action logged. Everything filterable by date and other filters.
- Existing customers, suppliers, products, stock, baki and dena brought in from the running business (section 20).

**Non-goals**: the "Not in version 1" list in `documents/01-business.md`, plus approval flows, multi-branch, multi-currency, public API, offline use, business loans (the user left these out for now), fixed-asset depreciation, year-end closing entries.

**Anti-goals**
- Totals that differ between two screens.
- An owner stuck with a mistake they cannot correct.
- History disappearing after an edit.
- Accounting words on everyday screens.
- Cost or profit reaching the salesman, on screen, in a page's data, in a bill or in an export.

## 3. Approaches considered (correcting mistakes)

| Approach | Trade-off |
|---|---|
| **1. Smart edit (picked by the user)** | Owner sees normal Edit and Delete. The app reverses the old accounting entry and posts a corrected one, and recalculates what came after. Most work to build. |
| 2. Overwrite the entry | Easy to build, but the old accounts vanish and tampering cannot be seen. |
| 3. Cancel, then re-enter (original documents) | Simplest, but a sale with payments cannot be fixed without first cancelling every payment. |

## 4. Stack and constraints

- Laravel 13 (already installed), PostgreSQL, Blade + Livewire, Tailwind, Pest. One application, one database.
- Money `numeric(14,2)` and bcmath strings. Never float.
- Timezone Asia/Dhaka. Dates dd/mm/yyyy. Money ৳3,20,000. Western digits in both languages. [Call]
- Tests run on PostgreSQL.
- Follow `CLAUDE.md`: install Laravel Boost before application changes.

## 5. Users and permissions

Enum `UserRole`: `super_admin`, `salesman`. No public registration. The owner creates, deactivates and resets users. The last active super_admin cannot be deactivated or demoted. [Call]

| | super_admin | salesman |
|---|---|---|
| Sell CNG and parts, add a customer while selling, print bills | yes | yes |
| Receive customer money, print receipt | yes | yes |
| View stock (no cost), customers, contracts, baki | yes | yes |
| Buy, expenses, staff, pay supplier, Malik nilo | yes | no |
| Money accounts, transfer, day close | yes | no |
| Edit, delete, maf, settle, late fee, reschedule, CNG ferot, parts ferot | yes | no |
| Cost, profit, cash totals, reports, accounts, activity log, settings | yes | no |

- Permissions are enforced on the server in routes, Livewire actions and queries, not only by hiding menu items.
- A salesman can only enter today's date. [Call]
- A salesman can set the selling price, down payment, months and first kisti date. The interest is the app's suggestion from the rate in settings and cannot be changed by the salesman. [Call]
- **[Decided]** A salesman can never sell below buying cost. Only super_admin can, after a warning and confirmation; such a sale is marked in the log and on the owner's Home.
  - Checked on the server inside the sale transaction, for every line, using the price after line discount and its share of the bill discount. One line's profit cannot cover another line's loss. Exactly at cost is allowed.
  - Cost is the unit's `total_cost` (with extra costs) for a CNG, and the current average cost for parts. Interest does not count towards the CNG price. [Call]
  - The salesman sees "This price is too low, the owner must make this sale" with the product name, never the cost or the shortfall. The refused attempt is logged. [Call]
  - There is no separate discount percentage limit; cost is the limit. [Call]

## 6. Navigation and look

- Colour A, CNG green, as in the approved mockup. White cards, one coloured button per action, large touch targets, text contrast at WCAG AA.
- Left menu: on a computer the ☰ button switches between full and icons only, and the choice is remembered. On a phone it slides over the page.
- Menu groups and addresses:

| Group | Address | Pages |
|---|---|---|
| Home | `/home` | |
| CNG | `/cng/...` | buy, sell, stock, contracts |
| Parts | `/parts/...` | buy, sell, stock, sales, returns |
| Money | `/money/...` | receive, pay, accounts, transfer, owner, day-close |
| Expenses | `/expenses/...` | new, monthly, unpaid, staff |
| People | `/people/...` | customers, suppliers |
| Reports | `/reports/...` | profit, cash, baki, dena, stock, expenses, cng-profit |
| Accounts | `/accounts/...` | balance-sheet, profit-loss, trial-balance, ledger, journal |
| Activity log | `/activity-log` | |
| Settings | `/settings/...` | shop, lists, users, money rules, opening balances |

- Routes live in one file per group under `routes/`, with names such as `cng.sell`.

## 7. Languages

- Every label, message, error, bill and enum label exists in `lang/bn` and `lang/en`. A test fails when a key exists in only one.
- A বাংলা / English switch is in the top bar and is saved per user. Default Bangla.
- Names the user types are shown as typed.
- A bill prints in the language selected at that moment. [Call]

## 8. Settings

**Shop**: name (required), address, phone, second phone, email, bill footer note, logo, "show logo on bills" toggle. Bills always read current shop details. [Call]

**Logo**: optional. Accept JPG, PNG or WebP up to 10 MB; refuse SVG and files that are not really images. The app resizes and recompresses until the saved file is 200 KB or less, and discards the original. With no logo, or the toggle off, the bill layout closes the gap.

**Lists the owner manages** (tables, not enums): brands (used for CNG, parts or both), CNG models under a brand, CNG colours, parts categories with one level of sub-category, units of measure, expense categories.
- Names are unique within their list, ignoring case and extra spaces.
- An item in use cannot be deleted; it can be switched off, which hides it from new entries only. An unused item can be deleted.
- `parts` uses `category_id`, `brand_id`, `unit_id`; `cng_units` uses `brand_id`, `model_id`. These replace the text columns in `03-database.md`.

**Fixed values** (PHP string-backed enums plus a database check constraint, singular PascalCase names): role, unit status, contract status, interest mode, money account type, money entry type, discount type, division, account type, adjustment type, log action.

**Money rules**: default interest rate, interest mode, parts baki on or off.

## 9. Money accounts, transfers, day close

**Money accounts**: type `cash`, `bank` or `mobile`; name; for banks also bank name, branch and account number. Each has its own ledger account. An account with entries can be switched off only at zero balance.

**Statement page** per account: opening balance, each movement, running balance, closing balance, with filters.

**Transfer**: from, to, amount, optional fee. The fee is a common expense in a seeded "Bank charge" category and leaves the giving account. A transfer never affects profit apart from the fee.

**Split payments**: any money received or paid (down payment, kisti, parts sale, supplier, expense) can be split across accounts, for example part cash and part bKash. The form shows one account by default with an "add another" link. A `payment_lines` table (source, money_account_id, amount) replaces the single `money_account_id` on those tables; the lines must add up to the amount. [Call]

**Other income**: a money entry for income that is not a sale, such as bank interest. Debit the money account, credit 4200, division common. [Call]

**Money going below zero**: warn the owner and require a second confirmation; do not block, because an entry may simply be missing. [Call]

**Day close** (super_admin):
1. The page shows, per money account: opening, received, paid, expected closing. It also lists the day's sales, payments and expenses.
2. The owner enters the counted cash. Bank and mobile balances are optional.
3. A difference is posted to 6920 (cash short or over), dated that day, and shown before confirming.
4. After closing, salesman entries dated on or before that day are refused. The owner can still correct them.
- One close per date. A close cannot be dated before the latest close or in the future. Skipped days are covered by the next close.
- Only the latest close can be reopened; that reverses its difference entry.
- Closing ends trading for that date. If a customer comes after closing, the owner reopens the day, the sale is entered normally, and the day is closed again with a new count. The salesman's refusal message says this. [Call]
- So an entry the owner adds to a closed date without reopening always means "missed before the count", and the page says so before saving.
- **Correcting an entry on or before a closed day**: the counted amount stays the truth. The app recalculates the difference of the first later close that counted that account. This stops a found mistake from being counted twice, and later days do not move.
- The original expected amount stays in the log, and the close shows "corrected after closing".

Tables: `day_closes` (date, closed_by, closed_at, reopened_at) and `day_close_counts` (day_close_id, money_account_id, expected, counted, difference). This replaces the daily cash count in Settings.

## 10. Accounting core

The entries, contract maths and parts costing in `documents/04-accounting.md` apply unchanged except as stated here.

**Operations**: new table `operations` (`request_id` unique, `type`, `user_id`, `created_at`). One tap on Save is one operation and may create several journal entries, for example a parts sale and its payment. `journal_entries.operation_id` replaces `journal_entries.request_id`. A repeated tap returns the first result.

**One write at a time**: every operation that changes money or stock first takes the same PostgreSQL transaction-level advisory lock. A small shop will not notice the wait, and it removes database deadlocks and overselling between two phones. [Call]

**Protection in the database**
- Trigger: every entry has lines and debit equals credit at commit.
- Trigger: journal entries and lines cannot be updated or deleted.
- Unique `reverses_id`: an entry can be reversed once.

**Single source**: all report totals come from journal lines through `ReportService`; baki of one contract comes from `ContractCalculator`. No screen calculates its own total.

**Balance sheet**: as of a chosen date. Profit to date is shown in equity as "this year" and "earlier years", calculated, with no closing entry.

**Discounts at sale [Decided]**: each product line can have a discount, and the whole bill can have another. Each is either flat taka or a percentage.
- Order: line total = qty x price, minus line discount. Bill discount is then taken from the sum of the lines after their discounts.
- Example: 10 x 650 = 6,500, line discount 10% = 650, leaves 5,850. Bill discount flat 50, payable 5,800.
- A percentage is 0 to 100. A flat line discount is for the whole line, not per piece. No discount can be more than the amount it applies to. Amounts round to 2 decimals.
- Stored for each: type (`flat` or `percent`), entered value, and calculated taka amount. Columns go on `part_sale_items` and `part_sales`; enum `DiscountType`.
- The bill discount is shared over the lines by value, with the last line taking the rounding difference. This gives correct profit per product and correct return values.
- A CNG sale has one vehicle, so it has one discount, flat or percentage, on the price. Principal, interest and kisti are calculated from the price after discount. Columns go on `contracts`.
- Entry: debit Customer baki (for CNG: cash and baki) for the net amount, debit new account 4090 "Discount given" (income type, reduces income, division cng or parts) for the discount, credit sales for the full price. Profit is therefore after discount, and the total discount given can be seen.
- Discount is given at the time of sale. Giving up money after the sale is maf, as before.
- The below-cost rule in section 5 uses the price after all discounts.
- The profit report shows sales, discount and net sales separately. Bills show each discount, only when there is one.
- Smart edit recalculates percentages from the corrected quantity and price; a flat amount stays as entered.

**Parts return [Decided]** (super_admin): a dated event of its own, so an old closed day does not change.
- Pick the sale, the items and quantity, and the return value (suggested from the sold price after line and bill discounts, editable). The value reduces that sale's baki first; the rest is refunded from a chosen money account. It cannot be more than the sale's baki plus money received and not yet refunded.
- Each item is marked "back to stock" or "damaged". Back to stock returns it at its original cost of sale, in proportion to quantity. Damaged goods do not return to stock, so their cost stays as a parts loss.
- Entries: credit Customer baki for the value, credit Discount given for the returned share of the discount, debit Parts sales for the two together; debit Customer baki, credit the money account for the refund; debit Parts stock, credit Parts cost of sales for goods back in stock.
- A return without a sale in the app (sold before the start date) is allowed: stock comes back at current average cost and the full value is refunded.
- Baki of a parts sale = total - received - maf - returned + refunded.
- Tables `part_returns` (T: part_sale_id nullable, value, refund) and `part_return_items` (part, sale item, qty, value, cost, back_to_stock). Prints a return slip.

**Supplier balance [Decided]**: a purchase can be paid in full, in part or not at all, and a supplier can be paid before goods arrive.
- Everything posts to account 2000 by supplier, so an advance is used up by the next purchase without another entry.
- Paying more than the dena asks for confirmation: "this amount will stay as advance".
- Per supplier, a credit balance is shown as dena and a debit balance as advance. On the balance sheet, advances are listed under assets as "Supplier advance", never as negative dena.
- A supplier returning an advance is recorded as money received: debit the money account, credit 2000. `supplier_payments` gets a `type`: paid or refunded.
- Correcting a purchase to less than was paid is allowed; the difference becomes an advance.

**accounts:check** runs nightly and after every correction, with the checks in `04-accounting.md` plus: each source document has at most one live set of entries; day-close differences match. A nightly failure shows a red notice on the owner's Home with the failing check.

## 11. Smart edit and delete

Only super_admin. Applies to every transaction type and to opening balances.

**What is stored**
- The business row is updated in place, so contract numbers, receipt numbers and links survive.
- The journal is never changed. The old entry is reversed on its original date and the corrected entry is posted on the corrected date.
- The log keeps the full old and new values and the reason. Reason is required.
- Delete marks the row cancelled and reverses its entries. It is hidden from lists by default and can be shown with a "deleted" filter, struck through. Nothing is physically erased.

**Steps**
1. The owner changes the form or taps Delete, and gives a reason.
2. The app runs the whole correction in a database transaction, collects the before and after figures, and rolls back.
3. A preview shows what will change: baki, kisti, stock, cash per account, profit per affected month, and every other entry touched.
4. On confirm, the app runs the same code again and commits. If anything was saved in between, it shows a fresh preview instead.

**Replay**: later entries that depend on the corrected one are recalculated in their original order. An entry is reversed and reposted only if its lines change.

| Corrected | Recalculated after it |
|---|---|
| CNG purchase or extra cost | Unit cost, cost of sale and CNG profit if already sold |
| CNG sale | Schedule and interest split of every later payment, maf, settlement and return |
| Kisti payment, maf, late fee | Later splits on that contract, and its open or closed status |
| Settlement | Received amount is kept; maf becomes the new due minus received |
| Reschedule | Same dates and number of rows, amounts spread over the new due |
| Parts purchase or stock adjustment | Average cost and cost of later sales of that part |
| Parts sale | Stock, cost of later sales of that part, its baki |
| Parts return | Stock, cost of later sales of that part, baki of its sale |
| Expense or staff advance | Unpaid bill and staff advance balances |

- "Original order" is the order entries were first made. A corrected entry keeps its place.
- A new table `contract_reschedules` stores each reschedule's inputs so it can be replayed.
- **Parts stock count**: the counted quantity is the truth. `part_adjustments` stores `counted_qty` for counts, and replay recalculates the adjustment, so a missed purchase found later does not inflate stock. Damage entries keep their fixed quantity. [Call]

**Deleting something with payments**: the preview lists the linked payments and deletes them together, because the sale is being declared never to have happened. If money was really returned to the customer, the owner should use CNG ferot or Parts ferot; the preview says so.

**What is still refused**, always with the reason and links to the entries to fix first:
- Stock quantity or value would go below zero at any point.
- A purchased unit is removed or its purchase deleted while it is sold.
- Customer payments would be more than the new baki.
- A parts return would be more than the quantity sold.
- A staff advance used would be more than the advance given.
- A chassis or engine number would be duplicated.

These are facts that contradict each other. Fixing the linked entry first always clears them, so the owner is never permanently stuck.

**Customers, suppliers, parts and staff** can be edited freely and are logged. They can be deleted only if unused, otherwise switched off.

## 12. Confirmation

Every action that moves money or stock, and every edit, delete, day close, user change and settings change, shows a dialog with one plain sentence of what will happen and two clear buttons. Destructive ones use red and name the item. Searching, filtering and printing do not ask.

## 13. Bills

- Four documents: CNG sale contract with kisti schedule, parts bill, money receipt, parts return slip.
- Each shows shop details, optional logo, number, date, customer, items, received and baki, who made it, and the footer note.
- Numbers are unique, never reused, and keep their value after an edit.
- Printed from the browser on A4, and saved as PDF through the browser's print window. [Call]
- A bill reprinted after an edit shows "Corrected" and the date.
- Cost and profit never appear.

## 14. Activity log

- Records: create, edit, delete, login, logout, failed login, refused access, settings and user changes, day close and reopen, bill print, export.
- Each row: time, user, action, item, readable summary, old and new values, reason, IP address and device, linked operation.
- Written in the same transaction as the action, so one cannot exist without the other. Failed and refused attempts are written separately.
- The database refuses updates and deletes on this table. Passwords and login tokens are never logged.
- Only super_admin sees it. Filters: date, user, action, item type, search. A row opens the old and new values side by side.

## 15. Lists, filters, pagination, export

- Every list and report uses one shared filter bar: Today, 7 days, This month, Last month, This year, own dates; plus filters that suit the page (customer, supplier, brand, category, sub-category, account, status, user).
- Dates are inclusive at both ends in Asia/Dhaka and use the business date. The activity log uses the time of the action.
- Balance sheet, trial balance, stock, baki and dena take one "as of" date.
- 25 rows per page. Sorting always ends with the id, so a row is never skipped or repeated between pages.
- Totals cover the whole filtered result and are labelled so.
- Filters stay in the page address, so back, refresh and page changes keep them. Changing a filter returns to page 1.
- Excel export and print contain every filtered row, not only the current page.
- Deleted entries never count in a total.

## 16. Testing

- The golden scenario in `04-accounting.md`, end to end.
- Each smart-edit row in section 11, comparing the result with a clean database where the correct value was entered the first time. Every account balance must match.
- Generated random sequences of actions, edits and deletes, followed by `accounts:check`.
- Day-close correction: a missed 1,000 payment found after closing with 1,000 over removes the difference and leaves cash unchanged.
- Discounts: flat and percentage, on line, bill and both; rounding across lines; CNG kisti after discount; return and edit of a discounted sale.
- Parts return: on credit, for cash, damaged, after maf, and against a closed day.
- Supplier advance: paid before purchase, used by a purchase, and created by a correction.
- Below cost: salesman refused through price, line discount, bill discount and a mix of profitable and losing lines, with no cost in the response; exactly at cost passes; owner passes after confirming.
- Salesman requests to every owner route and action are refused, and salesman pages contain no cost.
- Page totals equal export totals and report totals.
- Browser check on phone and computer sizes, in both languages.

## 17. Build order

1. Setup, login, roles, languages, layout, settings, lists, activity log.
2. Ledger core, operations, smart-edit engine, money accounts, transfer, day close.
3. Suppliers, CNG buying, CNG selling, contracts, kisti, settle and the other contract actions, bills.
4. Parts, then expenses and staff.
5. Home, reports, accounts pages, exports, opening setup with Excel import, local backup.

**Where it runs [Decided]**: on the local computer first; a server comes later, once the app is ready. Development uses local PostgreSQL. A backup command and a tested restore are built now, because real data may be entered locally. Server choice, off-site backup and deployment are a later piece of work and need a host with PostgreSQL and scheduled jobs.

Each part is usable and tested before the next starts, and each transaction type ships with its edit and delete.

## 18. Changes to the existing documents

To be made in the first build step:
- `documents/CLAUDE.md`: paths `docs/` become `documents/`; "Never edit or delete" becomes the smart-edit rule; day close is no longer excluded.
- Roles `owner` and `staff` become `super_admin` and `salesman`, with the table in section 5.
- `03-database.md`: list tables, `operations`, day close, `contract_reschedules`, activity log, bank fields, `payment_lines`, parts returns, discount columns.
- `01-business.md`: parts returns are now included; only the owner can sell below cost.
- `04-accounting.md`: the Cancelling section is replaced by section 11; transfer fee, other income, discount, parts return and supplier advance entries are added.
- `05-screens.md`: opening setup page, menu, day close, language switch, shop settings.
- `06-build-steps.md`: the order in section 17.
- `.superpowers/` is added to `.gitignore`.

## 19. Left to the builder

Class layout beyond `02-architecture.md`, component names, exact icon set, image compression steps, Excel library, index choices.

## 20. Bringing in the running business

The shop is already trading, so its existing customers, suppliers, products and balances must be entered before daily use. **[Decided]** The method below is a **[Call]**.

**Start date**: the owner picks one. The app holds the position at the start of that day. Older sales are not re-entered; only what is still in stock, owed or held is brought in. Transactions cannot be dated before the start date.

**Setup page** (`/settings/opening-balances`, super_admin only): a checklist that can be left and continued over several days. Everything stays a draft until the final confirmation.

| Step | What is entered |
|---|---|
| 1. Money | Counted cash, each bank and mobile balance |
| 2. Customers | Name, phone, address, NID, guarantor |
| 3. Suppliers | Name, phone, address, dena owed or advance given |
| 4. Parts | Name, brand, category, sub-category, unit, sale price, low-stock level, quantity in hand, cost |
| 5. CNG in stock | Brand, model, colour, chassis, engine, cost |
| 6. Running kisti | Customer, vehicle details as text, remaining principal, remaining interest, remaining kisti and dates, including overdue ones |
| 7. Old parts baki | Customer, amount |
| 8. Others | Unpaid bills, staff and advances, security deposit |

- Each step accepts entry by hand. Steps 2 to 7 also accept an Excel file.
- **[Decided]** The current records are in other software that can export Excel. Its columns will not match ours, so after upload the owner matches each column to an app field. A template is also available. A sample export is needed before this part is built.
- An Excel file is checked first and nothing is saved until every row is valid. Errors name the row and the problem. New brands, categories and units found in the file are listed for confirmation. Possible duplicates (same phone, chassis or engine number, or part name with the same brand) are shown.
- The last page shows total stock, baki, dena, cash and the resulting owner capital, for checking against the khata. Confirming posts one opening entry as in `04-accounting.md`; profit stays 0.
- Until it is confirmed, buying, selling and money pages are closed and point to this page.
- **Forgotten items**: after going live the owner can add or correct an old customer, product, baki or dena from the same page. It is posted on the start date against owner capital, so it never appears as profit, and it uses the preview, reason and log of section 11.
- Old kisti customers and old baki then behave like new ones: pay, settle, maf, reschedule and print.
- Go-live check: opening totals match the khata, `accounts:check` is clean, and app and khata run side by side for two weeks.

Tests: a full opening import gives a balanced balance sheet with profit 0; a file with one bad row saves nothing; an old customer added later changes capital and baki but not profit.

## 21. Required fields

- CNG: brand, model, chassis number and engine number are mandatory. Chassis and engine numbers cannot repeat, ignoring capitals, spaces and dashes. **[Decided]** mandatory, **[Call]** the matching rule.
- Customer: name, phone and NID are mandatory, for the owner and the salesman. **[Decided]** NID must be 10, 13 or 17 digits and cannot repeat. A repeated phone shows a warning only. [Call]
- A cash parts sale to a walk-in buyer needs no customer. Any baki or kisti sale does. [Call]
- Old customers from the Excel file may have no NID. They are marked "NID missing" and need an NID before a new baki or kisti sale. [Call]
