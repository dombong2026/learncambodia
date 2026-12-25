import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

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
    if (kind !== 'article') {
        await expect(page.locator('link[href*="global-premium-cards.css"]')).toHaveCount(0);
        await expect(page.locator('.ui17-grid')).toHaveCount(0);
    }
    await expect(page.locator('body')).not.toContainText('PRIVATE_DETAIL_QA_QUESTION');
    await expect(page.locator('[data-exam-attempt]')).toHaveCount(0);
}

async function verifyLayout(page, info) {
    const layout = page.locator('[data-public-detail-layout]');
    await expect(layout.locator('h1')).toBeVisible();
    await expect(layout.locator('.lc-detail-action')).toBeVisible();
    await expect(layout.locator('.lc-detail-body')).toBeVisible();
    await expect(layout.locator('.lc-detail-shell')).toHaveCSS('display', 'grid');
    await expect(page.locator('.lc-detail-related .premium-corner-icon')).toHaveCount(0);
    await expect(layout.locator('.lc-detail-breadcrumb [aria-current="page"]')).toBeVisible();
    const learning = await layout.evaluate(el => el.classList.contains('lc-detail-page--learning'));
    const nav = layout.locator(learning ? '.lc-detail-scrollbar nav a' : '.lc-detail-nav a');
    if (learning) {
        await expect(layout.locator('.lc-detail-body .lc-detail-nav, .lc-detail-scrollbar')).toHaveCount(0);
        await expect(layout.locator('[data-support="explore"], [data-support="readiness"]')).toHaveCount(0);
        await expect(layout.locator('.lc-learning-support details')).toHaveCount(0);
        await expect(layout.locator('.lc-store-includes h3')).toBeVisible();
        await expect(layout.locator('[data-learning-ask]')).toHaveAttribute('href','https://t.me/samithdesign');
    } else await expect(nav.first()).toBeVisible();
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
        if (!learning) {
            await expect(jump).toHaveCSS('color', 'rgb(11, 47, 92)');
            await expect(jump).toHaveCSS('background-color', 'rgb(239, 190, 98)');
        } else {
            expect(await jump.evaluate(el => {
                const probe = document.createElement('span');
                probe.style.backgroundColor = 'var(--lc-store-action)';
                el.append(probe);
                const matches = getComputedStyle(el).backgroundColor === getComputedStyle(probe).backgroundColor;
                probe.remove();
                return matches;
            })).toBe(true);
        }
    } else await expect(jump).toBeHidden();
    const [intro, rail, body] = await Promise.all(['.lc-detail-intro', '.lc-detail-rail', '.lc-detail-body'].map(sel => layout.locator(sel).boundingBox()));
    expect(intro).not.toBeNull();
    expect(rail).not.toBeNull();
    expect(body).not.toBeNull();
    if (await page.evaluate(() => matchMedia('(min-width: 1024px)').matches)) {
        expect(rail.x).toBeGreaterThanOrEqual(body.x + body.width - 1);
    } else {
        if (articleMode) {
            expect(body.y).toBeGreaterThanOrEqual(intro.y + intro.height - 2);
            expect(rail.y).toBeGreaterThanOrEqual(body.y + body.height - 2);
        } else {
            expect(rail.y).toBeGreaterThanOrEqual(intro.y + intro.height - 2);
            expect(body.y).toBeGreaterThanOrEqual(rail.y + rail.height - 2);
        }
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
    await expect(page.locator('[data-lesson-number]')).toHaveCount(0);
    const rows = modules.locator('ul > li');
    expect(await rows.count()).toBeGreaterThan(0);
    expect(await rows.evaluateAll(items => items.every(row => {
        const icon = row.querySelector('[data-outline-icon]');
        const title = row.closest('details').querySelector('summary > span:first-child > span:last-child');
        const lessonTitle = icon?.nextElementSibling;
        return icon && title && lessonTitle &&
            Math.abs(icon.getBoundingClientRect().left - title.getBoundingClientRect().left) <= 2 &&
            lessonTitle.getBoundingClientRect().left >= icon.getBoundingClientRect().right + 4 &&
            ['text','video','youtube','audio','pdf','word','spreadsheet','image','code','attachment','button'].includes(icon.dataset.outlineIcon);
    }))).toBe(true);
    for (const selector of ['[data-module-number]']) {
        const labels = page.locator(selector);
        const numbers = await labels.allTextContents();
        expect(numbers.length).toBeGreaterThan(0);
        expect(numbers).toEqual(numbers.map((_,i) => String(i+1).padStart(2,'0')));
        await expect(labels.first()).toHaveCSS('background-color','rgba(0, 0, 0, 0)');
        await expect(labels.first()).toHaveCSS('font-size','16px');
    }
    await page.locator('[data-curriculum-collapse]').click();
    expect(await modules.evaluateAll(items => items.every(item => !item.open))).toBe(true);
    await expect(page.locator('#course-instructors a[href]').filter({hasText: 'Meet instructors'})).toHaveCount(0);
    expect(await page.locator('#course-instructors a[href]').evaluateAll(links =>
        links.every(link => /^\/instructors\/[^/]+\/?$/.test(new URL(link.href).pathname)))).toBe(true);
    await expect(page.locator('#course-faq details')).toHaveCount(3);
    await expect(page.locator('[data-faq-number]')).toHaveText(['01','02','03']);
    await expect(page.locator('[data-faq-number]').first()).toHaveCSS('background-color','rgba(0, 0, 0, 0)');
    await expect(page.locator('[data-faq-number]').first()).toHaveCSS('font-size','16px');
    const instructors = page.locator('#course-instructors');
    if (await instructors.count()) {
        expect(await instructors.locator('a[href]').count()).toBeGreaterThan(0);
        await expect(instructors.locator('h2')).toHaveCount(0);
    }
    await expect(page.locator('[data-learning-main] [data-main-section]')).toHaveCount(4 + await instructors.count());
    await expect(page.locator('[data-curriculum-toolbar] [data-curriculum-total]')).toBeVisible();
    await expect(page.locator('[data-curriculum-toolbar] [data-curriculum-expand]')).toBeVisible();
    await expect(page.locator('[data-course-utilities] [data-course-save]')).toBeVisible();
    await expect(page.locator('[data-course-utilities] [data-public-share]')).toBeVisible();
    await expect(page.locator('#course-faq summary').first()).toHaveCSS('font-size', '14px');
    await expect(page.locator('.lc-detail-rail [data-detail-language]')).toHaveCount(1);
    await expect(page.locator('[data-learning-main] [data-detail-language]')).toHaveCount(0);
    await page.locator('#course-faq summary').first().click();
    await expect(page.locator('#course-faq details').first()).toHaveAttribute('open', '');
});

