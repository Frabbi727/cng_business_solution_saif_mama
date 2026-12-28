# 04. Accounting

The owner never sees this. The agent must follow it exactly.

## Accounts
| Code | Name | Type |
|---|---|---|
| 1000+ | Cash, Bank, bKash (one per money account) | asset |
| 1100 | Customer baki | asset |
| 1200 | CNG stock | asset |
| 1210 | Parts stock | asset |
| 1300 | Staff advance | asset |
| 1310 | Security deposit | asset |
| 1400 | Money lent | asset |
| 2000 | Supplier dena | liability |
| 2100 | Interest not yet earned | liability |
| 2200 | Unpaid bills | liability |
| 2300 | Loans taken | liability |
| 3000 | Owner capital | equity |
| 3100 | Owner drawings | equity |
| 4000 | CNG sales | income |
| 4010 | Parts sales | income |
| 4100 | Interest income | income |
| 4120 | Interest from lending | income |
| 4200 | Late fee and other income | income |
| 5000 | CNG cost of sales | expense |
| 5010 | Parts cost of sales | expense |
| 6000+ | Shop expenses (one per category) | expense |
| 6900 | Settlement loss (waived) | expense |
| 6910 | Stock loss | expense |
| 6920 | Cash short or over | expense |
| 6930 | Loan interest | expense |

## Entries
Skip any line whose amount is zero.

| Event | Debit | Credit |
|---|---|---|
| Buy CNG or parts | Stock: goods + extra | Supplier dena: goods − paid now; Cash: paid now + extra |
| Extra cost on an unsold unit | CNG stock | Cash |
| Pay supplier | Supplier dena | Cash |
| Sell CNG | Cash: down payment; Customer baki: principal + interest; Discount given; CNG cost of sales | CNG sales: full price; Interest not yet earned: interest; CNG stock: cost |
| Receive kisti | Cash: amount; Interest not yet earned: interest part | Customer baki: amount; Interest income: interest part |
| Waiver on a contract | Interest not yet earned: interest part; Settlement loss: the rest | Customer baki: amount |
| Late fee | Customer baki | Late fee income |
| Sell parts | Cash: paid now; Customer baki: the rest; Discount given; Parts cost of sales | Parts sales: full price; Parts stock: cost |
| Receive parts baki later | Cash | Customer baki |
| Parts come back | Parts sales: value + its discount; Customer baki: refund; Parts stock: cost, if it goes back into stock | Discount given: its discount; Customer baki: value; Cash: refund; Parts cost of sales: cost |
| Waiver on a parts sale | Settlement loss (parts) | Customer baki |
| Stock damage or shortage | Stock loss | Parts stock |
| Extra stock found | Parts stock | Stock loss |
| Expense | Expense: full amount | Staff advance: advance used; Unpaid bills: the rest |
| Pay expense (also when paid at once) | Unpaid bills | Cash |
| Staff advance | Staff advance | Cash |
| Take loan money | Cash | Loans taken |
| A loan already running before the app | Owner capital | Loans taken |
| Pay back a loan | Loans taken: principal; Loan interest: interest | Cash: amount |
| Lender waives a part of a loan | Loans taken | Other income |
| Bank adds interest to a loan | Loan interest | Loans taken |
| Lend money | Money lent | Cash |
| Money that was already lent before the app | Money lent | Owner capital |
| Lent money comes back | Cash: amount | Money lent: principal; Interest from lending: interest |
| Let go of lent money | Settlement loss | Money lent |
| Owner takes money | Owner drawings | Cash |
| Owner puts money in | Cash | Owner capital |
| Transfer between money accounts | Receiving account: amount; Bank charge: fee | Giving account: amount + fee |
| Other income | Cash | Late fee and other income |
| Security deposit paid / returned | Deposit / Cash | Cash / Deposit |
| Cash short / over | Cash short or over / Cash | Cash / Cash short or over |

An expense is first posted as unpaid, then its payment is posted. That means one path for paid, part paid and unpaid.

## Contract maths
Leave cancelled rows out of every sum.
```
due                = principal + interest_total + charges − payments − waivers
interest_remaining = interest_total − payments.interest_part − waivers.interest_part
```
**Suggested interest**
- per_year: principal × rate% × tenure_months ÷ 12
- whole_contract: principal × rate%
- Whatever amount the owner finally saves is the truth.

