# Part 1 Implementation Plan: login, menu, language, settings, log

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task.

**Goal:** The owner and a salesman can log in, use the green menu in Bangla or English, manage shop settings, lists and users, and the owner can see every action in a log. No buying, selling or accounting yet; that starts in Part 2.

**Architecture:** One Laravel app. Livewire pages call small action classes. Each action checks permission, saves the change and writes its log row in one database transaction.

**Tech Stack:** Laravel 13, PHP 8.5, PostgreSQL 17, Livewire, Tailwind 4, Pest.

**Spec:** `docs/superpowers/specs/2026-12-25-cng-shop-app-design.md`, sections 4 to 8, 12, 14 to 16.

## Global Constraints

- Tests run on PostgreSQL, never SQLite. Timezone Asia/Dhaka, dates dd/mm/yyyy, Western digits in both languages.
- Permissions are checked on the server in routes and in every Livewire action, not only hidden in the menu.
- Every label, message and error is in both `lang/bn` and `lang/en`. Default is Bangla.
- Fixed values are string-backed enums plus a database check constraint. Owner-managed lists are tables.
- Every settings, list or user change asks for confirmation in one plain sentence.
- Passwords and login tokens never appear in the log, the code or the chat.

## Choices to check

- Login uses mobile number and password. There is no email or public sign-up. A forgotten salesman password is reset by the owner.
- You create the first owner account yourself with a command that asks for the password privately.
- Menu items for later parts stay hidden until those pages exist, so nobody meets an empty page.
- The owner manages these lists: CNG brand, CNG model, CNG colour, parts brand, category, sub-category, unit, expense category. Cash, bank and bKash accounts follow in Part 2. Fixed statuses such as "sold" or "in stock" stay in code, because the accounts depend on them.
- Work happens on a new branch, `part-1-foundation`, with one commit per task.

## Required fields for later parts

- CNG (Part 3): brand, model, chassis number and engine number are mandatory. Chassis and engine numbers cannot repeat, ignoring capitals, spaces and dashes.
- Customer (Part 3): name, phone and NID are mandatory, for the owner and the salesman. NID must be 10, 13 or 17 digits and cannot repeat. A repeated phone shows a warning only, because a family may share one.
- A cash parts sale to a walk-in buyer needs no customer. Any baki or kisti sale does.
- Old customers from the Excel file (Part 5) may have no NID. They are brought in and marked "NID missing", and need an NID before a new baki or kisti sale.

## Review Focus

- Mobile typed as `+880 1712-345678`, `01712345678` or in Bangla digits: all log in to the same account.
- Two list names differing only by capitals or spaces (`Bajaj`, ` bajaj `): the second is refused.
- A salesman switched off while logged in: the next click logs them out.
- A 10 MB phone photo or transparent PNG as logo: saved at 200 KB or less and still readable.
- A log filter ending today: includes actions from late tonight, Dhaka time.

## Tasks

### Task 1: Working base
- Files: `.env`, `.env.example`, `phpunit.xml`, `config/app.php`, `composer.json`, `documents/CLAUDE.md`, `.gitignore`, `tests/Pest.php`
- [ ] Create the branch. Install Laravel Boost as the project's `CLAUDE.md` requires, then Livewire and Pest.
- [ ] Create databases `cng_shop` and `cng_shop_test` on the local PostgreSQL; point the app and tests at them.
- [ ] Add the "Required fields for later parts" above and the CNG colour list to the design document.
- [ ] Set the timezone and default language, correct the `docs/` paths in `documents/CLAUDE.md`, ignore `.superpowers/`.
- [ ] Test `it runs on postgres in Dhaka time`: driver is `pgsql`, timezone is `Asia/Dhaka`. Run `php artisan test`, expect PASS. Commit.

### Task 2: Activity log core
- Files: `app/Enums/LogAction.php`, `app/Models/ActivityLog.php`, `app/Services/ActivityLogger.php`, migration, `tests/Feature/ActivityLoggerTest.php`
- Produces: `ActivityLogger::record(LogAction $action, ?Model $subject, string $summaryKey, array $summaryData = [], array $old = [], array $new = [], ?string $reason = null): ActivityLog`
- Columns: time, user (nullable), action, item type and id, summary key and data, old, new, reason, IP, device, nullable operation id for Part 2. Storing the key lets the log read correctly in either language.
- [ ] Tests first: a row is saved with user, IP and device; `password` and `remember_token` are removed from old and new; database update and delete both throw; a rolled-back action leaves no row.
- [ ] Add a PostgreSQL trigger that refuses update, delete and truncate. Run, expect PASS. Commit.

### Task 3: Users, roles, login
- Files: `app/Enums/UserRole.php`, `app/Models/User.php`, users migration, `app/Support/PhoneNumber.php`, `app/Livewire/Auth/Login.php`, `app/Http/Middleware/EnsureActiveUser.php`, `app/Console/Commands/CreateOwner.php`, `routes/auth.php`, `tests/Feature/AuthTest.php`
- Produces: `UserRole::SuperAdmin` (`super_admin`), `UserRole::Salesman` (`salesman`); `PhoneNumber::normalize(string): string`; gate `owner`; command `shop:create-owner`
- User columns: name, phone (unique), password, role, locale (default `bn`), is_active.
- [ ] Tests first: each phone format logs in; a wrong password is refused and logged without the password; five wrong tries in a minute locks that phone and IP for a minute; a switched-off user is logged out on the next request; login and logout are logged; `/register` is 404; a salesman on an owner route gets 403 and it is logged.
- [ ] Implement. Refused-access rows are written outside the failed action's transaction. Run, expect PASS. Commit.

