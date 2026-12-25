# Mobil: what to buy, product history, and old prices: design

Status: approved by the owner on 26/12/2026.

**Why:** the Buy page opened with only a search box, a product did not show its earlier prices, and two screens could use an old or a new selling price without saying so.

**Approach:** read what is already saved. Price changes come from the activity log, purchases and sales from their own lines. Rejected: a new price history table, which would hold the same facts twice and start empty.

## 1. Buy page before a product is chosen
- Search, category, and three choices with their counts: To buy (at or below the low stock level), All, None in stock.
- Opens on To buy, or on All when nothing is low. The product shortest of its low stock level comes first.
- Each row: name, stock and its low level, average cost, selling price, last purchase (date, price each), Buy.
- Only products that can be bought now. 25 rows a page.

## 2. History on the page of a product
- Tabs: Price changes, Purchases, Sales. Newest first, 15 rows a page. Deleted purchases and bills are left out.
- Price changes: date, old, new, difference, who. The first price is marked as such.
- Purchases: date, supplier, quantity, price each. Sales: date, bill, quantity, price each after discounts, profit.
- Costs, purchases and profit are for the owner only. A salesman sees price changes, and sales without profit.

## 3. Old prices
- A cart that is taken back keeps its price. When the selling price has changed since, the cart says so (old and new) and one tap takes the new prices. It never changes by itself.
- A return without a bill still suggests the present price, and shows the earlier selling prices beside it.

**Not included:** new tables, changes to cost, batches, price changes by themselves.