**Payment split**: `interest_part = round(amount × interest_remaining ÷ due, 2)`. If the payment clears the due, take all of `interest_remaining`.

**Maf split**: `interest_part = min(amount, interest_remaining)`; `loss_part = amount − interest_part`.

**Settle** (received R, due D): post maf of D − R **first**, then the payment of R. Both share one `settlement_id`. Close the contract. R may be 0.

A contract closes by itself when due reaches 0, and opens again if a cancellation makes due more than 0.

**Schedule**: equal kisti rounded down to whole taka; the last one takes the difference. The rows must add up to the due.
- Credits = payments + waivers − `schedule_base`. They cover the oldest kisti first. A kisti is overdue if its date has passed and it is not fully covered.
- Reschedule: replace all rows with new rows for the current due, and set `schedule_base` to payments + waivers so far.
- A late fee adds one row with its own due date.
- Correcting something older than a reschedule spreads the new due over the same dates again. If nothing is owed by then, the correction is refused until the reschedule is deleted.
- First kisti: from the day of the sale up to 12 months later. 1 to 120 months.
- A salesman's interest always follows the settings. When the settings say it is typed by hand, only the owner can sell on kisti.

## Customer returns a CNG
Due D, remaining interest I, agreed value V, refund to customer F.
- Loss = D + F − I − V.
- Debit CNG stock V, Interest not yet earned I, Settlement loss (if loss is positive).
- Credit Customer baki D, Cash F, Late fee and other income (if loss is negative, its positive amount).
- Contract becomes `returned`. The unit goes back to `in_stock` with `total_cost` = V.

## Parts cost
- Buying: add qty and value (including the share of extra cost, split by line value).
- Selling: `cost = round(stock_value × qty ÷ qty_on_hand, 2)`. If selling the last of it, cost = all of `stock_value`.
- A return gives back the cost and the discount of its own sale, in proportion. All returns together give back exactly the whole. Without a bill it comes in at the average cost.
- Damage and a count below the stock go out at the average cost. Stock found comes in at it. When nothing is left, the last average cost counts.
- A sale or damage found later can be entered on its own day, also before a count. A later count then loses that much less. Below cost is judged by the cost on that day.
- `PartReplay` goes through everything of a product by day, and within a day in the order it was first entered. Correcting an old purchase therefore corrects every later cost.
- A return without a name has no baki, so its value goes straight back in money.
- CNG extra cost is split equally between units; the owner can change the split. The last unit takes the rounding difference.

## Loans taken
- The principal never touches profit. Interest is an expense on the day it is paid or the bank adds it, and never twice: paying back added interest is principal.
- What the bank says is the truth. The app only suggests a split. Principal + interest must equal the amount.
- More principal than was owed at the end of any day is refused, also when it comes from a correction or deletion.
- Schedule with a rate: interest of a row = what is left × rate ÷ 12 × months between. A one-time repayment that is not whole months counts days ÷ 365. Without a rate the interest is spread evenly. The last row clears the loan.
- Payments cover the oldest row first, by their total. Suggested interest: the interest still open in each row, up to the next one to come. Beyond that everything is principal, up to what is owed; the app never calls the rest interest.
- After the bank added interest, a CC or a loan without installments suggests 0 interest. A loan with installments keeps suggesting theirs.
- A new plan starts from what is owed, today or the day after the last payment. Payments from that day on count for it.
- The plan "does not fit" when less is owed than planned by a tenth of an installment or more. More owed than planned: the same tenth with a rate; without a rate, when the installments left cannot pay it.
- Never asks for more than what is owed plus the open interest of the rows that are due.
- Overdue: a row or the end date of a CC has passed and money is owed. Completed: nothing is owed. A CC at zero stays active until it is closed.
- Everything here has division `common`.
- Waived by the lender: owed falls, no money moves, and it is other income. It does not cover installments, so a part waived makes the plan no longer fit.

## Money lent
- Waived: no money moves and the part is a loss. Never more than is left. When the rest is waived, agreed interest is no longer expected. If the money comes after all, delete or correct the waiver first.
- The principal never touches profit. Interest is income on the day it is received; the agreed interest is only an expectation and is not posted.
- A percentage is of the whole amount, once, not for each year.
- Suggested split of a payment: interest = amount × interest left ÷ (principal left + interest left). The last payment takes all that is left, and the app never calls more than that interest. The owner can type over it, but principal + interest must equal the amount.
- More principal than is still out is refused, also when it comes from a correction. Interest above what was agreed is allowed.
- Overdue means the expected date has passed and principal is still out. Without a date it is never overdue.
- A lending cannot be deleted while money back on it stands.
- Everything here has division `common`.

