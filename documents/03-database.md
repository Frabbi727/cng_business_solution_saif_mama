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

**journal_entries**: `date`, `event` (e.g. `cng_sale`), `source_type`, `source_id`, `reverses_id` nullable unique → journal_entries, `request_id` uuid unique, `note`, `created_by`

**journal_lines**: `journal_entry_id`, `account_id`, `debit` default 0, `credit` default 0, `division` (cng, parts, common), `customer_id`, `supplier_id`, `staff_id` (nullable)
- Check: `(debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)`

Balance trigger, checked at commit:
```sql
CREATE FUNCTION check_journal_balance() RETURNS trigger AS $$
DECLARE
  entry_id bigint := COALESCE(NEW.journal_entry_id, OLD.journal_entry_id);
BEGIN
  IF (SELECT COALESCE(SUM(debit), 0) <> COALESCE(SUM(credit), 0)
      FROM journal_lines WHERE journal_entry_id = entry_id) THEN
    RAISE EXCEPTION 'Journal entry % is not balanced', entry_id;
  END IF;
  RETURN NULL;
END;
$$ LANGUAGE plpgsql;

CREATE CONSTRAINT TRIGGER journal_balance
AFTER INSERT OR UPDATE OR DELETE ON journal_lines
DEFERRABLE INITIALLY DEFERRED
FOR EACH ROW EXECUTE FUNCTION check_journal_balance();
```

## Money and people
**money_accounts**: `name` (Cash, Bank, bKash), `account_id` unique, `is_active`

**money_entries** (T): `type` (owner_in, owner_out, transfer, deposit_paid, deposit_back, cash_short, cash_over), `money_account_id`, `to_money_account_id` nullable (transfer only), `amount`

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
