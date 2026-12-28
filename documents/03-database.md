# 03. Database (PostgreSQL)

## Rules for all tables
- `id` bigint, `created_at`, `updated_at`.
- Money `numeric(14,2)`. Quantity `numeric(12,3)`.
- **Transaction tables**, marked (T), also have: `date`, `note`, `created_by`, `cancelled_at`, `cancelled_by`, `cancel_reason`. A cancelled row stays in the table and is left out of every calculation.
- Foreign keys use `restrict` on delete.
- Fixed values (type, status) use a string column with a check constraint and a PHP enum.

Allowed stored balances: `parts.qty_on_hand`, `parts.stock_value`, `cng_units.total_cost`, `cng_units.status`, `contracts.status`. Everything else is calculated.

## Ledger
**accounts**: `code` unique, `name`, `type` (asset, liability, equity, income, expense)

**operations**: `request_id` uuid unique, `type`, `user_id`, `subject_type`, `subject_id`, `input_hash`, `created_at`. One tap on Save is one operation. A repeated tap returns the first result; the same request with other values is refused. Only one operation runs at a time (`pg_advisory_xact_lock`).

**journal_entries**: `operation_id`, `date`, `event` (e.g. `transfer`), `source_type`, `source_id`, `reverses_id` nullable unique → journal_entries, `created_at`. Notes and names stay on the business row and the operation.

**journal_lines**: `journal_entry_id`, `account_id`, `debit` default 0, `credit` default 0, `division` (cng, parts, common). `customer_id`, `supplier_id`, `staff_id`, `borrower_id` and `loan_id` are nullable; baki, dena, staff advance, money lent and loans taken must name theirs.
- Check: `(debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)`

Triggers (migration `2026_12_25_000400_create_ledger_tables.php`):
- At commit, every entry has lines and its debit equals its credit.
- `journal_entries` and `journal_lines` refuse update, delete and truncate.

**account_checks**: `created_at`, `passed`, `problems` (jsonb). One row per run of `accounts:check`.

## Money and people
**money_accounts**: `name` unique, `type` (cash, bank, mobile), `bank_name`, `branch`, `account_number` nullable, `account_id` unique, `is_active`. Can be switched off only at zero balance.

**money_entries** (T): `type` (owner_in, owner_out, transfer, deposit_paid, deposit_back, other_income), `money_account_id`, `to_money_account_id` (transfer only), `amount`, `fee` (transfer only)

**day_closes**: `date` (one standing close per date), `closed_by`, `closed_at`, `corrected_at`, `reopened_by`, `reopened_at`
**day_close_counts**: `day_close_id`, `money_account_id`, `expected`, `counted`, `difference`
- Check: `counted >= 0 AND difference = counted - expected`

**customers**: `name`, `phone`, `address`, `nid` nullable, `guarantor_name`, `guarantor_phone` nullable
**suppliers**: `name`, `phone`, `address`
**staff**: `name`, `phone`, `is_active`

A supplier's dena and a staff member's advance are read from journal lines by `supplier_id` and `staff_id`.

## Buying
Purchases, unit costs, contracts and everything on a contract, and everything that changes parts stock take a `sequence` number from one shared counter. Replays use it to keep the order in which things were entered.

**payment_lines**: the document it belongs to (`payable_type`, `payable_id`), `purpose` (payment, extra_cost, refund), `money_account_id`, `amount`. One payment can be split over several money accounts, so the rows below have no `money_account_id`.

**purchases** (T): `purchase_no` unique, `supplier_id`, `division` (cng, parts), `invoice_no`, `goods_total`, `extra_cost`, `paid_now`

**purchase_items** (parts only): `purchase_id`, `part_id`, `qty`, `line_total`, `extra_share`
- One product once per bill.

**cng_units**: `purchase_id` nullable (opening stock), `brand_id`, `model_id`, `color_id`, `chassis_no`, `engine_no`, `purchase_price`, `extra_share`, `total_cost`, `status` (in_stock, sold, cancelled)
- `chassis_no` and `engine_no` are unique `WHERE status <> 'cancelled'`.
- `total_cost` and `status` are worked out by `UnitReplay` from the purchase, the costs, the sales and the returns.

**cng_unit_costs** (T): `cng_unit_id`, `name`, `amount`

**supplier_payments** (T): `payment_no` unique, `supplier_id`, `type` (paid, refunded), `amount`

## CNG sales and kisti
**contracts** (T): `contract_no` unique, `customer_id`, `cng_unit_id`, `sale_price`, `discount_type` (flat, percent) nullable, `discount_value`, `discount_amount`, `unit_cost`, `down_payment`, `principal`, `interest_rate`, `interest_mode` (per_year, whole_contract, manual), `interest_total`, `tenure_months`, `first_due_date` nullable, `status` (active, closed, returned, cancelled), `closed_at`, `schedule_base` default 0
- A cash sale has `tenure_months` 0, no `first_due_date` and no interest.
- `unit_cost` is the cost of the unit at this sale. Correcting the purchase or an earlier cost corrects it here too.
- `sale_price` = `discount_amount` + `down_payment` + `principal`.
- Partial unique index on `cng_unit_id` `WHERE status IN ('active','closed')`: one unit cannot be sold twice.
- Old kisti customers (`is_opening`) come with the opening setup.

**contract_installments**: `contract_id`, `number`, `due_date`, `amount`
- No paid column. Paid status is calculated.

