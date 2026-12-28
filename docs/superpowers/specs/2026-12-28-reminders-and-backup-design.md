# Reminders and backup

Approved by the owner on 2026-12-28. Built from this page, without a separate plan.

## Reminders

**Why:** after login the owner should see what to collect and pay today and what is coming, so nothing is missed.

- Every open thing gives a row: late, today, next 7 days, later (only the next date of each), and dues without a date.
- Sources: CNG instalments, loan installments and CC end dates, lent money, monthly expenses not entered (last, this and next month), customer dues outside an instalment plan, supplier dues, unpaid expense bills.
- Worked out from the records each time. Nothing is stored, so a paid row is gone by itself.
- Home shows the first rows of each group, `/reminders` shows all. The bell on every page counts late and today.
- A salesman sees only the CNG instalments.
- Approaches: a pay-by date on every due (one more box to fill, refused by the owner), stored notifications (go stale after a correction), or worked out live. Picked: live.
- Not included: SMS, push messages, pay-by dates on Mobil and supplier dues.

## Backup

**Why:** the shop's data must survive a mistake or a broken file, and the owner must be able to go back without a programmer.

- Every night at 23:30 by the job on the Mac (launchd), which works while the app is closed. A timer inside the app would miss those nights. An online copy needs a paid service.
- Each kind keeps its own newest 10: nightly, made by hand, uploaded, and the copy made before going back. So pressing "Back up now" often never pushes out the nights.
- The page is for the owner only: list, back up now, download, upload, go back.
- Going back never works on the live data until the end:
  1. check that the file is a backup of this app;
  2. load it into a separate check database, bring it up to date with the app's migrations, and require an active owner;
  3. stop other saves, copy today's data;
  4. replace the live data in one transaction, so it happens completely or not at all;
  5. everyone logs in again.
- It asks for the owner's password.
- Not included: pictures (the logo file), online copies.
