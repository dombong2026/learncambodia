import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
const fixtures = JSON.parse(readFileSync(new URL('./.qa-public-detail-fixtures.json', import.meta.url), 'utf8'));

async function openPublishedDetail(page, catalog, pathPattern, kind = 'course') {
    const fixture = fixtures[kind];
    expect(fixture, 'explicit isolated fixture: ' + kind).toBeTruthy();
    const response = await page.goto(catalog);
    expect(response?.ok(), 'catalog response').toBeTruthy();
    const expectedPath = new URL(fixture, page.url()).pathname;
    expect(expectedPath).toMatch(new RegExp(pathPattern));
    // The selected article can be on a later catalog page.
    if (kind !== 'article') {
        expect(await page.locator('a[href]').evaluateAll((links, expected) =>
            links.some(link => new URL(link.href).pathname === expected), expectedPath),
            'published catalog link: ' + kind).toBeTruthy();
    }
    const detail = await page.goto(fixture + '?lang=en');
    expect(detail?.status(), 'public detail HTTP status: ' + kind).toBe(200);
    await expect(page.locator('[data-public-detail-layout]')).toHaveCount(1);
    await expect(page.locator('body')).not.toContainText('PRIVATE_DETAIL_QA_QUESTION');
}

async function verifyLayout(page) {
    const layout = page.locator('[data-public-detail-layout]');
    await expect(layout.locator('h1')).toBeVisible();
    await expect(layout.locator('.lc-detail-action')).toBeVisible();
    await expect(layout.locator('.lc-detail-body')).toBeVisible();
    await expect(layout.locator('.lc-detail-shell')).toHaveCSS('display', 'grid');
    await expect(layout.locator('.lc-detail-breadcrumb [aria-current="page"]')).toBeVisible();
    const broken = await layout.locator('.lc-detail-nav a').evaluateAll(links =>
        links.filter(link => !document.getElementById(link.hash.slice(1))).map(link => link.hash));
    expect(broken).toEqual([]);
    await expect.poll(() => page.evaluate(() =>
        document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(2);
    const media = layout.locator('.detail-cover img');
    if (await media.count()) {
        await expect.poll(() => media.first().evaluate(img => img.complete && img.naturalWidth > 0)).toBe(true);
        const image = await media.first().boundingBox();
        expect(image.width).toBeGreaterThan(0);
        expect(image.height).toBeGreaterThan(0);
    }
    if (page.viewportSize().width >= 1024) {
        const [body, rail] = await Promise.all([
            layout.locator('.lc-detail-body').boundingBox(),
            layout.locator('.lc-detail-rail').boundingBox(),
        ]);
        expect(rail.x).toBeGreaterThanOrEqual(body.x + body.width - 1);
    } else {
        const [intro, rail, body] = await Promise.all(['.lc-detail-intro', '.lc-detail-rail', '.lc-detail-body'].map(sel => layout.locator(sel).boundingBox()));
        expect(rail.y).toBeGreaterThanOrEqual(intro.y + intro.height - 2);
        expect(body.y).toBeGreaterThanOrEqual(rail.y + rail.height - 2);
    }
}

test('published course detail: layout and native curriculum controls', async ({ page }) => {
    await openPublishedDetail(page, '/courses', '^/courses/[^/]+/?$');
    await verifyLayout(page);
    const modules = page.locator('[data-curriculum-modules] details.course-outline-module');
    expect(await modules.count(), 'seeded course curriculum').toBeGreaterThan(0);
    {
        await expect(modules.first()).toHaveAttribute('open', '');
        await page.locator('[data-curriculum-expand]').click();
        expect(await modules.evaluateAll(items => items.every(item => item.open))).toBe(true);
        await page.locator('[data-curriculum-collapse]').click();
        expect(await modules.evaluateAll(items => items.every(item => !item.open))).toBe(true);
    }
    await expect(page.locator('#course-faq details')).toHaveCount(3);
    await page.locator('#course-faq summary').first().click();
    await expect(page.locator('#course-faq details').first()).toHaveAttribute('open', '');
});

for (const [kind, catalog, pattern] of [
    ['quiz', '/assessments/quizzes', '^/quizzes/[0-9]{6}-[^/]+/?$'],
    ['exam', '/assessments/exams', '^/exams/[0-9]{6}-[^/]+/?$'],
    ['article', '/articles', '^/articles/[^/]+/?
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('published ' + kind + ' detail: responsive layout and section targets', async ({ page }) => {
        await openPublishedDetail(page, catalog, pattern, kind);
        await verifyLayout(page);
        await expect(page.locator('[data-exam-attempt]')).toHaveCount(0);
    });
}

const localeLabels = {
    en: 'Breadcrumb',
    km: 'ទីតាំងទំព័រ',
    zh: '面包屑导航',
};

for (const [kind, catalog, pattern] of [
    ['course', '/courses', '^/courses/[^/]+/?$'],
    ['quiz', '/assessments/quizzes', '^/quizzes/[0-9]{6}-[^/]+/?$'],
    ['exam', '/assessments/exams', '^/exams/[0-9]{6}-[^/]+/?$'],
    ['article', '/articles', '^/articles/[0-9]{6}-[^/]+/?$'],
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('public detail visual acceptance: ' + kind + ' in light/dark and en/km/zh', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await openPublishedDetail(page, catalog, pattern, kind);
        const detail = new URL(page.url());
        for (const [locale, breadcrumb] of Object.entries(localeLabels)) {
            detail.searchParams.set('lang', locale);
            for (const theme of ['light', 'dark']) {
                await page.evaluate(theme => localStorage.setItem('learncambodia.theme.v1', theme), theme);
                const response = await page.goto(detail.href);
                expect(response?.ok()).toBeTruthy();
                await expect(page.locator('html')).toHaveAttribute('lang', locale);
                if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/\bdark\b/);
                else await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
                const layout = page.locator('[data-public-detail-layout]');
                await expect(layout.locator('.lc-detail-breadcrumb')).toHaveAttribute('aria-label', breadcrumb);
                await verifyLayout(page);
                await expect(layout.locator('.lc-detail-nav a').first()).toBeVisible();
                if (['desktop-chromium', 'mobile-webkit'].includes(testInfo.project.name)) {
                    await page.evaluate(() => document.fonts.ready);
                    const name = kind.replaceAll(' ', '-') + '-' + locale + '-' + theme;
                    const screenshot = await page.screenshot({ path: testInfo.outputPath(name + '.png'), animations: 'disabled' });
                    await testInfo.attach(name, { body: screenshot, contentType: 'image/png' });
                }
            }
        }
    });
}

test('course detail: 320px narrow viewport and short desktop sticky fallback', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop-chromium', 'dedicated viewport edge cases');
    await page.setViewportSize({ width: 320, height: 700 });
    await openPublishedDetail(page, '/courses', '^/courses/[^/]+/?$');
    await verifyLayout(page);
    await page.setViewportSize({ width: 1024, height: 600 });
    await verifyLayout(page);
    await expect(page.locator('.lc-detail-action')).not.toHaveCSS('position', 'sticky');
});
],
    ['specialized', '/assessments/quizzes', '^/quizzes/[0-9]{6}-[^/]+/?
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('published ' + kind + ' detail: responsive layout and section targets', async ({ page }) => {
        await openPublishedDetail(page, catalog, pattern, kind);
        await verifyLayout(page);
        await expect(page.locator('[data-exam-attempt]')).toHaveCount(0);
    });
}

const localeLabels = {
    en: 'Breadcrumb',
    km: 'ទីតាំងទំព័រ',
    zh: '面包屑导航',
};

for (const [kind, catalog, pattern] of [
    ['course', '/courses', '^/courses/[^/]+/?$'],
    ['quiz', '/assessments/quizzes', '^/quizzes/[0-9]{6}-[^/]+/?$'],
    ['exam', '/assessments/exams', '^/exams/[0-9]{6}-[^/]+/?$'],
    ['article', '/articles', '^/articles/[0-9]{6}-[^/]+/?$'],
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('public detail visual acceptance: ' + kind + ' in light/dark and en/km/zh', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await openPublishedDetail(page, catalog, pattern, kind);
        const detail = new URL(page.url());
        for (const [locale, breadcrumb] of Object.entries(localeLabels)) {
            detail.searchParams.set('lang', locale);
            for (const theme of ['light', 'dark']) {
                await page.evaluate(theme => localStorage.setItem('learncambodia.theme.v1', theme), theme);
                const response = await page.goto(detail.href);
                expect(response?.ok()).toBeTruthy();
                await expect(page.locator('html')).toHaveAttribute('lang', locale);
                if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/\bdark\b/);
                else await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
                const layout = page.locator('[data-public-detail-layout]');
                await expect(layout.locator('.lc-detail-breadcrumb')).toHaveAttribute('aria-label', breadcrumb);
                await verifyLayout(page);
                await expect(layout.locator('.lc-detail-nav a').first()).toBeVisible();
                if (locale === 'km' && ['desktop-chromium', 'mobile-webkit'].includes(testInfo.project.name)) {
                    const name = kind.replaceAll(' ', '-') + '-' + locale + '-' + theme;
                    const screenshot = await page.screenshot({ path: testInfo.outputPath(name + '.png'), animations: 'disabled' });
                    await testInfo.attach(name, { body: screenshot, contentType: 'image/png' });
                }
            }
        }
    });
}

