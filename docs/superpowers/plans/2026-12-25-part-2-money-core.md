# Part 2 Money Core Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The owner manages cash, bank and mobile accounts, records owner money, deposits, other income and transfers, closes the day, and corrects any of these, with double-entry accounts always balanced.

**Architecture:** Every save is one `Operation`, run under a single database lock. A business row describes the entries it should have; `LedgerService` is the only code that writes them, and corrects by reversing and reposting only what changed. Smart edit runs that same code once as a rolled-back preview and once for real.

**Tech Stack:** Laravel 13, PostgreSQL triggers and advisory lock, Livewire 4, Tailwind 4, Pest, bcmath. No new package.

**Spec:** `docs/superpowers/specs/2026-12-25-cng-shop-app-design.md` sections 5, 9 to 12, 14 to 16; `documents/04-accounting.md`; `documents/03-database.md`

## Global Constraints

- Money is `numeric(14,2)` in the database and bcmath strings in PHP. Never float.
- Journal rows are written only by `LedgerService` and never updated or deleted.
- Only super_admin can open or do anything in this part; checked in the route, the page and the action.
- Every money action, edit and delete shows a confirmation; every edit and delete needs a reason.
- Everyday pages never use the words debit, credit, journal or ledger, in either language.
- Texts in both `lang/bn` and `lang/en`. Dates dd/mm/yyyy, money ৳3,20,000, Western digits, Asia/Dhaka.
- Lists use `WithFilters`: 25 rows a page, inclusive dates, totals over the whole filtered result.
- Work on branch `part-2-money-core`. Tests run on PostgreSQL.

## Decisions made here

- One account, "Cash", exists from the start. The owner adds the banks and bKash, because only they know the names.
- Opening balances arrive in Part 5. Until then a starting amount can be tried as "owner put money in"; Part 5 must start from a clean database.
- An entry's type cannot be edited (a transfer cannot become a deposit). Delete it and enter it again.
- A security deposit cannot come back for more than was given.
- Expense categories each get an account from 6000 up. "Bank charge" is protected from deletion and switching off.
- The nightly check also runs on the owner's first visit of the day, because a shop computer is usually off at night.
- Account statements show live entries only. Deleted entries appear on the entries page with the "deleted" filter, struck through.

## Review Focus

- Save tapped twice, or resent on a slow network: one entry, and the second tap shows the first result.
- Amount typed as `১,২০,০০০`, `1,20,000` or `120000.50`: read correctly. `0`, `-5`, `1.234` and text: refused with a message.
- An edit that moves an entry to another account, or to a date on the other side of a day close: both accounts and every affected close are right.
- Two owners, or two tabs, correcting the same entry: the second sees a fresh preview, never an overwrite.
- An account that goes below zero on a past day but is positive today: still warned.

## Tasks

### Task 1: Money values
- Create: `app/Support/Money.php`; Test: `tests/Unit/MoneyTest.php`
- Produces: `Money::parse(string $typed): ?string` (null when invalid), `add`, `sub`, `negate`, `compare`, `isZero`, `sum(iterable): string`, `format(string $amount): string`
- [ ] Tests first: the Review Focus amounts; `format('320000.00')` is `৳3,20,000`; `format('-1234567.50')` is `-৳12,34,567.50`; `add('0.10','0.20')` is `0.30`; more than 12 digits before the point is refused.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 2: Ledger core
- Create: migration for `accounts`, `operations`, `journal_entries`, `journal_lines`; `app/Enums/AccountType.php`, `Division.php` (`cng`, `parts`, `common`), `OperationType.php`; models `Account`, `Operation`, `JournalEntry`, `JournalLine`; `app/Ledger/EntryDraft.php`, `EntryLine.php`, `HasEntries.php`; `app/Services/LedgerService.php`, `OperationRunner.php`; Test: `tests/Feature/LedgerTest.php`, `tests/Feature/OperationTest.php`
- Modify: `app/Services/ActivityLogger.php` (fills `operation_id` while an operation runs), `app/Actions/Lists/SaveListItem.php`, `DeleteListItem.php`, `ToggleListItem.php`
- Produces:
  - interface `HasEntries` with `entryDrafts(): list<EntryDraft>`; a cancelled row returns `[]`
  - `EntryDraft(string $event, CarbonImmutable $date, list<EntryLine> $lines, ?string $note = null)`; `EntryLine::debit(Account $account, string $amount, Division $division = Division::Common)` and `EntryLine::credit(...)` with the same parameters
  - `LedgerService::sync(Model&HasEntries $source): bool` (true when something was posted) and `LedgerService::balance(Account $account, ?CarbonImmutable $asOf = null): string`
  - `OperationRunner::run(string $requestId, OperationType $type, Closure $work): Operation`