### Task 4: Layout, menu, language
- Files: `resources/css/app.css`, `resources/views/layouts/app.blade.php`, `app/Support/Menu.php`, `app/Http/Middleware/SetLocale.php`, `app/Livewire/Home.php`, `lang/bn/*`, `lang/en/*`, `routes/home.php`, `tests/Feature/MenuTest.php`, `tests/Feature/LanguageTest.php`
- Produces: `Menu::for(User $user): array`; shared Blade components for button, card, field, empty state and confirm dialog
- Look: colour A from the approved mockup. The ☰ button shrinks the menu to icons on a computer and slides it on a phone; the choice is remembered.
- Home shows a welcome and shortcuts to finished pages only. The six big buttons arrive with their features.
- [ ] Tests first: `bn` and `en` have identical keys; switching language survives logout; a salesman's menu has no Settings or Activity log; `/` leads to `/home`.
- [ ] Implement, with keyboard focus and labels on icon-only buttons. Run, expect PASS. Commit.

### Task 5: Shop settings and logo
- Files: `app/Models/ShopSetting.php`, migration, `app/Services/LogoProcessor.php`, `app/Actions/Settings/UpdateShopSettings.php`, `app/Livewire/Settings/ShopPage.php`, `app/Livewire/Settings/MoneyRulesPage.php`, `resources/views/components/bill-header.blade.php`, `routes/settings.php`, `tests/Feature/ShopSettingsTest.php`
- Produces: `ShopSetting::current(): ShopSetting`; `LogoProcessor::process(UploadedFile $file): string` (saved path); component `<x-bill-header />`
- Fields: shop name (required), address, two phones, email, footer note, logo, show-logo toggle; default interest rate, interest mode, parts baki on or off.
- [ ] Tests first: a 10 MB JPG and a transparent PNG save at 200 KB or less; over 10 MB, SVG and a renamed text file are refused with a clear message; a failed upload keeps the old logo; the header shows the logo only when one exists and the toggle is on; a salesman is refused; old and new values are logged.
- [ ] Implement with PHP's built-in GD, no new package. Check the local PHP upload limit allows 10 MB. Add a bill header preview to the page. Run, expect PASS. Commit.

### Task 6: Lists
- Files: models and migrations for `Brand`, `CngModel`, `CngColor`, `PartCategory`, `Unit`, `ExpenseCategory`; `app/Enums/BrandUse.php` (`cng`, `parts`, `both`); `app/Actions/Lists/SaveListItem.php`, `ToggleListItem.php`, `DeleteListItem.php`; `app/Livewire/Settings/ListsPage.php`; `tests/Feature/ListsTest.php`
- One page with six tabs: brands, CNG models, CNG colours, parts categories, units, expense categories. A sub-category is a `PartCategory` with a parent, one level only. Expense categories get their ledger account in Part 2.
- Unique names are enforced by a database index on the trimmed, lower-case name within its list or parent.
- [ ] Tests first: duplicate names ignoring case and spaces are refused; the same sub-category name under two categories is allowed; a sub-category under a sub-category is refused; an item in use cannot be deleted but can be switched off; an unused item can be deleted; every change is logged.
- [ ] Implement. Seed common units and expense categories in Bangla, which the owner can edit. Run, expect PASS. Commit.

### Task 7: User management
- Files: `app/Actions/Users/SaveUser.php`, `SetUserActive.php`, `ResetUserPassword.php`, `app/Livewire/Settings/UsersPage.php`, `tests/Feature/UsersTest.php`
- [ ] Tests first: the owner adds a salesman who can log in; the last active owner cannot be switched off or demoted, even by two requests at once; a password reset ends that user's other sessions; no password reaches the log; a salesman is refused.
- [ ] Implement, locking the active owner rows during the last-owner check. Run, expect PASS. Commit.

### Task 8: Filters and the log page
- Files: `app/Enums/DatePreset.php`, `app/Livewire/Concerns/WithFilters.php`, `resources/views/components/filter-bar.blade.php`, `app/Livewire/ActivityLogPage.php`, `routes/activity.php`, `tests/Feature/ActivityLogPageTest.php`
- Produces: trait `WithFilters` with date range in the page address, 25 rows a page and sorting that always ends with `id`. Every later list and report reuses it.
- [ ] Tests first: today, 7 days, this month, last month, this year and own dates each return the right rows at both midnight edges; with 60 rows sharing one time, three pages show each row once; changing a filter returns to page 1; user, action, item and search filters combine; a start date after the end date shows a message; a salesman is refused.
- [ ] Implement, with old and new values side by side when a row is opened. Run, expect PASS. Commit.

### Task 9: Final check
- [ ] Run `php artisan test`, `vendor/bin/pint --test` and `npm run build`; all must pass.
- [ ] In the browser, go through every page as owner and as salesman, on computer and phone sizes, in both languages. Fix what is found.
- [ ] Have a fresh reviewer check the whole branch, then show you how to open the app and create your owner account.

## Done when

- You can log in, switch language, fold the menu, set the shop name and logo, add brands and categories, and add a salesman.
- The salesman cannot open any settings or log page, even by typing the address.
- Every one of those actions appears in the log, and the log can be filtered by date, person and action.