test('course detail: 320px narrow viewport and short desktop sticky fallback', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop-chromium', 'dedicated viewport edge cases');
    await page.setViewportSize({ width: 320, height: 700 });
    await openPublishedDetail(page, '/courses', '^/courses/[^/]+/?$');
    await verifyLayout(page);
    await page.setViewportSize({ width: 1024, height: 600 });
    await verifyLayout(page);
    await expect(page.locator('.lc-detail-action')).not.toHaveCSS('position', 'sticky');
});
],
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('published ' + kind + ' detail: responsive layout and section targets', async ({ page }) => {
        await openPublishedDetail(page, catalog, pattern, kind);
        await verifyLayout(page);
        await expect(page.locator('[data-exam-attempt]')).toHaveCount(0);
    });
}

const localeLabels = {
    en: 'Breadcrumb',
    km: 'ទីតាំងទំព័រ',
    zh: '面包屑导航',
};

for (const [kind, catalog, pattern] of [
    ['course', '/courses', '^/courses/[^/]+/?$'],
    ['quiz', '/assessments/quizzes', '^/quizzes/[0-9]{6}-[^/]+/?$'],
    ['exam', '/assessments/exams', '^/exams/[0-9]{6}-[^/]+/?$'],
    ['article', '/articles', '^/articles/[^/]+/?
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('public detail visual acceptance: ' + kind + ' in light/dark and en/km/zh', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await openPublishedDetail(page, catalog, pattern, kind);
        const detail = new URL(page.url());
        for (const [locale, breadcrumb] of Object.entries(localeLabels)) {
            detail.searchParams.set('lang', locale);
            for (const theme of ['light', 'dark']) {
                await page.evaluate(theme => localStorage.setItem('learncambodia.theme.v1', theme), theme);
                const response = await page.goto(detail.href);
                expect(response?.ok()).toBeTruthy();
                await expect(page.locator('html')).toHaveAttribute('lang', locale);
                if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/\bdark\b/);
                else await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
                const layout = page.locator('[data-public-detail-layout]');
                await expect(layout.locator('.lc-detail-breadcrumb')).toHaveAttribute('aria-label', breadcrumb);
                await verifyLayout(page);
                await expect(layout.locator('.lc-detail-nav a').first()).toBeVisible();
                if (locale === 'km' && ['desktop-chromium', 'mobile-webkit'].includes(testInfo.project.name)) {
                    const name = kind.replaceAll(' ', '-') + '-' + locale + '-' + theme;
                    const screenshot = await page.screenshot({ path: testInfo.outputPath(name + '.png'), animations: 'disabled' });
                    await testInfo.attach(name, { body: screenshot, contentType: 'image/png' });
                }
            }
        }
    });
}

