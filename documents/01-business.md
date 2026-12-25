# 01. Business

## The business in one line
Buy goods, sell them, collect kisti, pay shop costs, know the real profit.

Two divisions, one shop:
- **CNG**: buys CNG vehicles (Bajaj, TVS and others) from companies or distributors; sells for cash or on kisti.
- **Parts**: buys and sells mobil, gear oil, brake oil, coolant, grease and spare parts.

Shop costs (rent, staff, electricity) are **common**. They are not split between divisions.

## What the owner does
| Button | Meaning |
|---|---|
| Kinlam | Bought CNG or parts |
| Bechlam | Sold CNG or parts |
| Taka pelam | Received money from a customer |
| Taka dilam | Paid a supplier or an unpaid bill |
| Khoroch | Shop expense, salary, staff advance |
| Malik nilo | Owner took money for himself |

## CNG rules
- Each CNG is **one individual unit** with its own chassis number and engine number. Stock is never just a count.
- Unit cost = purchase price + transport + other direct costs. Transport is never also entered as a shop expense.
- The owner sets the selling price freely. Selling below cost shows a warning but is allowed.
- Each CNG sold has its own contract. A customer can have many contracts, each with its own price, down payment, interest, tenure and dates.
- A cash sale is a contract with full down payment and no interest. It closes at once.

## Kisti rules
- Principal = selling price − down payment.
- Interest is fixed in taka on the day of sale. The app suggests an amount from the rate; the owner can overwrite it.
- Total payable = principal + interest.
- **Baki = total payable + extra charges − received − maf.** This one formula is used everywhere.
- Tenure can be any number of months (12, 24 and 36 are shortcuts).
- The customer can pay less, more, early or late. Money covers the oldest kisti first.
- A payment cannot be more than the baki.
- If a customer pays for several contracts at once, the screen shows each contract with its own amount box. It suggests oldest overdue first; the owner can change it.

## Flexibility the owner needs
| Situation | What the app does |
|---|---|
| Customer cannot pay the last part | **Settle**: enter what was received, the rest becomes maf, contract closes |
| Early full payment | Settle, with some or all remaining interest as maf |
| Give a discount but keep the contract open | Maf only |
| Change dates or kisti amount | Reschedule the remaining baki |
| Late fee | Extra charge, added by hand only, never automatic |
| Customer returns the CNG | Take back at an agreed value, close the contract |
| Wrong entry | Cancel it, enter it again; history stays |

### Settle example
Baki 3,20,000 = principal 2,90,000 + interest 30,000. The customer pays 3,00,000 and 20,000 is maf.
Maf comes off interest first. Interest earned is 10,000, the principal is fully recovered, and baki is 0.
If 40,000 were maf: interest earned 0, and a loss of 10,000.

## Parts rules
- Stock is a quantity per product, in one unit (piece, bottle, litre). Each packing size is its own product.
- Cost is the moving average.
- Selling price can be changed on each sale.
- Stock can never go below zero.
- Each product on a bill can have a discount, and the whole bill another one, in taka or percent.
- A salesman can never sell below cost, and is not told the cost. The owner can, after a warning.
- Goods can come back, all or some, with or without the bill. The value comes off the baki first; the rest goes back in money. Good goods go back into stock, damaged ones do not.
- Counting a product sets its stock to what was counted. The difference is stock loss, or stock found.
- A bill cannot be deleted while a return stands on it.

## Shop expenses
- **Fixed monthly**: rent, salaries, internet. Set once; every month the app lists them and the owner taps "Dilam". The amount can be changed for that month.
- **Anytime**: electricity, tea, repairs. The owner can add new expense names.
- An expense belongs to the month it is **for**, not the month it is paid. An unpaid December bill still lowers December profit.
- An expense can be paid at once, in part or later. A month still to come cannot be entered.
- Staff advance is not an expense. It is taken off when the salary is entered, and never more than is open.
- Shop security deposit is not an expense if it will come back.

## Profit
- CNG profit = CNG sales − CNG cost + interest received − settlement loss + late fees − CNG expenses
- Parts profit = parts sales − parts cost − parts expenses − parts loss
- **Real profit = CNG profit + parts profit − common expenses**

Profit on the vehicle counts on the day of sale. Interest counts only as money comes in. So profit and cash in hand are different numbers, and the app always shows both.

## Defaults still to confirm with the owner
The app must work with the default and be easy to change.

| Question | Default |
|---|---|
| Is the interest rate per year or once for the whole contract? | Per year, flat. It is a setting, and the taka amount can be typed over |
| Are parts sold on baki? | Yes, allowed. A setting can turn it off |
| Who pays CNG registration? | If the owner pays, before sale it is added to unit cost; after sale it is a CNG expense. If the customer pays directly, it is not recorded |

## Not in version 1
Customer booking advance, supplier returns and discounts, business loans, barcode, SMS reminders, unit conversion. Add only when the owner asks.
