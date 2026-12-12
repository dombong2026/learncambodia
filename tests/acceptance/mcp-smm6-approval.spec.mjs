import { test, expect } from '@playwright/test';
import { readFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';

const root = resolve('storage/framework/testing/mcp-smm6-browser');
const html = name => readFileSync(resolve(root, name + '.html'), 'utf8');
const path = '/dashboard/social-media/mcp-schedule-approval';
const origin = 'http://127.0.0.1:8765';
const evidence = resolve('storage/framework/testing/mcp-smm6-evidence');

for (const colorScheme of ['light', 'dark']) {
  for (const viewport of [{ width: 1440, height: 900 }, { width: 390, height: 844 }]) {
    test(`rendered native approval page — ${colorScheme} ${viewport.width}px`, async ({ page }) => {
      mkdirSync(evidence, { recursive: true });
      await page.setViewportSize(viewport);
      await page.emulateMedia({ colorScheme });
      let reviews = 0, approvals = 0;
      const headers = {
        'cache-control': 'private, no-store',
        'content-security-policy': "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; media-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
      };
      // The responses are the real Laravel-rendered fixture pages exported by
      // the signed integration test; only navigation and media transport are mocked.
      await page.route('**/*', async route => {
        const u = new URL(route.request().url());
        expect(u.origin).toBe(origin);
        if (u.pathname === path && route.request().method() === 'GET')
          return route.fulfill({ contentType: 'text/html', headers, body: html('start') });
        if (u.pathname === path + '/review' && route.request().method() === 'POST') {
          reviews++;
          const form = new URLSearchParams(route.request().postData());
          expect(form.get('preview_code')).toBe('isolated-preview-fixture');
          expect(form.get('_token')).toBeTruthy();
          return route.fulfill({ contentType: 'text/html', headers, body: html('review') });
        }
        if (u.pathname === path + '/approve' && route.request().method() === 'POST') {
          approvals++;
          const form = new URLSearchParams(route.request().postData());
          expect(form.get('confirm')).toBe('yes');
          expect(form.get('_token')).toBeTruthy();
          expect(form.get('preview_code')).toBeTruthy();
          return route.fulfill({ contentType: 'text/html', headers, body: html('approved') });
        }
        if (/\/photo\/0$/.test(u.pathname))
          return route.fulfill({ contentType: 'image/png', body: readFileSync(resolve(root, 'photo.png')) });
        if (/\/video$/.test(u.pathname))
          return route.fulfill({ contentType: 'video/mp4', body: readFileSync(resolve(root, 'video.mp4')) });
        return route.abort();
      });
      const checkLayout = async name => {
        const layout = await page.evaluate(() => {
          const cs = getComputedStyle(document.body);
          const rgb = v => v.match(/[\d.]+/g).slice(0, 3).map(Number);
          const lum = v => rgb(v).map(x => x / 255).map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4)
            .reduce((s, x, i) => s + x * [.2126, .7152, .0722][i], 0);
          const a = lum(cs.color), b = lum(cs.backgroundColor);
          return { width: document.documentElement.scrollWidth, viewport: innerWidth,
            contrast: (Math.max(a, b) + .05) / (Math.min(a, b) + .05), dark: b < .3 };
        });
        expect(layout.width).toBeLessThanOrEqual(layout.viewport + 1);
        expect(layout.contrast).toBeGreaterThanOrEqual(4.5);
        expect(layout.dark).toBe(colorScheme === 'dark');
        await page.screenshot({ path: resolve(evidence, `${colorScheme}-${viewport.width}-${name}.png`), fullPage: true });
      };
      await page.goto(origin + path);
      await expect(page.getByRole('heading', { name: 'Review social scheduling' })).toBeVisible();
      await checkLayout('start');
      await page.getByRole('button', { name: 'Review batch' }).click();
      expect(reviews).toBe(0);
      await page.getByLabel('Preview code from ChatGPT').fill('isolated-preview-fixture');
      await page.getByRole('button', { name: 'Review batch' }).click();
      await expect(page.locator('section')).toHaveCount(10);
      await expect(page.locator('section').filter({ hasText: 'QA LinkedIn Profile' })).toHaveCount(3);
      await expect(page.locator('.body').first()).toContainText('<script>window.fixtureInjected=true</script>');
      expect(await page.evaluate(() => window.fixtureInjected)).toBeUndefined();
      await expect(page.locator('img')).toHaveCount(1);
      await expect(page.locator('video[controls]')).toHaveCount(2);
      await expect.poll(() => page.locator('img').evaluate(el => el.complete && el.naturalWidth > 0)).toBe(true);
      await checkLayout('review');
      await page.getByRole('button', { name: 'Approve reviewed batch' }).click();
      expect(approvals).toBe(0);
      await page.getByRole('checkbox').check();
      await page.getByRole('button', { name: 'Approve reviewed batch' }).click();
      await expect(page.getByRole('heading', { name: 'Approval granted' })).toBeVisible();
      await expect(page.getByLabel('Approval code')).toHaveAttribute('readonly', '');
      await expect(page.getByLabel('Approval code')).not.toHaveValue('');
      await expect(page.getByText('No posts have been scheduled yet.')).toBeVisible();
      expect(reviews).toBe(1);
      expect(approvals).toBe(1);
      await checkLayout('approved');
    });
  }
}