for (const [kind] of kinds.filter(row => row[0] !== 'course')) {
    test('published ' + kind + ' detail: responsive layout and section targets', async ({ page }, info) => {
        await openPublishedDetail(page, kind);
        await verifyLayout(page, info);
        if (['quiz','exam','specialized'].includes(kind)) {
            const faq = page.locator('#assessment-faq');
            await expect(faq).toBeVisible();
            const numbers = await faq.locator('[data-faq-number]').allTextContents();
            expect(numbers.length).toBeGreaterThanOrEqual(2);
            expect(numbers).toEqual(numbers.map((_,i) => String(i + 1).padStart(2,'0')));
            await expect(faq.locator('[data-faq-number]').first()).toHaveCSS('background-color','rgba(0, 0, 0, 0)');
            await expect(faq.locator('[data-faq-number]').first()).toHaveCSS('font-size','16px');
            await faq.locator('summary').first().click();
            await expect(faq.locator('details').first()).toHaveAttribute('open','');
        }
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

test('course detail: sticky card and stable FAQ geometry', async ({page}, info) => {
    test.skip(info.project.name !== 'desktop-chromium', 'dedicated desktop scroll interaction');
    await page.setViewportSize({width:1440,height:1000});
    await openPublishedDetail(page,'course');
    const layout=page.locator('[data-public-detail-layout]');
    const card=layout.locator('.lc-detail-card');
    await expect(layout.locator('.lc-detail-scrollbar')).toHaveCount(0);
    await expect(card).toHaveCSS('position','sticky');
    const cover=card.locator(':scope > :is(.detail-cover,.detail-cover-placeholder)');
    await expect(cover).toBeVisible();
    const faq=layout.locator('#course-faq');
    await faq.scrollIntoViewIfNeeded();
    await expect(layout).toHaveAttribute('data-lc-media-collapsed','');
    await expect(cover).toBeHidden();
    await expect(card.locator('.lc-detail-action')).toBeVisible();
    await expect.poll(() => card.locator('.lc-detail-action').evaluate(el => el.getBoundingClientRect().top - document.querySelector('.public-site-header').getBoundingClientRect().bottom)).toBeGreaterThanOrEqual(-2);
    const position=async()=>card.evaluate(el=>el.getBoundingClientRect().top);
    const before=await position();
    const summary=faq.locator('summary').first();
    await summary.click();
    await expect(faq.locator('details').first()).toHaveAttribute('open','');
    await expect.poll(async()=>Math.abs(await position()-before)).toBeLessThanOrEqual(2);
    await summary.click();
    await expect.poll(async()=>Math.abs(await position()-before)).toBeLessThanOrEqual(2);
    await page.evaluate(()=>window.scrollTo(0,0));
    await expect(cover).toBeVisible();
    await expect(layout).not.toHaveAttribute('data-lc-media-collapsed','');
    await expect(layout.locator('.lc-detail-scrollbar')).toHaveCount(0);
});

test('course detail: guest auth dialog and Telegram action', async ({page}, info) => {
    await openPublishedDetail(page,'course');
    const url=page.url();
    const dialog=page.locator('[data-learning-auth-dialog]');
    const save=page.locator('[data-course-save]');
    await save.click();
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('[data-auth-form="login"]')).toBeVisible();
    const providers = dialog.locator('[data-auth-social-providers] > a');
    await expect(providers).toHaveCount(3);
    for (const [index, name] of ['Google', 'Facebook', 'LinkedIn'].entries()) {
        await expect(providers.nth(index)).toHaveAccessibleName('Continue with '+name);
        await expect(providers.nth(index)).toHaveAttribute('href', /[?&]next=/);
    }
    const viewport = page.viewportSize();
    const widths = info.project.name === 'desktop-chromium' ? [320, 390, viewport.width] : [viewport.width];
    for (const width of widths) {
        await page.setViewportSize({width, height:viewport.height});
        for (const dark of [false, true]) {
            await page.evaluate(dark => document.documentElement.classList.toggle('dark',dark),dark);
            const positions = await providers.evaluateAll(links => links.map(link => {
                const rect=link.getBoundingClientRect();
                return {x:rect.x, y:rect.y, width:rect.width, height:rect.height, overflow:link.scrollWidth-link.clientWidth};
            }));
            expect(positions.map(p=>Math.round(p.y))).toEqual(Array(3).fill(Math.round(positions[0].y)));
            expect(positions.every((p,i)=>i===0 || p.x>=positions[i-1].x+positions[i-1].width-1)).toBe(true);
            expect(positions.every(p=>p.height>=44 && p.overflow<=1)).toBe(true);
            expect(await dialog.evaluate(el=>el.scrollWidth-el.clientWidth)).toBeLessThanOrEqual(1);
        }
    }
    await page.setViewportSize(viewport);
    await page.evaluate(()=>document.documentElement.classList.remove('dark'));
    await dialog.locator('[data-auth-mode="register"]').click();
    await expect(dialog.locator('[data-auth-form="register"]')).toBeVisible();
    await expect(providers).toHaveCount(3);
    await expect(dialog.locator('[data-auth-form="register"] input[name="terms"]')).toHaveAttribute('required','');
    await dialog.locator('[data-auth-close]').click();
    await expect(dialog).toBeHidden();
    await expect(page).toHaveURL(url);
    await page.locator('[data-detail-auth-trigger]').first().click();
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('[data-auth-form="login"]')).toBeVisible();
    await dialog.locator('[data-auth-close]').click();
    await expect(page.locator('[data-learning-ask]')).toHaveAttribute('href','https://t.me/samithdesign');
});

test('course detail: support panels and requirement checklist', async ({page}) => {
    await openPublishedDetail(page, 'course');
    const rail = page.locator('.lc-detail-rail');
    await expect(rail.locator('[data-support="getting-started"]')).toHaveCount(1);
    await expect(rail.locator('[data-support="explore"], [data-support="readiness"]')).toHaveCount(0);
    await expect(page.locator('[data-requirement-checklist] .lc-shield-check').first()).toBeVisible();
    await expect(rail.locator('[data-support="getting-started"] .lc-premium-checklist')).toBeVisible();
    await expect(rail.locator('.lc-learning-support details')).toHaveCount(0);
    await expect(rail.locator('.lc-store-includes h3')).toHaveText('This course includes');
    await expect(rail.locator('.lc-store-includes h3')).toBeVisible();
});

test('learning detail uses all website skin palettes in both modes', async ({page}, info) => {
    test.skip(info.project.name !== 'desktop-chromium', 'dedicated skin palette test');
    await openPublishedDetail(page, 'course');
    await page.addStyleTag({url: '/css/website-skins.css'});
    for (const skin of ['natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit']) {
        for (const dark of [false,true]) {
            const actual = await page.evaluate(({skin,dark}) => {
                document.body.dataset.websiteSkin = skin;
                document.documentElement.classList.toggle('dark',dark);
                const panel = document.querySelector('[data-learning-main]');
                const rail = document.querySelector('.lc-detail-action');
                const probe = document.createElement('span');
                probe.style.backgroundColor = 'var(--ws-surface)';
                panel.append(probe);
                const expected = getComputedStyle(probe).backgroundColor;
                const result = {panel:getComputedStyle(panel).backgroundColor,rail:getComputedStyle(rail).backgroundColor,expected};
                probe.remove();
                return result;
            },{skin,dark});
            expect(actual.panel,skin).toBe(actual.expected);
            expect(actual.rail,skin).toBe(actual.expected);
        }
    }
});


test('global header: one row, category dropdown and all destinations', async ({page}) => {
    test.setTimeout(120_000);
    for (const width of [390, 820, 1024, 1200, 1440]) {
      await page.setViewportSize({width, height:900});
      for (const lang of ['en','km','zh']) {
        await page.goto('/courses?lang='+lang);
        const shell=page.locator('.public-site-header');
        const row=shell.locator(':scope > header');
        await expect(row).toHaveCount(1);
        await expect(shell.locator(':scope > nav, [data-tray-scroll]')).toHaveCount(0);
        const trigger=row.locator('[data-header-category-trigger]');
        await expect(trigger).toBeVisible();
        const wide=await page.evaluate(()=>matchMedia('(min-width:1024px)').matches);
        if (wide) {
            await expect(row.locator('[data-header-primary-links]')).toBeVisible();
            expect(await row.evaluate(el=>{
                const rect=s=>el.querySelector(s).getBoundingClientRect();
                const cat=rect('[data-header-category-trigger]'),search=rect('.public-desktop-search'),nav=rect('[data-header-primary-links]'),actions=rect('.public-header-actions'),brand=rect('.public-header-brand');
                return brand.right<=cat.left && cat.right<=search.left && search.right<=nav.left && nav.right<=actions.left;
            })).toBe(true);
        }
        await trigger.click();
        await expect(trigger).toHaveAttribute('aria-expanded','true');
        const panel=shell.locator('#header-category-menu');
        await expect(panel).toBeVisible();
        await expect(panel.locator('[data-category-directory]')).toBeVisible();
        const nav=wide?row.locator('[data-header-primary-links]'):panel.locator('[data-header-compact-links]');
        const destinations=['courses.index','assessments.exams','assessments.quizzes','articles.index'];
        await expect(nav.locator('[data-header-destination]')).toHaveCount(4);
        expect(await nav.locator('[data-header-destination]').evaluateAll(links=>links.map(a=>a.dataset.headerDestination))).toEqual(destinations);
        for (const route of destinations) {
            const link=nav.locator('[data-header-destination="'+route+'"]');
            await expect(link).toBeVisible();
            await expect(link.locator('svg')).toHaveCount(0);
        }
        if (lang==='en') expect(await nav.locator('[data-header-destination] span').allTextContents()).toEqual(['Course','Exam','Quiz','Article']);
        if (wide) await expect(panel.locator('[data-header-compact-links]')).toBeHidden();
        await page.keyboard.press('Escape');
        await expect(panel).toBeHidden();
        await expect(trigger).toBeFocused();
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1)).toBe(true);
      }
    }
});


