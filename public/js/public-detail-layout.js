/* Public detail layout only. Native details and links remain usable without JS. */
(() => {
    document.querySelectorAll('[data-public-detail-layout]').forEach((page) => {
        const header = document.querySelector('.public-site-header');
        const nav = page.querySelector('.lc-detail-nav');
        const rail = page.querySelector('.lc-detail-action');
        const modules = page.querySelector('[data-curriculum-modules]');
        const controls = page.querySelector('[data-curriculum-controls]');
        if (modules && controls) {
            const items = [...modules.querySelectorAll('details.course-outline-module')];
            controls.hidden = items.length === 0;
            controls.querySelector('[data-curriculum-expand]')?.addEventListener('click', () => items.forEach(item => { item.open = true; }));
            controls.querySelector('[data-curriculum-collapse]')?.addEventListener('click', () => items.forEach(item => { item.open = false; }));
        }
        const measure = () => {
            const offset = (header?.getBoundingClientRect().height || 0) + 12;
            page.style.setProperty('--lc-detail-sticky-top', offset + 'px');
            const navHeight = nav?.getBoundingClientRect().height || 0;
            page.style.setProperty('--lc-detail-nav-height', navHeight + 'px');
            rail?.toggleAttribute('data-rail-too-tall', rail.getBoundingClientRect().height + offset + 16 > window.innerHeight);
            nav?.toggleAttribute('data-nav-too-tall', navHeight + offset + 100 > window.innerHeight);
        };
        measure();
        window.addEventListener('resize', measure, {passive: true});
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(measure);
            [header, nav, rail].filter(Boolean).forEach(element => observer.observe(element));
        }
    });
})();
