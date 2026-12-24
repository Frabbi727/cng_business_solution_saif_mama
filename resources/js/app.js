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
