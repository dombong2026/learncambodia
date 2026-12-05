import {test,expect} from '@playwright/test';

test('Create Post picker and social text tools initialize and work across content types',async ({page})=>{
    const errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    await page.goto('/login?lang=en');
    await page.locator('#login_email').fill('editor-browser-qa@example.test');
    await page.locator('#login_password').fill('Only-A-CI-Browser-Fixture-2026!');
    await page.locator('button[type="submit"]').first().click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    await page.goto('/dashboard/social-media/create?lang=en');
    const editor=page.locator('[data-sm-editor]');
    await expect(editor).toBeVisible();
    const save=page.getByRole('button',{name:'Save and review',exact:true});
    await expect(save).toHaveCount(1);
    await expect(save).toHaveAttribute('form','sm-create-post');
    expect(await save.evaluate(el=>el.form?.matches('[data-sm-composer]'))).toBe(true);
    const picker=editor.locator('[data-sm-picker]');
    const results=picker.locator('[data-sm-content-results]');
    const body=editor.locator('textarea[name="body"]');
    const kinds=['course','quiz','exam','article','book'];
    // Exercise actual composer markup/scripts with deterministic public metadata.
    // The separate PHP feature test exercises the real database endpoint for all five types.
    const fixture=kinds.map(kind=>{
        const url=new URL('/'+kind+'/ci-social-test',page.url()).href;
        return {type:kind,title:'QA '+kind,url,post_text:'QA '+kind+'\n\nPublic summary\n'+url+'\n#LearnCambodia',
            featured_photo:kind==='course'?{ref:'course:1:1:'+'a'.repeat(64),media_id:1,title:'QA course',preview_url:'/favicon.ico',mime:'image/png'}:null};
    });
    await page.route('**/dashboard/social-media/content-search?**',async route=>{
        const q=new URL(route.request().url()).searchParams;
        const type=q.get('type'),term=q.get('q')||'';
        const items=fixture.filter(item=>(type==='all'||item.type===type||type==='assessment'&&['quiz','exam'].includes(item.type))&&item.title.toLowerCase().includes(term.toLowerCase()));
        await route.fulfill({json:{items,has_more:false}});
    });
    await picker.locator('summary').click();
    await expect(results.locator('tr')).toHaveCount(5);
    for(const kind of kinds){
        await picker.locator('[data-sm-content-type]').selectOption(kind);
        await expect(results.locator('tr')).toHaveCount(1);
        await expect(results.locator('tr')).toContainText('QA '+kind);
    }
    await picker.locator('[data-sm-content-type]').selectOption('all');
    await expect(results.locator('tr')).toHaveCount(5);
    const query=picker.locator('[data-sm-content-query]');
    await query.fill('no matching item');
    await expect(results).toContainText('No matching published content');
    await query.fill('QA course');
    await expect(results.locator('tr')).toHaveCount(1);
    await expect(results.locator('tr')).toContainText('QA course');
    await results.getByRole('button',{name:'Add post'}).click();
    await expect(body).toHaveValue(/QA course[\s\S]*Public summary[\s\S]*#LearnCambodia/);
    await expect(page.locator('input[name="featured_refs[]"]')).toHaveCount(1);
    await expect(page.locator('[data-sm-featured-items]')).toContainText('QA course');
    const coverGrid=page.locator('[data-sm-featured-items]');
    expect(await coverGrid.evaluate(el=>el.firstElementChild.getBoundingClientRect().width>=el.getBoundingClientRect().width-2)).toBe(true);
    await page.locator('[data-sm-featured-items]').getByRole('button',{name:/Remove/}).click();
    await expect(page.locator('input[name="featured_refs[]"]')).toHaveCount(0);
    const plain='Hello https://learncambodia.com/courses #LearnCambodia @Learner';
    await body.fill(plain);
    await editor.locator('[data-sm-format="selectall"]').click();
    await editor.locator('[data-sm-format="bold"]').click();
    const styled=await body.inputValue();
    expect(styled).not.toBe(plain);
    expect(styled).toContain('https://learncambodia.com/courses #LearnCambodia @Learner');
    await editor.locator('[data-sm-format="undo"]').click();
    await expect(body).toHaveValue(plain);
    await editor.locator('[data-sm-format="redo"]').click();
    await expect(body).toHaveValue(styled);
    await editor.locator('[data-sm-format="selectall"]').click();
    await editor.locator('[data-sm-format="clear"]').click();
    await expect(body).toHaveValue(plain);
    await editor.locator('[data-sm-format="selectall"]').click();
    await editor.locator('[data-sm-format="upper"]').click();
    await expect(body).toHaveValue('HELLO https://learncambodia.com/courses #LearnCambodia @Learner');
    await body.fill('ភាសាខ្មែរ 中文');
    await editor.locator('[data-sm-format="selectall"]').click();
    await editor.locator('[data-sm-format="bold"]').click();
    await expect(body).toHaveValue('ភាសាខ្មែរ 中文');
    await body.fill('https://learncambodia.com/'+ 'a'.repeat(450));
    expect(await body.evaluate(el=>el.scrollWidth<=el.clientWidth+2)).toBe(true);
    expect(errors).toEqual([]);
});
