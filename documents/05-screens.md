# 05. Screens

Built for a phone first. Large buttons, few fields, today's date already filled. Labels are in simple Bangla; the names below are Banglish so they are easy to match.

## Choosing a money account
Everywhere an account is picked, the owner sees its balance beside its name, and one line under it with what it holds now and after the entry. It turns red below zero; saving then asks again, as always. A correction shows the balance only, because the old entry is already counted. A salesman sees only the names.

## Menu
Home, CNG, Parts, Customer, Supplier, Dhar, Khoroch, Report, Settings

## Home
- Six buttons, owner only: Kinlam, Bechlam, Taka pelam, Taka dilam, Khoroch, Malik nilo. Kinlam and Bechlam each ask CNG or Parts.
- Today: CNG sales, parts sales, money received, money spent
- Cash in hand and bank
- Customer baki, supplier dena, and loans we owe and money lent when there are any
- Loan payments due today or overdue
- Lent money that is due back today or overdue
- Kisti due today and overdue, with a call button
- Owner only: this month's real profit, and the shop's daily cost (this month's common expenses ÷ days in the month)
- Reminder if fixed expenses for this month are not entered yet
- Products running out, and what was sold below cost

A salesman sees only the kisti due today and overdue.

## Kinlam
Choose CNG or Parts.
- CNG: supplier, invoice, then one row per unit (brand, model, chassis, engine, price), transport and other cost, paid now
- Parts: supplier, product, qty, price, extra cost, paid now

## Bechlam: CNG
1. Pick a unit by chassis number or model. Owner sees its cost.
2. Pick or add a customer.
3. Price, down payment, months, interest rate. Show at once: baki, interest (editable), total payable, monthly kisti, first date (editable).
4. Save, then print the contract and schedule.

Price = down payment means a cash sale. Hide the kisti fields.

Two buttons fill in the first kisti: "This month" (last day of the month) and "Next month" (same day). It can also be typed.

A salesman cannot see or change the interest rate. The owner can change the rate or type the interest.

## Bechlam: Parts
Search a product, qty, price (editable), received amount. Ask for a customer only if some baki remains. Discount per product and on the whole bill. Then print the bill.

## Parts stock
Products with stock and low stock. The owner also sees cost and value, and has: Mal ferot (with or without the bill, with a slip to print) and Stock guna (count or damage).

## Taka pelam
Search a customer. Show every open contract and parts baki, each with overdue amount and an amount box. Save, then print or share the receipt.

## Customer page
Total baki, all contracts, parts baki, full payment history.

## Contract page
Top: vehicle, total payable, received, maf, **baki**. Below: schedule with paid, part paid, overdue. Then history.

Everything on it can be opened from here, corrected or deleted by the owner.

Buttons: Taka pelam, **Settle**, Maf, Date bodlao, Late fee, CNG ferot, Print

**Settle box**
```
Baki              3,20,000
Ekhon dilo       [3,00,000]
Maf                 20,000   (calculated)
Karon            [        ]
Interest theke 20,000 | Loss 0
[ Settle kore bondho korun ]
```

## Khoroch
- This month's fixed list: each has **Dilam** and **Baki thaklo**
- New expense: name, amount, for (CNG, Parts, Common; default Common), month, paid or unpaid
- Staff: give advance; salary shows salary − advance = to pay now
- Unpaid bills list with a pay button
- All expenses, filtered by date, name and division
- Staff page: open advance and full history

## Loans taken (owner only)
- Overview: owed now, each month, overdue, and the next payment with a Pay button. Tabs for active and completed loans.
- Add a loan: name, lender, kind, and whether the money comes in now or the loan was already running. Installments are optional; a CC has none.
- Loan page: figures, then tabs for the schedule, everything that happened, and the details with older plans.
- Pay back, Take money and Bank added interest each have their own page. The next installment and its split are filled in and can be changed.
- Lender waived the rest, and Waive the rest on a lending, have their own page. They move no money.
- Change the plan starts new installments from what is owed now.

## Money lent (owner only)
- Overview: still out, overdue, lent, came back, interest received. One row for each borrower, the most urgent first.
- Lend money: choose a borrower or add a new one, amount, account, expected return date and interest if agreed. "Lent before using this app" moves no cash.
- Money back: choose which money came back and type the amount. The split between lent money and interest is suggested and can be changed.
- Borrower page: one tab with every lending, one with all money back. Each entry opens its correction page.

## Taka dilam
Choose a supplier (shows dena) or an unpaid bill.

## Report (owner only)
1. **Lav**: CNG, parts, common expenses, real profit, by month or date range
2. **Cash**: opening, in, out, closing, for each money account
3. **Baki**: by customer, with overdue
4. **Dena**: by supplier, and unpaid bills
5. **Stock**: CNG units with cost; parts with qty, value and low stock
6. **Khoroch**: by category
7. **CNG lav**: profit per vehicle, for CNGs sold on the chosen days, with everything earned on them up to now. It can differ from Lav, which counts interest and maf on the day they happened.
8. **Money lent**: each lending with money still out, its due date and what is overdue
9. **Lent money back**: each payment, with principal, interest and account
10. **Interest from lending**: by borrower
11. **Loans owed**: each loan, taken, repaid, owed, next date and overdue
12. **Loan payments**: each payment, with principal, interest and account
13. **Loan interest**: by loan, paid and added by the bank

The journal can show one account, which makes it that account's ledger.

Baki, dena, stock, loans owed and money lent always show today. The other reports use the shared date filter. Every report can be printed or taken as an Excel file, with every row. A print holds up to 20,000 rows; for more, choose fewer days or take the Excel file. Each print and export is written in the activity log.

Accountant page, kept apart in Settings: trial balance, balance sheet, journal list, Excel export.

## Settings
Shop details, money accounts, interest mode, parts baki on or off, expense names, fixed expenses, staff, users, opening balances, daily cash count (counted amount against app amount; the difference is saved as cash short or over).

## UI rules
- Before saving anything that moves money, show one clear summary line.
- Every transaction page has "Batil" (cancel), owner only, with a required reason.
- Cancelled rows stay visible in history, struck through.
- Errors say what to do. Example: "Stock-e ache 5 ta, 8 ta becha jabe na."
