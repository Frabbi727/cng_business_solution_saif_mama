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

**journal_lines**: `journal_entry_id`, `account_id`, `debit` default 0, `credit` default 0, `division` (cng, parts, common). `customer_id`, `supplier_id` and `staff_id` (nullable) are added with those tables.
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
**purchases** (T): `supplier_id`, `division` (cng, parts), `invoice_no`, `goods_total`, `extra_cost`, `extra_money_account_id` nullable, `paid_now`, `money_account_id` nullable

**purchase_items** (parts only): `purchase_id`, `part_id`, `qty`, `line_total`, `extra_share`

**cng_units**: `purchase_id` nullable (opening stock), `brand`, `model`, `color`, `chassis_no` unique, `engine_no` unique, `purchase_price`, `total_cost`, `status` (in_stock, sold, cancelled)
- Make both unique indexes partial: `WHERE status <> 'cancelled'`.

**cng_unit_costs** (T): `cng_unit_id`, `name`, `amount`, `money_account_id`

**supplier_payments** (T): `supplier_id`, `money_account_id`, `amount`

## CNG sales and kisti
**contracts** (T): `contract_no` unique, `customer_id`, `cng_unit_id` nullable, `sale_price` nullable, `unit_cost` nullable, `down_payment`, `money_account_id` nullable, `principal`, `interest_rate` nullable, `interest_mode` (per_year, whole_contract, manual), `interest_total`, `tenure_months`, `status` (active, closed, returned, cancelled), `closed_at`, `schedule_base` default 0, `is_opening` default false
- `unit_cost` is a copy taken at sale, so later changes to the unit do not change old profit.
- `cng_unit_id`, `sale_price` and `unit_cost` may be null only when `is_opening` is true.
- Partial unique index on `cng_unit_id` `WHERE status IN ('active','closed')`: one unit cannot be sold twice.

**contract_installments**: `contract_id`, `number`, `due_date`, `amount`
- No paid column. Paid status is calculated.

**contract_adjustments** (T): `contract_id`, `type` (waiver, charge), `amount`, `interest_part`, `loss_part`, `settlement_id` uuid nullable

**contract_returns** (T): `contract_id`, `agreed_value`, `refund`, `money_account_id` nullable, `due_before`, `interest_before`, `unit_cost_before`

## Parts
**parts**: `name`, `category`, `brand`, `grade`, `size`, `unit`, `sale_price`, `min_stock`, `qty_on_hand`, `stock_value`, `is_active`
- Check: `qty_on_hand >= 0 AND stock_value >= 0`

**part_sales** (T): `customer_id` nullable, `total`, `is_opening` default false
- A customer is required when anything is left as baki.

**part_sale_items**: `part_sale_id`, `part_id`, `qty`, `unit_price`, `line_total`, `cost_total`

**part_sale_waivers** (T): `part_sale_id`, `amount`

**part_adjustments** (T): `part_id`, `qty_change`, `value_change`, `reason` (damage, count, opening)

## Customer payments
**customer_payments** (T): `customer_id` nullable, `contract_id` nullable, `part_sale_id` nullable, `money_account_id`, `amount`, `interest_part` default 0, `settlement_id` uuid nullable, `receipt_no` unique
- Check: exactly one of `contract_id`, `part_sale_id` is set: `num_nonnulls(contract_id, part_sale_id) = 1`
- The down payment is on the contract, not here. Money paid during a parts sale is here.

## Expenses
**expense_categories**: `name`, `account_id`, `is_active`

**recurring_expenses**: `name`, `expense_category_id`, `division`, `amount`, `staff_id` nullable, `day_of_month`, `starts_on`, `ends_on` nullable

**expenses** (T): `expense_category_id`, `division` (cng, parts, common), `period` date (first day of the month it is for), `amount`, `advance_used` default 0, `staff_id` nullable, `recurring_expense_id` nullable
- Partial unique index on (`recurring_expense_id`, `period`) `WHERE cancelled_at IS NULL`: no double salary or rent.
- `date` must fall inside the `period` month.

**expense_payments** (T): `expense_id`, `money_account_id`, `amount`

**staff_advances** (T): `staff_id`, `money_account_id`, `amount`

## Settings
**settings**: `key` unique, `value` jsonb
- `interest_mode` = `per_year`, `parts_credit_allowed` = `true`, `shop_name`, `shop_phone`, `shop_address`

## Useful indexes
`journal_lines(account_id, journal_entry_id)`, `journal_entries(date)`, `customer_payments(contract_id)`, `contract_installments(contract_id, due_date)`, `contracts(customer_id, status)`, `expenses(period)`