- The migration creates every fixed account from the table in `04-accounting.md`, one account per existing expense category, and "Bank charge" (`ব্যাংক চার্জ`).
- `sync` drops zero lines, compares date and lines with the live entries, and does nothing when equal. Otherwise it reverses on the original date and posts the new entry.
- `run` opens the transaction, takes `pg_advisory_xact_lock`, returns the existing operation for a known request id, and otherwise does the work.
- [ ] Tests first, ledger: an unbalanced draft is refused by the service and, inserted directly, by the database (`set constraints all immediate`); an entry with no lines is refused; update, delete and truncate of both journal tables throw; an entry can be reversed once; unchanged `sync` posts nothing; changed `sync` leaves exactly one live entry and the right balance on both dates.
- [ ] Tests first, operations: the same request id twice does the work once; a failure leaves no operation, entry or log; log rows made inside carry the operation id.
- [ ] Tests first, categories: a new category gets the next free code; renaming renames its account; deleting an unused one removes its account; one with entries cannot be deleted; "Bank charge" can be renamed only.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Then, with two real processes on `cng_shop_test`, confirm the second waits for the first. Commit.

### Task 3: Money accounts
- Create: migration `money_accounts`; `app/Enums/MoneyAccountType.php` (`cash`, `bank`, `mobile`); `app/Models/MoneyAccount.php`; `app/Actions/Money/SaveMoneyAccount.php`, `SetMoneyAccountActive.php`; `app/Livewire/Money/AccountsPage.php`; `routes/money.php`; Test: `tests/Feature/MoneyAccountsTest.php`
- Columns: name (unique ignoring case and spaces), type, bank_name, branch, account_number, account_id, is_active. Bank name is required for a bank.
- Produces: `MoneyAccount::balance(?CarbonImmutable $asOf = null): string`; menu group `money`
- [ ] Tests first: adding an account creates its ledger account from 1000 up; one with a balance cannot be switched off; one with entries and zero balance can; the last active account stays on; changes are logged; a salesman is refused.
- [ ] Run, expect FAIL. Implement as cards showing each balance and the total. Run, expect PASS. Commit.

