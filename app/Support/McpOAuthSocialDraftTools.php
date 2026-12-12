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

final class McpOAuthSocialDraftTools
{
    public static function catalog(): array
    {
        $schemes = [['type' => 'oauth2', 'scopes' => ['mcp:read', McpOAuthSocialReadAuthorization::SCOPE, McpOAuthSocialDraftAuthorization::SCOPE]]];
        $post = ['post_id' => ['type' => 'string', 'pattern' => '^[0-7][0-9A-HJKMNP-TV-Z]{25}$']];
        $write = ['request_id' => ['type' => 'string', 'format' => 'uuid', 'description' => 'Unique UUID; reuse only for an identical retry.'],
            'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 3000]];
        $definitions = [
            ['get_social_post_draft', 'Read your own manageable unpublished draft body, revision and attachment counts.', $post, true],
            ['create_social_post_draft', 'Save one text-only draft to a connected manageable destination. No scheduling, publishing or media changes.', $write + ['destination_id' => ['type' => 'integer', 'minimum' => 1]], false],
            ['update_social_post_draft', 'Update only the body of your own manageable unpublished draft. Require its current revision. Preserve destination and attachments.', $write + $post + ['expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']], false],
        ];
        return array_map(static fn (array $d): array => [
            'name' => $d[0], 'description' => $d[1],
            'securitySchemes' => $schemes, '_meta' => ['securitySchemes' => $schemes],
            'annotations' => ['readOnlyHint' => $d[3], 'destructiveHint' => $d[0] === 'update_social_post_draft',
                'idempotentHint' => true, 'openWorldHint' => false],
            'inputSchema' => ['type' => 'object', 'properties' => $d[2], 'required' => array_keys($d[2]), 'additionalProperties' => false],
        ], $definitions);
    }

    public static function supports(mixed $name): bool
    {
        return is_string($name) && in_array($name, array_column(self::catalog(), 'name'), true);
    }

    public static function discover(?User $actor): array
    {
        return McpOAuthSocialDraftAuthorization::eligible($actor) ? self::catalog() : [];
    }

    public static function discoverForRequest(Request $request): array
    {
        return McpOAuthSocialDraftAuthorization::enabled()
            ? self::discover(User::query()->find($request->user()?->getAuthIdentifier())) : [];
    }

    public static function call(Request $request, mixed $id, string $name, mixed $args): JsonResponse
    {
        if (!McpOAuthSocialDraftAuthorization::enabled()) {
            return self::result($id, ['operation_status' => 'rejected', 'http_status' => 403], true);
        }
        $actor = $request->attributes->get(McpOAuthSocialDraftAuthorization::ACTOR_ATTRIBUTE);
        if (!$actor instanceof User || !McpOAuthSocialDraftAuthorization::eligible($actor)) {
            $current = User::query()->find($request->user()?->getAuthIdentifier());
            if (McpOAuthSocialDraftAuthorization::eligible($current)) {
                $challenge = 'Bearer resource_metadata="https://learncambodia.com/.well-known/oauth-protected-resource", error="insufficient_scope", scope="mcp:read mcp:social-read mcp:social-draft", error_description="Fresh social draft authorization required"';
                return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                    'content' => [['type' => 'text', 'text' => 'Fresh social draft consent is required. No operation performed.']],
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
            $data = McpOAuthSocialDraftWriter::execute($actor, $name, $args);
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
                'get_social_post_draft' => 'READ', 'create_social_post_draft' => 'CREATE', default => 'UPDATE',
            }, 'resource' => 'social-publishing', 'resource_id' => null, 'result' => 'failed', 'http_status' => $status,
            'summary' => 'Scoped social draft operation rejected.']);
        return self::result($id, ['operation_status' => 'rejected', 'http_status' => $status,
            'receipt_id' => $receipt, 'message' => match ($status) {
                404 => 'Draft or destination not available.',
                409 => 'Draft state, revision or request ID conflict. Reload before editing.',
                422 => 'Invalid arguments or disconnected destination.',
                default => 'Social draft operation rejected.',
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
