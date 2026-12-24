# 06. Build steps

Give the agent one prompt at a time. Try the result by hand, commit to git, then go to the next.

Start every new agent session with:
> Read CLAUDE.md and the docs it names. Tell me which step in documents/06-build-steps.md is next. Do not code yet.

---

## [ ] Step 1. Project setup
> Do Step 1. Create the Laravel app with PostgreSQL, Livewire, Tailwind and Pest. Add login, owner and staff roles, the Asia/Dhaka timezone, the Money helper with South Asian number format, and an empty mobile-first layout with the menu from documents/05-screens.md. Do not allow public registration.

Done when: login works for both roles, tests run on PostgreSQL, and `Money::format('320000')` gives ৳3,20,000.

## [ ] Step 2. Ledger core
> Do Step 2. Build accounts, journal_entries, journal_lines, the balance trigger, the account seeder and LedgerService with post() and reverse(). No screens.

Done when tests show: an unbalanced entry is refused by the service and also by the database; the same request_id posts only once; a reversal brings every account back to zero; an entry cannot be reversed twice.

## [ ] Step 3. Money and owner
> Do Step 3. Build money accounts, money_entries, the Malik nilo button, owner money in, transfer, security deposit, daily cash count, and CancelTransaction for these. Show cash balances on Home.

Done when: owner taking money lowers cash but not profit, and a transfer does not change total cash.

## [ ] Step 4. Suppliers and CNG buying
> Do Step 4. Build suppliers, BuyCng, extra cost on a unit, PaySupplier, the CNG stock list and the supplier page with dena. Include cancelling.

Done when: buying at 4,40,000 with 10,000 transport gives unit cost 4,50,000 and supplier dena 1,40,000 after paying 3,00,000; a duplicate chassis number is refused.

## [ ] Step 5. CNG selling
> Do Step 5. Build customers, SellCng, ContractCalculator, the schedule, the contract page and the printable contract. A cash sale uses the same action. Include cancelling.

Done when: a 5,00,000 sale with 2,00,000 down and 30,000 interest gives baki 3,30,000 and 12 kisti of 27,500; a cash sale closes at once; the same unit cannot be sold twice; both interest modes give the right suggestion.

## [ ] Step 6. Receiving kisti
> Do Step 6. Build ReceivePayment and the Taka pelam screen, with payment across several contracts, receipts, overdue status and cancelling.

Done when: part payment, early payment and several contracts at once all work; paying more than the baki is refused; the first 27,500 gives an interest part of 2,500; cancelling a payment restores the baki.

## [ ] Step 7. Settle and flexibility
> Do Step 7. Build Settle, Maf, Late fee, Reschedule and CNG ferot from documents/04-accounting.md, with cancelling for each.

Done when: with baki 3,20,000 including 30,000 interest, receiving 3,00,000 gives interest 10,000 and loss 0; receiving 2,80,000 gives interest 0 and loss 10,000; cancelling a settlement reopens the contract; a returned unit can be sold again.

## [ ] Step 8. Shop expenses
> Do Step 8. Build expense categories, fixed monthly expenses, RecordExpense, PayExpense, staff, staff advance and the unpaid bill list. Include cancelling.

Done when: a 12,000 salary after a 3,000 advance pays 9,000 cash but counts 12,000 as expense; a December bill paid in January lowers December profit; the same rent cannot be entered twice for one month.

## [ ] Step 9. Parts
> Do Step 9. Build parts, BuyParts, SellParts, parts baki and maf, stock damage and count, and low stock. Include cancelling.

Done when: 100 bought at 500 and 40 sold at 650 gives profit 6,000 and stock value 30,000; stock never goes below zero; buying again at a new price changes the average correctly.

## [ ] Step 10. Home and reports
> Do Step 10. Build Home and every report in documents/05-screens.md using ReportService. Add the accountant page. Add the accounts:check command.

Done when: the golden scenario in documents/04-accounting.md passes in full, and accounts:check is clean after it.

## [ ] Step 11. Opening balances
> Do Step 11. Build the opening balance wizard: cash, CNG units, parts, old kisti customers, parts baki, supplier dena, unpaid bills, staff advance, deposit. Show a summary before saving.

Done when: the balance sheet balances, profit is still 0 after opening, and an old customer can pay and settle like a new one.

## [ ] Step 12. Go live
> Do Step 12. Add nightly backup, a tested restore guide, nightly accounts:check, error logging and a deployment guide. Then review the whole app against the hard rules in CLAUDE.md and list anything that breaks them.

Done when: a backup has been restored on another database and accounts:check is clean there.

---

## Before real use
1. Owner confirms the three defaults in documents/01-business.md.
2. Enter opening balances and match cash and stock by hand.
3. Use the app and the paper khata side by side for two weeks. Stop the khata only when both match.

## If something goes wrong
> The result is wrong: [what I did, what I expected, what I got]. Write a failing test for this first, then fix it. Do not change other behaviour.