### Task 4: Money entries and transfer
- Create: migration `money_entries`; `app/Enums/MoneyEntryType.php` (`owner_in`, `owner_out`, `transfer`, `deposit_paid`, `deposit_back`, `other_income`); `app/Models/MoneyEntry.php` (implements `HasEntries`); `app/Actions/Money/RecordMoneyEntry.php`; `app/Services/MoneyWarnings.php`; `app/Livewire/Money/OwnerMoneyPage.php`, `TransferPage.php`; component `x-money-field`; Test: `tests/Feature/MoneyEntriesTest.php`
- Columns: the (T) columns from `03-database.md`, type, money_account_id, to_money_account_id, amount, fee default 0. Checks: amount above 0; the second account only and always for a transfer, and different from the first; fee only for a transfer.
- Produces: `RecordMoneyEntry::handle(string $requestId, array $data): MoneyEntry`; `MoneyWarnings::belowZero(array $data): list<string>` (account names)
- [ ] Tests first: each type posts exactly the lines in `04-accounting.md` and design section 9; a transfer of 10,000 with fee 20 takes 10,020 from one account, adds 10,000 to the other, and costs 20 profit; same account, future date, switched-off account and too large a deposit return are refused; going below zero, today or on a past day, asks a second time and then saves; a double tap saves once.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 5: Statement and entries list
- Create: `app/Services/ReportService.php`; `app/Livewire/Money/StatementPage.php` (`/money/accounts/{moneyAccount}`), `EntriesPage.php` (`/money/entries`); Test: `tests/Feature/StatementTest.php`
- Produces: `ReportService::statement(MoneyAccount $account, CarbonImmutable $from, CarbonImmutable $to): array{opening: string, in: string, out: string, closing: string, rows: Builder}`, with the running balance calculated in SQL over the whole period
- [ ] Tests first: opening + in - out = closing; the running balance is right on page 2 and when many rows share a date; the closing of one period is the opening of the next; an edited entry appears once; filters by type, account, date, search and deleted combine; totals cover all pages.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 6: Smart edit and delete
- Create: `app/Services/CorrectionService.php`; `app/Actions/Money/CorrectMoneyEntry.php`, `DeleteMoneyEntry.php`; `app/Livewire/Money/EditEntryPage.php` (`/money/entries/{moneyEntry}`); component `x-correction-preview`; Test: `tests/Feature/CorrectionTest.php`
- Produces: `CorrectionService::preview(Closure $work): CorrectionPreview` (changed balances per account, profit per month, last operation id) and `CorrectionService::commit(string $requestId, int $seenOperationId, OperationType $type, Closure $work): Operation`, throwing `StalePreview` when anything was saved in between. Parts 3 and 4 reuse both.
- [ ] Tests first: a preview changes nothing in any table; its figures equal the result after confirming; amount, account, date and fee edits each leave the same balances as a clean database with the right value entered first; an edit of the note alone posts no new entry; delete hides the row and restores balances; a missing reason is refused; a stale preview is refused and shown fresh; old and new values and the reason are logged; a deleted entry cannot be edited; a salesman is refused.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 7: Day close
- Create: migration `day_closes`, `day_close_counts`; models (`DayClose` implements `HasEntries`); `app/Services/DayCloseService.php`; `app/Actions/Money/CloseDay.php`, `ReopenDay.php`; `app/Livewire/Money/DayClosePage.php`; Test: `tests/Feature/DayCloseTest.php`
- Produces: `DayCloseService::expected(MoneyAccount $account, CarbonImmutable $date): string`; `DayCloseService::recalculateFrom(CarbonImmutable $date): void`, called by every operation that posts or corrects; `DayCloseService::refuseIfClosed(User $user, CarbonImmutable $date): void` for the salesman pages of Part 3, which also refuses any date but today
- Every cash account must be counted; bank and mobile counts are optional. Expected is the balance at the end of the date without that close's own difference.
- [ ] Tests first: short and over post to 6920 on that date; a second close on one date, an earlier date and a future date are refused; only the latest close reopens, which removes its difference; closing again works; a missed 1,000 payment added after closing 1,000 over removes the difference and leaves cash unchanged, and later closes do not move; an edit across two closes corrects both; the first expected amount stays in the log and the close shows "corrected after closing"; an owner entry on a closed date shows the "missed before the count" warning; a salesman is refused on a closed date.
- [ ] Run, expect FAIL. Implement. Run, expect PASS. Commit.

### Task 8: Account check and Home
- Create: `app/Console/Commands/CheckAccounts.php` (`accounts:check`); `app/Services/AccountsChecker.php`; migration `account_checks` (time, passed, problems); Test: `tests/Feature/AccountsCheckTest.php`, `tests/Feature/RandomMoneyTest.php`
- Modify: `routes/console.php`, `app/Livewire/Home.php`, `app/Services/CorrectionService.php`
- Produces: `AccountsChecker::run(): list<string>` (problems, empty when clean). Checks: every entry balances; assets = liabilities + equity + profit; every business row's live entries equal its `entryDrafts()`; day-close differences match. Parts 3 and 4 add theirs. A correction that fails the check is rolled back.
- [ ] Tests first: clean data passes; for each check, data broken on purpose is reported (triggers disabled inside the test transaction); a failure shows a red notice to the owner and nothing to a salesman; the check runs once on the first visit of a day.
- [ ] Test first: 200 random entries, edits, deletes, closes and reopenings with a fixed seed end with a clean check and balances equal to a plain recalculation.
- [ ] Run, expect FAIL. Implement; Home shows cash in hand per account and the "Malik nilo" button. Run, expect PASS. Commit.

### Task 9: Final check
- [ ] Update `documents/03-database.md` and `04-accounting.md` for what this part changed (design section 18), and replace the default README with how to set up and start the app.
- [ ] Run `php artisan test`, `vendor/bin/pint --test` and `npm run build`; all pass.
- [ ] In the browser, on a separate demo database: every new page as owner, in both languages, at phone and computer sizes; every address refused for a salesman.
- [ ] Have a fresh reviewer check the whole branch.

## Done when

- The owner can add a bank and bKash, move money between them, take money out, and see each account's statement with a running balance.
- Any entry can be corrected or deleted after a clear preview, including on a closed day.
- The day can be closed, reopened and closed again, and the money always matches the count.
- `php artisan accounts:check` is clean.
