# Loans taken, money lent, and account balances: design

Status: waiting for the owner's approval.

Marks: **[Decided]** the owner said it. **[Call]** the designer's choice, open to correction.

## 1. Intent

The owner borrows for the business (CC, term loans, private lenders) and sometimes lends money out. Today neither has a place in the app, so what is owed, what is due next and who must pay back is not in the books. The owner also picks Cash, Bank or bKash without seeing what is in it, and makes mistakes.

Success: the owner sees every loan and every borrower at a glance, saves a payment in under a minute, and the balance sheet, profit and money accounts stay right without knowing any accounting.

## 2. Goals, non-goals, anti-goals

**Goals [Decided]**
- Many loans at once, each with its balance, schedule, history, partial and early payments.
- CC loans without a forced installment plan.
- Many borrowers, many lendings each, partial and full returns, overdue ones shown.
- Principal and interest always apart. Principal never touches profit.
- The balance of an account wherever the owner picks one, and what it will be afterwards.
- Everything through the existing ledger, with the existing corrections and activity log.

**Non-goals [Call]**
- Interest building up day by day. It is booked when the bank adds it or when money moves, as kisti interest is.
- Writing off lent money that never comes back. This is a new business rule; it stays visible as overdue until the owner decides one.
- Guarantors, collateral, documents, reminders by SMS, more than one currency.
- Changing CNG kisti, customer dues or supplier dues in any way.

**Anti-goals**
- A second way to write to the books.
- An installment saved whole as an expense, or lent money returned saved as income.
- Entry forms and long histories crowded on one page.

## 3. Approaches

| Approach | Trade-off |
|---|---|
| **1. A record for each loan and lending, on the same ledger (picked by the owner)** | Own schedule, history and balance for each, checked against the books every night. Most work. |
| 2. A ledger account for each loan and borrower | Each is on the balance sheet by name, but the books fill with accounts and loan records are still needed. |
| 3. New kinds in Owner Money | Quick, but no installments, no overdue, no borrower pages. |

**The bank says how much of a payment is interest [Decided].** The app suggests a split and the owner types the bank's figure over it. What is typed is the truth.

## 4. Rules that stay as they are

- Going below zero warns and asks again. It never blocks, because an entry may simply be missing. The request allows this where existing rules do.
- Only the owner corrects or deletes, with a reason, after a preview. The old entry is reversed on its own date and both stay in the books.
- One request id per save, so a double tap saves once.
- Everything here is for the owner only. A salesman neither sees nor opens it.

## 5. Accounting

New fixed accounts:

| Code | Name | Type |
|---|---|---|
| 1400 | Money lent | asset |
| 2300 | Loans taken | liability |
| 4120 | Interest from lending | income |
| 6930 | Loan interest | expense |

Lending interest is not account 4100, which is CNG kisti interest and belongs to CNG profit. Everything here is division `common`.

| Event | Debit | Credit |
|---|---|---|
| Loan money comes in | Money account | 2300 |
| A loan that was already running | 3000 Owner capital | 2300 |
| Repayment | 2300: principal; 6930: interest | Money account: both together |
| Bank adds interest to what is owed | 6930 | 2300 |
| Lend money | 1400 | Money account |
| A lending that was already running | 1400 | 3000 Owner capital |
| Money comes back | Money account: both together | 1400: principal; 4120: interest |

- "Already running" moves no cash and makes no profit or loss. The other side is owner capital, as `documents/04-accounting.md` says for opening balances.
- `journal_lines` gets `loan_id` and `borrower_id`. A line on 2300 must name its loan and a line on 1400 its borrower, as customer dues must name the customer.
- 6930 is a fixed account, not an expense name the owner can pick, so nobody can post to it by hand. Expense totals on Home, the daily cost and the Expenses report must include it. **[Call]**
- When the lender pays a supplier directly, enter the loan into a money account and then pay the supplier from it on the same day. **[Call]**
- A processing fee the bank keeps is entered as a normal expense under Bank charge. The loan is still the full amount owed. **[Call]**

**Refused**
- A payment whose principal and interest do not add up to the amount.
- More principal repaid than was owed on any day, also after a correction or deletion elsewhere. The same for lent money coming back.
- Dates in the future, or before the loan or lending began.

**Warned, then allowed**
- The same amount on the same loan or lending on the same day, naming the one already saved.
- An account going below zero. Taking more than the approved amount. A day already closed.

