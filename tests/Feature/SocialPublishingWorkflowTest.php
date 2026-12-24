<?php

namespace Tests\Feature;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SocialPublishingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function signInPublisher(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']))
            ->withSession(['auth.password_confirmed_at'=>time()]);
        config()->set('social-publishing.enabled',false);
        config()->set('social-publishing.scheduler_enabled',false);
        Http::preventStrayRequests();
        Http::fake();
    }

    private function draft(string $provider='facebook',string $pageId='123'): SocialPublishingPost
    {
        $page=SocialPublishingPage::create(['provider'=>$provider,'page_id'=>$pageId,'name'=>'Test Page','access_token'=>'test','verified_at'=>now()]);
        return SocialPublishingPost::create([
            'public_id'=>(string)Str::ulid(),'social_publishing_page_id'=>$page->id,'body'=>'Learning update',
            'created_by'=>auth()->id(),'status'=>'draft',
        ]);
    }

    public function test_duplicate_copies_content_not_publication_state_and_draft_delete_preserves_original(): void
    {
        $this->signInPublisher();
        $post=$this->draft();
        $post->update(['status'=>'published','remote_id'=>'123_456','published_at'=>now(),'attempted_at'=>now(),'published_by'=>auth()->id()]);
        $this->post(route('admin.social-media.posts.duplicate',$post))->assertRedirect();
        $copy=SocialPublishingPost::where('id','!=',$post->id)->sole();
        $this->assertSame('draft',$copy->status);
        $this->assertSame($post->body,$copy->body);
        $this->assertSame($post->social_publishing_page_id,$copy->social_publishing_page_id);
        $this->assertNotSame($post->public_id,$copy->public_id);
        foreach (['remote_id','attempted_at','published_at','published_by','scheduled_at'] as $field) $this->assertNull($copy->$field);
        $this->delete(route('admin.social-media.posts.destroy',$copy),['revision'=>$copy->revision()])->assertSessionHasErrors('confirm');
        $this->delete(route('admin.social-media.posts.destroy',$copy),['confirm'=>'1','revision'=>str_repeat('0',64)])->assertStatus(409);
        $this->delete(route('admin.social-media.posts.destroy',$post),['confirm'=>'1','revision'=>$post->revision()])->assertStatus(409);
        $this->delete(route('admin.social-media.posts.destroy',$copy),['confirm'=>'1','revision'=>$copy->revision()])->assertRedirect(route('admin.social-media.index',['status'=>'draft']));
        $this->assertDatabaseMissing('social_publishing_posts',['id'=>$copy->id]);
        $this->assertSame('published',$post->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_uncertain_post_cannot_be_duplicated_and_restricted_admin_cannot_manage_drafts(): void
    {
        $this->signInPublisher();
        $post=$this->draft();
        $post->update(['status'=>'uncertain']);
        $this->post(route('admin.social-media.posts.duplicate',$post))->assertStatus(409);
        $this->assertDatabaseCount('social_publishing_posts',1);
        $this->actingAs(User::factory()->create(['role'=>'admin','admin_permissions'=>['media']]));
        $this->post(route('admin.social-media.posts.duplicate',$post))->assertForbidden();
        $this->delete(route('admin.social-media.posts.destroy',$post),['confirm'=>'1','revision'=>$post->revision()])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_reschedule_requires_confirmation_current_revision_and_future_schedule(): void
    {
        $this->signInPublisher();
        $post=$this->draft();
        $post->update(['status'=>'scheduled','scheduled_at'=>now()->addHour()->startOfMinute(),'published_by'=>auth()->id()]);
        $post->refresh();
        $url=route('admin.social-media.posts.reschedule',$post);
        $data=['confirm'=>'1','revision'=>$post->revision(),'previous_schedule'=>$post->scheduled_at->timestamp,
            'scheduled_at'=>now()->addHours(2)->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')];
        $this->patch($url,$data)->assertForbidden();
        config()->set('social-publishing.enabled',true);
        config()->set('social-publishing.scheduler_enabled',true);
        $this->patch($url,array_diff_key($data,['confirm'=>1]))->assertSessionHasErrors('confirm');
        $this->patch($url,array_replace($data,['scheduled_at'=>now()->subHour()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')]))->assertSessionHasErrors('scheduled_at');
        $this->patch($url,array_replace($data,['revision'=>str_repeat('0',64)]))->assertStatus(409);
        $this->patch($url,$data)->assertRedirect(route('admin.social-media.posts.review',$post));
        $this->assertSame($data['scheduled_at'],$post->fresh()->scheduled_at->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'));
        $this->patch($url,$data)->assertStatus(409);
        $this->assertSame('scheduled',$post->fresh()->status);
        $this->assertNull($post->fresh()->remote_id);
        Http::assertNothingSent();
    }

    public function test_published_urls_are_provider_specific_and_only_confirmed_publications_are_linked(): void
    {
        $this->signInPublisher();
        $facebook=$this->draft();
        $this->assertNull($facebook->publishedUrl());
        $facebook->update(['status'=>'published','remote_id'=>'123_456']);
        $this->assertSame('https://www.facebook.com/123/posts/456',$facebook->publishedUrl());
        $this->get(route('admin.social-media.posts.review',$facebook))->assertOk()->assertSee('View published post');
        $facebook->update(['remote_id'=>'999_456']);
        $this->assertNull($facebook->publishedUrl());
        $facebook->update(['remote_id'=>'https://example.invalid']);
        $this->assertNull($facebook->publishedUrl());
        $linkedin=$this->draft('linkedin','789');
        $linkedin->update(['status'=>'published','remote_id'=>'urn:li:share:456']);
        $this->assertSame('https://www.linkedin.com/feed/update/urn%3Ali%3Ashare%3A456/',$linkedin->publishedUrl());
        $linkedin->update(['status'=>'uncertain']);
        $this->assertNull($linkedin->publishedUrl());
        Http::assertNothingSent();
    }

    public function test_publication_history_and_review_display_cambodia_time_without_mutating_timestamps(): void
    {
        $this->signInPublisher();
        config()->set('social-publishing.timezone', 'Asia/Phnom_Penh');
        $post = $this->draft();
        $utc = \Illuminate\Support\Carbon::parse('2026-12-04 06:32:00', 'UTC');
        $post->forceFill(['status'=>'published','remote_id'=>'123_456','created_at'=>$utc,
            'attempted_at'=>$utc,'published_at'=>$utc])->save();
        $post->refresh();
        $original = $post->getRawOriginal('published_at');

        $this->get(route('admin.social-media.posts.review',$post))->assertOk()
            ->assertSee('Attempted: 04 Dec 2026, 13:32 (Cambodia time)')
            ->assertSee('Published: 04 Dec 2026, 13:32 (Cambodia time)')
            ->assertSee('https://www.facebook.com/123/posts/456', false);
        $this->get(route('admin.social-media.index'))->assertOk()
            ->assertSee('04 Dec 2026, 13:32 (Cambodia time)')
            ->assertSee('Published 04 Dec 2026, 13:32 (Cambodia time)')
            ->assertSee('https://www.facebook.com/123/posts/456', false);
        $this->assertSame($original, $post->fresh()->getRawOriginal('published_at'));
        Http::assertNothingSent();
    }

    public function test_history_search_and_filters_keep_private_destinations_scoped_and_queue_ordered(): void
    {
        $this->signInPublisher();
        $first = $this->draft();
        $first->update(['body'=>'Learning 100% update','status'=>'scheduled','scheduled_at'=>now()->subMinutes(10)]);
        $second = $this->draft('linkedin','789');
        $second->update(['body'=>'Learning 100x update','status'=>'scheduled','scheduled_at'=>now()->addHour()]);
        $third = $this->draft('facebook','321');
        $third->update(['body'=>'Other update','status'=>'cancelled']);
        $private = $this->draft('linkedin-member','private-subject');
        $private->page->update(['connected_by'=>User::factory()->create(['role'=>'admin'])->id,'token_expires_at'=>now()->addDay()]);
        $private->update(['body'=>'PRIVATE hidden learning update','status'=>'scheduled','scheduled_at'=>now()->subHour()]);

        $index = route('admin.social-media.index');
        $this->get($index.'?status=scheduled')->assertOk()
            ->assertSee('Publication queue')->assertSeeInOrder(['Learning 100% update','Learning 100x update'])
            ->assertSee('Overdue · check scheduler')->assertDontSee('PRIVATE hidden learning update');
        $this->get($index.'?post_search='.rawurlencode('100%'))->assertOk()
            ->assertSee('Learning 100% update')->assertDontSee('Learning 100x update');
        $this->get($index.'?destination='.$second->social_publishing_page_id.'&status=scheduled')->assertOk()
            ->assertSee('Learning 100x update')->assertDontSee('Learning 100% update');
        $this->get($index.'?destination='.$private->social_publishing_page_id)->assertOk()
            ->assertDontSee('PRIVATE hidden learning update')->assertSee('0 matching posts');
        $this->get($index.'?status=cancelled')->assertOk()->assertSee('Other update');
        Http::assertNothingSent();
    }

    public function test_single_connected_page_is_preselected_without_submitting_or_publishing(): void
    {
        $this->signInPublisher();
        $post = $this->draft();
        $response = $this->get(route('admin.social-media.create'))->assertOk();
        $pattern='/<input\b(?=[^>]*\sname="page_ids\[\]")(?=[^>]*\svalue="'.$post->social_publishing_page_id.'")(?=[^>]*\schecked(?=\s|\/?>))[^>]*>/';
        $this->assertSame(1,preg_match_all($pattern,$response->getContent()));
        $this->assertDatabaseCount('social_publishing_posts', 1);
        Http::assertNothingSent();
    }

    public function test_content_calendar_uses_cambodia_boundaries_and_accessible_destinations_only(): void
    {
        $this->signInPublisher();
        $scheduled = $this->draft();
        $scheduled->update(['body'=>'Calendar scheduled midnight','status'=>'scheduled',
            'scheduled_at'=>\Illuminate\Support\Carbon::parse('2026-12-03 17:05:00','UTC')]);
        $published = $this->draft('linkedin','789');
        $published->update(['body'=>'Calendar published event','status'=>'published',
            'published_at'=>\Illuminate\Support\Carbon::parse('2026-12-04 06:32:00','UTC')]);
        $outside = $this->draft('facebook','987');
        $outside->update(['body'=>'Calendar outside month','status'=>'scheduled',
            'scheduled_at'=>\Illuminate\Support\Carbon::parse('2026-12-31 17:00:00','UTC')]);
        $private = $this->draft('linkedin-member','private-calendar');
        $private->page->update(['connected_by'=>User::factory()->create(['role'=>'admin'])->id,'token_expires_at'=>now()->addDay()]);
        $private->update(['body'=>'Calendar private event','status'=>'scheduled','scheduled_at'=>$scheduled->scheduled_at]);
        $url = route('admin.social-media.index');
        $this->get($url.'?calendar=month&calendar_date=2026-12-04')->assertOk()
            ->assertViewHas('calendar', fn ($calendar) => collect($calendar['days'])->first(fn ($day) => $day['date']->toDateString() === '2026-12-04')['posts']->pluck('id')->all() === [$scheduled->id,$published->id])
            ->assertSee('Content calendar')->assertSee('00:05')->assertSee('13:32')
            ->assertDontSee('Calendar private event');
        $this->get($url.'?calendar=week&calendar_date=2026-12-04&destination='.$published->social_publishing_page_id)->assertOk()
            ->assertViewHas('calendar', fn ($calendar) => count($calendar['days']) === 7 && collect($calendar['days'])->sum(fn ($day) => $day['posts']->count()) === 1)
            ->assertDontSee('Calendar scheduled midnight');
        Http::assertNothingSent();
    }

    public function test_social_workspace_sections_have_distinct_urls_and_no_combined_composer(): void
    {
        $this->signInPublisher();
        $post = $this->draft();
        $this->get(route('admin.social-media.index'))->assertOk()->assertSee('Recent posts')->assertSee('Content Calendar')->assertDontSee('data-sm-composer',false);
        $this->get(route('admin.social-media.create'))->assertOk()->assertSee('data-sm-composer',false)->assertDontSee('Filter post history')->assertDontSee('Manage connections');
        $this->get(route('admin.social-media.posts.index'))->assertOk()->assertSee('Filter post history')->assertDontSee('data-sm-composer',false);
        $this->get(route('admin.social-media.calendar'))->assertOk()->assertViewHas('calendar',fn($calendar)=>$calendar['mode']==='month')->assertDontSee('data-sm-composer',false)->assertDontSee('Filter post history');
        $this->get(route('admin.social-media.destinations'))->assertOk()->assertSee('remote access not currently checked')->assertSee('Reconnect')->assertDontSee('data-sm-composer',false);
        $this->assertDatabaseCount('social_publishing_posts',1);
        Http::assertNothingSent();
    }

    public function test_composer_starter_templates_and_known_expiry_warning_are_rendered_without_provider_calls(): void
    {
        $this->signInPublisher();
        $post = $this->draft();
        $post->page->update(['token_expires_at'=>now()->addDays(3)]);
        $this->get(route('admin.social-media.create'))->assertOk()
            ->assertSee('Post templates and hashtag groups')->assertSee('Course announcement')
            ->assertSee('Selected attachments')->assertSee('social-publishing-composer.js');
        $this->get(route('admin.social-media.destinations'))->assertOk()->assertSee('Expires within 7 days');
        Http::assertNothingSent();
    }

    public function test_create_post_has_compact_media_sidebar_svg_controls_and_private_media_search(): void
    {
        $this->signInPublisher();
        $this->draft();
        $response = $this->get(route('admin.social-media.create'))->assertOk()
            ->assertSee('sm-compose-main',false)->assertSee('sm-compose-sidebar',false)
            ->assertSee('sm-content-table',false)->assertSee('data-sm-format="checklist"',false)
            ->assertSee('data-sm-library-search',false);
        $this->assertMatchesRegularExpression('/data-sm-format="bold"[^>]*>\s*<svg/', $response->getContent());
        $make = fn($name,$context,$mime,$size)=>\App\Models\EditorMedia::create(['uploaded_by'=>auth()->id(),'context'=>$context,'path'=>'qa/'.\Illuminate\Support\Str::uuid(),'original_name'=>$name,'mime'=>$mime,'size'=>$size]);
        $photo = $make('Composer QA 100% cover.png','library','image/png',1024);
        $make('Composer QA 100x cover.png','library','image/png',1024);
        $make('Composer QA 100% private.png','editorial','image/png',1024);
        $make('Composer QA 100% oversized.png','library','image/png',5242881);
        $video = $make('Composer QA movie.mp4','library','video/mp4',1024);
        $url = route('admin.social-media.media.search');
        $this->getJson($url.'?type=photo&q='.rawurlencode('Composer QA 100%'))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$photo->id)
            ->assertJsonMissingPath('items.0.path');
        $this->getJson($url.'?type=video&q=Composer%20QA')->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$video->id);
        $this->getJson($url.'?type=invalid')->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role'=>'admin','admin_permissions'=>['social-publishing']]));
        $this->getJson($url.'?type=photo')->assertForbidden();
        $this->assertDatabaseCount('social_publishing_posts',1);
        Http::assertNothingSent();
    }
}
