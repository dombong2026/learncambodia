<?php

namespace App\Support;

use App\Models\McpActionAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Additive OAuth tool catalog and audited private READ dispatcher. */
final class McpOAuthSocialReadTools
{
    public static function catalog(): array
    {
        $pagination = [
            'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
        ];
        $schemes = [['type' => 'oauth2', 'scopes' => ['mcp:read', McpOAuthSocialReadAuthorization::SCOPE]]];
        $definitions = [
            ['list_social_destinations', 'Read manageable Facebook Pages, LinkedIn Pages and owned LinkedIn profiles. No credentials or provider calls.', $pagination, []],
            ['list_social_posts', 'Read paginated manageable post summaries and local scheduler status. No draft body or private attachments.', $pagination + [
                'status' => ['type' => 'string', 'enum' => ['draft', 'scheduled', 'processing', 'publishing', 'published', 'rejected', 'uncertain', 'cancelled']],
                'destination_id' => ['type' => 'integer', 'minimum' => 1],
            ], []],
            ['get_social_post_status', 'Read a manageable post by public ULID. Status reflects the local scheduler record, not an independent provider check.', [
                'post_id' => ['type' => 'string', 'pattern' => '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'],
            ], ['post_id']],
        ];
        return array_map(static fn (array $d): array => [
            'name' => $d[0], 'description' => $d[1],
            'securitySchemes' => $schemes, '_meta' => ['securitySchemes' => $schemes],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            'inputSchema' => ['type' => 'object', 'properties' => $d[2], 'required' => $d[3], 'additionalProperties' => false],
        ], $definitions);
    }

    public static function supports(mixed $name): bool
    {
        return is_string($name) && in_array($name, array_column(self::catalog(), 'name'), true);
    }

    public static function discover(?User $actor): array
    {
        return McpOAuthSocialReadAuthorization::eligible($actor) ? self::catalog() : [];
    }

    public static function discoverForRequest(Request $request): array
    {
        if (!McpOAuthSocialReadAuthorization::enabled()) {
            return [];
        }
        return self::discover(User::query()->find($request->user()?->getAuthIdentifier()));
    }

    public static function call(Request $request, mixed $id, string $name, mixed $args): JsonResponse
    {
        if (!McpOAuthSocialReadAuthorization::enabled()) {
            return self::result($id, ['status' => 'rejected', 'http_status' => 403], true);
        }
        // The attribute is set only inside the dedicated authenticated
        // middleware's locked authorization callback, never from JSON input.
        $actor = $request->attributes->get(McpOAuthSocialReadAuthorization::ACTOR_ATTRIBUTE);
        if (!$actor instanceof User || !McpOAuthSocialReadAuthorization::eligible($actor)) {
            $current = User::query()->find($request->user()?->getAuthIdentifier());
            if (McpOAuthSocialReadAuthorization::eligible($current)) {
                return self::challenge($id);
            }
            return self::result($id, ['status' => 'rejected', 'http_status' => 403], true);
        }

        abort_unless(self::supports($name), 403);
        $status = 200;
        try {
            if (!is_array($args) || ($args !== [] && array_is_list($args))) {
                throw ValidationException::withMessages(['arguments' => 'Expected object.']);
            }
            $data = McpOAuthSocialPublishingRead::read($actor, $name, $args);
        } catch (ValidationException) {
            $status = 422;
            $data = ['message' => 'Invalid social READ arguments.'];
        } catch (ModelNotFoundException) {
            $status = 404;
            $data = ['message' => 'Post not available.'];
        } catch (\Throwable) {
            // Never return database exceptions, private paths or credentials.
            $status = 500;
            $data = ['message' => 'Social READ failed. Contact the administrator with the receipt ID.'];
        }

        $receipt = (string) Str::uuid();
        McpActionAudit::create([
            'id' => $receipt, 'user_id' => $actor->getAuthIdentifier(), 'token_id' => null,
            'tool' => $name, 'operation' => 'READ', 'resource' => 'social-publishing',
            'resource_id' => null, 'result' => $status === 200 ? 'success' : 'failed',
            'http_status' => $status, 'summary' => 'Scoped social publishing metadata READ.',
        ]);
        return self::result($id, $data + ['operation_status' => $status === 200 ? 'read' : 'rejected',
            'status' => $status === 200 ? 'read' : 'rejected',
            'http_status' => $status, 'receipt_id' => $receipt], $status !== 200);
    }

    public static function challenge(mixed $id): JsonResponse
    {
        $challenge = 'Bearer resource_metadata="https://learncambodia.com/.well-known/oauth-protected-resource", error="insufficient_scope", scope="mcp:read mcp:social-read", error_description="Fresh social READ authorization required"';
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
            'content' => [['type' => 'text', 'text' => 'Fresh social READ consent is required. No operation performed.']],
            'structuredContent' => ['status' => 'rejected', 'http_status' => 403],
            'isError' => true, '_meta' => ['mcp/www_authenticate' => [$challenge]],
        ]], 403)->header('WWW-Authenticate', $challenge)->header('Cache-Control', 'no-store');
    }

    private static function result(mixed $id, array $data, bool $error): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_THROW_ON_ERROR)]],
            'structuredContent' => $data, 'isError' => $error,
        ]])->header('Cache-Control', 'no-store');
    }
}
