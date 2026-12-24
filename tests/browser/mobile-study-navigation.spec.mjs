import { test, expect } from '@playwright/test';

const dockSelector = '[data-mobile-study-navigation]';
const destinations = ['/courses', '/assessments/exams', '/assessments/quizzes', '/dictionary', '/library'];
const iconNames = ['courses', 'exams', 'quizzes', 'dictionary', 'library'];
const labels = {
    en: ['Courses', 'Exams', 'Quizzes', 'Dictionary', 'Library'],
    km: ['វគ្គសិក្សា', 'ការប្រឡង', 'កម្រងសំណួរ', 'វចនានុក្រម', 'បណ្ណាល័យ'],
    zh: ['课程', '考试', '测验', '词典', '图书馆'],
};

async function checkGeometry(page) {
    const dock = page.locator(dockSelector);
    await expect(dock).toBeVisible();
    const geometry = await dock.evaluate(el => {
        const box = el.getBoundingClientRect();
        return {
            left: box.left, right: box.right, bottom: box.bottom, top: box.top,
            vw: document.documentElement.clientWidth, vh: window.innerHeight,
            documentWidth: document.documentElement.scrollWidth,
            links: [...el.querySelectorAll('a')].map(link => {
                const rect = link.getBoundingClientRect();
                const label = link.querySelector('.public-mobile-nav-label');
                const text = document.createRange();
                text.selectNodeContents(label);
                const textRect = text.getBoundingClientRect();
                return { width: rect.width, height: rect.height, left: rect.left, right: rect.right,
                    textFits: textRect.left >= rect.left - 1 && textRect.right <= rect.right + 1 };
            }),
        };
    });
    expect(geometry.left).toBeGreaterThanOrEqual(0);
    expect(geometry.right).toBeLessThanOrEqual(geometry.vw + 1);
    expect(geometry.bottom).toBeLessThan(geometry.vh);
    expect(geometry.documentWidth).toBeLessThanOrEqual(geometry.vw + 1);
    expect(geometry.links).toHaveLength(5);
    for (const link of geometry.links) {
        expect(link.width).toBeGreaterThanOrEqual(44);
        expect(link.height).toBeGreaterThanOrEqual(44);
        expect(link.textFits).toBe(true);
    }
    for (let index = 1; index < geometry.links.length; index++) {
        expect(geometry.links[index].left).toBeGreaterThanOrEqual(geometry.links[index - 1].right - 1);
    }
}

test('study dock is responsive and preserves the desktop header', async ({ page }, info) => {
    await page.goto('/courses?lang=en');
    const dock = page.locator(dockSelector);
    const width = page.viewportSize().width;
    if (width >= 1024) {
        await expect(dock).toBeHidden();
        await expect(page.locator('[data-header-primary-links]')).toBeVisible();
    } else {
        await checkGeometry(page);
        await expect(page.locator('[data-header-primary-links]')).toBeHidden();
    }

    if (info.project.name !== 'desktop-chromium') return;
    for (const viewport of [320, 390, 768, 1023, 1024]) {
        await page.setViewportSize({ width: viewport, height: 800 });
        if (viewport === 1024) {
            await expect(dock).toBeHidden();
            await expect(page.locator('[data-header-primary-links]')).toBeVisible();
        } else {
            await checkGeometry(page);
            // The public site uses smooth scrolling; wait for the actual scroll boundary before measuring.
            await page.evaluate(() => window.scrollTo({ top: document.scrollingElement.scrollHeight, behavior: 'instant' }));
            await expect.poll(() => page.evaluate(() => {
                const scroller = document.scrollingElement;
                return Math.abs(scroller.scrollHeight - scroller.clientHeight - scroller.scrollTop);
            })).toBeLessThanOrEqual(2);
            const footer = page.locator('footer.public-site-footer');
            await expect.poll(async () => {
                const [footerRect, dockRect] = await Promise.all([footer.boundingBox(), dock.boundingBox()]);
                return footerRect.y + footerRect.height - dockRect.y;
            }).toBeLessThanOrEqual(2);
        }
    }
});

test('five SVG links remain localized and fit at 320px, including Khmer', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    for (const [locale, expected] of Object.entries(labels)) {
        await page.goto('/courses?lang=' + locale);
        const dock = page.locator(dockSelector);
        await expect(dock.locator('a')).toHaveText(expected);
        await expect(dock.locator('svg[aria-hidden="true"]')).toHaveCount(5);
        expect(await dock.locator('svg').evaluateAll(icons => icons.map(icon => icon.dataset.studyIcon))).toEqual(iconNames);
        await expect(dock.locator('[data-study-icon="exams"] .public-mobile-nav-exam-check')).toHaveCount(1);
        await expect(dock.locator('[data-study-icon="quizzes"] .public-mobile-nav-question')).toHaveCount(1);
        await expect(dock.locator('[data-study-icon="dictionary"] .public-mobile-nav-dictionary-cover')).toHaveCount(1);
        await expect(dock.locator('[data-study-icon="library"] .public-mobile-nav-book')).toHaveCount(3);
        await expect(dock.locator('[aria-current="page"]')).toHaveText(expected[0]);
        const hrefs = await dock.locator('a').evaluateAll(links => links.map(link => {
            const url = new URL(link.href);
            return [url.pathname, url.searchParams.get('lang')];
        }));
        expect(hrefs).toEqual(destinations.map(path => [path, locale]));
        await checkGeometry(page);
    }
});

