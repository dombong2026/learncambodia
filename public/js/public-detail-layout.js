/* Public detail layout only. Native details and links remain usable without JS. */
(() => {
    document.querySelectorAll('[data-public-detail-layout]').forEach((page) => {
        const header = document.querySelector('.public-site-header');
        const nav = page.querySelector('.lc-detail-nav');
        const learning = page.classList.contains('lc-detail-page--learning');
        const rail = page.querySelector(learning ? '.lc-detail-action' : '.lc-detail-card');
        const compact = page.querySelector('.lc-detail-scrollbar');
        const desktop = window.matchMedia('(min-width: 1024px) and (min-height: 760px)');
        const overview = page.querySelector('#course-overview');
        const outerHeading = overview?.querySelector(':scope > h2');
        const leadingHeading = overview?.querySelector('.course-learning-checklist')?.firstElementChild;
        if (outerHeading && leadingHeading?.matches('h1,h2,h3,h4') &&
            !leadingHeading.id && !leadingHeading.querySelector('[id],a,button,img,video,iframe') &&
            leadingHeading.textContent.trim().toLocaleLowerCase() === outerHeading.textContent.trim().toLocaleLowerCase()) {
            leadingHeading.hidden = true;
        }
        page.querySelectorAll('a[href^="#"]').forEach(link => {
            link.addEventListener('click', () => {
                const id = link.getAttribute('href').slice(1);
                const target = document.getElementById(id);
                if (target?.matches('.lc-support-section')) target.open = true;
            });
        });
        const modules = page.querySelector('[data-curriculum-modules]');
        const controls = page.querySelector('[data-curriculum-controls]');
        if (modules && controls) {
            const items = [...modules.querySelectorAll('details.course-outline-module')];
            controls.hidden = items.length === 0;
            controls.querySelector('[data-curriculum-expand]')?.addEventListener('click', () => items.forEach(item => { item.open = true; }));
            controls.querySelector('[data-curriculum-collapse]')?.addEventListener('click', () => items.forEach(item => { item.open = false; }));
        }
        const measure = () => {
            const scrolled = !!(learning && compact && header && desktop.matches &&
                window.scrollY >= header.getBoundingClientRect().height + 8 &&
                page.getBoundingClientRect().bottom > 68);
            if (compact) compact.hidden = !scrolled;
            if (learning && compact && header) document.body.toggleAttribute('data-lc-compact-detail', scrolled);
            page.toggleAttribute('data-lc-scrolled', scrolled);
            const offset = (scrolled ? compact.getBoundingClientRect().height : (header?.getBoundingClientRect().height || 0)) + 12;
            page.style.setProperty('--lc-detail-sticky-top', offset + 'px');
            const navHeight = nav?.getBoundingClientRect().height || 0;
            page.style.setProperty('--lc-detail-nav-height', navHeight + 'px');
            rail?.toggleAttribute('data-rail-too-tall', rail.getBoundingClientRect().height + offset + 16 > window.innerHeight);
            nav?.toggleAttribute('data-nav-too-tall', navHeight + offset + 100 > window.innerHeight);
        };
        let scheduled = false;
        const schedule = () => {
            if (scheduled) return;
            scheduled = true;
            requestAnimationFrame(() => { scheduled = false; measure(); });
        };
        if (learning) window.addEventListener('scroll', schedule, {passive: true});
        measure();
        window.addEventListener('resize', measure, {passive: true});
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(measure);
            [header, nav, rail].filter(Boolean).forEach(element => observer.observe(element));
        }
    });
})();
