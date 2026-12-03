<?php

namespace Tests\Feature;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SocialPublishingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']))->withSession(['auth.password_confirmed_at'=>time()]);
    }

    public function test_page_manager_is_restricted_and_personal_destinations_are_refused(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['role'=>'student']))->get(route('admin.social-media.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role'=>'admin','admin_permissions'=>['media']]))->get(route('admin.social-media.index'))->assertForbidden();
        $this->admin();
        $this->get(route('admin.social-media.index'))->assertOk()->assertSee('Social Media Manager');
        $this->post(route('admin.social-media.pages.store'),['provider'=>'linkedin','page_id'=>'urn:li:person:abc','password'=>'test-token'])->assertSessionHasErrors('connection');
        Http::fake(['https://graph.facebook.com/*'=>Http::response(['id'=>'123','name'=>'Personal user'],200)]);
        $this->post(route('admin.social-media.pages.store'),['provider'=>'facebook','page_id'=>'123','password'=>'test-token'])->assertSessionHasErrors('connection');
        $this->assertDatabaseCount('social_publishing_pages',0);
    }

    public function test_facebook_draft_requires_explicit_confirmation_and_cannot_be_republished(): void
    {
        $this->admin();
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*/me*'=>Http::response(['id'=>'123','name'=>'Example Page','category'=>'Education'],200),
            'https://graph.facebook.com/*/123/feed'=>Http::response(['id'=>'123_456'],200),
        ]);
        $this->post(route('admin.social-media.pages.store'),['provider'=>'facebook','page_id'=>'123','password'=>'secret-page-token'])->assertSessionHas('status','Page connection verified.');
        $page=SocialPublishingPage::sole();
        $this->assertNotSame('secret-page-token',DB::table('social_publishing_pages')->value('access_token'));
        $this->assertArrayNotHasKey('access_token',$page->toArray());
        $this->get(route('admin.social-media.index'))->assertDontSee('secret-page-token');
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'LearnCambodia update'])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $url=route('admin.social-media.posts.publish',$post);
        $data=['confirm'=>'1','revision'=>hash('sha256',$post->body)];
        $this->post($url,$data)->assertForbidden();
        config()->set('social-publishing.enabled',true);
        $this->post($url,['revision'=>$data['revision']])->assertSessionHasErrors('confirm');
        $this->post($url,['confirm'=>'1','revision'=>str_repeat('0',64)])->assertStatus(409);
        $this->post($url,$data)->assertRedirect();
        $this->assertSame('published',$post->fresh()->status);
        $this->assertSame('123_456',$post->fresh()->remote_id);
        $this->post($url,$data)->assertStatus(409);
        Http::assertSentCount(3);
        Http::assertSent(fn(Request $r)=>$r->method()==='POST'&&str_ends_with($r->url(),'/123/feed')&&$r['message']==='LearnCambodia update');
    }

    public function test_linkedin_posts_use_only_organization_author_and_unknown_outcome_is_not_retried(): void
    {
        $this->admin();
        config()->set('social-publishing.enabled',true);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[['organizationTarget'=>'urn:li:organization:789','role'=>'ADMINISTRATOR','state'=>'APPROVED']]],200),
            'https://api.linkedin.com/rest/organizations/789'=>Http::response(['id'=>789,'localizedName'=>'Example Company'],200),
            'https://api.linkedin.com/rest/posts'=>Http::response([],503),
        ]);
        $this->post(route('admin.social-media.pages.store'),['provider'=>'linkedin','page_id'=>'789','password'=>'secret-org-token'])->assertRedirect();
        $page=SocialPublishingPage::sole();
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'Organization news'])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $url=route('admin.social-media.posts.publish',$post);
        $data=['confirm'=>'1','revision'=>hash('sha256',$post->body)];
        $this->post($url,$data)->assertRedirect();
        $this->assertSame('uncertain',$post->fresh()->status);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts'&&$r['author']==='urn:li:organization:789');
        $this->post($url,$data)->assertStatus(409);
        Http::assertSentCount(5);
        $this->delete(route('admin.social-media.pages.disconnect',$page))->assertRedirect();
        $this->assertNull($page->fresh()->access_token);
        $this->assertDatabaseCount('social_publishing_posts',1);
    }
}
