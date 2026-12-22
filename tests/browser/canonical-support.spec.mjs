import { test, expect } from '@playwright/test';

const labels = { en: 'Report a bug', km: 'រាយការណ៍កំហុស', zh: '报告错误' };

async function checkPage(page, path, lang) {
  const response = await page.goto(path + '?lang=' + lang);
  expect(response.status()).toBe(200);
  expect(new URL(page.url()).pathname).toBe(path);
  await expect(page.locator('html')).toHaveAttribute('lang', lang);
  await page.evaluate(() => document.fonts.ready.then(() => true));
  expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(2);
  await expect(page.locator('body')).not.toContainText(/(?:longpage|site_footer|bugs)\.[a-z_]+/);
}

for (const [lang, label] of Object.entries(labels)) {
  test('Direct footer navigation in ' + lang, async ({page}) => {
    await checkPage(page, '/about', lang);
    await expect(page.locator('main')).toContainText({en:'Published articles', km:'អត្ថបទដែលបានបោះពុម្ពផ្សាយ', zh:'已发布的文章'}[lang]);
    const footer = page.locator('footer');
    await expect(footer.locator('a[href*="/information/"]')).toHaveCount(0);
    await footer.getByRole('link', {name: label, exact: true}).click();
    await expect(page).toHaveURL(new RegExp('/report-an-issue\\?lang=' + lang + '$'));
    await expect(page.locator('textarea[name=description]')).toBeVisible();
  });
}

for (const [role, path] of Object.entries({admin:'/dashboard', instructor:'/instructor', student:'/account', developer:'/developer'})) {
  test(role + ' support navigation in three languages', async ({page, baseURL}) => {
    test.slow();
    expect(new URL(baseURL).hostname).toMatch(/^(localhost|127\.0\.0\.1)$/);
    await page.goto('/login?lang=en');
    const email = role === 'admin' ? 'editor-browser-qa@example.test' : role + '-glass-browser@example.test';
    await page.locator('#login_email').fill(email);
    await page.locator('#login_password').fill('Only-A-CI-Browser-Fixture-2026!');
    await page.locator('#login_password').press('Enter');
    await expect(page).toHaveURL(new RegExp(path + '(?:\\?|$)'));
    for (const [lang, label] of Object.entries(labels)) {
      await checkPage(page, path, lang);
      const sidebar = page.locator('#workspace-sidebar');
      const toggle = page.locator('[data-sidebar-toggle]');
      if (page.viewportSize().width < 1024 && await toggle.isVisible()) await toggle.click();
      const group = sidebar.locator('details').filter({has: page.locator('a[href*="/support/report-bug"]')});
      if (!(await group.evaluate(el => el.open))) await group.locator('summary').click();
      await group.getByRole('link', {name: label, exact: true}).click();
      await expect(page).toHaveURL(new RegExp('/support/report-bug\\?lang=' + lang + '$'));
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(2);
      await expect(page.locator('#workspace-notifications h2')).toHaveText({en:'Notifications',km:'ការជូនដំណឹង',zh:'通知'}[lang]);
      await page.locator('textarea[name=description]').fill('Checking the form layout.');
      await expect(page.locator('form[action*="/report-an-issue"] button[type=submit]')).toBeVisible();
      await checkPage(page, '/support/bug-reports', lang);
      if (role === 'admin') await checkPage(page, '/dashboard/support/bugs', lang);
    }
  });
}