**The nightly check** also confirms: for each loan, what its records say is owed equals 2300; for each borrower, what the lendings say is owed equals 1400.

**Worked example, to be a test**
1. Term loan 10,00,000 into the bank. Repay 47,000, of which 9,000 is interest. Owed 9,62,000. Bank +9,53,000. Profit −9,000.
2. CC: take 5,00,000, pay back 2,00,000, bank adds 12,400. Owed 3,12,400. Profit −12,400.
3. Lend 50,000 from cash with 5,000 interest agreed. 22,000 comes back: 20,000 principal, 2,000 interest. Still out 30,000. Profit +2,000.
4. Pay the CC of 2 off in full with 3,12,400 and 0 interest. Owed 0. Profit still −12,400, not −24,800.
5. Delete the repayment of 1: owed 10,00,000 and profit as if it never happened.

## 6. Loans taken

**A loan**: name, lender, kind (CC, term, business, other), approved amount, interest rate a year, start date, installment plan, account or reference number, end date (CC), note. Required: name, lender, kind, start date, and either the amount received or what is still owed now. The rest is optional. **[Call]**

- Adding a loan asks: "Is the money coming in now, or is this loan already running?" The first saves the loan and the money together. The second asks what is still owed today.
- More money can be taken later on any loan. For CC that is the normal use.
- The lender is typed text, not a list to manage. **[Call]**
- Name, note, reference, rate and approved amount can be edited any time; the change is in the activity log. A loan can be deleted only while it has no standing entries.

**What happens on a loan** is one table with kinds: money taken, already owed, repaid, interest added. Each row is a document with its own correction page, like supplier payments. All sums are calculated from it, never stored.

**The plan** has the number of installments, the amount of each, how often (every 1, 3, 6 or 12 months) and the first date. All four or none.
- With a rate, interest of each row = what is left × rate ÷ 12 × months between, and the rest is principal. The last row clears the loan. An amount too small to cover the interest is refused with a message.
- Without a rate, interest = all installments together less the principal, spread evenly.
- One installment with no amount means everything is due on that day. This suits a private lender.
- Money paid covers the oldest row first, by the total, as kisti does. A bigger payment covers the next rows too. So a row is paid, part paid, upcoming or overdue.
- The plan is what the bank promised; the amount owed always comes from the books. Paid principal can differ from the planned principal because the bank's figure wins.
- **Change the plan** starts a new one from what is owed now, after extra principal is paid or more money is taken. Payments dated from the new plan's first day count for it; that day is after the last payment. The old plan stays in the history. If what is owed later no longer fits the plan, the page says so and offers this button.

**Suggested split** when saving a payment: go through the unpaid rows, oldest first, as far as the amount reaches. In each row the interest not yet paid comes first, then principal. Rows whose due date is still to come beyond the next one suggest no interest, because paying early is paying principal. For a loan without a plan, interest is empty and must be typed, 0 allowed.

**Interest is never counted twice.** Interest the bank has added is already an expense and is part of what is owed, so paying it back is principal. When a CC or a loan without installments has any "bank added interest", the payment page suggests 0 interest and says why: "The bank's interest is already in what you owe." A loan with installments keeps suggesting the interest of its installments, so one late charge does not hide later interest **[Decided]**.

**A loan that was already running** takes a plan of only the installments still to come, from what is owed now. Its "repaid" and "interest" figures start at zero on the day it was entered, and the page says so.

**State**
- Completed: nothing owed. No row is overdue any more, even if the plan has rows left.
- Overdue: a row, or the end date of a CC, has passed and money is still owed.
- A CC at zero stays active, because it can be used again, until the owner presses Close. It can be opened again.

**A CC loan** has no schedule tab. It shows the limit, what is owed, what can still be taken, and buttons Take money, Pay back, Bank added interest.

## 7. Money lent

**Borrower**: name, optional phone, note. Its own list, not the customers, so a private loan never mixes with shop dues. **[Call]** The add page searches borrowers first and offers a new one.

**A lending**: borrower, what for, amount, date, expected return date (optional), interest none, fixed taka or percent, money accounts, note. Percent is of the whole amount, once, not per year; the taka figure is shown and is what counts. **[Call]** "Already running" works as for loans, with what is still owed.

**Money back**: choose the lending, amount, date, accounts, principal and interest, note. Suggested interest is in proportion, as kisti does: amount × interest left ÷ all that is left; the last payment takes the rest. The owner can type over it.