test('public chrome follows all skins with glass header and adaptive footer', async ({page},info) => {
    test.skip(info.project.name !== 'desktop-chromium', 'dedicated shell palette test');
    await page.setViewportSize({width:1440,height:900});
    await page.goto('/courses?lang=en');
    await page.addStyleTag({url:'/css/website-skins.css'});
    const skins=['natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit'];
    let rowHeight;
    for (const skin of [null,...skins]) for (const dark of [false,true]) {
        const result=await page.evaluate(({skin,dark})=>{
            if(skin) document.body.dataset.websiteSkin=skin; else delete document.body.dataset.websiteSkin;
            document.documentElement.classList.toggle('dark',dark);
            const header=document.querySelector('.public-site-header'),footer=document.querySelector('.public-site-footer');
            const probe=document.createElement('span');
            header.append(probe);
            probe.style.color='var(--lc-chrome-ink)';
            probe.style.backgroundColor='color-mix(in srgb,var(--lc-chrome-surface) 82%,transparent)';
            const expected=getComputedStyle(probe);
            const h=getComputedStyle(header),f=getComputedStyle(footer);
            const r={ink:h.color,expectedInk:expected.color,glass:h.backgroundColor,expectedGlass:expected.backgroundColor,
                blur:h.backdropFilter,footerInk:f.color,footerBg:f.backgroundImage,headerHeight:header.querySelector('header').getBoundingClientRect().height,
                footerLine:getComputedStyle(footer.querySelector('[data-footer-bottom]')).borderTopColor,
                headerLine:h.borderBottomColor,top:h.borderTopWidth,
                sameFrame:Math.abs(header.querySelector('header').getBoundingClientRect().width-footer.querySelector('[data-footer-columns]').getBoundingClientRect().width)<=2};
            probe.remove();return r;
        },{skin,dark});
        expect(result.ink).toBe(result.expectedInk);
        expect(result.footerInk).toBe(result.expectedInk);
        expect(result.glass).toBe(result.expectedGlass);
        expect(result.blur).toContain('blur');
        expect(result.footerBg).toContain('linear-gradient');
        expect(result.footerLine).toBe(result.headerLine);
        expect(result.top).toBe('0px');
        expect(result.sameFrame).toBe(true);
        rowHeight ??= result.headerHeight;
        expect(Math.abs(result.headerHeight-rowHeight)).toBeLessThanOrEqual(1);
        await expect(page.locator('.public-site-footer img[src*="/brand/logo-'+(dark?'dark':'light')+'.png"]')).toBeVisible();
    }
});


test('Angkor Wat footer artwork is decorative and does not obstruct footer links', async ({page},info) => {
    test.skip(info.project.name!=='desktop-chromium','dedicated footer artwork test');
    for(const width of [390,820,1440]) {
        await page.setViewportSize({width,height:900});
        await page.goto('/?lang=en');
        const footer=page.locator('footer.public-site-footer');
        const art=footer.locator('[data-footer-heritage]');
        await expect(art).toHaveCount(1);
        await expect(art).toHaveAttribute('aria-hidden','true');
        await expect(art).toHaveAttribute('focusable','false');
        for(const dark of [false,true]) {
            await page.evaluate(d=>document.documentElement.classList.toggle('dark',d),dark);
            await footer.scrollIntoViewIfNeeded();
            await expect(art).toBeVisible();
            await expect(art).toHaveCSS('pointer-events','none');
            await expect(art).toHaveCSS('position','absolute');
            await expect(footer.locator('[data-footer-social] a')).toHaveCount(4);
            const check=await footer.evaluate(el=>{
                const artwork=el.querySelector('[data-footer-heritage]'), columns=el.querySelector('[data-footer-columns]');
                const a=artwork.getBoundingClientRect(),f=el.getBoundingClientRect();
                const style=getComputedStyle(artwork);
                return {inside:a.left>=f.left-1&&a.right<=f.right+1&&a.bottom<=f.bottom+1,
                    opacity:Number(style.opacity),above:Number(getComputedStyle(columns).zIndex)>Number(style.zIndex),
                    overflow:document.documentElement.scrollWidth<=window.innerWidth+1};
            });
            expect(check.inside).toBe(true);
            expect(check.opacity).toBeGreaterThan(0);
            expect(check.opacity).toBeLessThanOrEqual(.20);
            expect(check.above).toBe(true);
            expect(check.overflow).toBe(true);
            await footer.locator('[data-footer-social] a').first().click({trial:true});
        }
    }
});


test('public homepage link arrows use shared square outline and inherit theme colors', async ({page},info) => {
    test.skip(info.project.name !== 'desktop-chromium', 'dedicated link icon palette test');
    for (const width of [390,1440]) {
        await page.setViewportSize({width,height:900});
        await page.goto('/?lang=en');
        const main=page.locator('#main-content');
        const arrows=main.locator('a svg[data-link-arrow]');
        expect(await arrows.count()).toBeGreaterThan(0);
        for(const dark of [false,true]) {
            await page.evaluate(d=>document.documentElement.classList.toggle('dark',d),dark);
            const checks=await arrows.evaluateAll(nodes=>nodes.map(svg=>{
                const s=getComputedStyle(svg),a=svg.closest('a'),b=svg.getBoundingClientRect();
                return {href:a.getAttribute('href'),hidden:svg.getAttribute('aria-hidden'),focus:svg.getAttribute('focusable'),stroke:s.stroke,color:s.color,strokeWidth:svg.getAttribute('stroke-width'),sunrise:svg.classList.contains('lc-link-arrow'),
                    width:b.width,height:b.height,path:svg.querySelector('path')?.getAttribute('d')};
            }));
            for(const item of checks) {
                expect(item.href).toBeTruthy();
                expect(item.hidden).toBe('true');
                expect(item.focus).toBe('false');
                expect(item.stroke).toBe(item.color);
                expect(item.strokeWidth).toBe('2.2');
                if(item.sunrise) {
                    expect(item.width).toBeGreaterThanOrEqual(16);
                    expect(item.height).toBeGreaterThanOrEqual(16);
                }
                expect(item.width).toBeGreaterThan(0);
                expect(item.height).toBeGreaterThan(0);
                expect(item.path).toBe('M9 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5M14 3h7v7M21 3 11 13');
            }
            expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
        }
        if(await main.locator('[data-home-layout="sunrise"]').count()) {
            await expect(main).not.toContainText('↗');
            const paths=main.locator('[data-home-card-grid="paths"] > a[data-learning-path]');
            await expect(paths).toHaveCount(4);
            await expect(paths.locator('svg, .sr-icon, .sr-arrow')).toHaveCount(0);
            for(const card of await paths.all()) {
                await expect(card).toHaveAttribute('href', /.+/);
                await expect(card).toHaveCSS('cursor','pointer');
            }
        }
    }
});

