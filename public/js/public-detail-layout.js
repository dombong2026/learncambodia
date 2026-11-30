/* Public detail layout only. Native details and links remain usable without JS. */
(() => {
    document.querySelectorAll('[data-public-detail-layout]').forEach((page) => {
        const header = document.querySelector('.public-site-header');
        const nav = page.querySelector('.lc-detail-nav');
        const learning = page.classList.contains('lc-detail-page--learning');
        const rail = page.querySelector(learning ? '.lc-detail-action' : '.lc-detail-card');
        const card = page.querySelector('.lc-detail-card');
        const railContainer = page.querySelector('.lc-detail-rail');
        const cover = card?.querySelector(':scope > :is(.detail-cover,.detail-cover-placeholder)');
        const faq = page.querySelector('[data-main-section="faq"]');
        const dialog = page.querySelector('[data-learning-auth-dialog]');
        if (dialog && typeof dialog.showModal === 'function') {
            let trigger = null;
            const selectMode = mode => {
                dialog.querySelectorAll('[data-auth-mode]').forEach(button => {
                    button.setAttribute('aria-pressed', String(button.dataset.authMode === mode));
                });
                dialog.querySelectorAll('[data-auth-form]').forEach(form => {
                    form.hidden = form.dataset.authForm !== mode;
                });
            };
            page.querySelectorAll('[data-detail-auth-trigger]').forEach(link => {
                link.addEventListener('click', event => {
                    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    trigger = link;
                    selectMode('login');
                    dialog.showModal();
                });
            });
            dialog.querySelectorAll('[data-auth-mode]').forEach(button => button.addEventListener('click', () => selectMode(button.dataset.authMode)));
            dialog.querySelector('[data-auth-close]')?.addEventListener('click', () => dialog.close());
            dialog.addEventListener('close', () => trigger?.focus({preventScroll:true}));
            if (dialog.dataset.reopen) {
                selectMode(dialog.dataset.reopen);
                dialog.showModal();
            }
        }
        let faqWidth = 0;
        const reserveFaq = () => {
            if (!faq) return;
            if (!desktop.matches) {
                faq.style.removeProperty('min-block-size');
                faqWidth = 0;
                return;
            }
            const width = faq.getBoundingClientRect().width;
            if (!width || Math.abs(width - faqWidth) < 0.5) return;
            faqWidth = width;
            const probe = faq.cloneNode(true);
            probe.removeAttribute('id');
            probe.querySelectorAll('[id]').forEach(node => node.removeAttribute('id'));
            probe.setAttribute('aria-hidden','true');
            probe.inert = true;
            Object.assign(probe.style, {position:'absolute',visibility:'hidden',pointerEvents:'none',width:width+'px',minBlockSize:'0',boxSizing:'border-box'});
            probe.querySelectorAll('details').forEach(item => { item.open = true; });
            faq.parentElement.append(probe);
            const height = Math.ceil(probe.getBoundingClientRect().height);
            probe.remove();
            faq.style.minBlockSize = height+'px';
        };
        const desktop = window.matchMedia('(min-width: 1024px) and (min-height: 760px)');
        const overview = page.querySelector('#course-overview');
        const outerHeading = overview?.querySelector(':scope > h2');
        const leadingHeading = overview?.querySelector('.course-learning-checklist')?.firstElementChild;
        if (outerHeading && leadingHeading?.matches('h1,h2,h3,h4') &&
            !leadingHeading.id && !leadingHeading.querySelector('[id],a,button,img,video,iframe') &&
            leadingHeading.textContent.trim().toLocaleLowerCase() === outerHeading.textContent.trim().toLocaleLowerCase()) {
            leadingHeading.hidden = true;
        }
        const modules = page.querySelector('[data-curriculum-modules]');
        const controls = page.querySelector('[data-curriculum-controls]');
        if (modules && controls) {
            const items = [...modules.querySelectorAll('details.course-outline-module')];
            controls.hidden = items.length === 0;
            controls.querySelector('[data-curriculum-expand]')?.addEventListener('click', () => items.forEach(item => { item.open = true; }));
            controls.querySelector('[data-curriculum-collapse]')?.addEventListener('click', () => items.forEach(item => { item.open = false; }));
        }
        const measure = () => {
            const headerHeight = header?.getBoundingClientRect().height || 0;
            const scrolled = !!(learning && desktop.matches &&
                window.scrollY >= headerHeight + 8);
            page.toggleAttribute('data-lc-scrolled', scrolled);
            const offset = headerHeight + 12;
            if (learning && card) {
                // Keep the media in layout for stable sticky geometry, but scroll its
                // entire height out of view. No height changes when FAQs toggle.
                const mediaHeight = cover && rail ? Math.max(0, rail.getBoundingClientRect().top - card.getBoundingClientRect().top) : 0;
                page.style.setProperty('--lc-media-height', mediaHeight+'px');
                const fits = desktop.matches && (rail?.getBoundingClientRect().height || 0) + offset + 16 <= window.innerHeight;
                card.toggleAttribute('data-rail-too-tall', !fits);
                const collapsed = !!(cover && railContainer && fits &&
                    railContainer.getBoundingClientRect().top + mediaHeight <= offset);
                page.toggleAttribute('data-lc-media-collapsed', collapsed);
                reserveFaq();
            }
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
        document.fonts?.ready.then(() => { faqWidth = 0; measure(); });
        window.addEventListener('resize', measure, {passive: true});
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(measure);
            [header, nav, rail, cover, faq].filter(Boolean).forEach(element => observer.observe(element));
        }
    });
})();
