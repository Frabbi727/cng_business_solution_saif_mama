# 02. Architecture

One Laravel application and one PostgreSQL database. No separate API or frontend project.

## Flow of every transaction
```
Livewire screen  →  Action class  →  business rows + stock
                         │
                         └────────→  LedgerService  →  journal_entries + journal_lines
```
All of it happens in a single DB transaction. If any part fails, nothing is saved.

## Folders
```
app/
  Actions/
    Purchases/   BuyCng, BuyParts, AddUnitCost, PaySupplier
    Sales/       SellCng, SellParts
    Contracts/   ReceivePayment, WaiveAmount, SettleContract,
                 AddCharge, RescheduleContract, TakeBackCng
    Expenses/    RecordExpense, PayExpense, GiveStaffAdvance
    Money/       RecordMoneyEntry
    Opening/     RecordOpeningBalances
    CancelTransaction
  Services/
    LedgerService        post and reverse journal entries
    ContractCalculator   baki, interest split, schedule, overdue
    ReportService        profit, cash, baki, stock
    ReportTables         lays out each report as one table for page, print and Excel
    ReportFile           writes that table to an Excel file
  Support/Money          bcmath helper
  Enums/  Models/  Livewire/
```

## Responsibilities
- **Livewire**: input, basic validation, display. No calculations that decide money.
- **Action**: one business event. Checks rules, locks rows, saves, posts.
- **LedgerService**: the only code that writes journal rows. Rejects an unbalanced entry.
- **ContractCalculator**: the only place that calculates baki and interest split.
- **ReportService**: read only. Profit comes from journal lines, never from sales tables.

## Safety
- **Double tap**: each form carries a `request_id` (UUID), unique in `journal_entries`. A repeat submit returns the first result.
- **Two users at once**: lock the contract, unit, part or sale with `lockForUpdate()` before checking baki or stock.
- **Balance**: checked in `LedgerService` and again by a PostgreSQL trigger.
- **Consistency**: `php artisan accounts:check` compares business tables with the ledger. Schedule it nightly; show a warning to the owner if it fails.
- **Backup**: nightly `pg_dump` to storage outside the server. Test a restore before going live.

## Users
Two roles, using a simple `role` column:
- **owner**: everything
- **staff**: buy, sell, receive, expense. Cannot cancel, give maf, settle, take back a CNG, see profit, or change settings.

## Conventions
- Timezone `Asia/Dhaka`. Dates shown as dd/mm/yyyy.
- Money shown in South Asian grouping: ৳3,20,000.
- UI text lives in `lang/bn`. Code, tables and comments are in English.
- Tests run on PostgreSQL, not SQLite, because the balance trigger must be tested.
