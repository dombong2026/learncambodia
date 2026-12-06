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

    public function test_four_columns_are_editable_and_same_admin_can_save_and_go_live(): void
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
        $this->post('/dashboard/appearance/revisions/'.$revision->id.'/submit')->assertStatus(409);
        $this->get('/dashboard/appearance/footer?lang=en')->assertOk()->assertSee('Go Live')->assertDontSee('Review & activation');
        $this->post('/dashboard/appearance/footer',array_replace($data,['footer_settings_version'=>$revision->id,'footer_action'=>'publish']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('superseded',$revision->fresh()->status);
        $revision=AppearanceRevision::where('section','footer')->where('status','approved')->sole();
        $this->assertSame($author->id,$revision->reviewed_by);
        $this->assertDatabaseHas('approval_events',['subject_type'=>'appearance','subject_id'=>$revision->id,'action'=>'activate','actor_id'=>$author->id]);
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
        $this->post('/dashboard/appearance/footer',['footer_settings_version'=>$revision->id,'footer_columns'=>$columns,'footer_action'=>'publish'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/?lang=en')->assertOk()->assertDontSee('<script>alert(1)</script>',false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;',false);
        $this->actingAs(User::factory()->create())->post('/dashboard/appearance/footer',['footer_columns'=>$columns])
            ->assertForbidden();
    }

    public function test_live_heritage_photo_is_preferred_when_both_assets_exist_and_svg_is_the_fallback(): void
    {
        $original=public_path();
        $temporary=sys_get_temp_dir().'/lc-footer-'.bin2hex(random_bytes(8));
        mkdir($temporary.'/css',0700,true);
        mkdir($temporary.'/images/heritage',0700,true);
        try {
            app()->usePublicPath($temporary);
            $this->assertStringContainsString('<svg data-footer-heritage',view('partials.footer')->render());
            file_put_contents($temporary.'/css/footer-angkor-photo-v2.css','/* test fixture */');
            $this->assertStringContainsString('<svg data-footer-heritage',view('partials.footer')->render());
            file_put_contents($temporary.'/images/heritage/angkor-wat-ambralina-9b34b81e.jpg','test fixture');
            $html=view('partials.footer')->render();
            $this->assertStringContainsString('<img data-footer-heritage',$html);
            $this->assertStringContainsString('footer-angkor-photo-v2.css',$html);
            $this->assertStringContainsString('angkor-wat-ambralina-9b34b81e.jpg',$html);
            $this->assertStringNotContainsString('<svg data-footer-heritage',$html);
            $this->assertStringContainsString('data-footer-columns',$html);
            $this->assertStringContainsString('data-footer-social',$html);
        } finally {
            app()->usePublicPath($original);
            \Illuminate\Support\Facades\File::deleteDirectory($temporary);
        }
    }

    public function test_pending_footer_is_editable_and_never_auto_publishes_or_requires_review(): void
    {
        $author=$this->admin();
        $reviewer=$this->admin();
        $columns=FooterColumns::defaults();
        $columns[1]['title']='Existing live links';
        $live=AppearanceRevision::create(['section'=>'footer','settings'=>['footer_columns'=>FooterColumns::validate($columns)],'status'=>'approved','created_by'=>$author->id]);
        $columns[1]['title']='Recovered pending links';
        $pending=AppearanceRevision::create(['section'=>'footer','settings'=>['footer_columns'=>FooterColumns::validate($columns)],'status'=>'pending_review','created_by'=>$author->id,'submitted_at'=>now()]);
        $this->actingAs($author)->get('/dashboard/appearance/footer?lang=en')->assertOk()
            ->assertSee('Recovered pending links')->assertSee('Go Live')->assertDontSee('awaiting independent review');
        $this->assertSame('pending_review',$pending->fresh()->status);
        $this->get('/?lang=en')->assertOk()->assertSee('Existing live links')->assertDontSee('Recovered pending links');
        $this->actingAs($reviewer)->get('/dashboard/reviews?focus=appearance')->assertOk()->assertDontSee('Recovered pending links');
        $this->post('/dashboard/reviews/appearance/'.$pending->id,['decision'=>'approve'])->assertStatus(409);
        $this->actingAs($author)->post('/dashboard/appearance/footer',['footer_columns'=>$columns,'footer_settings_version'=>$pending->id,'footer_action'=>'save'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $draft=AppearanceRevision::where('section','footer')->where('status','draft')->sole();
        $this->assertSame('superseded',$pending->fresh()->status);
        $this->assertSame('approved',$live->fresh()->status);
        $this->postJson('/dashboard/appearance/footer',['footer_columns'=>$columns,'footer_settings_version'=>$pending->id,'footer_action'=>'publish'])
            ->assertUnprocessable()->assertJsonValidationErrors('appearance');
        $this->post('/dashboard/appearance/footer',['footer_columns'=>$columns,'footer_settings_version'=>$draft->id,'footer_action'=>'publish'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('superseded',$live->fresh()->status);
        $this->assertSame('superseded',$draft->fresh()->status);
        $this->assertSame(1,AppearanceRevision::where('section','footer')->where('status','approved')->count());
        $this->get('/?lang=en')->assertOk()->assertSee('Recovered pending links')->assertDontSee('Existing live links');
    }
}
