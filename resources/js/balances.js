const BANGLA = '০১২৩৪৫৬৭৮৯';
const HIGHEST = 99999999999;

// A typed amount in whole paisa, read as App\Support\Money::parseOrZero does. Zero while it is not an amount yet.
function paisa(typed) {
    const amount = String(typed ?? '').replace(/[৳\s]/g, '').replace(/[০-৯]/g, (digit) => BANGLA.indexOf(digit));

    if (!/^(\d+|\d{1,2}(,\d{2})*,\d{3}|\d{1,3}(,\d{3})+)(\.\d{1,2})?$/.test(amount)) {
        return 0;
    }

    const value = Math.round(Number(amount.replaceAll(',', '')) * 100);

    return value > HIGHEST ? 0 : value;
}

function taka(amount) {
    const digits = amount % 100 === 0 ? 0 : 2;

    return (amount < 0 ? '-' : '') + '৳' + (Math.abs(amount) / 100).toLocaleString('en-IN', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

const sum = (amounts) => amounts.reduce((total, amount) => total + amount, 0);

/**
 * What each touched account holds now and after the entry on the page. Only to show: the server works out what is saved.
 *
 * Each part says which way its money goes (out), its account or payment lines, and its amounts: paths to a box or to a list of boxes,
 * and fixed for an amount the server worked out.
 */
export function balancesAfter(accounts, parts, read) {
    const changes = new Map();

    for (const { out, account, lines, amounts = [], fixed = null } of parts) {
        const boxes = amounts.map(read).flatMap((typed) => (typed !== null && typeof typed === 'object' ? Object.values(typed) : [typed]));
        const total = sum(boxes.map(paisa)) + paisa(fixed);
        const rows = lines ? Object.values(read(lines) ?? {}) : [{ money_account_id: read(account) }];

        for (const row of rows) {
            const amount = rows.length > 1 ? paisa(row?.amount) : total;
            const id = String(row?.money_account_id ?? '');

            if (amount !== 0 && accounts[id]) {
                changes.set(id, (changes.get(id) ?? 0) + (out ? -amount : amount));
            }
        }
    }

    return [...changes].map(([id, change]) => {
        const now = Math.round(Number(accounts[id].balance) * 100);

        return { name: accounts[id].name, now: taka(now), after: taka(now + change), below: now + change < 0 };
    });
}
