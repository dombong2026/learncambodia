import { expect, test } from '@playwright/test';

test('public detail fits the viewport and preserves readable titles, media and navigation', async ({ page }) => {
  const response = await page.goto('/articles/efl-keep-a-weekly-english-journal?lang=en');
  expect(response?.status()).toBe(200);
  const hero = page.locator('[data-public-detail-layout]');
  const title = hero.getByRole('heading', { level: 1 });
  const cover = hero.locator('.detail-cover img');
  await expect(title).toHaveText('Keep a Weekly English Journal');
  await expect(title).toHaveCSS('white-space', 'normal');
  await expect(cover).toBeVisible();
  await expect(cover).toHaveCSS('object-fit', 'contain');
  await expect.poll(() => cover.evaluate(img => img.complete && img.naturalWidth > 0)).toBe(true);
  await expect(hero.locator('.lc-detail-breadcrumb [aria-current="page"]')).toHaveText('Keep a Weekly English Journal');
  for (const width of [1600, 360]) {
    await page.setViewportSize({ width, height: 900 });
    for (const reducedMotion of ['no-preference', 'reduce']) {
      await page.emulateMedia({ reducedMotion });
      await expect(title.locator('span')).toHaveCSS('animation-name', 'none');
      await expect(title).toHaveCSS('white-space', 'normal');
      await page.evaluate(() => document.fonts.ready);
      await expect.poll(() => page.locator('html').evaluate(html => html.scrollWidth - html.clientWidth)).toBeLessThanOrEqual(2);
    }
  }
  await hero.locator('.lc-detail-action').getByRole('link', { name: 'Read and explore' }).click();
  await expect(page).toHaveURL(/#article-body$/);
  await expect(page.locator('#article-body')).toBeVisible();
});

test('detail Share copies the canonical link or exposes it for manual copying', async ({ page }) => {
  await page.addInitScript(() => {
    Object.defineProperty(navigator, 'share', { value: undefined });
    Object.defineProperty(navigator, 'clipboard', {
      value: {
        writeText: (text) => {
          if (document.documentElement.hasAttribute('data-test-deny-copy')) {
            return Promise.reject(new Error('Clipboard unavailable'));
          }
          document.documentElement.setAttribute('data-test-copied-url', text);
          return Promise.resolve();
        },
      },
    });
  });
  await page.goto('/articles/efl-keep-a-weekly-english-journal?lang=en');
  const hero = page.locator('[data-public-detail-layout]');
  const share = hero.locator('.lc-detail-action').getByRole('button', { name: 'Share', exact: true });
  const url = await page.locator('link[rel="canonical"]').getAttribute('href');

  await expect(hero.locator('.line-clamp-2')).toHaveCount(0);
  await share.click();
  await expect(hero.getByRole('status')).toHaveText('Link copied.');
  await expect(page.locator('html')).toHaveAttribute('data-test-copied-url', url);

  await page.evaluate(() => document.documentElement.setAttribute('data-test-deny-copy', ''));
  await share.click();
  await expect(hero.getByRole('status')).toHaveText('Copy this link to share the page.');
  await expect(hero.getByLabel('Page link')).toHaveValue(url);
});
