# Actual cost of each CNG: carrying and decoration

Status: waiting for the owner's approval. Items marked **[Call]** were decided by the builder, not by the owner.


> **Changed after use:** the Buy page asks only for the company's price. Carrying, decoration and other costs are added afterwards with "Add costs" on the page of the CNG. A purchase that was saved with carrying or decoration still shows those boxes when it is corrected. "Add costs" takes one or more lines, each with a kind chosen from a list, with one date, one payment and one save, and each is kept as its own cost that can be corrected alone. Where the text below differs, this note wins.

## Why

Every CNG costs a different amount to carry and to decorate (bumpers and so on, from about 2,000 to 20,000 taka or more). Some of these costs are known on buying day and some come later. The owner wants to see the actual cost of each CNG, on pages that are standard and easy to understand.

## Goals

- Buy one CNG per entry, with its own carrying and decoration cost.
- Add more costs later, while the CNG is in stock.
- Show how the actual cost of a CNG is made up, in lines that add up to the total.
- Profit and the below-cost warning keep using that total.

## Not included

- Money owed to a decorator or carrier. Costs are paid when entered. **[Call, told to the owner]**
- Adding a cost to a sold CNG. As now, its purchase can be corrected instead.
- A list of decoration items or fixed decoration prices.
- Any change to buying parts, which keeps "Transport and other cost".

## Approaches

- **A. Buying-day costs on the purchase, later costs as separate entries. Chosen, with one CNG per entry.** One save, one correction page. The carrying cost of a shared truck is typed per CNG, not divided.
- **B. Every cost as a separate entry.** Full history per cost, but many entries, and each mistake is fixed on another page.
- **C. Improve only "Add a cost".** Least work, but costs known on buying day need a second step.

The owner chose one CNG per entry because chassis and engine numbers are individual, and one form is easier to follow.

## Buy CNG page

```
Supplier [Rahim Motors]  Date [25/12/2026]  Invoice number [A-102]

The CNG
Brand [Bajaj]      Model [RE]        Colour [Green]
Chassis [.......]  Engine [.......]

What it costs
Buying price [300,000]  Carrying [3,000]  Decoration [5,000]
                        Leave empty if not known yet
Actual cost of this CNG                         ৳308,000

Payment
Paid to supplier now [200,000]       from [Cash]
Carrying and decoration ৳8,000       from [Cash]
We will owe                                     ৳100,000

Note [.......]
                       [Save and add another]  [Save]
```

- The actual cost, the carrying and decoration total and the amount owed update while typing.
- The account for carrying and decoration appears only when that total is above zero. **[Call]**
- "Save" opens the page of the new CNG, where its actual cost is shown. **[Call]**
- "Save and add another" keeps supplier, date, invoice number, brand and model, and clears everything else. It still does this when the owner first has to accept an account going below zero.
- Before saving, the question names the CNG, its actual cost, what is paid to the supplier and what stays owed. **[Call]**
- Several entries can have the same invoice number. One payment for several CNGs is recorded as a supplier payment.
- The page uses the existing form components, colours and spacing. On a phone the boxes stack in the same order.

## Older purchases with several CNGs

They stay as they are. The correction page shows one block per CNG, each with its own price, carrying and decoration. CNGs can be removed under the present rules, but not added. **[Call]** A new purchase must have exactly one CNG, and the server checks this.

The old "Share of other cost" of each CNG becomes its carrying cost. No total changes.

## Page of one CNG

```
Buying price            ৳300,000
Carrying                  ৳3,000
  While buying            ৳3,000
Decoration               ৳17,000
  While buying            ৳5,000
  Bumper, 28/12/2026     ৳12,000
Actual cost             ৳320,000      [Add a cost]
```

- Other costs, such as registration, have their own group. Empty groups are hidden.
- Each later cost keeps its edit button. Buying-day amounts are corrected on the purchase.
- Deleted costs stay visible, crossed out, and are not counted.
- A CNG taken back from a customer starts again from the agreed value. Its list starts with "Taken back for" and counts only later costs. Earlier costs are shown separately as history, so the lines always add up to the actual cost. **[Call]**
- Only the owner sees costs, as now.

## Add a cost

- First choose the type: Decoration, Carrying or Other. Decoration is chosen at first. **[Call]**
- "What for" is required for Other and optional for the rest. **[Call]**
- Amount, date, account and note work as they do now. The correction page has the same boxes.
- Costs already saved become Other, because their type is not known. The owner can change it by correcting them. **[Call]**

## Data and accounts

- `cng_units.extra_share` is renamed to `carrying_cost`, and `decoration_cost` is added with a default of 0.
- `cng_unit_costs` gets a `type` with a database check, and `name` can be empty.
- `purchases.extra_cost` stays as the sum of carrying and decoration for all CNGs on the purchase. The server works it out and does not accept it from the form.
- Actual cost on buying day = buying price + carrying + decoration. `UnitReplay` stays the only place that works out the total.
- Ledger postings do not change: carrying and decoration go into CNG stock and out of the chosen account. They never change what is owed to the supplier.
- The migration can be undone. Undoing adds decoration back into the shared column, so totals stay right.
- The accounts check, reports, activity log and demo data use the new columns. Logs written earlier stay readable.
- All new text goes into every language file the app has.

## Tests

- Buying with both, one or neither cost gives the right actual cost, ledger and amount owed.
- A new purchase with two CNGs is refused. An old one can still be corrected.
- "Save and add another" keeps and clears the right boxes, and saves once when tapped twice.
- Each cost type raises the actual cost. Correcting a buying-day cost after a sale updates the profit.
- The lines on the CNG page add up to the actual cost, also after a return and with deleted costs.
- The migration keeps the total of old CNGs the same.
- Staff cannot open the buying or cost pages, or see costs.
- The existing accounts check and random CNG tests still pass.

## Left to the builder

Names of classes and texts, how components are split, and the order of the work.
