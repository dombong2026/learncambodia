// The server renders the correct current destination. Keep native anchor navigation,
// and replay the capsule's motion across full-page navigations without a delay.
const pendingKey = 'learncambodia.study-dock.pending.v1';

type PendingMotion = { from: string; to: string; path: string; at: number };

function isIndex(value: unknown): value is string {
    return typeof value === 'string' && /^[0-4]$/.test(value);
}

function initMobileStudyNavigation(): void {
    const nav = document.querySelector<HTMLElement>('[data-mobile-study-navigation]');
    if (!nav) return;

    const links = Array.from(nav.querySelectorAll<HTMLAnchorElement>('[data-mobile-study-link]'));
    const current = nav.dataset.activeIndex;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const mobile = window.matchMedia('(max-width: 1023.98px)');
    let pending: PendingMotion | null = null;

    try {
        const raw = window.sessionStorage.getItem(pendingKey);
        window.sessionStorage.removeItem(pendingKey);
        if (raw) pending = JSON.parse(raw) as PendingMotion;
    } catch { /* Storage may be disabled; server-rendered state remains correct. */ }

    const restoreCurrent = (): void => {
        if (isIndex(current)) nav.dataset.activeIndex = current;
        else delete nav.dataset.activeIndex;
    };

    const animateArrival = mobile.matches && !reduced.matches && pending &&
        isIndex(pending.from) && isIndex(pending.to) && pending.from !== pending.to &&
        pending.to === current && pending.path === window.location.pathname &&
        Number.isFinite(pending.at) && Date.now() - pending.at >= 0 && Date.now() - pending.at < 15_000;

    if (animateArrival && pending) {
        nav.dataset.activeIndex = pending.from;
        // Commit the starting position, then let CSS transition to the authoritative route.
        requestAnimationFrame(() => requestAnimationFrame(() => {
            nav.dataset.motionReady = '';
            restoreCurrent();
        }));
    } else {
        nav.dataset.motionReady = '';
    }

    for (const link of links) {
        link.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey ||
                event.ctrlKey || event.shiftKey || event.altKey || !mobile.matches || reduced.matches) return;

            const target = link.dataset.mobileStudyLink;
            if (!isIndex(target)) return;

            link.dataset.motionTap = '';
            link.addEventListener('animationend', () => delete link.dataset.motionTap, { once: true });
            nav.dataset.activeIndex = target;
            if (isIndex(current) && current !== target) {
                try {
                    const destination = new URL(link.href, window.location.href);
                    window.sessionStorage.setItem(pendingKey, JSON.stringify({
                        from: current, to: target, path: destination.pathname, at: Date.now(),
                    } satisfies PendingMotion));
                } catch { /* Motion remains optional when storage is unavailable. */ }
            }
            // No preventDefault, timeout, history manipulation, or network request.
        });
    }

    // Back/forward cache restores the original page, not its previously tapped destination.
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        restoreCurrent();
        links.forEach(link => delete link.dataset.motionTap);
    });
}

initMobileStudyNavigation();
