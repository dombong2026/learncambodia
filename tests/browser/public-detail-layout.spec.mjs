import { test, expect } from '@playwright/test';

async function openPublishedDetail(page, catalog, pathPattern) {
    const response = await page.goto(catalog);
    expect(response?.ok(), 'catalog response').toBeTruthy();
    const href = await page.locator('a[href]').evaluateAll((links, pattern) => {
        const re = new RegExp(pattern);
        return links.map(link => new URL(link.href))
            .find(url => url.origin === location.origin && re.test(url.pathname))?.href ?? null;
    }, pathPattern);
    expect(href, 'seeded published catalog fixture').toBeTruthy();
    const detail = await page.goto(href);
    expect(detail?.ok(), 'detail response').toBeTruthy();
    await expect(page.locator('[data-public-detail-layout]')).toHaveCount(1);
}

async function verifyLayout(page) {
    const layout = page.locator('[data-public-detail-layout]');
    await expect(layout.locator('h1')).toBeVisible();
    await expect(layout.locator('.lc-detail-action')).toBeVisible();
    await expect(layout.locator('.lc-detail-body')).toBeVisible();
    const broken = await layout.locator('.lc-detail-nav a').evaluateAll(links =>
        links.filter(link => !document.getElementById(link.hash.slice(1))).map(link => link.hash));
    expect(broken).toEqual([]);
    await expect.poll(() => page.evaluate(() =>
        document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(2);
    if (page.viewportSize().width >= 1024) {
        const [body, rail] = await Promise.all([
            layout.locator('.lc-detail-body').boundingBox(),
            layout.locator('.lc-detail-rail').boundingBox(),
        ]);
        expect(rail.x).toBeGreaterThanOrEqual(body.x + body.width - 1);
    }
}

test('published course detail: layout and native curriculum controls', async ({ page }) => {
    await openPublishedDetail(page, '/courses', '^/courses/[^/]+/?$');
    await verifyLayout(page);
    const modules = page.locator('[data-curriculum-modules] details.course-outline-module');
    if (await modules.count()) {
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
    ['article', '/articles', '^/articles/[0-9]{6}-[^/]+/?$'],
    ['course assessments', '/exam-catalog', '^/exam-catalog/[^/]+/?$'],
]) {
    test('published ' + kind + ' detail: responsive layout and section targets', async ({ page }) => {
        await openPublishedDetail(page, catalog, pattern);
        await verifyLayout(page);
        await expect(page.locator('[data-exam-attempt]')).toHaveCount(0);
    });
}
