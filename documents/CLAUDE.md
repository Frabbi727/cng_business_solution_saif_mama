# CNG & Parts Shop App: agent rules

> `docs/superpowers/specs/2026-12-25-cng-shop-app-design.md` is the approved design. Where it disagrees with this file or files 01 to 06, the design wins. In particular, the owner may edit or delete saved entries through smart edit.

A small shop app for one owner in Bangladesh. It handles CNG sales on kisti (installments), mobil/parts trading, shop expenses and profit. Double-entry accounting runs behind the scenes; the owner only sees simple buttons.

Stack: Laravel (latest stable), PostgreSQL, Blade + Livewire, Tailwind, Pest.

## Read before coding
| File | When |
|---|---|
| `documents/01-business.md` | Always |
| `documents/02-architecture.md` | Always |
| `documents/03-database.md` | Any migration or model |
| `documents/04-accounting.md` | Anything that touches money or stock |
| `documents/05-screens.md` | Any UI |
| `documents/06-build-steps.md` | To find the current step |

## How to work
1. Do **one step** from `documents/06-build-steps.md` at a time. Do not start the next one unasked.
2. Before coding, list the files you will add or change in a few lines.
3. Write the tests named in the step. The step is done only when the full test suite passes.
4. Finish by ticking the step in `documents/06-build-steps.md` and saying how the owner can try it by hand.
5. If a business rule is missing or two docs disagree, ask. Do not invent a rule.

## Hard rules
- Every money or stock change goes through an Action class, inside one DB transaction, and posts through `LedgerService`. Never write journal rows anywhere else.
- Total debit must equal total credit in every journal entry.
- Never edit or delete a posted transaction. Cancel it (see `documents/04-accounting.md`), then enter it again.
- Never use float for money. Use `numeric(14,2)` in the database and bcmath strings in PHP.
- Do not store a balance that can be calculated. The only exceptions are listed in `documents/03-database.md`.
- "Maf" is never recorded as a payment.
- The owner taking money is never an expense.
- Never show the words debit, credit, journal or ledger on everyday screens.

## Keep it simple
Do not add these unless the owner asks: approval flows, period closing, splitting shared expenses between divisions, reducing-balance interest, multi-branch, multi-currency, a public API, microservices, event sourcing, repository classes.