test('editorial public frames align with chrome and use every skin in both modes', async ({page},info) => {
    test.skip(info.project.name!=='desktop-chromium','dedicated editorial frame test');
    test.setTimeout(120_000);
    await page.setViewportSize({width:1800,height:1000});
    const skins=[null,'natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit'];
    for(const [url,frame] of [
        ['/?lang=en','.sr-wrap, .lc-home-wrap'],
        ['/articles?lang=en','.article-frame'],
        ['/categories?lang=en','#main-content > section > .mx-auto'],
        ['/cefr?lang=en','.lc-editorial-hero-frame'],
        ['/help-center?lang=en','.lc-editorial-hero-frame'],
        ['/information/about?lang=en','#main-content > section > .mx-auto'],
        ['/information/contact?lang=en','#main-content > section > .mx-auto'],
        ['/information/faq?lang=en','.information-hero > .mx-auto, .information-page > .mx-auto'],
        ['/information/placement?lang=en','.lc-placement-frame'],
        ['/reading?lang=en','#main-content > section > .mx-auto'],
        ['/authors?lang=en','#main-content > section > .mx-auto'],
        ['/instructors?lang=en','#main-content > section > .mx-auto, #main-content > div.mx-auto'],
        ['/students?lang=en','#main-content > section > .mx-auto, #main-content > div.mx-auto'],
        ['/policies?lang=en','.policy-center']
    ]) {
        expect((await page.goto(url))?.status()).toBe(200);
        await expect(page.locator('body')).toHaveAttribute('data-public-editorial-frame','');
        const injected=await page.addStyleTag({url:'/css/website-skins.css'});
        await injected.evaluate(el=>document.head.insertBefore(el,document.querySelector('link[href*="public-editorial-frame.css"]')));
        for(const skin of skins) for(const dark of [false,true]) {
            const result=await page.evaluate(({skin,dark,frame})=>{
                if(skin) document.body.dataset.websiteSkin=skin; else delete document.body.dataset.websiteSkin;
                document.documentElement.classList.toggle('dark',dark);
                const header=document.querySelector('.public-site-header > header'),footer=document.querySelector('footer > [data-footer-columns]');
                const frames=[...document.querySelectorAll(frame)].filter(e=>e.getBoundingClientRect().width>0);
                const bounds=e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return [r.left,r.right,r.left+parseFloat(s.paddingLeft),r.right-parseFloat(s.paddingRight)]};
                const base=bounds(header);
                const probe=document.createElement('span');
                probe.style.color='var(--ws-ink)';
                document.body.append(probe);
                const expected=getComputedStyle(probe).color;
                const pageRoot=document.querySelector('.article-landing,.lc-placement,.sunrise');
                const palette=!skin||!pageRoot||getComputedStyle(pageRoot).color===expected;
                probe.remove();
                return {count:frames.length,aligned:[footer,...frames].every(e=>bounds(e).every((v,i)=>Math.abs(v-base[i])<=2)),
                    palette,overflow:document.documentElement.scrollWidth<=innerWidth+1};
            },{skin,dark,frame});
            expect(result.count,url).toBeGreaterThan(0);
            expect(result.aligned,url+' '+skin+' '+dark).toBe(true);
            expect(result.overflow,url+' '+skin+' '+dark).toBe(true);
            expect(result.palette,url+' '+skin+' '+dark).toBe(true);
        }
        if(url.startsWith('/articles?')) {
            const hero=page.locator('.article-hero');
            await expect(hero).toHaveCSS('animation-name','lc-editorial-wave-reveal');
            await page.emulateMedia({reducedMotion:'reduce'});
            await expect(hero).toHaveCSS('animation-name','none');
            await page.emulateMedia({reducedMotion:'no-preference'});
        }
    }
    for(const width of [390,820]) for(const url of ['/?lang=en','/articles?lang=en','/categories?lang=en']) {
        await page.setViewportSize({width,height:900});
        await page.goto(url);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
    }
    await page.setViewportSize({width:1440,height:900});
    for(const url of ['/courses?lang=en','/assessments/exams?lang=en','/assessments/quizzes?lang=en']) {
        await page.goto(url);
        await expect(page.locator('body[data-public-editorial-frame]')).toHaveCount(0);
        await expect(page.locator('link[href*="public-editorial-frame.css"]')).toHaveCount(0);
    }
    await openPublishedDetail(page,'course');
    await expect(page.locator('body[data-public-editorial-frame]')).toHaveCount(0);
    await openPublishedDetail(page,'article');
    await expect(page.locator('body[data-public-editorial-frame]')).toHaveCount(1);
});

test('catalog waves and assessment preview toolbar boundaries', async ({page},info) => {
    test.setTimeout(120_000);
    const desktop=info.project.name==='desktop-chromium';
    for(const url of ['/courses','/assessments/exams','/assessments/quizzes','/exam-catalog']) {
        expect((await page.goto(url+'?lang=en'))?.status()).toBe(200);
        const hero=page.locator('#main-content > :is(.assessment-catalog-hero,[data-skin-hero])');
        await expect(hero).toHaveCount(1);
        await expect(page.locator('body[data-public-catalog-hero]')).toHaveCount(1);
        await expect(page.locator('#main-content [data-reader-toolbar], #main-content .public-share--toolbar')).toHaveCount(0);
        await expect(hero).toHaveCSS('background-image',/radial-gradient/);
        await page.emulateMedia({reducedMotion:'reduce'});
        await expect(hero).toHaveCSS('animation-name','none');
        await page.emulateMedia({reducedMotion:'no-preference'});
        await expect(hero).toHaveCSS('animation-name','lc-catalog-wave-reveal');
        if(desktop) {
            const style=await page.addStyleTag({url:'/css/website-skins.css'});
            await style.evaluate(el=>document.head.insertBefore(el,document.querySelector('link[href*="public-catalog-hero.css"]')));
            for(const skin of ['natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit']) for(const dark of [false,true]) {
                const result=await page.evaluate(({skin,dark})=>{
                    document.body.dataset.websiteSkin=skin;
                    document.documentElement.classList.toggle('dark',dark);
                    const h=document.querySelector('#main-content > :is(.assessment-catalog-hero,[data-skin-hero])');
                    const header=document.querySelector('.public-site-header > header');
                    const frame=h.querySelector('.mx-auto,.assessment-catalog-hero__inner');
                    const probe=document.createElement('span');probe.style.backgroundColor='var(--ws-bg)';document.body.append(probe);
                    const correct=getComputedStyle(h).backgroundColor===getComputedStyle(probe).backgroundColor;probe.remove();
                    const rect=el=>el.getBoundingClientRect();
                    return {correct,align:Math.abs(rect(frame).left-rect(header).left)<=2&&Math.abs(rect(frame).right-rect(header).right)<=2};
                },{skin,dark});
                expect(result.correct,url+' '+skin+' '+dark).toBe(true);
                expect(result.align,url+' '+skin+' '+dark).toBe(true);
            }
        }
    }
    for(const kind of ['quiz','exam','specialized','course assessments']) {
        await openPublishedDetail(page,kind);
        await expect(page.locator('#main-content [data-reader-toolbar], #main-content .public-share--toolbar, #main-content .learning-reader-actions')).toHaveCount(0);
        await expect(page.locator('body[data-public-catalog-hero]')).toHaveCount(0);
        await expect(page.locator('.lc-detail-rail .lc-store-utilities [data-public-share]')).toBeVisible();
    }
});

