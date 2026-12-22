const mobileMenu = document.querySelector('[data-client-menu]');
const accountMenu = document.querySelector('[data-client-account]');
const menus = [mobileMenu, accountMenu].filter(Boolean);

for (const menu of menus) {
    const summary = menu.querySelector('summary');
    const syncState = () => {
        summary.setAttribute('aria-expanded', String(menu.open));
        if (menu === mobileMenu) {
            const label = menu.dataset?.menuLabel || 'cliente';
            summary.setAttribute('aria-label', `${menu.open ? 'Cerrar' : 'Abrir'} menú del ${label}`);
        }
    };
    const closeMenu = () => {
        menu.open = false;
        syncState();
    };

    menu.addEventListener('toggle', () => {
        syncState();
        if (menu.open) {
            for (const other of menus) {
                if (other !== menu) other.open = false;
            }
        }
    });
    menu.addEventListener('click', (event) => {
        if (event.target.closest('a')) closeMenu();
    });
    document.addEventListener('click', (event) => {
        if (menu.open && !menu.contains(event.target)) closeMenu();
    });
    menu.addEventListener('focusout', (event) => {
        if (menu.open && !menu.contains(event.relatedTarget)) closeMenu();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.open) {
            event.preventDefault();
            closeMenu();
            summary.focus();
        }
    });
    if (menu === mobileMenu) {
        window.matchMedia('(min-width: 1100px)').addEventListener('change', (event) => {
            if (event.matches) closeMenu();
        });
    }
    syncState();
}