test('course detail: 320px narrow viewport and short desktop sticky fallback', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop-chromium', 'dedicated viewport edge cases');
    await page.setViewportSize({ width: 320, height: 700 });
    await openPublishedDetail(page, '/courses', '^/courses/[^/]+/?$');
    await verifyLayout(page);
    await page.setViewportSize({ width: 1024, height: 600 });
    await verifyLayout(page);
    await expect(page.locator('.lc-detail-action')).not.toHaveCSS('position', 'sticky');
});
],
    ['specialized', '/assessments/quizzes', '^/quizzes/[0-9]{6}-[^/]+/?
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('public detail visual acceptance: ' + kind + ' in light/dark and en/km/zh', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await openPublishedDetail(page, catalog, pattern, kind);
        const detail = new URL(page.url());
        for (const [locale, breadcrumb] of Object.entries(localeLabels)) {
            detail.searchParams.set('lang', locale);
            for (const theme of ['light', 'dark']) {
                await page.evaluate(theme => localStorage.setItem('learncambodia.theme.v1', theme), theme);
                const response = await page.goto(detail.href);
                expect(response?.ok()).toBeTruthy();
                await expect(page.locator('html')).toHaveAttribute('lang', locale);
                if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/\bdark\b/);
                else await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
                const layout = page.locator('[data-public-detail-layout]');
                await expect(layout.locator('.lc-detail-breadcrumb')).toHaveAttribute('aria-label', breadcrumb);
                await verifyLayout(page);
                await expect(layout.locator('.lc-detail-nav a').first()).toBeVisible();
                if (locale === 'km' && ['desktop-chromium', 'mobile-webkit'].includes(testInfo.project.name)) {
                    const name = kind.replaceAll(' ', '-') + '-' + locale + '-' + theme;
                    const screenshot = await page.screenshot({ path: testInfo.outputPath(name + '.png'), animations: 'disabled' });
                    await testInfo.attach(name, { body: screenshot, contentType: 'image/png' });
                }
            }
        }
    });
}