test('premium link arrow replaces CEFR and rendered legacy navigation markers without changing directional controls', async ({page},info) => {
    test.setTimeout(90_000);
    expect((await page.goto('/cefr?lang=en&practice=C2#practice-quizzes'))?.status()).toBe(200);
    const levels=page.locator('[data-cefr-level-card] a');
    await expect(levels).toHaveCount(6);
    for(const a of await levels.all()) {
        await expect(a.locator('svg[data-link-arrow]')).toHaveCount(1);
        await expect(a).not.toContainText('→');
    }
    const cards=page.locator('#practice-quizzes ol a');
    for(const a of await cards.all()) {
        await expect(a.locator('svg[data-link-arrow]')).toHaveCount(1);
        await expect(a).not.toContainText('→');
    }
    await page.evaluate(()=>{
        const root=document.createElement('div');root.id='arrow-test-fixture';
        root.innerHTML='<a id="legacy-cta" href="/categories">Explore →</a><a id="legacy-card" href="/courses"><span>Read more ↗</span></a><a id="legacy-span" href="/articles">Read <span aria-hidden="true">→</span></a><a id="legacy-next" rel="next" href="?page=2">Next →</a><a id="legacy-formula" href="/articles">A → B</a><a id="legacy-direction" href="#back" aria-label="Back">Back →</a><div contenteditable="true"><a id="legacy-authored" href="/articles">Authored →</a></div><button id="legacy-button">Next →</button>';
        document.body.append(root);
    });
    for(const id of ['legacy-cta','legacy-card','legacy-span']) {
        const a=page.locator('#'+id);
        const svg=a.locator('svg[data-link-arrow]');
        await expect(svg).toHaveCount(1);
        await expect(svg).toHaveAttribute('stroke-width','2.2');
        await expect(svg).toHaveAttribute('aria-hidden','true');
        await expect(svg.locator('path')).toHaveAttribute('d','M9 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5M14 3h7v7M21 3 11 13');
        await expect(a).not.toContainText(/[→↗]/);
    }
    for(const id of ['legacy-next','legacy-formula','legacy-direction','legacy-authored','legacy-button']) {
        await expect(page.locator('#'+id)).toContainText('→');
        await expect(page.locator('#'+id+' svg[data-link-arrow]')).toHaveCount(0);
    }
    await expect(page.locator('#legacy-cta')).toHaveAttribute('href','/categories');
    await page.locator('#arrow-test-fixture').evaluate(el=>el.remove());
});

test('UI17 public discovery card grids share approved responsive tracks and native destinations', async ({page},info) => {
    test.setTimeout(120_000);
    const routes = [
        ['/courses','.course-catalog-grid'],
        ['/assessments/quizzes','.assessment-catalog-grid'],
        ['/assessments/exams','.assessment-catalog-grid'],
        ['/articles','.article-card-grid'],
        ['/categories','#category-directory .ui17-grid'],
    ];
    for (const [route,selector] of routes) {
        const response = await page.goto(route+'?lang=en');
        expect(response?.status()).toBe(200);
        await expect(page.locator('link[href*="global-premium-cards.css"]')).toHaveCount(1);
        const grid = page.locator(selector).first();
        await expect(grid).toBeVisible();
        await expect(grid).toHaveClass(/ui17-grid/);
        expect(await grid.locator('a[href]').count()).toBeGreaterThan(0);
        for (const [width,columns] of [[390,1],[820,2],[1024,3],[1440,4]]) {
            await page.setViewportSize({width,height:900});
            for (const dark of [false,true]) {
                await page.evaluate(dark=>document.documentElement.classList.toggle('dark',dark),dark);
                expect(await grid.evaluate(el=>getComputedStyle(el).gridTemplateColumns.trim().split(/\s+/).length),route+' at '+width).toBe(columns);
                expect(await page.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth+2)).toBe(true);
            }
        }
        if(route==='/courses') {
            await expect(grid.locator('.sr-course-card')).not.toHaveCount(0);
            await expect(grid.locator('.premium-corner-icon')).toHaveCount(0);
            const card = grid.locator('.sr-course-card').first();
            await expect(card.locator('.sr-course-media')).toHaveCount(1);
            await expect(card.locator('.sr-course-action')).toHaveAttribute('href',await card.locator('h3 a').getAttribute('href'));
        }
    }
});

test('UI17B catalog and protected related surfaces follow the skin without hover underlines', async ({page},info) => {
    test.setTimeout(120_000);
    const skins = info.project.name==='desktop-chromium'
        ? ['natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit']
        : ['natural-premium'];
    for(const url of ['/assessments/quizzes','/assessments/exams','/exam-catalog','/courses']) {
        expect((await page.goto(url+'?lang=en'))?.status()).toBe(200);
        const layer=page.locator('link[href*="platform-skin-consistency.css"]');
        await expect(layer).toHaveCount(1);
        if(!(await page.locator('link[href*="website-skins.css"]').count())) {
            const style=await page.addStyleTag({url:'/css/website-skins.css'});
            await style.evaluate(el=>document.head.insertBefore(el,document.querySelector('link[href*="platform-skin-consistency.css"]')));
        }
        for(const skin of skins) for(const dark of [false,true]) {
            const actual=await page.evaluate(({skin,dark})=>{
                document.body.dataset.websiteSkin=skin;
                document.documentElement.classList.toggle('dark',dark);
                const probe=document.createElement('span');probe.style.color='var(--ws-bg)';document.body.append(probe);
                const expected=getComputedStyle(probe).color;probe.remove();
                const hero=document.querySelector('#main-content > :is(.assessment-catalog-hero,[data-skin-hero])');
                const section=document.querySelector('#main-content [data-learning-section-tone="white"]');
                return {expected,hero:getComputedStyle(hero).backgroundColor,section:section?getComputedStyle(section).backgroundColor:expected};
            },{skin,dark});
            expect(actual.hero,url+' '+skin).toBe(actual.expected);
            expect(actual.section,url+' '+skin).toBe(actual.expected);
        }
    }
    await openPublishedDetail(page,'specialized');
    const layer=page.locator('link[href*="platform-skin-consistency.css"]');
    await expect(layer).toHaveCount(1);
    await expect(page.locator('link[href*="global-premium-cards.css"]')).toHaveCount(0);
    if(!(await page.locator('link[href*="website-skins.css"]').count())) {
        const style=await page.addStyleTag({url:'/css/website-skins.css'});
        await style.evaluate(el=>document.head.insertBefore(el,document.querySelector('link[href*="platform-skin-consistency.css"]')));
    }
    await page.evaluate(()=>{document.body.dataset.websiteSkin='natural-premium';document.documentElement.classList.add('dark')});
    const related=page.locator('.lc-detail-related').first();
    await expect(related).toBeVisible();
    const colors=await related.evaluate(el=>{
        const probe=document.createElement('span');probe.style.color='var(--ws-bg)';document.body.append(probe);
        const expected=getComputedStyle(probe).color;probe.remove();
        return {actual:getComputedStyle(el).backgroundColor,expected};
    });
    expect(colors.actual).toBe(colors.expected);
    if(await page.evaluate(()=>matchMedia('(hover:hover) and (pointer:fine)').matches)){
        const card=related.locator('a.premium-card').first();
        const title=card.locator('h3');
        const before=await title.evaluate(el=>getComputedStyle(el).color);
        await card.hover();
        await expect(title).toHaveCSS('text-decoration-line','none');
        await expect.poll(()=>title.evaluate(el=>getComputedStyle(el).color)).not.toBe(before);
    }
});