## Correcting and deleting
Section 11 of the design is the rule. In short:
- Only the owner corrects or deletes, always with a reason, after a preview of what changes.
- The wrong entry is reversed on its **original date** (debit and credit swapped, `reverses_id` set) and the right one is posted. The books are then as if it had been entered right the first time.
- A deleted row stays in its table, marked cancelled, and counts nowhere.
- Every business row implements `HasEntries` and says which entries it should have. `LedgerService::sync` posts only the difference.
- `CorrectionService` runs the same work for the preview and for the save. It refuses to save if anything changed since the preview, or if `accounts:check` would fail.

## Day close
- `expected` = the account's balance at the end of the day, without that day's own difference. `difference` = counted − expected, posted to 6920.
- A correction on or before a closed day recalculates the closes from that date on. The counted amount never changes, so an entry missed before the count reduces the difference and is not counted twice.

## Opening balances
Entered once, on the start date, as one entry. Debit cash, stock, customer baki, staff advance and deposit. Credit supplier dena, unpaid bills and interest not yet earned. The difference goes to owner capital.
- Old kisti customers become contracts with `is_opening` true, using today's remaining principal and interest. No sale or profit is posted.
- Old parts baki becomes a `part_sales` row with `is_opening` true and no items.

## Reports from journal lines
- Profit for a period = income − expense accounts, grouped by `division`.
- Use division `cng` for contracts, interest and CNG maf; `parts` for parts; the chosen division for expenses.
- Cash = balance of each money account.

## `accounts:check` must confirm
1. Every entry balances.
2. Sum of contract and parts-sale due = account 1100, in total and for each customer.
3. Sum of `total_cost` of in-stock units = account 1200.
4. Sum of `parts.stock_value` = account 1210.
5. Sum of `interest_remaining` = account 2100. A returned contract counts as zero in checks 2 and 5.
6. Sum of unpaid expenses = account 2200.
7. Assets = liabilities + equity + profit.
8. Going through every CNG, contract and product again changes nothing.
9. Advance given less advance used = account 1300, for each member of staff.
10. Money lent less principal back and waived = account 1400, for each borrower.
11. What the entries of a loan say is owed = account 2300, for each loan.

After each correction only the entries, day closes, customers, staff, borrowers and loans it touched are checked. Everything is checked nightly and on the owner's first visit of the day.

## Golden scenario
Keep this as one automated test. All amounts in taka.

| # | Event | Cash after |
|---|---|---|
| 1 | Opening cash 10,00,000 | 10,00,000 |
| 2 | Buy a CNG for 4,40,000, pay 3,00,000 now, transport 10,000 cash. Unit cost 4,50,000 | 6,90,000 |
| 3 | Sell it for 5,00,000, down 2,00,000, interest 30,000, 12 months. Baki 3,30,000, kisti 27,500 | 8,90,000 |
| 4 | Receive 27,500. Interest part 2,500 | 9,17,500 |
| 5 | Settle: baki 3,02,500, receive 2,82,500, maf 20,000. Interest part 7,500, loss 0 | 12,00,000 |
| 6 | Buy 100 bottles of mobil at 500, cash | 11,50,000 |
| 7 | Sell 40 at 650 = 26,000, receive 20,000, baki 6,000 | 11,70,000 |
| 8 | Rent 15,000 paid | 11,55,000 |
| 9 | Staff advance 3,000 | 11,52,000 |
| 10 | Salary 12,000: advance used 3,000, cash 9,000 | 11,43,000 |
| 11 | Electricity bill 4,000, unpaid | 11,43,000 |
| 12 | Owner takes 10,000 | 11,33,000 |

Expected result:
- CNG profit 60,000 (50,000 + interest 10,000); parts profit 6,000; common expenses 31,000; **real profit 35,000**
- Customer baki 6,000; parts stock 30,000; supplier dena 1,40,000; unpaid bills 4,000; interest not yet earned 0
- Assets 11,69,000 = liabilities 1,44,000 + equity 10,25,000
