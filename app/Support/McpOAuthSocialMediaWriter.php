<?php

namespace App\Support;

use App\Models\EditorMedia;
use App\Models\McpActionAudit;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Append-only native snapshots. No upload, source deletion, provider or scheduler action. */
final class McpOAuthSocialMediaWriter
{
    public const KINDS = ['course', 'quiz', 'exam', 'article', 'book', 'video'];
    public const VIDEO_REF = '/\Avideo:([1-9][0-9]{0,18}):([a-f0-9]{64})\z/D';

    public static function execute(User $actor, string $name, array $args): array
    {
        abort_unless(McpOAuthSocialMediaAuthorization::eligible($actor), 403);
        return match ($name) {
            'list_social_featured_media' => self::listing($actor, $args),
            'attach_social_post_media' => self::attach($actor, $args),
            default => throw ValidationException::withMessages(['tool' => 'Unknown tool.']),
        };
    }

    private static function listing(User $actor, array $args): array
    {
        $rules = ['kind' => ['required', 'string', 'in:'.implode(',', self::KINDS)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50']];
        self::strict($args, $rules);
        $data = Validator::make($args, $rules)->validate();
        $kind = $data['kind'];
        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['limit'] ?? 25);
        $items = [];
        if ($kind === 'video') {
            $records = self::videoQuery()->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit + 1)->get();
            foreach ($records->take($limit) as $media) {
                $items[] = ['ref' => self::videoRef($media), 'kind' => 'video', 'title' => $media->original_name,
                    'mime' => 'video/mp4', 'size' => (int) $media->size];
            }
        } else {
            $relation = SocialFeaturedPhoto::relation($kind);
            $mimes = SocialFeaturedPhoto::MIMES;
            if (!function_exists('imagecreatefromwebp') || !function_exists('imagejpeg')) {
                $mimes = array_values(array_diff($mimes, ['image/webp']));
            }
            $query = SocialFeaturedPhoto::query($kind)
                ->whereHas($relation, fn ($q) => $q->where('context', $kind === 'book' ? 'student-library' : 'library')
                    ->whereIn('mime', $mimes)->where('size', '>', 0)->where('size', '<=', SocialFeaturedPhoto::MAX));
            if ($kind !== 'book') {
                $query->where('featured_kind', 'image');
            }
            $records = $query->with($relation)->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit + 1)->get();
            foreach ($records->take($limit) as $record) {
                $desc = SocialFeaturedPhoto::describe($kind, $record);
                if ($desc !== null) {
                    $items[] = ['ref' => $desc['ref'], 'kind' => $kind, 'title' => $desc['title'], 'mime' => $desc['mime']];
                }
            }
        }
        $id = (string) Str::uuid();
        self::audit($actor, 'list_social_featured_media', 'READ', null, $id);
        return ['status' => 'read', 'kind' => $kind, 'items' => $items, 'page' => $page, 'limit' => $limit,
            'has_more' => $records->count() > $limit, 'receipt_id' => $id];
    }

    private static function videoQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return EditorMedia::query()->where('context', 'library')->where('mime', 'video/mp4')
            ->where('size', '>', 0)->where('size', '<=', SocialPostVideo::MAX);
    }

    private static function videoRef(EditorMedia $media): string
    {
        return 'video:'.$media->id.':'.hash('sha256', json_encode([
            $media->id, $media->path, $media->mime, $media->size, $media->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR));
    }

    private static function attach(User $actor, array $args): array
    {
        $rules = ['request_id' => ['required', 'uuid'],
            'post_id' => ['required', 'string', 'regex:/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D'],
            'expected_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'],
            'media_refs' => ['required', 'array', 'min:1', 'max:4'],
            'media_refs.*' => ['required', 'string', 'max:160', 'distinct:strict']];
        self::strict($args, array_diff_key($rules, ['media_refs.*' => true]));
        $data = Validator::make($args, $rules)->validate();
        abort_unless(array_is_list($data['media_refs']), 422);
        $id = strtolower($data['request_id']);
        unset($data['request_id']);
        ksort($data);
        $hash = hash('sha256', json_encode(['social-media-v1', $data], JSON_THROW_ON_ERROR));
        $photos = app(SocialPostPhotos::class);
        $video = app(SocialPostVideo::class);
        $newPhotos = [];
        $newVideo = null;
        try {
            // Never retry filesystem side effects automatically.
            return DB::transaction(function () use ($actor, $data, $id, $hash, $photos, $video, &$newPhotos, &$newVideo): array {
                $current = User::query()->lockForUpdate()->findOrFail($actor->id);
                abort_unless(McpOAuthSocialMediaAuthorization::eligible($current), 403);
                DB::table('mcp_oauth_draft_receipts')->insertOrIgnore(['id' => $id, 'user_id' => $current->id,
                    'request_hash' => $hash, 'result' => null, 'created_at' => now(), 'updated_at' => now()]);
                $receipt = DB::table('mcp_oauth_draft_receipts')->where('id', $id)->lockForUpdate()->first();
                abort_unless($receipt && (string) $receipt->user_id === (string) $current->id
                    && hash_equals($receipt->request_hash, $hash), 409);
                $post = SocialPublishingPost::query()->where('public_id', $data['post_id'])
                    ->where('created_by', $current->id)->lockForUpdate()->firstOrFail();
                $page = SocialPublishingPage::query()->whereIn('provider', ['facebook', 'linkedin', 'linkedin-member'])
                    ->manageableBy($current->id)->lockForUpdate()->findOrFail($post->social_publishing_page_id);
                abort_unless($page->manageableBy($current->id), 404);
                abort_unless($post->status === 'draft' && $post->scheduled_at === null && $post->published_at === null
                    && $post->attempted_at === null && $post->remote_id === null && $post->published_by === null
                    && $post->video_asset_id === null, 409);
                if ($receipt->result !== null) {
                    return json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR) + ['replayed' => true];
                }
                abort_unless($page->connected(), 422);
                abort_unless(hash_equals($post->revision(), $data['expected_revision']), 409);
                $refs = $data['media_refs'];
                $old = $post->photos ?? [];
                abort_unless(is_array($old) && !$post->video, 409);
                $videoId = null;
                foreach ($refs as $ref) {
                    if (preg_match(self::VIDEO_REF, $ref, $parts)) {
                        abort_unless(count($refs) === 1 && $old === [], 422);
                        $media = self::videoQuery()->lockForUpdate()->findOrFail($parts[1]);
                        abort_unless(hash_equals(self::videoRef($media), $ref), 409);
                        $videoId = (int) $media->id;
                    } else {
                        abort_unless(preg_match(SocialFeaturedPhoto::REF_PATTERN, $ref, $parts) === 1, 422);
                        [, $kind, $recordId, $mediaId] = $parts;
                        $record = SocialFeaturedPhoto::query($kind)->lockForUpdate()->findOrFail($recordId);
                        $media = EditorMedia::query()->lockForUpdate()->findOrFail($mediaId);
                        // Resolve the actual relation before replacing its loaded value with the locked row.
                        $relation = SocialFeaturedPhoto::relation($kind);
                        abort_unless($record->{$relation} instanceof EditorMedia, 422);
                        abort_unless((string) $record->{$relation}->id === (string) $media->id, 409);
                        $record->setRelation($relation, $media);
                        $desc = SocialFeaturedPhoto::describe($kind, $record);
                        abort_unless($desc !== null && hash_equals($desc['ref'], $ref), 409);
                    }
                }
                $count = count($old) + count($refs);
                if ($videoId !== null) {
                    if ($page->provider === 'linkedin-member') {
                        abort_unless(config('social-publishing.linkedin_member_video_enabled')
                            && config('social-publishing.scheduler_enabled'), 422);
                    }
                    $newVideo = $video->snapshot(null, $videoId, $current);
                    abort_unless($newVideo !== null, 422);
                    $post->video = $newVideo;
                } else {
                    abort_unless($count <= 4, 422);
                    if ($page->provider === 'linkedin-member') {
                        abort_unless(config('social-publishing.linkedin_member_images_enabled') && $count <= 1, 422);
                    }
                    $newPhotos = $photos->snapshot([], [], $current, $refs);
                    $hashes = array_column(array_merge($old, $newPhotos), 'sha256');
                    abort_unless(count($hashes) === $count && count(array_unique($hashes)) === $count, 409);
                    $post->photos = array_merge($old, $newPhotos);
                }
                $post->save();
                $post->refresh();
                $result = ['status' => 'draft', 'operation_status' => 'attached', 'post_id' => $post->public_id,
                    'destination_id' => $page->id, 'revision' => $post->revision(), 'photo_count' => count($post->photos ?? []),
                    'has_video' => (bool) $post->video, 'receipt_id' => $id];
                self::audit($current, 'attach_social_post_media', 'UPDATE', $post->public_id, $id);
                DB::table('mcp_oauth_draft_receipts')->where('id', $id)->update([
                    'result' => json_encode($result, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                return $result + ['replayed' => false];
            }, 1);
        } catch (Throwable $error) {
            // Only discard newly generated snapshots after a failed inner transaction.
            // An uncertain outer commit is deliberately not followed by deletion.
            $photos->discard($newPhotos);
            $video->discard($newVideo);
            throw $error;
        }
    }

    private static function strict(array $args, array $rules): void
    {
        if (array_diff(array_keys($args), array_keys($rules)) !== []) {
            throw ValidationException::withMessages(['arguments' => 'Unexpected argument.']);
        }
    }

    private static function audit(User $actor, string $name, string $operation, ?string $postId, string $id): void
    {
        McpActionAudit::create(['id' => $id, 'user_id' => $actor->id, 'token_id' => null,
            'tool' => $name, 'operation' => $operation, 'resource' => 'social-publishing', 'resource_id' => $postId,
            'result' => 'success', 'http_status' => 200, 'summary' => 'Scoped social media operation; no scheduling or publication.']);
    }
}