**contract_adjustments** (T): `contract_id`, `type` (waiver, charge), `amount`, `interest_part`, `loss_part`, `due_date` (charge only), `settlement_id` uuid nullable

**contract_reschedules** (T): `contract_id`, `months`, `first_due_date`, `dates` jsonb

**contract_returns** (T): `contract_id`, `agreed_value`, `refund`, `due_before`, `interest_before`

`unit_cost`, `interest_part`, `loss_part`, `due_before`, `interest_before`, `schedule_base`, `status`, `closed_at` and the installments are worked out by `ContractReplay`. Nothing else writes them.

## Parts
**parts**: `name`, `part_category_id`, `brand_id`, `unit_id`, `grade`, `size`, `sale_price`, `min_stock`, `qty_on_hand`, `stock_value`, `is_active`
- Check: `qty_on_hand >= 0 AND stock_value >= 0`. Low stock means `qty_on_hand <= min_stock`.

**part_sales** (T): `sale_no` unique, `customer_id` nullable, `discount_type` (flat, percent) nullable, `discount_value`, `discount_amount`, `total`, `paid_now`
- A customer is required when anything is left as baki.
- `paid_now` is the money taken with the sale, with its own payment lines.

**part_sale_items**: `part_sale_id`, `part_id`, `qty`, `unit_price`, `discount_type`, `discount_value`, `discount_amount`, `bill_discount_share`, `line_total`, `cost_total`
- One product once per bill.

**part_sale_waivers** (T): `part_sale_id`, `amount`

**part_returns** (T): `part_sale_id` nullable, `value`, `refund`
**part_return_items**: `part_return_id`, `part_id`, `qty`, `value`, `discount`, `cost`, `back_to_stock`

**part_adjustments** (T): `part_id`, `reason` (count, damage), `counted_qty` (count only), `qty_change`, `value_change`

`parts.qty_on_hand`, `parts.stock_value`, `part_sale_items.cost_total`, `part_return_items.cost` and `discount`, and the changes of a count or damage are worked out by `PartReplay`. Nothing else writes them.

## Customer payments
**customer_payments** (T): `operation_id` (one receipt for everything received in one tap), `contract_id` nullable, `part_sale_id` nullable, `amount`, `interest_part` default 0, `settlement_id` uuid nullable, `receipt_no` unique
- Check: exactly one of `contract_id`, `part_sale_id` is set: `num_nonnulls(contract_id, part_sale_id) = 1`
- The down payment is on the contract and money paid during a parts sale is on the sale, not here.

## Expenses
**expense_categories**: `name`, `account_id`, `is_active`

**recurring_expenses**: `name`, `expense_category_id`, `division`, `amount`, `staff_id` nullable, `day_of_month` (31 is the last day of a short month), `starts_on`, `ends_on` nullable (both the first day of a month)

**expenses** (T): `expense_category_id`, `division` (cng, parts, common), `period` date (first day of the month it is for), `amount`, `advance_used` default 0, `staff_id` nullable, `recurring_expense_id` nullable
- Partial unique index on (`recurring_expense_id`, `period`) `WHERE cancelled_at IS NULL`: no double salary or rent.
- `date` must fall inside the `period` month: the day written when it is in that month, otherwise the last day of the month.

**expense_payments** (T): `expense_id`, `amount`

**staff_advances** (T): `staff_id`, `amount`

## Loans taken
**loans**: `name`, `lender`, `kind` (term, cc, business, other), `date`, `approved_amount`, `interest_rate`, `reference`, `end_date` and `closed_at` (CC only), `note`, `deleted_at`, `created_by`. Only the first four are required. A deleted loan keeps its row, because its reversed entries stay in the books.

**loan_plans**: `loan_id`, `starts_on`, `principal`, `interest_rate`, `installments`, `installment_amount`, `every_months` (1, 3, 6, 12), `first_due_date`, `created_by`
- The newest plan counts. A change adds a new row; the rows of the schedule are calculated.

**loan_entries** (T): `loan_id`, `type` (taken, owed, repaid, interest, waived), `amount`, `principal`, `interest`
- Check: `amount > 0 AND amount = principal + interest`; taken and owed have no interest, added interest has no principal

What is owed, what is due and whether it is overdue is calculated.

## Money lent
`lending_collections.is_waived`: no money came, this part was let go. It has no interest and no payment lines.

**borrowers**: `name`, `phone` nullable, `note` nullable. Kept apart from customers.

**lendings** (T): `borrower_id`, `description` nullable, `amount`, `already_running` default false, `return_date` nullable, `interest_type` (none, fixed, percent), `interest_value` (what was typed), `interest` (in taka, what counts)
- Check: `amount > 0`, interest is not negative, and `return_date` is not before `date`

**lending_collections** (T): `lending_id`, `amount`, `principal`, `interest`
- Check: `amount > 0 AND amount = principal + interest`

What is still out, and whether it is overdue, is calculated.

## Settings
**settings**: `key` unique, `value` jsonb
- `interest_mode` = `per_year`, `parts_credit_allowed` = `true`, `shop_name`, `shop_phone`, `shop_address`

## Useful indexes
`journal_lines(account_id, journal_entry_id)`, `journal_entries(date)`, `customer_payments(contract_id)`, `contract_installments(contract_id, due_date)`, `contracts(customer_id, status)`, `expenses(period)`
