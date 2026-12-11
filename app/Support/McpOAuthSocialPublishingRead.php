<?php

namespace App\Support;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Native social publishing READ foundation.
 *
 * Deliberately not registered with either MCP transport yet. A dedicated
 * OAuth scope, issuance policy, audit dispatcher and acceptance gate must
 * be integrated before remote access. The public catalog must never call it.
 */
final class McpOAuthSocialPublishingRead
{
    private const STATUSES = ['draft', 'scheduled', 'processing', 'publishing', 'published', 'rejected', 'uncertain', 'cancelled'];

    public static function read(User $actor, string $name, array $arguments): array
    {
        abort_unless($actor->isActiveAccount() && AdminAccess::can($actor, 'social-publishing'), 403);

        return match ($name) {
            'list_social_destinations' => self::destinations($actor, $arguments),
            'list_social_posts' => self::posts($actor, $arguments),
            'get_social_post_status' => self::status($actor, $arguments),
            default => throw ValidationException::withMessages(['tool' => 'Unknown social READ tool.']),
        };
    }

    private static function validated(array $args, array $rules): array
    {
        if (array_diff(array_keys($args), array_keys($rules)) !== []) {
            throw ValidationException::withMessages(['arguments' => 'Unexpected argument.']);
        }

        return Validator::make($args, $rules)->validate();
    }

    private static function destinations(User $actor, array $args): array
    {
        $input = self::validated($args, [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $limit = (int) ($input['limit'] ?? 20);
        $query = SocialPublishingPage::query()->manageableBy($actor->id)
            ->whereIn('provider', ['facebook', 'linkedin', 'linkedin-member']);
        $total = $query->count();
        $items = $query->orderBy('id')->offset(($page - 1) * $limit)->limit($limit)->get();
        return [
            'items' => $items->map(static fn (SocialPublishingPage $destination): array => [
                'destination_id' => $destination->id,
                'provider' => $destination->provider,
                'name' => $destination->name,
                'connected' => $destination->connected(),
                'publishable' => $destination->publishable(),
            ])->all(),
            'page' => $page, 'limit' => $limit, 'total' => $total,
            'scheduler_enabled' => (bool) config('social-publishing.scheduler_enabled'),
            'publishing_enabled' => (bool) config('social-publishing.enabled'),
            'timezone' => config('social-publishing.timezone', 'Asia/Phnom_Penh'),
        ];
    }

    private static function posts(User $actor, array $args): array
    {
        $input = self::validated($args, [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', self::STATUSES)],
            'destination_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $limit = (int) ($input['limit'] ?? 20);
        $query = SocialPublishingPost::query()->manageableBy($actor->id)->with('page')
            ->when(isset($input['status']), fn ($q) => $q->where('status', $input['status']))
            ->when(isset($input['destination_id']), fn ($q) => $q->where('social_publishing_page_id', $input['destination_id']));
        $total = $query->count();
        $items = $query->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)->get();
        return ['items' => $items->map(fn (SocialPublishingPost $post) => self::summary($post))->all(),
            'page' => $page, 'limit' => $limit, 'total' => $total];
    }

    private static function status(User $actor, array $args): array
    {
        $input = self::validated($args, [
            'post_id' => ['required', 'string', 'regex:/\\A[0-7][0-9A-HJKMNP-TV-Z]{25}\\z/iD'],
        ]);
        $post = SocialPublishingPost::query()->manageableBy($actor->id)->with('page')
            ->where('public_id', $input['post_id'])->firstOrFail();

        return self::summary($post);
    }

    private static function summary(SocialPublishingPost $post): array
    {
        return [
            'post_id' => $post->public_id,
            'destination_id' => $post->social_publishing_page_id,
            'provider' => $post->page->provider,
            'destination_name' => $post->page->name,
            'status' => $post->status,
            'scheduled_at' => $post->scheduled_at?->toIso8601String(),
            'published_at' => $post->published_at?->toIso8601String(),
            'attempted_at' => $post->attempted_at?->toIso8601String(),
            'published_url' => $post->publishedUrl(),
            'photo_count' => count($post->photos ?? []),
            'has_video' => (bool) $post->video,
            'revision' => $post->status === 'draft' ? $post->revision() : null,
            'status_source' => 'local_scheduler_record',
        ];
    }
}
