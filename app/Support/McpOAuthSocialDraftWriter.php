<?php

namespace App\Support;

use App\Models\McpActionAudit;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Native text-only drafts. Never invokes a provider, scheduler, or media writer. */
final class McpOAuthSocialDraftWriter
{
    public static function execute(User $actor, string $name, array $args): array
    {
        $rules = match ($name) {
            'get_social_post_draft' => ['post_id' => ['required', 'string', 'regex:/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D']],
            'create_social_post_draft' => ['request_id' => ['required', 'uuid'], 'destination_id' => ['required', 'integer', 'min:1'],
                'body' => ['required', 'string', 'max:3000']],
            'update_social_post_draft' => ['request_id' => ['required', 'uuid'],
                'post_id' => ['required', 'string', 'regex:/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D'],
                'expected_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'],
                'body' => ['required', 'string', 'max:3000']],
            default => throw ValidationException::withMessages(['tool' => 'Unknown social draft tool.']),
        };
        if (array_diff(array_keys($args), array_keys($rules)) !== []) {
            throw ValidationException::withMessages(['arguments' => 'Unexpected argument.']);
        }
        $data = Validator::make($args, $rules)->validate();
        if (isset($data['destination_id'])) {
            $data['destination_id'] = (int) $data['destination_id'];
        }
        return DB::transaction(function () use ($actor, $name, $data): array {
            $current = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            abort_unless(McpOAuthSocialDraftAuthorization::eligible($current), 403);
            if ($name === 'get_social_post_draft') {
                $post = self::ownedDraft($current, $data['post_id']);
                $receipt = (string) Str::uuid();
                self::audit($current, $name, 'READ', $post, $receipt);
                return self::summary($post) + ['body' => $post->body, 'operation_status' => 'read', 'receipt_id' => $receipt];
            }
            $id = strtolower($data['request_id']);
            unset($data['request_id']);
            ksort($data);
            // Namespace the hash, not the existing shared receipt UUID. A reused
            // educational request ID must conflict rather than replay another tool.
            $hash = hash('sha256', json_encode(['social-draft-v1', $name, $data], JSON_THROW_ON_ERROR));
            DB::table('mcp_oauth_draft_receipts')->insertOrIgnore([
                'id' => $id, 'user_id' => $current->id, 'request_hash' => $hash,
                'result' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $receipt = DB::table('mcp_oauth_draft_receipts')->where('id', $id)->lockForUpdate()->first();
            abort_unless($receipt !== null && (string) $receipt->user_id === (string) $current->id
                && hash_equals($receipt->request_hash, $hash), 409);
            if ($receipt->result !== null) {
                $prior = json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR);
                // Re-check current ownership and lifecycle even for a replay.
                self::ownedDraft($current, $prior['post_id']);
                return $prior + ['replayed' => true];
            }

            if ($name === 'create_social_post_draft') {
                $page = self::destination($current, $data['destination_id']);
                abort_unless($page->connected(), 422);
                $post = SocialPublishingPost::create([
                    'public_id' => (string) Str::ulid(),
                    'social_publishing_page_id' => $page->id, 'created_by' => $current->id,
                    'body' => $data['body'], 'status' => 'draft',
                ]);
                $operation = 'CREATE';
            } else {
                $post = self::ownedDraft($current, $data['post_id']);
                abort_unless(hash_equals($post->revision(), $data['expected_revision']), 409);
                // Existing media, destination, batch and publication fields are untouched.
                $post->body = $data['body'];
                $post->save();
                $operation = 'UPDATE';
            }
            $post->refresh();
            $result = self::summary($post) + [
                'operation_status' => $operation === 'CREATE' ? 'created' : 'updated',
                'receipt_id' => $id,
            ];
            self::audit($current, $name, $operation, $post, $id);
            DB::table('mcp_oauth_draft_receipts')->where('id', $id)->update([
                'result' => json_encode($result, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            return $result + ['replayed' => false];
        }, 3);
    }

    private static function destination(User $actor, int $id): SocialPublishingPage
    {
        $page = SocialPublishingPage::query()->whereIn('provider', ['facebook', 'linkedin', 'linkedin-member'])
            ->manageableBy($actor->id)->lockForUpdate()->findOrFail($id);
        abort_unless($page->manageableBy($actor->id), 404);
        return $page;
    }

    private static function ownedDraft(User $actor, string $id): SocialPublishingPost
    {
        // Match the native scheduling lock order: post first, then destination.
        $post = SocialPublishingPost::query()->where('public_id', $id)
            ->where('created_by', $actor->id)->lockForUpdate()->firstOrFail();
        self::destination($actor, $post->social_publishing_page_id);
        abort_unless($post->status === 'draft' && $post->scheduled_at === null
            && $post->published_at === null && $post->attempted_at === null
            && $post->remote_id === null && $post->published_by === null, 409);
        return $post;
    }

    private static function summary(SocialPublishingPost $post): array
    {
        return ['post_id' => $post->public_id, 'destination_id' => $post->social_publishing_page_id,
            'status' => 'draft', 'revision' => $post->revision(), 'photo_count' => count($post->photos ?? []),
            'has_video' => (bool) $post->video];
    }

    private static function audit(User $actor, string $tool, string $operation, SocialPublishingPost $post, string $id): void
    {
        McpActionAudit::create(['id' => $id, 'user_id' => $actor->id, 'token_id' => null,
            'tool' => $tool, 'operation' => $operation, 'resource' => 'social-publishing',
            'resource_id' => $post->public_id, 'result' => 'success', 'http_status' => 200,
            'summary' => 'Scoped own social draft operation; no provider or scheduler action.']);
    }
}