test('navigation, active capsule, browser history and reduced motion remain correct', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.emulateMedia({ reducedMotion: 'no-preference', colorScheme: 'light' });
    await page.goto('/courses?lang=en');
    const dock = page.locator(dockSelector);
    const indicator = dock.locator('[data-mobile-study-indicator]');
    await expect(dock.locator('a[aria-current] svg')).toHaveCSS('animation-name', 'study-dock-cap-lift');
    const motion = {1: ['.public-mobile-nav-exam-check', 'study-dock-check-draw'], 2: ['.public-mobile-nav-question', 'study-dock-question-spring'], 4: ['.public-mobile-nav-book', 'study-dock-book-sway']};
    // Native navigation is never delayed or intercepted.
    for (const i of [1, 2, 4]) {
        await Promise.all([
            page.waitForURL(url => url.pathname === destinations[i]),
            dock.locator('[data-mobile-study-link="' + i + '"]').click(),
        ]);
        await expect(dock.locator('a[aria-current]')).toHaveCount(1);
        await expect(dock.locator('a[aria-current]')).toHaveAttribute('data-mobile-study-link', String(i));
        await expect(dock).toHaveAttribute('data-active-index', String(i));
        const [part, animation] = motion[i];
        for (const element of await dock.locator('a[aria-current] ' + part).all()) {
            await expect(element).toHaveCSS('animation-name', animation);
        }
        await expect.poll(async () => {
            const selected = await dock.locator('a[aria-current]').boundingBox();
            const capsule = await indicator.boundingBox();
            return Math.abs(capsule.x - selected.x);
        }).toBeLessThan(2);
    }
    await page.goBack();
    await expect(dock.locator('a[aria-current]')).toHaveAttribute('data-mobile-study-link', '2');
    await expect(dock).toHaveAttribute('data-active-index', '2');

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await expect(indicator).toHaveCSS('transition-duration', '0s');
    await expect(dock.locator('a[aria-current] svg')).toHaveCSS('animation-name', 'none');
    await expect(dock.locator('a[aria-current] .public-mobile-nav-question')).toHaveCSS('animation-name', 'none');
    await page.keyboard.press('Tab');
    await dock.locator('a[aria-current]').focus();
    await expect(dock.locator('a[aria-current]')).toBeFocused();
    await expect(dock.locator('a[aria-current]')).toHaveCSS('outline-style', 'solid');
});

function rgba(value) {
    const parts = value.match(/\d*\.?\d+/g).map(Number);
    return [...parts.slice(0, 3), parts[3] ?? 1];
}

function luminance(rgb) {
    return rgb.slice(0, 3).map(n => n / 255).map(n => n <= .04045 ? n / 12.92 : ((n + .055) / 1.055) ** 2.4)
        .reduce((sum, n, i) => sum + n * [.2126, .7152, .0722][i], 0);
}

function contrast(a, b) {
    const x = luminance(a), y = luminance(b);
    return (Math.max(x, y) + .05) / (Math.min(x, y) + .05);
}

async function assertGlass(dock, expectedAlpha) {
    const appearance = await dock.evaluate(el => {
        const style = getComputedStyle(el);
        return {
            surface: style.backgroundColor,
            blur: style.backdropFilter || style.webkitBackdropFilter,
            ink: getComputedStyle(el.querySelector('a:not([aria-current])')).color,
            activeInk: getComputedStyle(el.querySelector('a[aria-current]')).color,
            activeSurface: getComputedStyle(el.querySelector('[data-mobile-study-indicator]'), '::before').backgroundImage,
            inkTransitionDuration: getComputedStyle(el.querySelector('a:not([aria-current])')).transitionDuration,
        };
    });
    const surface = rgba(appearance.surface), ink = rgba(appearance.ink);
    expect(surface[3]).toBeCloseTo(expectedAlpha, 2);
    expect(appearance.blur).toContain('blur(24px)');
    expect(appearance.activeInk).not.toBe(appearance.ink);
    // The new palette must be applied immediately on a theme switch, not after a fade.
    expect(appearance.inkTransitionDuration).toBe('0s');
    expect(ink).toEqual(expectedAlpha === .55 ? [12, 35, 23, 1] : [246, 255, 249, 1]);
    const activeInk = rgba(appearance.activeInk);
    const stops = (appearance.activeSurface.match(/rgba?\([^)]+\)/g) || []).map(rgba);
    expect(stops).toHaveLength(2);
    // Contrast must survive both extremes of the blurred backdrop, including
    // the hover ink on the base and both translucent active gradient stops.
    for (const backdrop of [0, 255]) {
        const composite = surface.slice(0, 3).map(channel => channel * surface[3] + backdrop * (1 - surface[3]));
        expect(contrast(composite, ink)).toBeGreaterThanOrEqual(4.5);
        expect(contrast(composite, activeInk)).toBeGreaterThanOrEqual(4.5);
        for (const stop of stops) {
            const pill = stop.slice(0, 3).map((channel, index) => channel * stop[3] + composite[index] * (1 - stop[3]));
            expect(contrast(pill, activeInk)).toBeGreaterThanOrEqual(4.5);
        }
    }
}

test('light and dark glass follow the existing manual theme', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.addInitScript(() => localStorage.setItem('learncambodia.theme.v1', 'light'));
    await page.goto('/courses?lang=en');
    const dock = page.locator(dockSelector);
    const light = await dock.evaluate(el => getComputedStyle(el).backgroundColor);
    await assertGlass(dock, .55);
    await checkGeometry(page);
    await page.locator('[aria-controls="profile-menu"]').click();
    await page.locator('#profile-menu [data-theme-toggle]').click();
    await expect(page.locator('html')).toHaveClass(/\bdark\b/);
    const dark = await dock.evaluate(el => getComputedStyle(el).backgroundColor);
    expect(dark).not.toBe(light);
    await assertGlass(dock, .60);
    const blur = await dock.evaluate(el => {
        const style = getComputedStyle(el);
        return style.backdropFilter || style.webkitBackdropFilter;
    });
    expect(blur).toContain('blur(24px)');
    await checkGeometry(page);
});