test('course detail: 320px narrow viewport and short desktop sticky fallback', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop-chromium', 'dedicated viewport edge cases');
    await page.setViewportSize({ width: 320, height: 700 });
    await openPublishedDetail(page, '/courses', '^/courses/[^/]+/?$');
    await verifyLayout(page);
    await page.setViewportSize({ width: 1024, height: 600 });
    await verifyLayout(page);
    await expect(page.locator('.lc-detail-action')).not.toHaveCSS('position', 'sticky');
});
],
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('public detail visual acceptance: ' + kind + ' in light/dark and en/km/zh', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await openPublishedDetail(page, catalog, pattern, kind);
        const detail = new URL(page.url());
        for (const [locale, breadcrumb] of Object.entries(localeLabels)) {
            detail.searchParams.set('lang', locale);
            for (const theme of ['light', 'dark']) {
                await page.evaluate(theme => localStorage.setItem('learncambodia.theme.v1', theme), theme);
                const response = await page.goto(detail.href);
                expect(response?.ok()).toBeTruthy();
                await expect(page.locator('html')).toHaveAttribute('lang', locale);
                if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/\bdark\b/);
                else await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
                const layout = page.locator('[data-public-detail-layout]');
                await expect(layout.locator('.lc-detail-breadcrumb')).toHaveAttribute('aria-label', breadcrumb);
                await verifyLayout(page);
                await expect(layout.locator('.lc-detail-nav a').first()).toBeVisible();
                if (locale === 'km' && ['desktop-chromium', 'mobile-webkit'].includes(testInfo.project.name)) {
                    const name = kind.replaceAll(' ', '-') + '-' + locale + '-' + theme;
                    const screenshot = await page.screenshot({ path: testInfo.outputPath(name + '.png'), animations: 'disabled' });
                    await testInfo.attach(name, { body: screenshot, contentType: 'image/png' });
                }
            }
        }
    });
}

test('course detail: 320px narrow viewport and short desktop sticky fallback', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop-chromium', 'dedicated viewport edge cases');
    await page.setViewportSize({ width: 320, height: 700 });
    await openPublishedDetail(page, '/courses', '^/courses/[^/]+/?$');
    await verifyLayout(page);
    await page.setViewportSize({ width: 1024, height: 600 });
    await verifyLayout(page);
    await expect(page.locator('.lc-detail-action')).not.toHaveCSS('position', 'sticky');
});
