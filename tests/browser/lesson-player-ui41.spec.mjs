import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
const asset = (path) => readFileSync(new URL('../../public/' + path, import.meta.url), 'utf8');

test('lesson player collapses and restores the same viewer and draft across themes', async ({ page }) => {
    // Isolated interaction fixture; the PHP integration test covers actual rendered markup and access.
    await page.setContent(`<meta name="viewport" content="width=device-width, initial-scale=1">
    <style>*,*::before,*::after{box-sizing:border-box}body{margin:0} button{font:inherit}</style>
    <main data-learning-reader class="fl-shell fl-shell-watch"><div class="fl-ui41" data-lesson-player>
    <header class="fl-ui41-header fl-panel" data-player-header><div class="fl-ui41-context"><div class="fl-ui41-meta"><a class="fl-back" href="#course">Course title</a><p class="fl-ui41-eyebrow">Lesson 2 of 43 · 25 min</p></div><h1>Lesson title</h1></div>
    <div class="fl-ui41-tools"><div class="fl-ui41-meter"><div><span>Learning progress</span><strong>50%</strong></div><progress max="2" value="1"></progress><small>1 / 2 lessons complete</small></div>
    <div class="fl-ui41-header-actions"><div class="learning-reader-toolbar" data-reader-toolbar hidden><div class="learning-reader-toolbar__group"><button data-reader-decrease type="button">−</button><button data-reader-reset type="button">100%</button><button data-reader-increase type="button">+</button></div></div>
    <div class="fl-ui41-controls" data-player-tools hidden>
    <button type="button" class="fl-button" data-outline-toggle aria-expanded="true" data-show-label="Show outline" data-hide-label="Hide outline"><span data-outline-label>Hide outline</span></button>
    <button type="button" class="fl-button" data-focus-toggle aria-pressed="false">Focus mode</button></div></div></div></header>
    <div class="fl-grid"><div class="fl-main"><section class="fl-panel fl-viewer"><div class="fl-viewer-content"><video controls></video><p id="reading-sample">Sample reading text</p></div></section>
    <div class="fl-lesson-heading"><a href="#course-outline" data-outline-jump class="fl-mobile-outline fl-button">Course outline</a></div>
    <div class="fl-lesson-actions"><button class="fl-button">Mark complete</button><nav><a class="fl-button" href="#next">Next lesson</a></nav></div>
    <section id="lesson-information" class="fl-panel fl-tabs" style="min-height:1600px"><textarea>Keep my draft</textarea></section></div>
    <aside id="course-outline" class="fl-outline fl-panel"><h2 id="outline-title" tabindex="-1">Outline</h2><details open><summary>Module</summary><a href="#current" aria-current="page">Current lesson</a></details></aside>
    </div></div></main>`);
    await page.evaluate(() => { document.body.className = 'focused-learning'; });
    await page.addStyleTag({ content: asset('css/focused-learning.css') + '\n' + asset('css/learning-reader.css') + '\n' + asset('css/lesson-player-ui41.css') });
    const outline = page.locator('#course-outline');
    const info = page.locator('#lesson-information');
    const viewer = page.locator('.fl-viewer');
    const toggle = page.locator('[data-outline-toggle]');
    const focus = page.locator('[data-focus-toggle]');
    await expect(outline).toBeVisible();
    await expect(toggle).toBeHidden();
    await page.addScriptTag({ content: asset('js/lesson-player-ui41.js') });
    await expect(toggle).toBeVisible();
    await page.addScriptTag({ content: asset('js/learning-reader.js') });
    const header = page.locator('[data-player-header]');
    const zoom = header.locator('[data-reader-toolbar]');
    await expect(zoom).toBeVisible();
    await expect(page.locator('[data-reader-toolbar]')).toHaveCount(1);
    await header.locator('[data-reader-reset]').click();
    const fontSize = await page.locator('#reading-sample').evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await header.locator('[data-reader-increase]').click();
    await expect(header.locator('[data-reader-reset]')).toHaveText('110%');
    expect(await page.locator('#reading-sample').evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThan(fontSize);
    await header.locator('[data-reader-reset]').click();
    await expect(header.locator('[data-reader-reset]')).toHaveText('100%');
    await expect(header).toHaveCSS('position', 'sticky');
    await page.evaluate(() => window.scrollTo(0, 300));
    await expect.poll(async () => Math.abs((await header.boundingBox()).y)).toBeLessThan(3);
    await expect(zoom).toBeInViewport();
    if (await page.evaluate(() => innerWidth > 900)) {
        await expect.poll(async () => (await outline.boundingBox()).y - ((await header.boundingBox()).y + (await header.boundingBox()).height)).toBeGreaterThanOrEqual(0);
    }
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.evaluate(() => { document.querySelector('video').dataset.identity = 'original'; });
    const originalWidth = (await viewer.boundingBox()).width;
    await toggle.click();
    await expect(outline).toBeHidden();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    expect((await viewer.boundingBox()).width).toBeGreaterThanOrEqual(originalWidth - 1);
    await focus.click();
    await expect(info).toBeHidden();
    await expect(focus).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByText('Next lesson')).toBeVisible();
    await focus.click();
    await expect(outline).toBeHidden();
    await expect(info).toBeVisible();
    await expect(info.locator('textarea')).toHaveValue('Keep my draft');
    await toggle.click();
    await expect(outline).toBeVisible();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('video')).toHaveAttribute('data-identity', 'original');
    for (const dark of [false, true]) {
        await page.evaluate(d => document.documentElement.classList.toggle('dark', d), dark);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    }
    if (await page.locator('[data-outline-jump]').isVisible()) {
        await toggle.click();
        await page.locator('[data-outline-jump]').click();
        await expect(outline).toBeVisible();
    }
});
