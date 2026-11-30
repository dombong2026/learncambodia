import { test, expect } from '@playwright/test';
import { readFileSync, writeFileSync } from 'node:fs';

const fixtures = JSON.parse(readFileSync(new URL('./.qa-public-detail-fixtures.json', import.meta.url), 'utf8'));
const kinds = [
    ['course', '/courses', /^\/courses\/[^/]+\/?$/],
    ['quiz', '/assessments/quizzes', /^\/quizzes\/[0-9]{6}-[^/]+\/?$/],
    ['exam', '/assessments/exams', /^\/exams\/[0-9]{6}-[^/]+\/?$/],
    ['article', '/articles', /^\/articles\/[^/]+\/?$/],
    ['course assessments', '/exam-catalog', /^\/exam-catalog\/[^/]+\/?$/],
    ['specialized', '/assessments/quizzes', /^\/quizzes\/[0-9]{6}-[^/]+\/?$/],
];
const localeLabels = { en: 'Breadcrumb', km: 'ទីតាំងទំព័រ', zh: '面包屑导航' };

async function openPublishedDetail(page, kind) {
    const record = kinds.find(row => row[0] === kind);
    expect(record, 'known fixture kind').toBeTruthy();
    const [, catalog, pattern] = record;
    const fixture = fixtures[kind];
    expect(fixture, 'explicit isolated fixture: ' + kind).toBeTruthy();
    const response = await page.goto(catalog + '?lang=en');
    expect(response?.status(), 'catalog response').toBe(200);
    const expected = new URL(fixture, page.url());
    expect(expected.pathname).toMatch(pattern);
    if (kind !== 'article') {
        expect(await page.locator('a[href]').evaluateAll((links, path) =>
            links.some(link => new URL(link.href).pathname === path), expected.pathname),
            'published catalog link: ' + kind).toBeTruthy();
    }
    expected.searchParams.set('lang', 'en');
    const detail = await page.goto(expected.href);
    expect(detail?.status(), 'public detail HTTP status: ' + kind).toBe(200);
    if (kind === 'specialized') await expect(page).toHaveURL(/\/specialized-exams\//);
    await expect(page.locator('[data-public-detail-layout]')).toHaveCount(1);
    await expect(page.locator('body')).not.toContainText('PRIVATE_DETAIL_QA_QUESTION');
    await expect(page.locator('[data-exam-attempt]')).toHaveCount(0);
}

async function verifyLayout(page, info) {
    const layout = page.locator('[data-public-detail-layout]');
    const editorial = await layout.getAttribute('data-article-detail') !== null;
    if (editorial) {
        await expect(page.locator('.public-site-header')).toBeVisible();
        await expect(page.locator('footer')).toHaveCount(1);
        await expect(layout.locator('.lc-detail-rail .detail-cover')).toHaveCount(0);
        const cover = layout.locator('.lc-detail-body [data-article-featured-media]');
        if (await cover.count()) {
            await expect(cover).toHaveCount(1);
            const image = cover.locator('img');
            if (await image.count()) await expect.poll(() => image.first().evaluate(img => img.complete && img.naturalWidth > 0)).toBe(true);
            const media = await cover.boundingBox();
            const article = await layout.locator('#article-body').boundingBox();
            expect(media.y + media.height).toBeLessThanOrEqual(article.y + 2);
        }
        const links = [];
        for (const kind of ['related', 'category']) {
            const list = layout.locator('[data-article-list="' + kind + '"]');
            await expect(list).toHaveCount(1);
            const entries = await list.locator('ol li a').evaluateAll(nodes => nodes.map(a => ({
                path: new URL(a.href).pathname, locale: new URL(a.href).searchParams.get('lang'),
                number: a.querySelector('.lc-editorial-number').textContent.trim(),
            })));
            expect(entries.length).toBeLessThanOrEqual(10);
            expect(entries.map(e => e.number)).toEqual(entries.map((_, i) => String(i + 1).padStart(2, '0')));
            for (const entry of entries) {
                expect(entry.path.split('/').filter(Boolean)).toHaveLength(2);
                expect(entry.path.startsWith('/articles/')).toBe(true);
                expect(entry.path).not.toBe(new URL(page.url()).pathname);
                expect(entry.locale).toBe(new URL(page.url()).searchParams.get('lang'));
                links.push(entry.path);
            }
        }
        expect(new Set(links).size).toBe(links.length);
    }
    await expect(layout.locator('h1')).toBeVisible();
    await expect(layout.locator('.lc-detail-action')).toBeVisible();
    await expect(layout.locator('.lc-detail-body')).toBeVisible();
    await expect(layout.locator('.lc-detail-shell')).toHaveCSS('display', 'grid');
    await expect(layout.locator('.lc-detail-breadcrumb [aria-current="page"]')).toBeVisible();
    const nav = layout.locator('.lc-detail-nav a');
    await expect(nav.first()).toBeVisible();
    expect(await nav.evaluateAll(links => links.filter(link => !document.getElementById(link.hash.slice(1))).map(link => link.hash))).toEqual([]);
    await page.evaluate(() => document.fonts.ready);
    try {
        await expect.poll(() => page.evaluate(() =>
            document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(2);
    } catch (error) {
        const overflow = await page.evaluate(() => {
            const width = document.documentElement.clientWidth;
            return { width, scrollWidth: document.documentElement.scrollWidth,
                elements: [...document.querySelectorAll('body *')].map(el => {
                    const r = el.getBoundingClientRect();
                    return { tag: el.tagName, id: el.id, classes: el.getAttribute('class'), left: r.left, right: r.right, width: r.width };
                }).filter(r => r.width && (r.right > width + 2 || r.left < -2)).slice(0, 80) };
        });
        await info.attach('overflow-diagnostics', { body: JSON.stringify(overflow, null, 2), contentType: 'application/json' });
        throw error;
    }
    const articleMode = await layout.evaluate(el => el.classList.contains('lc-detail-page--article'));
    await expect.poll(() => page.evaluate(() => {
        const shell = document.querySelector('.lc-detail-shell');
        const header = document.querySelector('.public-site-header > header');
        const footer = document.querySelector('footer > [data-footer-columns]');
        if (!shell || !header || !footer || !document.body.hasAttribute('data-public-frame')) return false;
        const a = shell.getBoundingClientRect(), b = header.getBoundingClientRect(), c = footer.getBoundingClientRect();
        return Math.abs(a.left - b.left) <= 2 && Math.abs(a.right - b.right) <= 2 &&
            Math.abs(a.left - c.left) <= 2 && Math.abs(a.right - c.right) <= 2;
    })).toBe(true);
    expect(articleMode).toBe(editorial);
    if (articleMode) {
        await expect(layout.locator('.lc-detail-rail .detail-cover')).toHaveCount(0);
        for (const selector of ['[data-article-related]', '[data-article-category]']) {
            const list = layout.locator(selector + ' ol');
            await expect(list).toHaveCount(1);
            expect(await list.locator('li').count()).toBeLessThanOrEqual(10);
            expect(await list.locator('a').evaluateAll(links => links.every(link => new URL(link.href).pathname !== location.pathname))).toBe(true);
        }
        if (await layout.locator('.detail-cover').count()) {
            await expect(layout.locator('.lc-detail-body > [data-article-featured]')).toHaveCount(1);
        }
    }
    const media = layout.locator('.detail-cover img');
    if (await media.count()) {
        await expect.poll(() => media.first().evaluate(img => img.complete && img.naturalWidth > 0)).toBe(true);
        const image = await media.first().boundingBox();
        expect(image.width).toBeGreaterThan(0);
        expect(image.height).toBeGreaterThan(0);
    }
    // A visible DOM node can still be occluded by sticky navigation. Reset scroll
    // after loading media and allow WebKit to settle before inspecting geometry.
    await page.evaluate(() => window.scrollTo({ top: 0, left: 0, behavior: 'instant' }));
    await expect.poll(() => page.evaluate(() => Math.abs(window.scrollY))).toBeLessThanOrEqual(2);
    await expect.poll(() => page.evaluate(() => {
        const header = document.querySelector('.public-site-header');
        const crumb = document.querySelector('.lc-detail-breadcrumb');
        const title = document.querySelector('.lc-detail-intro h1');
        if (!header || !crumb || !title) return false;
        const bottom = header.getBoundingClientRect().bottom;
        return crumb.getBoundingClientRect().top >= bottom - 2 && title.getBoundingClientRect().top >= bottom - 2;
    })).toBe(true);
    await expect.poll(() => page.evaluate(() => {
        const logo = [...document.querySelectorAll('.public-header-brand img')].find(img => img.getBoundingClientRect().width > 0 && img.getBoundingClientRect().height > 0);
        return !!logo && logo.complete && logo.naturalWidth > 0;
    })).toBe(true);
    const titleSize = await layout.locator('h1').evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    expect(titleSize).toBeGreaterThanOrEqual(24);
    await expect(layout.locator('.lc-detail-shell')).toHaveCSS('isolation', 'isolate');
    const jump = layout.locator('.lc-detail-mobile-jump');
    if (await page.evaluate(() => matchMedia('(max-width: 1023px)').matches)) {
        await expect(jump).toBeVisible();
        await expect(jump).toHaveAttribute('href', '#detail-actions');
        const bounds = await jump.boundingBox();
        const cover = await layout.locator('.lc-detail-rail').boundingBox();
        expect(bounds.y + bounds.height).toBeLessThanOrEqual(cover.y + 2);
        await expect(jump).toHaveCSS('color', 'rgb(11, 47, 92)');
        await expect(jump).toHaveCSS('background-color', 'rgb(239, 190, 98)');
    } else await expect(jump).toBeHidden();
    const [intro, rail, body] = await Promise.all(['.lc-detail-intro', '.lc-detail-rail', '.lc-detail-body'].map(sel => layout.locator(sel).boundingBox()));
    expect(intro).not.toBeNull();
    expect(rail).not.toBeNull();
    expect(body).not.toBeNull();
    if (await page.evaluate(() => matchMedia('(min-width: 1024px)').matches)) {
        expect(rail.x).toBeGreaterThanOrEqual(body.x + body.width - 1);
    } else if (editorial) {
        expect(body.y).toBeGreaterThanOrEqual(intro.y + intro.height - 2);
        expect(rail.y).toBeGreaterThanOrEqual(body.y + body.height - 2);
    } else {
        expect(rail.y).toBeGreaterThanOrEqual(intro.y + intro.height - 2);
        expect(body.y).toBeGreaterThanOrEqual(rail.y + rail.height - 2);
    }
}

test('published course detail: layout and native curriculum controls', async ({ page }, info) => {
    await openPublishedDetail(page, 'course');
    await verifyLayout(page, info);
    const modules = page.locator('[data-curriculum-modules] details.course-outline-module');
    expect(await modules.count(), 'seeded course curriculum').toBeGreaterThan(0);
    await expect(modules.first()).toHaveAttribute('open', '');
    await page.locator('[data-curriculum-expand]').click();
    expect(await modules.evaluateAll(items => items.every(item => item.open))).toBe(true);
    await page.locator('[data-curriculum-collapse]').click();
    expect(await modules.evaluateAll(items => items.every(item => !item.open))).toBe(true);
    await expect(page.locator('#course-faq details')).toHaveCount(3);
    await page.locator('#course-faq summary').first().click();
    await expect(page.locator('#course-faq details').first()).toHaveAttribute('open', '');
});

for (const [kind] of kinds.filter(row => row[0] !== 'course')) {
    test('published ' + kind + ' detail: responsive layout and section targets', async ({ page }, info) => {
        await openPublishedDetail(page, kind);
        await verifyLayout(page, info);
    });
}

for (const [kind] of kinds) {
    test('public detail visual acceptance: ' + kind + ' in light/dark and en/km/zh', async ({ page }, info) => {
        test.setTimeout(120_000);
        await openPublishedDetail(page, kind);
        const detail = new URL(fixtures[kind], page.url());
        for (const [locale, breadcrumb] of Object.entries(localeLabels)) {
            detail.searchParams.set('lang', locale);
            for (const theme of ['light', 'dark']) {
                await page.evaluate(theme => localStorage.setItem('learncambodia.theme.v1', theme), theme);
                const response = await page.goto(detail.href);
                expect(response?.status()).toBe(200);
                await expect(page.locator('html')).toHaveAttribute('lang', locale);
                if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/\bdark\b/);
                else await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
                await expect(page.locator('.lc-detail-breadcrumb')).toHaveAttribute('aria-label', breadcrumb);
                await verifyLayout(page, info);
                if (['desktop-chromium', 'mobile-webkit'].includes(info.project.name)) {
                    const name = kind.replaceAll(' ', '-') + '-' + locale + '-' + theme;
                    await page.screenshot({ path: info.outputPath(name + '.png'), animations: 'disabled' });
                }
            }
        }
    });
}

test('course detail: 320px narrow viewport and short desktop sticky fallback', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop-chromium', 'dedicated viewport edge cases');
    await page.setViewportSize({ width: 320, height: 700 });
    await openPublishedDetail(page, 'course');
    await verifyLayout(page, info);
    await page.setViewportSize({ width: 1024, height: 600 });
    await verifyLayout(page, info);
    await expect(page.locator('.lc-detail-action')).not.toHaveCSS('position', 'sticky');
    await expect(page.locator('.lc-detail-card')).not.toHaveCSS('position', 'sticky');
});


// Measure rendered text colors in the article's new sidebar and main reading
// blocks. Convert computed CSS colors (including modern color functions) into
// sRGB through a canvas, and composite transparent ancestor backgrounds.
async function editorialContrast(page) {
    return page.locator('.lc-detail-page--article').evaluate(root => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 1;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const rgba = value => {
            ctx.clearRect(0, 0, 1, 1);
            ctx.fillStyle = '#000000';
            ctx.fillStyle = value;
            ctx.fillRect(0, 0, 1, 1);
            return [...ctx.getImageData(0, 0, 1, 1).data];
        };
        const over = (fg, bg) => fg.slice(0, 3).map((v, i) => v * fg[3] / 255 + bg[i] * (1 - fg[3] / 255));
        const luminance = rgb => rgb.map(v => v / 255).map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)
            .reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
        const nodes = root.querySelectorAll('[data-article-list] h2, [data-article-list] li a span, [data-article-list] .lc-editorial-category, [data-article-list] .lc-editorial-directory, #article-body h2, #article-body .rich-public-content p, #article-body .rich-public-content h3');
        return [...nodes].map(el => {
            let bg = [255, 255, 255];
            const ancestors = [];
            for (let node = el; node; node = node.parentElement) ancestors.unshift(node);
            for (const node of ancestors) bg = over(rgba(getComputedStyle(node).backgroundColor), bg);
            const style = getComputedStyle(el);
            const fg = over(rgba(style.color), bg);
            const l1 = luminance(fg), l2 = luminance(bg);
            const large = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.667 && parseInt(style.fontWeight, 10) >= 700);
            return { text: el.textContent.trim().slice(0, 100), color: style.color, background: bg,
                ratio: (Math.max(l1, l2) + .05) / (Math.min(l1, l2) + .05), required: large ? 3 : 4.5 };
        });
    });
}

