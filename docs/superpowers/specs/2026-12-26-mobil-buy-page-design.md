# Mobil buy page: old stock, new cost and selling price in one place

Status: approved by the owner on 26/12/2026. The section "Look and highlighting" was added afterwards at the owner's request. **[Decided]** the owner said or agreed to it. **[Call]** the builder's choice, open to correction.

## Why

When the shop buys more of a product at a higher or lower price, the owner cannot see on the buy page what is already in stock, what it cost, or what the new purchase does to cost and profit. The selling price has to be changed on another page, so it is easily forgotten.

## Goals

- Picking a product shows its stock, cost, selling price and earlier buying prices. **[Decided]**
- The page shows stock, average cost and profit before and after this purchase, while typing. **[Decided]**
- The selling price can be set on the same page: keep it, add profit in taka, add profit in percent, or type it. **[Decided]**
- One product per entry. **[Decided]**

## Not included

- Any change to how cost is worked out. It stays the moving average, from `PartReplay`.
- Separate prices for old and new stock, batches or FIFO.
- A saved profit rule per product that changes prices by itself.
- A "what to buy" list and profit per product. These are later, separate pieces of work.

**It has failed if** a selling price changes without the owner choosing it, a shown "after" number differs from what is saved, or a salesman can see a cost.

## Approaches

- **A. The owner sets the price on the buy page, with help from the app. Chosen.** Prices follow the market and the owner stays in control. It needs a look at each purchase.
- **B. The app always sets cost plus a fixed profit.** Less work, but customers see prices move with every purchase.
- **C. Old stock at the old price, new stock at the new one.** Exact profit per batch, but every sale must say which batch it came from, and mistakes follow.

## The page

```
Product   Castrol 1 L                              [Change]

In stock now
Stock 10 Bottle   Average cost 400   Stock value 4,000
Selling price 480   Profit on each 80
Last bought  12/12/2026 · Rahim Traders · 10 · 400 each
[Earlier purchases]   the last 5: date, supplier, quantity, price each

This purchase
Supplier [........]  Date [26/12/2026]  Invoice number [....]
Quantity [20]        Total price [8,600]        430 each
                     30 more than last time (+7.5%)
Transport and other cost [....]  from [Cash]
Paid now [....]  from [Cash]          We will owe 8,600

After this purchase        Now       After
Stock                       10          30
Average cost               400         420
Profit at 480               80          60

Selling price, for all 30
(o) Keep 480                       profit 60
( ) Profit in taka  [ 80 ]    500  profit 80
( ) Profit in %     [ 20 ]    504  profit 84
( ) Type a price    [    ]

Note [........]                                   [Save]
```

On a phone the sections stack in this order. The page uses the existing form components, colours and spacing, in Bangla and English.

## Look and highlighting

Asked for by the owner: standard, easy to use, colourful, with the important things highlighted. **[Decided]** The details below are **[Call]**.

Colour has one job per section, using the colours the app already has, so the page is lively and still belongs to it:

| Section | Colour | Icon |
|---|---|---|
| In stock now | blue (`act-receive`) | parts |
| This purchase | green (`act-buy`) | cart |
| After this purchase | solid dark green (`brand-dark`), white text | swap |
| Selling price | orange (`act-sell`) | tag |

- Each section is a white box with a pale header band in its colour, a coloured icon and a dark heading.
- **After this purchase is the one loud thing on the page.** The new average cost is its largest number. Stock and profit stand beside it, each written as old, arrow, new.
- The chosen selling price option has an orange border and a pale orange background. Its price is large and bold.
- A loss or a rise in the buying price is red. A fall in the buying price is green. Other warnings are amber.
- Colour never stands alone: a rise says "more", a fall says "less", and a loss says "loss".
- On a computer the form is on the left, and "After this purchase" and "Selling price" stay in view on the right. On a phone everything is in one column, in the order of the sketch.
- Every button and option is at least as tall as the app's normal control, works from the keyboard and shows focus. Nothing moves by itself.

## Rules

**Product**
- A new purchase on this page has exactly one product. Choosing another replaces it, and clears the quantity, total and price choice. **[Call]**
- Older purchases with several products stay as they are and are corrected on their present page.
- With no stock, the page says so and the average cost shows a dash. With no earlier purchase, it says "Not bought before" and shows no comparison.

**Cost after**
- (stock value now + total price + transport and other cost) ÷ (stock now + new quantity).
- "Price each" is what the supplier charges. It is compared with the last buying price on the same basis.
- **Past dates:** when the product has any entry after the chosen date, the simple sum could be wrong. The page then hides the "After" column and says the cost will be worked out again from that date. Only "Keep" and "Type a price" are offered. **[Call]**

**Selling price**
- "Keep" is chosen at first. **[Decided]**
- Taka and percent are added to the average cost after this purchase. Percent is of cost, not of the selling price. **[Decided]**
- A worked-out price is rounded up to a whole taka. **[Call]** A typed price is kept as typed.
- Profit in taka or percent must be zero or more. A typed price must be above zero.
- Taka and percent only work out the price for this purchase. They are not saved, and a later change in cost does not change the price. **[Decided]**
- The new price applies to the whole stock from the next sale. Earlier bills do not change, and the price can still be changed on each sale. **[Decided]**

**Warnings, which never stop the save [Decided]**
- The selling price is below the average cost after this purchase: "You will sell at a loss."
- It is not below that, but is below what one costs in this purchase including transport: "Buying this again costs more than your selling price."
- The buying price is 20% or more away from the last one: "Please check the price." **[Call]**
- The first two are also checked when the price is kept.

**Saving**
- Before saving, a review lists the product, quantity, total price, other cost, paid, owed, average cost before and after, selling price before and after, and any warnings.
- The purchase and the new selling price are saved in one database transaction. If one fails, neither is saved.
- The price the owner saw in the review is the price saved. The server checks it again as a valid amount.
- A changed price is written to the activity log of the product, with the old and new price.
- Tapping Save twice saves once. The question about an account going below zero works as now and keeps the chosen price.
- After saving, the page of the product opens. **[Call]**

**Correcting or deleting a purchase**
- Cost is worked out again as now. The selling price does not go back by itself. **[Call]**

**Who sees it**
- Only the owner can open the page, as now. Salesmen see no cost, profit or buying price.

## Data and accounts

No new table or column, and no change to ledger postings. The present selling price stays in `parts.sale_price`. The numbers in the preview are worked out on the server with the existing money helpers, never with floats.

## Tests

- Buying dearer (10 at 400, then 20 at 430) gives cost 420. Cheaper (20 at 370) gives 380. Preview and saved cost are the same.
- Transport cost is part of the average cost.
- Keep changes nothing. 80 taka gives 500, 20% gives 504, and a typed price is saved as typed.
- A failed purchase leaves the selling price as it was.
- Each warning appears when it should, and saving still works.
- No stock, never bought, and past dates with later entries show the right message and choices.
- Earlier bills keep their price. Correcting the purchase leaves the selling price alone.
- The price change is in the activity log. A double tap saves once.
- A salesman cannot open the page.
- The existing purchase, correction and random parts tests still pass.

## Left to the builder

Class, method and text names, how components are split, and the order of the work.
