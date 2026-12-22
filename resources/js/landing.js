const landing = document.querySelector('[data-landing-page]');

if (landing) {
    const menu = landing.querySelector('[data-public-menu]');
    const summary = menu.querySelector('summary');
    const closeMenu = () => { menu.open = false; };

    menu.addEventListener('toggle', () => {
        summary.setAttribute('aria-expanded', String(menu.open));
        summary.setAttribute('aria-label', menu.open ? 'Cerrar menú de navegación' : 'Abrir menú de navegación');
    });
    menu.addEventListener('click', (event) => {
        if (event.target.closest('a')) closeMenu();
    });
    document.addEventListener('click', (event) => {
        if (menu.open && !menu.contains(event.target)) closeMenu();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.open) {
            event.preventDefault();
            closeMenu();
            summary.focus();
        }
    });
    window.matchMedia('(min-width: 1024px)').addEventListener('change', (event) => {
        if (event.matches) closeMenu();
    });

    const links = [...landing.querySelectorAll('[data-section-link]')];
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            const visible = entries.filter((entry) => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
            if (!visible.length) return;
            const current = `#${visible[0].target.id}`;
            links.forEach((link) => {
                if (link.getAttribute('href') === current) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            });
        }, { rootMargin: '-20% 0px -55% 0px' });
        landing.querySelectorAll('[data-landing-section]').forEach((section) => observer.observe(section));
    }

    const carousel = landing.querySelector('[data-services-carousel]');
    if (carousel) {
        const track = carousel.querySelector('[data-carousel-track]');
        const cards = [...track.querySelectorAll('.landing-service-card')];
        const controls = carousel.querySelector('[data-carousel-controls]');
        const previous = carousel.querySelector('[data-carousel-previous]');
        const next = carousel.querySelector('[data-carousel-next]');
        const position = carousel.querySelector('[data-carousel-position]');
        const dots = carousel.querySelector('[data-carousel-dots]');
        let index = 0;
        let visible = 1;

        const maxIndex = () => Math.max(0, cards.length - visible);
        const cardStep = () => cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : cards[0]?.offsetWidth || 0;
        const render = () => {
            const overflow = maxIndex() > 0;
            controls.hidden = !overflow;
            dots.hidden = !overflow;
            previous.disabled = !overflow || index === 0;
            next.disabled = !overflow || index === maxIndex();
            position.textContent = `${index + 1}–${Math.min(index + visible, cards.length)} de ${cards.length}`;
            if (dots.children.length !== maxIndex() + 1) {
                dots.replaceChildren();
                for (let value = 0; value <= maxIndex(); value++) {
                    const dot = document.createElement('button');
                    dot.type = 'button';
                    dot.className = 'landing-carousel-dot';
                    dot.setAttribute('aria-label', `Mostrar servicios ${value + 1} a ${Math.min(value + visible, cards.length)}`);
                    dot.addEventListener('click', () => goTo(value));
                    dots.append(dot);
                }
            }
            [...dots.children].forEach((dot, value) => dot.setAttribute('aria-current', String(value === index)));
        };
        const goTo = (value) => {
            index = Math.max(0, Math.min(value, maxIndex()));
            track.scrollTo({ left: index * cardStep(), behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
            render();
        };
        const resize = () => {
            const width = cards[0]?.getBoundingClientRect().width || 1;
            const gap = parseFloat(getComputedStyle(track).gap) || 0;
            visible = Math.max(1, Math.min(cards.length, Math.round((track.clientWidth + gap) / (width + gap))));
            goTo(Math.min(index, maxIndex()));
        };
        previous.addEventListener('click', () => goTo(index - 1));
        next.addEventListener('click', () => goTo(index + 1));
        track.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
            event.preventDefault();
            goTo(index + (event.key === 'ArrowRight' ? 1 : -1));
        });
        track.addEventListener('scroll', () => {
            const current = Math.max(0, Math.min(Math.round(track.scrollLeft / (cardStep() || 1)), maxIndex()));
            if (current !== index) { index = current; render(); }
        }, { passive: true });
        window.addEventListener('resize', resize);
        resize();
    }
}