test('editorial full-page evidence: exact ten plus ten, reading order, contrast and footer', async ({ page }, info) => {
    test.setTimeout(180_000);
    const fixture = JSON.parse(readFileSync(new URL('./.qa-editorial-full-page.json', import.meta.url), 'utf8'));
    await openPublishedDetail(page, 'article');
    const url = new URL(fixture.path, page.url());
    const evidence = [];
    for (const [locale, breadcrumb] of Object.entries(localeLabels)) {
        url.searchParams.set('lang', locale);
        for (const theme of ['light', 'dark']) {
            await page.evaluate(theme => localStorage.setItem('learncambodia.theme.v1', theme), theme);
            expect((await page.goto(url.href))?.status()).toBe(200);
            const layout = page.locator('[data-article-detail]');
            await expect(layout).toHaveCount(1);
            await expect(page.locator('html')).toHaveAttribute('lang', locale);
            if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/\bdark\b/);
            else await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
            await expect(layout.locator('.lc-detail-breadcrumb')).toHaveAttribute('aria-label', breadcrumb);
            await verifyLayout(page, info);
            const media = layout.locator('.lc-detail-body [data-article-featured-media] img');
            await expect(media).toHaveCount(1);
            await expect.poll(() => media.evaluate(img => img.complete && img.naturalWidth > 0)).toBe(true);
            const body = layout.locator('#article-body');
            await expect(body).toContainText('End of editorial reading fixture.');
            await expect(body.locator('.rich-public-content h3')).toHaveCount(8);
            await expect(body.locator('.rich-public-content table')).toHaveCount(1);
            const category = layout.locator('[data-article-list="category"]');
            const categoryLink = category.locator('.lc-editorial-category');
            await expect(categoryLink).toHaveText(fixture.categoryName);
            expect(new URL(await categoryLink.getAttribute('href'), page.url()).searchParams.get('category')).toBe(fixture.category);
            const allPaths = [];
            for (const [kind, expected] of [['related', fixture.related], ['category', fixture.categoryArticles]]) {
                const panel = layout.locator('[data-article-list="' + kind + '"]');
                await expect(panel.locator('ol li a')).toHaveCount(10);
                const actual = await panel.locator('ol li a').evaluateAll(links => links.map(a => ({
                    path: new URL(a.href).pathname,
                    locale: new URL(a.href).searchParams.get('lang'),
                    title: a.querySelector('span:last-child').textContent.trim(),
                    number: a.querySelector('.lc-editorial-number').textContent.trim(),
                    height: a.getBoundingClientRect().height,
                })));
                expect(actual.map(({path, title}) => ({path, title}))).toEqual(expected);
                expect(actual.map(e => e.number)).toEqual(['01','02','03','04','05','06','07','08','09','10']);
                expect(actual.every(e => e.locale === locale && e.height >= 43.5)).toBe(true);
                allPaths.push(...actual.map(e => e.path));
            }
            expect(new Set(allPaths).size).toBe(20);
            expect(allPaths).not.toContain(url.pathname);
            for (const title of fixture.excluded) await expect(layout).not.toContainText(title);
            // Check each exact public destination in one locale per engine/profile.
            // Other locale URLs are checked by the DOM assertions above.
            if (locale === 'en' && theme === 'light') {
                for (const path of allPaths) {
                    const target = await page.request.get(new URL(path + '?lang=en', url).href, { maxRedirects: 0 });
                    expect(target.status(), 'published article destination ' + path).toBe(200);
                    await target.dispose();
                }
            }
            const footer = page.locator('footer');
            await expect(footer).toHaveCount(1);
            const bodyBox = await body.boundingBox();
            const railBox = await layout.locator('.lc-detail-rail').boundingBox();
            const footerBox = await footer.boundingBox();
            expect(footerBox.y).toBeGreaterThanOrEqual(Math.max(bodyBox.y + bodyBox.height, railBox.y + railBox.height) - 2);
            const tableGeometry = await body.locator('table').evaluate(table => {
                const r = table.getBoundingClientRect(), container = table.closest('#article-body').getBoundingClientRect();
                return { withinBody: r.left >= container.left - 2 && r.right <= container.right + 2,
                    scrollWidth: table.scrollWidth, clientWidth: table.clientWidth, overflowX: getComputedStyle(table).overflowX };
            });
            expect(tableGeometry.withinBody).toBe(true);
            if (tableGeometry.scrollWidth > tableGeometry.clientWidth + 2) expect(['auto','scroll']).toContain(tableGeometry.overflowX);
            const contrast = await editorialContrast(page);
            expect(contrast.length).toBeGreaterThan(45);
            const failedContrast = contrast.filter(row => row.ratio < row.required);
            await info.attach('editorial-contrast-' + locale + '-' + theme, {body: JSON.stringify(contrast, null, 2), contentType: 'application/json'});
            // Save evidence before the contrast assertion so failures remain inspectable.
            await page.evaluate(() => window.scrollTo(0, 0));
            await expect.poll(() => page.evaluate(() => Math.abs(window.scrollY))).toBeLessThanOrEqual(2);
            const name = 'editorial-full-' + locale + '-' + theme;
            // CSS-pixel output keeps the native mobile WebKit viewport and DPR
            // while avoiding its 32767 device-pixel screenshot dimension limit.
            // Capture panel regions from document coordinates at scroll origin,
            // rather than scrolling a sticky header over their first rows.
            const dimensions = await page.evaluate(() => ({
                width: document.documentElement.scrollWidth,
                height: document.documentElement.scrollHeight,
                dpr: devicePixelRatio,
            }));
            expect(dimensions.width).toBeLessThanOrEqual(32767);
            expect(dimensions.height).toBeLessThanOrEqual(32767);
            await page.screenshot({path: info.outputPath(name + '.png'), fullPage: true, scale: 'css', animations: 'disabled'});
            for (const [part, node] of [['related', layout.locator('[data-article-list="related"]')], ['category', category], ['footer', footer]]) {
                const clip = await node.evaluate(el => {
                    const r = el.getBoundingClientRect();
                    const x = Math.max(0, Math.floor(r.left + scrollX)), y = Math.max(0, Math.floor(r.top + scrollY));
                    return {x, y, width: Math.ceil(r.right + scrollX) - x, height: Math.ceil(r.bottom + scrollY) - y};
                });
                expect(clip.width).toBeGreaterThan(0);
                expect(clip.height).toBeGreaterThan(0);
                expect(clip.x + clip.width).toBeLessThanOrEqual(dimensions.width + 1);
                expect(clip.y + clip.height).toBeLessThanOrEqual(dimensions.height + 1);
                await page.screenshot({path: info.outputPath(name + '-' + part + '.png'), fullPage: true, clip, scale: 'css', animations: 'disabled'});
            }
            writeFileSync(info.outputPath(name + '-contrast.json'), JSON.stringify({locale, theme, dimensions, contrast}, null, 2));
            evidence.push({locale, theme, links: allPaths, tableGeometry, contrastMinimum: Math.min(...contrast.map(row => row.ratio)),
                contrastChecks: contrast.length, contrastFailures: failedContrast});
            expect.soft(failedContrast, 'editorial text contrast ' + locale + ' ' + theme).toEqual([]);
        }
    }
    writeFileSync(info.outputPath('editorial-full-page-report.json'), JSON.stringify(evidence, null, 2));
    await info.attach('editorial-full-page-report', {body: JSON.stringify(evidence, null, 2), contentType: 'application/json'});
    expect(evidence).toHaveLength(6);
});
