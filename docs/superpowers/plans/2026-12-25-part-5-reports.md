# Part 5: Home and reports

**Goal:** the owner sees true profit, cash, baki, dena and stock for any period, and can print or export it.

**Scope:** Step 10 only. The design groups opening balances, Excel import and backup into this part too; I suggest they follow as Part 6, because the import needs a sample export from the old software.

## Rules for every report
- Owner only: pages, prints and Excel files. A salesman is refused everywhere.
- Money totals come from the books, through `ReportService`. No new stored totals.
- Shared date filter, 25 rows a page. Totals, print and Excel cover every filtered row, not just the page shown.
- Bangla and English, phone first. No accounting words outside the accountant pages.

## Tasks (tests first, one commit each)
1. **Lav:** CNG profit, parts profit, common expenses and real profit, by month or own dates.
2. **Home:** add this month's real profit and the daily shop cost (common expenses ÷ days in the month). Check the page against the design and add the six big buttons if missing.
3. **Cash:** opening, in, out and closing for each money account, linked to its statement.
4. **Baki and dena:** by customer with the overdue part; by supplier, plus unpaid bills.
5. **Stock:** CNGs with cost; parts with quantity, value and low stock.
6. **Khoroch and CNG lav:** expenses by name and division; profit per vehicle, including interest, maf, late fees and returns.
7. **Accountant pages, in Settings:** trial balance, balance sheet and journal list.
8. **Print and Excel** for all of the above.
9. **Finish:** update `documents/`, run the full suite, check in the browser (both roles and languages, phone and desktop), then one independent review.

## How we know it is right
- The worked example shows CNG profit 60,000, parts profit 6,000, common expenses 31,000 and real profit 35,000.
- Report, print and Excel totals are equal, and the balance sheet balances after random entries and corrections.
- Reports stay fast with several years of data.

## Choices for you
- **Excel library:** I suggest adding `openspout/openspout`, which writes large files with little memory. It is a new dependency, so it needs your yes.
- **Baki, dena and stock** show the position today, not on a past date. Past dates can come later.
- **CNG lav** lists vehicles by sale date and shows profit earned so far, so its total can differ from Lav for the same dates: interest counts when it is received.
- **Still to confirm with the owner:** the three defaults in `documents/01-business.md`, since they can change profit figures.