test('UI17C public page canvases follow the real chrome palette even without an enabled skin', async ({page},info) => {
    test.setTimeout(120_000);
    const paths = info.project.name==='desktop-chromium'
        ? ['/assessments/quizzes','/assessments/exams','/exam-catalog','/courses','/categories','/articles','/authors','/instructors','/reading','/recommendations']
        : ['/assessments/quizzes','/assessments/exams'];
    for(const path of paths) {
        expect((await page.goto(path+'?lang=en'))?.status()).toBe(200);
        await expect(page.locator('link[href*="platform-skin-consistency.css?v=2"]')).toHaveCount(1);
        const body=page.locator('body.public-layout');
        await expect(body).toHaveCount(1);
        const original=await body.getAttribute('data-website-skin');
        const modes=original?[original,null]:[null];
        for(const skin of modes) for(const dark of [false,true]) {
            const actual=await page.evaluate(({skin,dark,path})=>{
                if(skin) document.body.dataset.websiteSkin=skin;
                else delete document.body.dataset.websiteSkin;
                document.documentElement.classList.toggle('dark',dark);
                const header=document.querySelector('.public-site-header');
                const main=document.querySelector('#main-content');
                const probe=document.createElement('span');
                probe.style.color='var(--lc-chrome-bg)';
                header.append(probe);
                const expected=getComputedStyle(probe).color;probe.remove();
                const whiteBands=[...main.querySelectorAll(':scope > section[data-learning-section-tone="white"]')];
                const wrappers=[...main.querySelectorAll(':scope > :is(.article-landing,.lc-library,.lc-placement,.information-page)')];
                const colors=[main,...whiteBands,...wrappers].map(el=>getComputedStyle(el).backgroundColor);
                return {expected,colors,whiteBands:whiteBands.length,
                    overflow:document.documentElement.scrollWidth>innerWidth+1};
            },{skin,dark,path});
            expect(actual.expected,path+' real chrome palette').not.toBe('rgba(0, 0, 0, 0)');
            if(!skin) expect(actual.expected,path+' fallback').toBe(dark?'rgb(23, 37, 31)':'rgb(253, 251, 246)');
            if(path.startsWith('/assessments/')||path==='/exam-catalog') expect(actual.whiteBands,path+' actual catalog body').toBeGreaterThan(0);
            for(const color of actual.colors) expect(color,path+' '+String(skin)+' '+dark).toBe(actual.expected);
            expect(actual.overflow,path).toBe(false);
        }
    }
});

test('UI17D public search filters and pagination inherit the chrome palette without changing control geometry', async ({page},info) => {
    test.setTimeout(120_000);
    const desktop=info.project.name==='desktop-chromium';
    const paths=desktop?['/assessments/quizzes','/assessments/exams','/exam-catalog','/courses','/articles','/authors','/instructors','/students','/library']:['/assessments/quizzes','/assessments/exams','/courses','/library'];
    const allSkins=['natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit'];
    for(const path of paths) {
        expect((await page.goto(path+'?lang=en'))?.status()).toBe(200);
        await expect(page.locator('link[href*="public-control-palette.css?v=1"]')).toHaveCount(1);
        const hasSkinCss=await page.locator('link[href*="website-skins.css"]').count();
        if(!hasSkinCss) {
            const style=await page.addStyleTag({url:'/css/website-skins.css'});
            await style.evaluate(el=>document.head.insertBefore(el,document.querySelector('link[href*="public-control-palette.css"]')));
        }
        const assessment=path.startsWith('/assessments/');
        if(assessment) {
            await expect(page.locator('#assessment-search')).toBeVisible();
            await page.locator('.assessment-catalog-filters summary').click();
            await expect(page.locator('.assessment-filter-panel select').first()).toBeVisible();
        }
        await page.mouse.move(0,0);
        await page.evaluate(() => document.fonts.ready);
        const modes=desktop&&path==='/assessments/quizzes'?[null,...allSkins]:[null,'natural-premium'];
        for(const skin of modes) for(const dark of [false,true]) {
            const actual=await page.evaluate(async ({skin,dark,assessment})=>{
                if(skin) document.body.dataset.websiteSkin=skin;
                else delete document.body.dataset.websiteSkin;
                document.documentElement.classList.toggle('dark',dark);
                const main=document.querySelector('#main-content');
                const header=document.querySelector('.public-site-header');
                const sheet=document.querySelector('link[href*="public-control-palette.css"]').sheet;
                const probe=document.createElement('span');header.append(probe);
                const palette={};
                for(const token of ['surface','ink','primary','button-ink','line','soft','muted']) {
                    probe.style.color='var(--lc-chrome-'+token+')';
                    palette[token]=getComputedStyle(probe).color;
                }
                probe.remove();
                const forms=[...main.querySelectorAll('form[method="get" i]:is([role="search"],:has(input[type="search"]))')];
                const fields=forms.flatMap(form=>[...form.querySelectorAll('input[type="search"],input[type="text"],select')]);
                const submits=forms.flatMap(form=>[...form.querySelectorAll('button[type="submit"]')]);
                const summary=main.querySelector('.assessment-catalog-filters summary');
                const panel=main.querySelector('.assessment-filter-panel');
                // Exercise the existing pagination markup even when the isolated seed has one page.
                // These DOM-only fixtures are removed after measurement and never change server data.
                const fixture=document.createElement('div');
                fixture.innerHTML='<nav class="assessment-catalog-pagination"><a class="assessment-catalog-pagination__button" href="?page=2">2</a><span class="assessment-catalog-pagination__button" aria-current="page">1</span><span class="assessment-catalog-pagination__button" aria-disabled="true">Previous</span></nav><div class="article-pagination"><nav role="navigation"><a href="?page=2" rel="next">Next</a><span aria-current="page"><span>1</span></span><span class="cursor-not-allowed">Previous</span></nav></div><nav class="lc-library-pages"><a class="lc-lib-button" rel="next" href="?page=2">Next</a><input class="lc-lib-page-field" type="number" value="1"></nav>';
                main.append(fixture);
                const nodes=[...new Set([...fields,...submits,...(summary?[summary]:[]),...(panel?[panel]:[]),...fixture.querySelectorAll('a,input,span'),...main.querySelectorAll('.assessment-catalog-pagination__button,.quiz-catalog-pagination__button,.article-pagination nav a,.category-article-pagination nav a,.lc-library-pages :is(.lc-lib-button,.lc-lib-page-field)')])];
                const geometry=()=>nodes.map(el=>{
                    const s=getComputedStyle(el),r=el.getBoundingClientRect();
                    return [r.width,r.height,s.padding,s.margin,s.borderWidth,s.borderRadius,s.fontSize,s.fontWeight,s.display,s.position];
                });
                // UI17B intentionally animates link background/color/border for 180ms.
                // Reading styles in the same task as a stylesheet toggle captures
                // the old/interpolated paint, not the resolved palette. Wait for the
                // actual CSS transitions on measured controls, preserving motion.
                const settle=async()=>{
                    for(const el of nodes) {
                        const style=getComputedStyle(el);
                        void style.backgroundColor;void style.color;void style.borderTopColor;
                    }
                    await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
                    const transitions=[...new Set(nodes.flatMap(el=>el.getAnimations()))]
                        .filter(animation=>typeof animation.transitionProperty==='string');
                    await Promise.allSettled(transitions.map(animation=>animation.finished));
                };
                let before,after;
                try {
                    sheet.disabled=true;
                    await settle();
                    before=geometry();
                } finally {
                    sheet.disabled=false;
                }
                await settle();
                after=geometry();
                const read=el=>{const s=getComputedStyle(el);return {bg:s.backgroundColor,ink:s.color,border:s.borderTopColor,tag:el.tagName,classes:el.className,hovered:el.matches(':hover')}};
                const neutral=submits.filter(el=>el.closest('.assessment-filter-search'));
                const primary=submits.filter(el=>!el.closest('.assessment-filter-search'));
                // Use real pagination if present; small QA fixtures may fit on one page.
                const pagers=[...main.querySelectorAll('.assessment-catalog-pagination__button,.quiz-catalog-pagination__button')];
                const ordinary=pagers.filter(el=>!el.hasAttribute('aria-current')&&!el.hasAttribute('aria-disabled'));
                const current=pagers.filter(el=>el.getAttribute('aria-current')==='page');
                const pagination={ordinary:[...fixture.querySelectorAll('.article-pagination a,.lc-library-pages a,.lc-lib-page-field')].map(read),current:read(fixture.querySelector('.article-pagination [aria-current="page"] > span')),disabled:read(fixture.querySelector('.cursor-not-allowed'))};
                const result={palette,fields:fields.map(read),primary:primary.map(read),neutral:neutral.map(read),
                    summary:summary?read(summary):null,panel:panel?read(panel):null,
                    ordinary:ordinary.map(read),current:current.map(read),pagination,sameGeometry:JSON.stringify(before)===JSON.stringify(after)};
                fixture.remove();
                return result;
            },{skin,dark,assessment});
            const label=path+' '+String(skin)+' '+dark;
            expect(actual.fields.length,label+' real controls').toBeGreaterThan(0);
            expect(actual.primary.length+actual.neutral.length,label+' real submit').toBeGreaterThan(0);
            expect(actual.sameGeometry,label+' geometry').toBe(true);
            for(const field of actual.fields) {
                expect(field.bg,label+' field surface').toBe(actual.palette.surface);
                expect(field.ink,label+' field foreground').toBe(actual.palette.ink);
                expect(field.border,label+' field border').toBe(actual.palette.line);
            }
            for(const button of actual.primary) {
                expect(button.bg,label+' action surface').toBe(actual.palette.primary);
                expect(button.ink,label+' action foreground').toBe(actual.palette['button-ink']);
            }
            if(assessment) {
                expect(actual.neutral.length).toBe(1);
                expect(actual.neutral[0].bg,label+' toolbar action').toBe(actual.palette.surface);
                expect(actual.neutral[0].ink,label+' toolbar ink').toBe(actual.palette.primary);
                expect(actual.summary.ink,label+' filter trigger').toBe(actual.palette.primary);
                expect(actual.panel.bg,label+' filter panel').toBe(actual.palette.soft);
            }
            for(const pager of actual.ordinary) expect(pager.bg,label+' pagination '+pager.classes+' hovered='+pager.hovered).toBe(actual.palette.surface);
            for(const pager of actual.current) expect(pager.bg,label+' active pagination').toBe(actual.palette.primary);
            for(const pager of actual.pagination.ordinary) expect(pager.bg,label+' generic pagination '+pager.classes+' hovered='+pager.hovered).toBe(actual.palette.surface);
            expect(actual.pagination.current.bg,label+' generic active pagination').toBe(actual.palette.primary);
            expect(actual.pagination.current.ink,label+' generic active foreground').toBe(actual.palette['button-ink']);
            expect(actual.pagination.disabled.bg,label+' disabled pagination').toBe(actual.palette.soft);
        }
    }
});

