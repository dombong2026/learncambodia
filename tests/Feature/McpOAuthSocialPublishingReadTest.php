<?php

namespace Tests\Feature;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use App\Support\McpOAuthSocialPublishingRead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class McpOAuthSocialPublishingReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_inactive_admin_and_restricted_admin_are_denied(): void
    {
        foreach ([
            ['role' => User::ROLE_STUDENT],
            ['role' => User::ROLE_ADMIN, 'account_status' => 'invited'],
            ['role' => User::ROLE_ADMIN, 'admin_permissions' => ['learning']],
        ] as $attributes) {
            $actor = User::factory()->make($attributes);
            try {
                McpOAuthSocialPublishingRead::read($actor, 'list_social_destinations', []);
                $this->fail('Unauthorized actor received social metadata.');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
    }

    public function test_destinations_and_status_respect_ownership_and_redact_private_data(): void
    {
        $actor = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $other = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $shared = SocialPublishingPage::create([
            'provider' => 'facebook', 'page_id' => '123456', 'name' => 'Test Page',
            'connected_by' => $actor->id, 'access_token' => 'test-only-secret', 'verified_at' => now(),
        ]);
        $private = SocialPublishingPage::create([
            'provider' => 'linkedin-member', 'page_id' => 'test-member', 'name' => 'Other member',
            'connected_by' => $other->id, 'access_token' => 'other-test-only-secret',
            'verified_at' => now(), 'token_expires_at' => now()->addDay(),
        ]);
        $draft = SocialPublishingPost::create([
            'public_id' => (string) Str::ulid(), 'social_publishing_page_id' => $shared->id,
            'created_by' => $actor->id, 'body' => 'Private draft body', 'status' => 'draft',
        ]);
        $foreign = SocialPublishingPost::create([
            'public_id' => (string) Str::ulid(), 'social_publishing_page_id' => $private->id,
            'created_by' => $other->id, 'body' => 'Other draft', 'status' => 'draft',
        ]);
        $destinations = McpOAuthSocialPublishingRead::read($actor, 'list_social_destinations', ['limit' => 1]);
        $this->assertSame(1, $destinations['total']);
        $this->assertSame($shared->id, $destinations['items'][0]['destination_id']);
        $this->assertTrue($destinations['items'][0]['connected']);
        $this->assertArrayNotHasKey('access_token', $destinations['items'][0]);
        $this->assertStringNotContainsString('test-only-secret', json_encode($destinations));
        $posts = McpOAuthSocialPublishingRead::read($actor, 'list_social_posts', ['status' => 'draft']);
        $this->assertSame(1, $posts['total']);
        $this->assertSame($draft->public_id, $posts['items'][0]['post_id']);
        $status = McpOAuthSocialPublishingRead::read($actor, 'get_social_post_status', ['post_id' => $draft->public_id]);
        $this->assertSame('draft', $status['status']);
        $this->assertSame('local_scheduler_record', $status['status_source']);
        $this->assertSame($draft->revision(), $status['revision']);
        $this->assertNull($status['published_url']);
        $this->assertArrayNotHasKey('body', $status);
        $this->assertArrayNotHasKey('photos', $status);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        McpOAuthSocialPublishingRead::read($actor, 'get_social_post_status', ['post_id' => $foreign->public_id]);
    }

    public function test_unrecognized_arguments_fail_before_querying(): void
    {
        $actor = User::factory()->make(['role' => User::ROLE_SUPERADMIN]);
        $this->expectException(ValidationException::class);
        McpOAuthSocialPublishingRead::read($actor, 'list_social_destinations', ['include_tokens' => true]);
    }
}
