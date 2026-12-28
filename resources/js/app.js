import { balancesAfter } from './balances';

const root = document.documentElement;
const wide = window.matchMedia('(min-width: 64rem)');

function describeMenu() {
    const open = wide.matches ? !root.classList.contains('menu-mini') : root.classList.contains('menu-open');
    document.querySelector('#menu-toggle')?.setAttribute('aria-expanded', String(open));
}

function setMini(mini) {
    root.classList.toggle('menu-mini', mini);
    localStorage.setItem('menu', mini ? 'mini' : 'full');
    describeMenu();
}

function setDrawer(open) {
    root.classList.toggle('menu-open', open);
    describeMenu();
    (open ? document.querySelector('.side-menu a') : document.querySelector('#menu-toggle'))?.focus();
}

document.addEventListener('click', (event) => {
    if (event.target.closest('#menu-toggle')) {
        wide.matches ? setMini(!root.classList.contains('menu-mini')) : setDrawer(!root.classList.contains('menu-open'));
    } else if (event.target.closest('.menu-shade')) {
        setDrawer(false);
    } else if (event.target.closest('.side-menu summary') && wide.matches && root.classList.contains('menu-mini')) {
        // A group cannot show its pages in the narrow menu, so widen it first.
        event.preventDefault();
        event.target.closest('details').open = true;
        setMini(false);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && root.classList.contains('menu-open')) {
        setDrawer(false);
    }
});

wide.addEventListener('change', () => {
    root.classList.remove('menu-open');
    describeMenu();
});
describeMenu();

const DRAFT = 'sale-draft-';

function readDraft(key) {
    try {
        return JSON.parse(localStorage.getItem(key));
    } catch {
        return null;
    }
}

function writeDraft(key, draft) {
    try {
        draft === null ? localStorage.removeItem(key) : localStorage.setItem(key, JSON.stringify(draft));
    } catch {
        // Storage is full or switched off. The sale itself still works.
    }
}

// The next person on this device must not find the cart.
document.addEventListener('submit', (event) => {
    if (event.target.matches('[data-logout]')) {
        try {
            Object.keys(localStorage).filter((key) => key.startsWith(DRAFT)).forEach((key) => localStorage.removeItem(key));
        } catch {
            // Nothing was stored.
        }
    }
});

// The sales page. It keeps the unsaved cart in this browser and answers the shortcut keys. Every sum comes from the server.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('till', (userId) => ({
        cart: false,
        recovered: false,
        isReady: false,
        isSaved: false,

        async init() {
            const draft = readDraft(DRAFT + userId);

            if (draft?.form?.items?.length && this.count() === 0) {
                await this.$wire.loadCart(draft.form, draft.held ?? null, draft.request ?? '');
                this.recovered = this.count() > 0;
            }

            this.isReady = true;
        },

        count() {
            return Object.keys(this.$wire.form.items ?? {}).length;
        },

        remember() {
            // Read everything first, so that a change in any of it runs this again.
            const draft = JSON.parse(JSON.stringify({ form: this.$wire.form, held: this.$wire.heldCartId, request: this.$wire.requestId }));

            if (!this.isReady || this.isSaved) {
                return;
            }

            if (draft.form.new_customer) {
                draft.form.new_customer.nid = '';
            }

            writeDraft(DRAFT + userId, Object.keys(draft.form.items ?? {}).length ? draft : null);

            if (this.count() === 0) {
                this.recovered = false;
            }
        },

        forget() {
            writeDraft(DRAFT + userId, null);
            this.recovered = false;
        },

        saved() {
            this.isSaved = true;
            this.forget();
        },

        focusOn(...ids) {
            this.$nextTick(() => {
                const box = ids.map((id) => document.getElementById(id)).find(Boolean);
                box?.focus();
                box?.select?.();
            });
        },

        press(event) {
            if (document.querySelector('dialog[open]') || event.altKey || event.isComposing) {
                return;
            }

            const isTyping = event.target.matches('input, textarea, select');
            const key = event.key === '/' && !isTyping ? 'F2' : (event.key === 'Enter' && (event.ctrlKey || event.metaKey) ? 'F10' : event.key);

            if (key === 'Escape') {
                this.cart = false;
            } else if (!event.repeat && this.run(key)) {
                event.preventDefault();
            }
        },

        // Do what a shortcut key does. The buttons under the search call this too.
        run(key) {
            const actions = {
                F1: () => this.$refs.keys.showModal(),
                F2: () => { this.cart = false; this.focusOn('partSearch'); },
                F4: () => { this.cart = true; this.$dispatch('pick-customer'); },
                F6: () => this.count() && this.$refs.hold.showModal(),
                F7: () => { this.$wire.$refresh(); this.$refs.held.showModal(); },
                F8: () => { this.cart = true; this.focusOn('form.paid_now', 'form.lines.0.amount'); },
                F9: () => this.count() && this.$wire.payAll(),
                F10: () => this.count() && this.$wire.save(),
            };

            if (!Object.hasOwn(actions, key)) {
                return false;
            }

            actions[key]();

            return true;
        },
    }));
});

// A typed amount with its commas, such as 28800 as ৳28,800. Short amounts are easy to read as they are.
document.addEventListener('alpine:init', () => {
    window.Alpine.magic('taka', () => (typed) => {
        const amount = Number(String(typed ?? '').replaceAll(',', '').replace(/[০-৯]/g, (digit) => '০১২৩৪৫৬৭৮৯'.indexOf(digit)));

        return amount >= 1000 ? '৳' + amount.toLocaleString('en-IN', { maximumFractionDigits: 2 }) : '';
    });
});

// What an account holds now and after the entry on the page, while the amount is typed.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('balanceAfter', (accounts, parts) => ({
        get rows() {
            return balancesAfter(accounts, parts, (path) => this.$wire.$get(path));
        },
    }));
});

// On a short screen the menu scrolls, so bring the page you are on into sight.
document.addEventListener('livewire:navigated', () => document.querySelector('.menu-list [aria-current]')?.scrollIntoView({ block: 'nearest' }));