test('UI18 public surfaces follow every skin and preserve the accepted homepage and learning detail routes', async ({page},info) => {
    test.setTimeout(180_000);
    const desktop=info.project.name==='desktop-chromium';
    const allSkins=[null,'natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit'];
    const cases=[
        ['/courses','[data-course-filters],.course-catalog-panel'],
        ['/information/contact','#contact-form form,.group.rounded-2xl'],
        ['/information/about','article.premium-card,details.group.rounded-2xl'],
        ['/articles','.article-faq-grid details'],
        ['/cefr','[data-cefr-level-card]'],
        ['/library','.lc-catalog-filter-panel'],
        ['/categories','#category-directory nav a[aria-current="false"]']
    ];
    for(const [path,selector] of (desktop?cases:cases.slice(0,3))) {
        expect((await page.goto(path+'?lang=en'))?.status()).toBe(200);
        const link=page.locator('link[href*="public-surface-palette.css?v=1"]');
        await expect(link).toHaveCount(1);
        await expect(page.locator('#main-content').locator(selector).first()).toBeVisible();
        if(!await page.locator('link[href*="website-skins.css"]').count()) {
            const style=await page.addStyleTag({url:'/css/website-skins.css'});
            await style.evaluate(el=>document.head.insertBefore(el,document.querySelector('link[href*="public-surface-palette.css"]')));
        }
        await page.mouse.move(0,0);
        await page.evaluate(()=>document.fonts.ready);
        for(const skin of (desktop?allSkins:[null,'natural-premium'])) for(const dark of [false,true]) {
            const result=await page.evaluate(async ({skin,dark,selector,path})=>{
                if(skin) document.body.dataset.websiteSkin=skin; else delete document.body.dataset.websiteSkin;
                document.documentElement.classList.toggle('dark',dark);
                const main=document.querySelector('#main-content');
                const sheet=document.querySelector('link[href*="public-surface-palette.css"]').sheet;
                const nodes=[...main.querySelectorAll(selector)];
                const protectedNodes=[document.querySelector('.public-site-header'),document.querySelector('.public-site-footer')].filter(Boolean);
                const geometry=()=>[...nodes,...protectedNodes].map(el=>{
                    const s=getComputedStyle(el),r=el.getBoundingClientRect();
                    return [r.width,r.height,s.padding,s.margin,s.borderWidth,s.borderRadius,s.fontSize,s.fontWeight,s.display,s.position];
                });
                const chrome=()=>protectedNodes.map(el=>{const s=getComputedStyle(el);return [s.color,s.backgroundColor,s.backgroundImage,s.borderTopColor]});
                const settle=async()=>{
                    for(const el of [...nodes,...protectedNodes]) void getComputedStyle(el).backgroundColor;
                    await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));
                    await Promise.allSettled(nodes.flatMap(el=>el.getAnimations()).filter(a=>typeof a.transitionProperty==='string').map(a=>a.finished));
                };
                let before,oldChrome;
                try{sheet.disabled=true;await settle();before=geometry();oldChrome=chrome();}
                finally{sheet.disabled=false;}
                await settle();
                const probe=document.createElement('span');main.append(probe);
                const palette={};
                for(const [key,token] of [['surface','--lc-control-surface'],['soft','--lc-control-soft'],['ink','--lc-control-ink'],['primary','--lc-control-primary'],['page','--lc-page-bg']]) {
                    probe.style.color='var('+token+')';palette[key]=getComputedStyle(probe).color;
                }
                probe.remove();
                const contacts=[...main.querySelectorAll('#contact-name,#contact-email,#contact-topic,#contact-subject,#contact-message')];
                const bg=el=>getComputedStyle(el).backgroundColor;
                const cover=[...main.querySelectorAll('.lc-lib-cover:not(:has(img))')];
                const cta=[...main.querySelectorAll(':scope > section:not(:first-child).text-white:is(.bg-gradient-to-r,.bg-gradient-to-br)')];
                const result={palette,count:nodes.length,colors:nodes.map(bg),contact:contacts.map(bg),
                    covers:cover.map(el=>({bg:bg(el),image:getComputedStyle(el).backgroundImage,ink:getComputedStyle(el).color})),
                    cta:cta.map(el=>getComputedStyle(el).backgroundImage),
                    sameGeometry:JSON.stringify(before)===JSON.stringify(geometry()),sameChrome:JSON.stringify(oldChrome)===JSON.stringify(chrome())};
                return result;
            },{skin,dark,selector,path});
            const label=path+' '+String(skin)+' '+dark;
            expect(result.count,label+' actual surfaces').toBeGreaterThan(0);
            expect(result.sameGeometry,label+' geometry').toBe(true);
            expect(result.sameChrome,label+' protected chrome').toBe(true);
            for(const color of result.colors) expect(color,label+' surface').toBe(result.palette.surface);
            if(path==='/information/contact') {
                expect(result.contact).toHaveLength(5);
                for(const color of result.contact) expect(color,label+' field').toBe(result.palette.page);
            }
            for(const cover of result.covers) {
                expect(cover.bg,label+' generated cover base').toBe(result.palette.soft);
                expect(cover.ink,label+' generated cover icon').toBe(result.palette.primary);
                expect(cover.image,label+' preserve cover pattern').toContain('repeating-linear-gradient');
            }
        }
    }
    await page.goto('/?lang=en');
    await expect(page.locator('link[href*="public-surface-palette.css"]')).toHaveCount(0);
    for(const kind of ['course','quiz','exam','article']) {
        await openPublishedDetail(page,kind);
        await expect(page.locator('link[href*="public-surface-palette.css"]')).toHaveCount(0);
    }
});