- Interest agreed is only an expectation. It is income when it is received.
- Returned: all principal is back. Interest that was agreed but never came is shown as "not received" and can still be entered later.
- Overdue: the expected date has passed and principal is still out. No date means never overdue.

## 8. Balance wherever an account is picked

- For the owner every account choice reads "Cash (৳85,000)". A salesman sees the names only, and the balances are not in the page source. **[Call]**, because the approved rules hide cash totals from them.
- Under the choice, one quiet line as the amount is typed: `Now ৳50,000 → after ৳35,000`. Coming in, it goes up. With several accounts, one line for each.
- Below zero the line turns red and says so. Saving then goes through the existing question.
- This lives in the shared `x-payment-lines`, so buying, supplier, expense, staff, return, loan and lending pages all get it. Owner Money, Move Money and the two sell pages have their own choices and get the same line.
- When correcting an old entry its money is already in the balance, so only the balance is shown. The correction preview shows before and after, as now.
- The app has no pending or reserved money, so the balance and the available balance are the same figure. It is what all saved entries add up to now, also when the entry has an older date.

## 9. Screens

A new menu group **Loans** with Loans taken and Money lent. Cash and bank stays under Money, where the owner already knows it. **[Call]** Addresses: `/loans/taken/...` and `/loans/lent/...`.

Pages reuse `x-record`, `x-tabs`, `x-figures`, `x-list-table`, `x-review-dialog` and the correction page. Entry pages hold only the form.

```
Loans taken                                          [+ Add a loan]
Owed now ৳12,74,400   Each month ৳47,000   Overdue ৳0
Next: BRAC term loan, 05/01/2027, ৳47,000            [Pay]
[Active] [Completed]
BRAC term loan     BRAC Bank    Owed ৳9,62,000   05/01  ৳47,000   Active
City CC            City Bank    Owed ৳3,12,400   limit ৳20,00,000 Active
```
```
BRAC term loan   Active                 [Pay installment] [More]
Approved 10,00,000  Taken 10,00,000  Principal repaid 38,000
Interest 9,000  Owed 9,62,000  Installments left 23
[Schedule] [History] [Details]
```
```
Money lent                                           [+ Lend money]
Still out ৳30,000   Lent ৳50,000   Back ৳20,000   Overdue ৳0
Rahim     1 lending     ৳30,000     due 15/01        [Money back]
```

- "Each month" adds the installments of active plans, each divided by its months.
- A borrower's page has their figures, a tab of lendings and a tab of everything received.
- Every save shows the review first: what it is, From → To, amount, principal and interest, what is owed before and after, and each account now and after.
- Words are plain, in Bangla and English: "Owed", "Money back", never liability or receivable.

**Home**: beside customer dues and supplier dues, "Loans we owe" and "Money lent", each only when there is any. To do today counts installments and returns that are due or overdue.

## 10. Reports

| Report | Shows |
|---|---|
| Loans owed | Now: each loan, taken, repaid, owed, next date, overdue |
| Loan payments | Period: date, loan, principal, interest, account |
| Loan interest | Period: by loan, paid and added by the bank |
| Money lent | Now: each lending, lent, back, still out, due, overdue |
| Money back | Period: date, borrower, principal, interest, account |
| Interest from lending | Period: by borrower |

All use the existing report page with its print, Excel file and totals. Profit, Cash, Trial balance and Balance sheet pick up the new accounts by themselves; tests confirm it. The Cash report is the cash flow report. The Journal gets a choice of account, which makes it the general ledger of any account. **[Call]**

## 11. Order of work

Each part ends with all tests passing and can be used alone.
1. Balances wherever an account is picked.
2. Money lent, its reports and Home figures.
3. Loans taken, its reports and Home figures.

## 12. Tests

The worked example; wrong splits; repaying more than owed on any day; correcting and deleting each kind; a double tap; a repeated payment warning; the schedule with and without a rate, part paid, paid ahead and after a new plan; month ends (31 January plus one month); CC at zero and over its limit; overdue on and after the day; a salesman refused, and no balances in a salesman's page; both languages; the nightly check finding a planted difference; existing tests unchanged.

## 13. Left to the builder

Table and class names, the split into migrations and actions, exact wording, and spacing. The new migration must add the accounts to a shop that is already running as well as to a new one, and widen the operation type check. `documents/03`, `04` and `05` are updated in the same change as the code.
