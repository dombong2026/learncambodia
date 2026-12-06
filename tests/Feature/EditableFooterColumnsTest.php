<?php

namespace Tests\Feature;

use App\Models\AppearanceRevision;
use App\Models\User;
use App\Support\FooterColumns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EditableFooterColumnsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role'=>'admin']);
    }

    public function test_four_columns_are_editable_and_publish_only_after_independent_approval(): void
    {
        $author=$this->admin();
        $reviewer=$this->admin();
        $this->actingAs($author);
        $this->get('/dashboard/appearance/footer?lang=en')->assertOk()
            ->assertSee('Footer columns')->assertSee('English Courses')->assertSee('Student Support')
            ->assertSee('data-footer-column',false)->assertSee('Add menu item')
            ->assertSee('js/footer-columns-editor.js',false);
        $this->get('/?lang=en')->assertOk()->assertSee('English Courses')
            ->assertDontSee('data-footer-editable-column',false);
        $columns=FooterColumns::defaults();
        $columns[1]['title']='Reviewed learning links';
        $columns[1]['description']='New footer description';
        $columns[1]['links']=[
            ['label'=>'Explore courses','url'=>'/courses'],
            ['label'=>'External reference','url'=>'https://example.org/study'],
        ];
        $columns[2]['links']=[];
        $data=['footer_note'=>'Existing footer note','footer_settings_version'=>0,'footer_columns'=>$columns];
        $this->post('/dashboard/appearance/footer',$data)->assertRedirect()->assertSessionHasNoErrors();
        $revision=AppearanceRevision::where('section','footer')->sole();
        $this->assertSame('draft',$revision->status);
        $this->assertCount(4,$revision->settings['footer_columns']);
        $this->assertSame([], $revision->settings['footer_columns'][2]['links']);
        $this->get('/?lang=en')->assertOk()->assertDontSee('Reviewed learning links');
        $this->get('/dashboard/appearance/footer?lang=en')->assertOk()->assertSee('Reviewed learning links');
        $this->postJson('/dashboard/appearance/footer',$data)->assertUnprocessable()->assertJsonValidationErrors('appearance');
        $this->post('/dashboard/appearance/revisions/'.$revision->id.'/submit')->assertRedirect();
        $this->post('/dashboard/reviews/appearance/'.$revision->id,['decision'=>'approve'])->assertForbidden();
        $this->actingAs($reviewer)->get('/dashboard/reviews?focus=appearance')->assertOk()
            ->assertSee('Reviewed learning links')->assertSee('https://example.org/study');
        $this->post('/dashboard/reviews/appearance/'.$revision->id,['decision'=>'approve'])->assertRedirect();
        $this->assertSame('approved',$revision->fresh()->status);
        foreach (['/?lang=en','/categories?lang=en','/cefr?lang=en'] as $url) {
            $html=$this->get($url)->assertOk()->assertSee('Reviewed learning links')
                ->assertSee('New footer description')->assertSee('href="/courses"',false)
                ->assertSee('href="https://example.org/study"',false)->assertSee('data-footer-heritage',false)
                ->assertSee('data-footer-social',false)->getContent();
            $this->assertSame(4,substr_count($html,'data-footer-editable-column='));
        }
        $this->post('/dashboard/appearance/footer',['footer_note'=>'Note-only compatibility'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($revision->settings['footer_columns'],AppearanceRevision::where('section','footer')->latest('id')->first()->settings['footer_columns']);
    }

    public function test_invalid_urls_and_malformed_columns_are_rejected_and_plain_text_is_escaped(): void
    {
        $author=$this->admin();
        $reviewer=$this->admin();
        $this->actingAs($author);
        $columns=FooterColumns::defaults();
        foreach (['javascript:alert(1)','data:text/html,test','//evil.example','/\\evil.example','https://user:pass@example.org'] as $url) {
            $bad=$columns;
            $bad[0]['links'][0]['url']=$url;
            $this->postJson('/dashboard/appearance/footer',['footer_settings_version'=>0,'footer_columns'=>$bad])
                ->assertUnprocessable()->assertJsonValidationErrors('footer_columns.0.links.0.url');
        }
        $this->postJson('/dashboard/appearance/footer',['footer_settings_version'=>0,'footer_columns'=>array_slice($columns,0,3)])
            ->assertUnprocessable()->assertJsonValidationErrors('footer_columns');
        $bad=$columns;
        $bad[0]['links'][0]['label2']='Missing second URL';
        $this->postJson('/dashboard/appearance/footer',['footer_settings_version'=>0,'footer_columns'=>$bad])
            ->assertUnprocessable()->assertJsonValidationErrors('footer_columns.0.links.0.url2');
        $this->assertDatabaseCount('appearance_revisions',0);
        $columns[1]['title']='<script>alert(1)</script>';
        $this->post('/dashboard/appearance/footer',['footer_settings_version'=>0,'footer_columns'=>$columns])
            ->assertRedirect()->assertSessionHasNoErrors();
        $revision=AppearanceRevision::where('section','footer')->sole();
        $this->post('/dashboard/appearance/revisions/'.$revision->id.'/submit')->assertRedirect();
        $this->actingAs($reviewer)->post('/dashboard/reviews/appearance/'.$revision->id,['decision'=>'approve'])->assertRedirect();
        $this->get('/?lang=en')->assertOk()->assertDontSee('<script>alert(1)</script>',false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;',false);
        $this->actingAs(User::factory()->create())->post('/dashboard/appearance/footer',['footer_columns'=>$columns])
            ->assertForbidden();
    }
}
