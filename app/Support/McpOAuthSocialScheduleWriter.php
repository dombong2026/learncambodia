<?php

namespace App\Support;

use App\Models\McpActionAudit;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Schedule only the reviewed native drafts. Never call a provider or run a worker. */
final class McpOAuthSocialScheduleWriter
{
    public const TIMEZONE = 'Asia/Phnom_Penh';
    private const TTL = 900;

    public static function execute(User $actor, string $tokenId, string $name, array $args): array
    {
        abort_unless(McpOAuthSocialScheduleAuthorization::eligible($actor) && $tokenId !== '', 403);
        return match ($name) {
            'preview_social_post_schedule' => self::preview($actor, $tokenId, $args),
            'schedule_social_posts' => self::schedule($actor, $tokenId, $args),
            default => abort(422),
        };
    }

    private static function enabled(): void
    {
        abort_unless(config('social-publishing.enabled') && config('social-publishing.scheduler_enabled')
            && config('social-publishing.timezone') === self::TIMEZONE, 403);
    }

    private static function preview(User $actor, string $tokenId, array $args): array
    {
        abort_unless(array_keys($args) === ['posts'], 422);
        $data = Validator::make($args, [
            'posts' => ['required', 'array', 'min:1', 'max:10'],
            'posts.*' => ['required', 'array:post_id,expected_revision,scheduled_at'],
            'posts.*.post_id' => ['required', 'string', 'distinct:strict', 'regex:/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D'],
            'posts.*.expected_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'],
            'posts.*.scheduled_at' => ['required', 'string', 'date_format:Y-m-d\TH:i'],
        ])->validate();
        abort_unless(array_is_list($data['posts']), 422);
        return DB::transaction(function () use ($actor, $tokenId, $data): array {
            self::enabled();
            $rows = self::inspect($actor, $data['posts']);
            $id = (string) Str::uuid();
            $payload = ['purpose' => 'social-schedule-preview-v1', 'id' => $id,
                'actor' => (string) $actor->id, 'token' => $tokenId, 'expires' => now()->timestamp + self::TTL,
                'posts' => $data['posts'], 'fingerprint' => self::fingerprint($rows)];
            $receipt = (string) Str::uuid();
            self::audit($actor, 'preview_social_post_schedule', 'READ', $receipt);
            return ['status' => 'approval_required', 'preview_id' => $id, 'receipt_id' => $receipt, 'timezone' => self::TIMEZONE,
                'expires_at' => Carbon::createFromTimestamp($payload['expires'], self::TIMEZONE)->toIso8601String(),
                'posts' => self::publicRows($rows), 'preview_code' => self::seal($payload),
                'approval_url' => 'https://learncambodia.com/dashboard/social-media/mcp-schedule-approval',
                'message' => 'Review the exact batch in your password-confirmed browser session. Paste the preview code there, approve, then use the resulting approval code. No post has been scheduled.'];
        });
    }

    /** Used only by the authenticated, CSRF-protected browser review endpoint. */
    public static function review(User $actor, string $code, bool $approve): array
    {
        abort_unless(McpOAuthSocialScheduleAuthorization::eligible($actor), 403);
        $p = self::open($code, 'social-schedule-preview-v1', $actor);
        abort_unless($p['expires'] > now()->timestamp, 409);
        return DB::transaction(function () use ($actor, $p, $approve): array {
            self::enabled();
            $current = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless(McpOAuthSocialScheduleAuthorization::eligible($current), 403);
            $rows = self::inspect($current, $p['posts']);
            abort_unless(hash_equals($p['fingerprint'], self::fingerprint($rows)), 409);
            if (!$approve) return ['posts' => self::publicRows($rows)];
            // The approval proof cannot be minted by an MCP bearer request.
            $p['purpose'] = 'social-schedule-approved-v1';
            self::audit($current, 'schedule_social_posts_browser_approval', 'READ', (string) Str::uuid());
            return ['posts' => self::publicRows($rows), 'approval_code' => self::seal($p)];
        });
    }

    private static function schedule(User $actor, string $tokenId, array $args): array
    {
        abort_unless(array_keys($args) === ['approval_code'] && is_string($args['approval_code'])
            && strlen($args['approval_code']) <= 20000, 422);
        $p = self::open($args['approval_code'], 'social-schedule-approved-v1', $actor);
        abort_unless(hash_equals($p['token'], $tokenId), 403);
        return DB::transaction(function () use ($actor, $p): array {
            $current = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless(McpOAuthSocialScheduleAuthorization::eligible($current), 403);
            $hash = hash('sha256', json_encode(['social-schedule-v1', $p], JSON_THROW_ON_ERROR));
            $id = $p['id'];
            // A single preview UUID is the mutation idempotency key.
            DB::table('mcp_oauth_draft_receipts')->insertOrIgnore(['id' => $id, 'user_id' => $current->id,
                'request_hash' => $hash, 'result' => null, 'created_at' => now(), 'updated_at' => now()]);
            $receipt = DB::table('mcp_oauth_draft_receipts')->where('id', $id)->lockForUpdate()->first();
            abort_unless($receipt && (string) $receipt->user_id === (string) $current->id
                && hash_equals($receipt->request_hash, $hash), 409);
            if ($receipt->result !== null) {
                // Return the original acceptance, never requeue or claim current publication status.
                return json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR) + ['replayed' => true];
            }
            self::enabled();
            abort_unless($p['expires'] > now()->timestamp, 409);
            $rows = self::inspect($current, $p['posts']);
            abort_unless(hash_equals($p['fingerprint'], self::fingerprint($rows)), 409);
            foreach ($rows as $row) {
                // Same native transition used by the dashboard. No dispatch or provider call.
                $row['post']->update(['status' => 'scheduled', 'scheduled_at' => $row['when'],
                    'published_by' => $current->id]);
            }
            $result = ['status' => 'scheduled', 'operation_status' => 'scheduled', 'status_at_acceptance' => true,
                'receipt_id' => $id, 'timezone' => self::TIMEZONE,
                'posts' => array_map(static fn ($r) => ['post_id' => $r['post']->public_id,
                    'scheduled_at' => $r['when']->copy()->timezone(self::TIMEZONE)->toIso8601String()], $rows)];
            self::audit($current, 'schedule_social_posts', 'UPDATE', $id);
            DB::table('mcp_oauth_draft_receipts')->where('id', $id)->update([
                'result' => json_encode($result, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            return $result + ['replayed' => false];
        }, 1);
    }

    private static function inspect(User $actor, array $selection): array
    {
        // Native scheduler lock order: post IDs, then destination IDs.
        $posts = SocialPublishingPost::query()->whereIn('public_id', array_column($selection, 'post_id'))
            ->where('created_by', $actor->id)->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
        abort_unless($posts->count() === count($selection), 404);
        $pages = SocialPublishingPage::query()->whereIn('id', $posts->pluck('social_publishing_page_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $rows = [];
        foreach ($selection as $item) {
            $post = $posts->get($item['post_id']);
            $page = $pages->get($post->social_publishing_page_id);
            abort_unless($page && $page->manageableBy($actor->id), 404);
            abort_unless($post->status === 'draft' && $post->scheduled_at === null && $post->published_at === null
                && $post->attempted_at === null && $post->remote_id === null && $post->published_by === null
                && $post->video_asset_id === null && hash_equals($post->revision(), $item['expected_revision']), 409);
            $when = Carbon::createFromFormat('!Y-m-d\TH:i', $item['scheduled_at'], self::TIMEZONE);
            abort_unless($when && $when->format('Y-m-d\TH:i') === $item['scheduled_at']
                && $when->gt(now()) && $when->lte(now()->addDays(90)), 422);
            abort_unless($page->publishable() && ($page->token_expires_at === null || $page->token_expires_at->gt($when)), 422);
            $validDestination = match ($page->provider) {
                'facebook', 'linkedin' => preg_match('/\A[0-9]+\z/D', $page->page_id) === 1,
                'linkedin-member' => LinkedInMemberPublishing::validId($page->page_id),
                default => false,
            };
            abort_unless($validDestination && is_string($post->body) && trim($post->body) !== '' && mb_strlen($post->body) <= 3000, 422);
            self::media($post, $page);
            $rows[] = ['post' => $post, 'page' => $page, 'when' => $when->timezone(config('app.timezone'))];
        }
        return $rows;
    }

    private static function media(SocialPublishingPost $post, SocialPublishingPage $page): void
    {
        $photos = $post->photos ?? [];
        $video = $post->video;
        abort_unless(is_array($photos) && array_is_list($photos) && count($photos) <= 4
            && ($video === null || (is_array($video) && $photos === [])), 422);
        if ($page->provider === 'linkedin-member') {
            abort_unless(count($photos) <= 1 && (!$photos || config('social-publishing.linkedin_member_images_enabled'))
                && (!$video || config('social-publishing.linkedin_member_video_enabled')), 422);
        }
        try {
            foreach ($photos as $photo) app(SocialPostPhotos::class)->bytes($photo);
            if ($video !== null) app(SocialPostVideo::class)->bytes($video);
        } catch (Throwable) {
            abort(422, 'A saved attachment failed its integrity check.');
        }
    }

    private static function fingerprint(array $rows): string
    {
        return hash('sha256', json_encode(array_map(static fn ($r) => [
            $r['post']->public_id, $r['post']->revision(), $r['page']->id, $r['page']->provider,
            $r['page']->page_id, $r['page']->name, $r['page']->connected_by,
            $r['page']->getRawOriginal('verified_at'), $r['page']->getRawOriginal('token_expires_at'),
            hash('sha256', (string) $r['page']->getRawOriginal('access_token')), $r['when']->toIso8601String(),
        ], $rows), JSON_THROW_ON_ERROR));
    }

    private static function publicRows(array $rows): array
    {
        return array_map(static fn ($r) => ['post_id' => $r['post']->public_id, 'body' => $r['post']->body,
            'destination_id' => $r['page']->id, 'destination' => $r['page']->name, 'provider' => $r['page']->provider,
            'scheduled_at' => $r['when']->copy()->timezone(self::TIMEZONE)->toIso8601String(),
            'revision' => $r['post']->revision(), 'photo_count' => count($r['post']->photos ?? []),
            'has_video' => (bool) $r['post']->video], $rows);
    }

    private static function seal(array $p): string
    {
        return Crypt::encryptString(json_encode($p, JSON_THROW_ON_ERROR));
    }

    private static function open(string $code, string $purpose, User $actor): array
    {
        abort_unless(strlen($code) <= 20000, 422);
        try {
            $p = json_decode(Crypt::decryptString($code), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(422, 'Invalid approval code.');
        }
        abort_unless(is_array($p) && ($p['purpose'] ?? null) === $purpose
            && ($p['actor'] ?? null) === (string) $actor->id, 403);
        return $p;
    }

    private static function audit(User $actor, string $tool, string $operation, string $id): void
    {
        McpActionAudit::create(['id' => $id, 'user_id' => $actor->id, 'token_id' => null,
            'tool' => $tool, 'operation' => $operation, 'resource' => 'social-publishing', 'resource_id' => null,
            'result' => 'success', 'http_status' => 200, 'summary' => 'Scoped social scheduling operation; no direct provider action.']);
    }
}