test('UI18.2 dark detail cards sidebars and hero inherit the actual skin including legacy fallback', async ({page},info) => {
    test.setTimeout(180_000);
    const desktop=info.project.name==='desktop-chromium';
    const skins=[null,'natural-premium','sorya-sunrise','preah-forest','water-flow','emerald-jungle','golden-khemara','peaceful-jasmine','angkor-heritage','phumi-spirit'];
    for(const kind of ['course','article','quiz','exam','specialized','course assessments']) {
        await openPublishedDetail(page,kind);
        await expect(page.locator('link[href*="public-dark-detail-palette.css?v=1"]')).toHaveCount(1);
        if(!await page.locator('link[href*="website-skins.css"]').count()) {
            const tag=await page.addStyleTag({url:'/css/website-skins.css'});
            await tag.evaluate(el=>document.head.insertBefore(el,document.querySelector('link[href*="public-dark-detail-palette.css"]')));
        }
        await page.evaluate(()=>document.fonts.ready);
        await page.mouse.move(0,0);
        for(const skin of (desktop?skins:[null,'natural-premium'])) {
            const result=await page.evaluate(async ({skin,kind})=>{
                if(skin) document.body.dataset.websiteSkin=skin; else delete document.body.dataset.websiteSkin;
                const root=document.querySelector('[data-public-detail-layout]');
                const sheet=document.querySelector('link[href*="public-dark-detail-palette.css"]').sheet;
                const selector=kind==='article'?'.lc-detail-action,.lc-detail-nav,.lc-article-list,#article-body,.lc-detail-body > div:not(.detail-cover):not(.lc-detail-secondary) > div > section,.lc-detail-secondary > div[class~="dark:bg-[#19395a]"]':'.lc-learning-main,.lc-detail-action';
                const nodes=[...root.querySelectorAll(selector)];
                const extras=[...root.querySelectorAll(kind==='article'?'.lc-detail-secondary nav a':'.course-outline-module summary')];
                const media=[...root.querySelectorAll('.detail-cover img,.detail-cover video,.detail-cover iframe')];
                const geometry=()=>[...nodes,...extras,...media].map(el=>{const s=getComputedStyle(el),r=el.getBoundingClientRect();return [r.width,r.height,s.padding,s.margin,s.borderWidth,s.borderRadius,s.fontSize,s.display,s.position]});
                const paint=()=>[...nodes,...extras,...media].map(el=>{const s=getComputedStyle(el);return [s.backgroundColor,s.backgroundImage,s.color,s.borderTopColor]});
                const settle=async()=>{for(const el of [...nodes,...extras])void getComputedStyle(el).backgroundColor;await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));await Promise.allSettled([...nodes,...extras].flatMap(el=>el.getAnimations()).filter(a=>typeof a.transitionProperty==='string').map(a=>a.finished));};
                document.documentElement.classList.remove('dark');
                let beforeLight,afterLight,beforeDark,afterDark;
                try{sheet.disabled=true;await settle();beforeLight=JSON.stringify(paint());}
                finally{sheet.disabled=false;}
                await settle();afterLight=JSON.stringify(paint());
                document.documentElement.classList.add('dark');
                try{sheet.disabled=true;await settle();beforeDark=JSON.stringify(geometry());}
                finally{sheet.disabled=false;}
                await settle();afterDark=JSON.stringify(geometry());
                const probe=document.createElement('span');root.append(probe);
                const expected={};
                for(const [key,value] of [['surface','var(--ws-surface,#22332b)'],['soft','var(--ws-soft,#293c31)'],['canvas','var(--ws-bg,#17251f)']]){
                    probe.style.color=value;expected[key]=getComputedStyle(probe).color;
                }
                probe.remove();
                const hero=getComputedStyle(root.querySelector('.lc-detail-shell'),'::before');
                return {expected,actual:nodes.map(el=>getComputedStyle(el).backgroundColor),insets:extras.map(el=>getComputedStyle(el).backgroundColor),hero:hero.backgroundColor,
                    unchangedLight:beforeLight===afterLight,unchangedGeometry:beforeDark===afterDark};
            },{skin,kind});
            const label=kind+' '+String(skin);
            expect(result.actual.length,label+' real panels').toBeGreaterThanOrEqual(2);
            for(const bg of result.actual) expect(bg,label+' dark surface').toBe(result.expected.surface);
            for(const bg of result.insets) expect(bg,label+' dark inset').toBe(result.expected.soft);
            expect(result.hero,label+' hero').toBe(result.expected.canvas);
            expect(result.unchangedLight,label+' identical light paint').toBe(true);
            expect(result.unchangedGeometry,label+' identical dark geometry').toBe(true);
        }
    }
    await page.goto('/?lang=en');
    await expect(page.locator('link[href*="public-dark-detail-palette.css"]')).toHaveCount(0);
});

test('learning detail reading copy is larger without resizing navigation', async ({ page }) => {
    test.setTimeout(90_000);
    for (const lang of ['en', 'km', 'zh']) {
        for (const kind of ['course', 'quiz', 'exam']) {
            await page.goto(fixtures[kind] + '?lang=' + lang);
            await expect(page.locator('html')).toHaveAttribute('lang', lang);
            const copy = page.locator(kind === 'course'
                ? '#course-overview .course-learning-checklist'
                : '#assessment-overview > p').first();
            await expect(copy).toBeVisible();
            await expect(page.locator('link[href*="learning-reader.css"]')).toHaveCount(1);
            for (const dark of [false, true]) {
                await page.evaluate(value => document.documentElement.classList.toggle('dark', value), dark);
                const context = `${kind}, ${lang}, dark=${dark}`;
                expect(await copy.evaluate(el => parseFloat(getComputedStyle(el).fontSize)), context).toBeGreaterThanOrEqual(18);
                if (kind === 'course') {
                    const paragraphs = copy.locator('p, li, blockquote').filter({ visible: true });
                    for (const size of await paragraphs.evaluateAll(nodes => nodes.map(el => parseFloat(getComputedStyle(el).fontSize)))) {
                        expect(size, `course text ${context}`).toBeGreaterThanOrEqual(18);
                    }
                }
                expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(2);
            }
        }
    }
});
