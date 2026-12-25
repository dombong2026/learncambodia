import { expect, test } from '@playwright/test';

test('workspace glass preserves real navigation in expanded, rail and mobile modes', async ({page}) => {
  // The full navigation, theme, motion and eight hover checks need a complete test budget on WebKit.
  test.slow();
  await page.goto('/login?lang=en');
  await page.locator('#login_email').fill('editor-browser-qa@example.test');
  await page.locator('#login_password').fill('Only-A-CI-Browser-Fixture-2026!');
  await page.locator('button[type="submit"]').first().click();
  await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
  const shell=page.locator('[data-workspace]');
  await expect(shell).toHaveAttribute('data-glass-sidebar','');
  const sidebar=page.locator('[data-sidebar]');
  const header=page.locator('[data-sidebar-toggle]');
  const edge=page.locator('[data-glass-sidebar-toggle]');
  const group=sidebar.locator('[data-nav-group]>summary').first();
  await expect(group).toHaveText('Dashboard');
  await expect(group.locator('..').locator('[data-workspace-link]').first()).toHaveText('Overview');
  await expect(page.locator('[data-dashboard-compact-heading]')).toHaveClass(/sr-only/);
  await expect(page.locator('[data-dashboard-actions]')).toBeVisible();
  const desktop=await page.evaluate(()=>matchMedia('(min-width: 64rem)').matches);
  if (desktop) {
    await expect(sidebar).toBeVisible();
    await expect(edge).toBeVisible();
    await expect(header).toBeHidden();
    await expect(shell).toHaveCSS('padding-inline-start','266px');
    const originalLinks=await sidebar.locator('[data-workspace-link]').evaluateAll(items=>items.map(x=>x.getAttribute('href')));
    await edge.click();
    await expect(edge).toHaveAttribute('aria-expanded','false');
    await expect.poll(async()=>Math.round((await sidebar.boundingBox()).width)).toBe(72);
    await expect(group).toBeVisible();
    expect(await sidebar.evaluate(el=>el.inert)).toBe(false);
    await page.reload();
    await expect(edge).toHaveAttribute('aria-expanded','false');
    await group.click();
    await expect(edge).toHaveAttribute('aria-expanded','true');
    await expect(shell).toHaveCSS('padding-inline-start','266px');
    await expect.poll(async()=>Math.round((await sidebar.boundingBox()).width)).toBe(254);
    expect(await sidebar.locator('[data-workspace-link]').evaluateAll(items=>items.map(x=>x.getAttribute('href')))).toEqual(originalLinks);
  } else {
    await expect(sidebar).toBeHidden();
    await expect(header).toBeVisible();
    await header.click();
    await expect(sidebar).toBeVisible();
    await expect(edge).toBeHidden();
    await expect(group).toBeVisible();
    await page.locator('[data-sidebar-close]').click();
    await expect(sidebar).toBeHidden();
    await expect(header).toBeFocused();
  }
  await page.evaluate(()=>document.documentElement.classList.remove('dark'));
  const light=await sidebar.evaluate(el=>getComputedStyle(el).color);
  const selected=sidebar.locator('[data-workspace-link][aria-current="page"]').first();
  await expect(selected).toHaveCSS('color','rgb(255, 255, 255)');
  const lightSurface=await sidebar.evaluate(el=>getComputedStyle(el).backgroundImage);
  await page.evaluate(()=>document.documentElement.classList.add('dark'));
  const dark=await sidebar.evaluate(el=>getComputedStyle(el).color);
  expect(light).not.toBe(dark);
  expect(await sidebar.evaluate(el=>getComputedStyle(el).backgroundImage)).not.toBe(lightSurface);
  await expect(selected).toHaveCSS('color','rgb(255, 255, 255)');
  const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);
  const body=page.locator('[data-workspace-body]');
  const card=page.locator('[data-workspace-content] a.premium-card').first();
  await expect(card).toBeVisible();
  await expect(page.locator('link[href*="workspace-unified-glass.css"]')).toHaveCount(1);
  await expect(card).toHaveCSS('background-color','rgba(19, 37, 72, 0.56)');
  await expect(card).toHaveCSS('animation-name','lc-workspace-glass-reflection');
  const darkCanvas=await body.evaluate(el=>getComputedStyle(el).backgroundImage);
  await page.evaluate(()=>document.documentElement.classList.remove('dark'));
  await expect(card).toHaveCSS('background-color','rgba(255, 255, 255, 0.38)');
  expect(await body.evaluate(el=>getComputedStyle(el).backgroundImage)).not.toBe(darkCanvas);
  const glassPalette=await page.evaluate(()=>{
    const shell=document.querySelector('[data-workspace]');
    const body=document.querySelector('[data-workspace-body]');
    return [getComputedStyle(shell).getPropertyValue('--glass-surface').trim(),getComputedStyle(body).getPropertyValue('--unified-sidebar').trim()];
  });
  expect(glassPalette[0]).toBe(glassPalette[1]);
  expect(glassPalette[0]).not.toBe('');
  await page.emulateMedia({reducedMotion:'reduce'});
  await expect(card).toHaveCSS('animation-name','none');
  await page.emulateMedia({reducedMotion:'no-preference'});
  await page.locator('[data-saver-toggle]').click();
  await expect(body).toHaveAttribute('data-saver','on');
  await expect(card).toHaveCSS('animation-name','none');
  await page.locator('[data-saver-toggle]').click();
  await expect(body).toHaveAttribute('data-saver','off');
  // Verify actual review links and responsive panel alignment in both themes.
  const cards=page.locator('[data-dashboard-card-grid] > section');
  const reviews=page.locator('[data-dashboard-review-row]');
  await expect(cards).toHaveCount(4);
  await expect(page.locator('link[href*="admin-dashboard-insights.css?v=3"]')).toHaveCount(1);
  const assessmentCard=cards.locator('[data-dashboard-admin-stat]');
  await expect(assessmentCard).toHaveCount(4);
  await expect(page.locator('[data-dashboard-admin-summary="learning"] [data-dashboard-admin-stat]')).toHaveCount(3);
  await expect(cards.nth(2)).toHaveAttribute('data-dashboard-admin-summary','assessments');
  await expect(cards.nth(3)).toHaveAttribute('data-dashboard-admin-actions','');
  await expect(assessmentCard.nth(0)).toContainText('Published exams');
  await expect(assessmentCard.nth(1)).toContainText('Published quizzes');
  await expect(assessmentCard.nth(0)).toHaveAttribute('href',/\/dashboard\/exams(?:\?|$)/);
  await expect(assessmentCard.nth(1)).toHaveAttribute('href',/\/dashboard\/quiz-manager(?:\?|$)/);
  await expect(reviews).toHaveCount(4);
  for (const [index,label] of ['Course reviews','Enrollment reviews','Homework reviews','Appearance reviews'].entries()) {
    const row=reviews.nth(index);
    await expect(row).toBeVisible();
    await expect(row).toContainText(label);
    await expect(row.locator('svg')).toHaveCount(1);
    await expect(row.locator('[data-dashboard-review-count]')).toHaveText(/^\d[\d.,]*[KMB]?$/i);
    // Locale navigation normalizes links to relative URLs in the browser.
    // Verify the resolved same-origin destination and its actual queue, not
    // the serialization format of the href attribute.
    const destination=new URL(await row.evaluate(el=>el.href));
    expect(destination.origin).toBe(new URL(page.url()).origin);
    expect(destination.pathname).toBe(index===2?'/dashboard/homework/reviews':'/dashboard/reviews');
    if (index!==2) {
      expect(destination.searchParams.get('focus')).toBe(['courses','enrollments',null,'appearance'][index]);
    }
    await expect(row).not.toContainText('Across approval queues');
    const labelBox=await row.locator('span').nth(1).boundingBox();
    const countBox=await row.locator('[data-dashboard-review-count]').boundingBox();
    expect(countBox.x).toBeGreaterThan(labelBox.x);
  }
  await expect(cards.nth(3)).not.toContainText('Only verified records are shown.');
  for (const dark of [false,true]) {
    await page.evaluate(value=>document.documentElement.classList.toggle('dark',value),dark);
    // Compare the panels at rest, not while an existing hover transform is active.
    await page.mouse.move(0,0);
    const readBounds=()=>cards.evaluateAll(nodes=>nodes.map(el=>({top:el.getBoundingClientRect().top,height:el.getBoundingClientRect().height,bottom:el.getBoundingClientRect().bottom})));
    await expect.poll(()=>page.locator('[data-dashboard-card-grid]').evaluate(el=>el.matches(':hover'))).toBe(false);
    const width=await page.locator('[data-dashboard-admin-showcase]').evaluate(el=>el.getBoundingClientRect().width);
    const bounds=await readBounds();
    if (width>=900) {
      expect(Math.max(...bounds.slice(0,3).map(x=>x.top))-Math.min(...bounds.slice(0,3).map(x=>x.top))).toBeLessThan(2);
      expect(Math.max(...bounds.slice(0,3).map(x=>x.height))-Math.min(...bounds.slice(0,3).map(x=>x.height))).toBeLessThan(2);
      expect(bounds[3].top).toBeGreaterThan(bounds[2].bottom);
    } else if (width>=620) {
      expect(Math.abs(bounds[1].top-bounds[0].top)).toBeLessThan(2);
      expect(bounds[2].top).toBeGreaterThan(bounds[1].bottom);
      expect(bounds[3].top).toBeGreaterThan(bounds[2].bottom);
    } else {
      for (let i=1;i<bounds.length;i++) expect(bounds[i].top).toBeGreaterThan(bounds[i-1].bottom);
    }
    // Keep both the legacy and admin container names for live compatibility.
    const containerNames=await page.locator('[data-dashboard-admin-showcase]').evaluate(el=>getComputedStyle(el).containerName.split(/\s+/));
    expect(containerNames).toContain('lc-dashboard');
    expect(containerNames).toContain('lc-admin-overview');
    const cornerIcons=page.locator('[data-dashboard-admin-summary] > div:first-child > .premium-corner-icon');
    await expect(cornerIcons).toHaveCount(2);
    for (const icon of await cornerIcons.all()) {
      await expect(icon).toHaveCSS('position','static');
      await expect(icon).toHaveCSS('width','32px');
      await expect(icon).toHaveCSS('height','32px');
    }
    const rings=cards.nth(0).locator('[data-dashboard-ring-value]');
    await expect(rings).toHaveCount(2);
    for (const value of await rings.all()) {
      await expect(value).toHaveCSS('color',dark?'rgb(243, 247, 255)':'rgb(20, 43, 74)');
      await expect(value).toHaveCSS('background-color',dark?'rgb(23, 43, 74)':'rgb(243, 247, 255)');
      await expect(value).toHaveText(/^(?:\d+%|—)$/);
      const contrast=await value.evaluate(el=>{
        const rgb=s=>s.match(/\d+/g).slice(0,3).map(Number).map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4);
        const luminance=s=>rgb(s).reduce((sum,n,i)=>sum+n*[.2126,.7152,.0722][i],0);
        const style=getComputedStyle(el), a=luminance(style.color), b=luminance(style.backgroundColor);
        return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);
      });
      expect(contrast).toBeGreaterThanOrEqual(4.5);
      expect(await value.evaluate(el=>el.scrollWidth-el.clientWidth)).toBeLessThanOrEqual(1);
    }
    expect(await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth)).toBeLessThanOrEqual(1);

  }
  // Touch-only devices do not have a persistent mouse hover state.
  // Test all four real review rows on hover-capable browser projects.
  if (await page.evaluate(()=>matchMedia('(hover: hover)').matches)) {
    for (const dark of [false,true]) {
      await page.evaluate(value=>document.documentElement.classList.toggle('dark',value),dark);
      for (const row of await reviews.all()) {
        await row.hover();
        await expect(row).toHaveCSS('background-color',dark?'rgb(37, 70, 105)':'rgb(255, 247, 229)');
        await expect(row).toHaveCSS('border-top-color',dark?'rgb(98, 141, 191)':'rgb(245, 196, 92)');
        await expect(row.locator('span').nth(1)).toHaveCSS('color',dark?'rgb(231, 239, 251)':'rgb(32, 53, 82)');
        await expect(row.locator('[data-dashboard-review-count]')).toHaveCSS('color',dark?'rgb(255, 255, 255)':'rgb(13, 45, 91)');
      }
    }
  }
  await page.goto('/?lang=en');
  await expect(page.locator('link[href*="workspace-unified-glass.css"]')).toHaveCount(0);
});
