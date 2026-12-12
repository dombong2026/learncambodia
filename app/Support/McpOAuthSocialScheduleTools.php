<?php

namespace App\Support;

use App\Models\McpActionAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class McpOAuthSocialScheduleTools
{
    public static function catalog(): array
    {
        $schemes = [['type' => 'oauth2', 'scopes' => ['mcp:read', McpOAuthSocialReadAuthorization::SCOPE,
            McpOAuthSocialDraftAuthorization::SCOPE, McpOAuthSocialMediaAuthorization::SCOPE, McpOAuthSocialScheduleAuthorization::SCOPE]]];
        $definitions = [
            ['preview_social_post_schedule', 'Review one to ten own unpublished drafts and future Cambodia local times. Returns a short-lived preview code for explicit password-confirmed browser approval. Never schedules a post.', [
                'posts' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 10, 'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'required' => ['post_id', 'expected_revision', 'scheduled_at'],
                    'properties' => [
                        'post_id' => ['type' => 'string', 'pattern' => '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                        'scheduled_at' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$',
                            'description' => 'Cambodia local time (Asia/Phnom_Penh), future and within 90 days.'],
                    ],
                ]],
            ], ['posts'], true],
            ['schedule_social_posts', 'Schedule the exact batch explicitly approved in the password-confirmed Learn Cambodia browser page. Approval code must come from the user. Do not request or use a password. Never directly publishes or retries delivery.', [
                'approval_code' => ['type' => 'string', 'maxLength' => 20000],
            ], ['approval_code'], false],
        ];
        return array_map(static fn (array $d): array => [
            'name' => $d[0], 'description' => $d[1],
            'securitySchemes' => $schemes, '_meta' => ['securitySchemes' => $schemes],
            'annotations' => ['readOnlyHint' => $d[4], 'destructiveHint' => !$d[4],
                'idempotentHint' => !$d[4], 'openWorldHint' => !$d[4]],
            'inputSchema' => ['type' => 'object', 'properties' => $d[2], 'required' => $d[3], 'additionalProperties' => false],
        ], $definitions);
    }

    public static function supports(mixed $name): bool
    {
        return is_string($name) && in_array($name, array_column(self::catalog(), 'name'), true);
    }

    public static function discover(?User $actor): array
    {
        return McpOAuthSocialScheduleAuthorization::eligible($actor) ? self::catalog() : [];
    }

    public static function discoverForRequest(Request $request): array
    {
        return McpOAuthSocialScheduleAuthorization::enabled()
            ? self::discover(User::query()->find($request->user()?->getAuthIdentifier())) : [];
    }

    public static function call(Request $request, mixed $id, string $name, mixed $args): JsonResponse
    {
        if (!McpOAuthSocialScheduleAuthorization::enabled()) {
            return self::result($id, ['operation_status' => 'rejected', 'http_status' => 403], true);
        }
        $actor = $request->attributes->get(McpOAuthSocialScheduleAuthorization::ACTOR_ATTRIBUTE);
        if (!$actor instanceof User || !McpOAuthSocialScheduleAuthorization::eligible($actor)) {
            $current = User::query()->find($request->user()?->getAuthIdentifier());
            if (McpOAuthSocialScheduleAuthorization::eligible($current)) {
                $challenge = 'Bearer resource_metadata="https://learncambodia.com/.well-known/oauth-protected-resource", error="insufficient_scope", scope="mcp:read mcp:social-read mcp:social-draft mcp:social-media mcp:social-schedule", error_description="Fresh social scheduling authorization required"';
                return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                    'content' => [['type' => 'text', 'text' => 'Fresh social scheduling consent is required. No operation performed.']],
                    'structuredContent' => ['operation_status' => 'rejected', 'http_status' => 403],
                    'isError' => true, '_meta' => ['mcp/www_authenticate' => [$challenge]],
                ]], 403)->header('WWW-Authenticate', $challenge)->header('Cache-Control', 'no-store');
            }
            return self::result($id, ['operation_status' => 'rejected', 'http_status' => 403], true);
        }

        abort_unless(self::supports($name), 403);
        try {
            if ((!is_string($id) && !is_int($id)) || !is_array($args) || array_is_list($args)) {
                throw ValidationException::withMessages(['arguments' => 'Request ID and arguments object required.']);
            }
            // Service owns a nested transaction so failures roll back mutations
            // and the receipt reservation before this dispatcher records rejection.
            $token = $request->user()?->currentAccessToken();
            $data = McpOAuthSocialScheduleWriter::execute($actor, (string) $token?->oauth_access_token_id, $name, $args);
            return self::result($id, $data + ['http_status' => 200], false);
        } catch (ValidationException) {
            $status = 422;
        } catch (ModelNotFoundException) {
            $status = 404;
        } catch (HttpExceptionInterface $error) {
            $status = in_array($error->getStatusCode(), [403, 404, 409, 422], true) ? $error->getStatusCode() : 500;
        } catch (\Throwable) {
            $status = 500;
        }

        $receipt = (string) Str::uuid();
        McpActionAudit::create(['id' => $receipt, 'user_id' => $actor->id, 'token_id' => null,
            'tool' => $name, 'operation' => match ($name) {
                'preview_social_post_schedule' => 'READ', default => 'UPDATE',
            }, 'resource' => 'social-publishing', 'resource_id' => null, 'result' => 'failed', 'http_status' => $status,
            'summary' => 'Scoped social scheduling operation rejected.']);
        return self::result($id, ['operation_status' => 'rejected', 'http_status' => $status,
            'receipt_id' => $receipt, 'message' => match ($status) {
                404 => 'Draft or destination not available.',
                409 => 'Approval expired or draft, destination or revision changed. Obtain a new preview.',
                422 => 'Invalid approval, time, attachment or destination restriction.',
                default => 'Social scheduling operation rejected.',
            }], true);
    }

    private static function result(mixed $id, array $data, bool $error): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_THROW_ON_ERROR)]],
            'structuredContent' => $data, 'isError' => $error,
        ]])->header('Cache-Control', 'no-store');
    }
}
