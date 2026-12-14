<?php

namespace App\Support;

use App\Models\McpOAuthUser;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpFoundation\Response;

/** Only called by the independent resource inside its locked authorization callback. */
final class McpOAuthIndependentSocialDispatcher
{
    private const ADAPTERS = [
        McpOAuthSocialReadTools::class,
        McpOAuthSocialDraftTools::class,
        McpOAuthSocialMediaTools::class,
        McpOAuthSocialScheduleTools::class,
    ];
    private const PROTOCOL = '2025-11-25';

    public static function enabled(): bool
    {
        if (!McpOAuthIndependentSocialClient::enabled()) {
            return false;
        }
        if (app()->environment('production')) {
            return config('mcp-social-oauth.dispatcher_production_accepted', false) === true
                && config('mcp-social-oauth.dispatcher_production_enabled', false) === true
                && config('mcp-social-oauth.dispatcher_rehearsal', false) === false;
        }
        return app()->environment(['local', 'testing', 'staging'])
            && config('mcp-social-oauth.dispatcher_rehearsal', false) === true;
    }

    /** Preserve exact definitions and order; no educational or management aliases. */
    private static function catalog(): array
    {
        $catalog = [];
        foreach (self::ADAPTERS as $adapter) {
            $catalog = [...$catalog, ...$adapter::catalog()];
        }
        abort_unless(count($catalog) === 10 && count(array_unique(array_column($catalog, 'name'))) === 10, 503);
        return $catalog;
    }

    /** The only public entry always re-enters the signed, locked authorization boundary. */
    public static function handle(Request $request): Response
    {
        return McpOAuthIndependentSocialClient::authorized($request,
            static fn (User $actor, string $tokenId): Response => self::dispatch($request, $actor, $tokenId));
    }

    private static function dispatch(Request $request, User $actor, string $tokenId): Response
    {
        abort_unless($request->isJson(), 415);
        $rpc = $request->json()->all();
        $id = $rpc['id'] ?? null;
        $method = $rpc['method'] ?? null;
        if (array_is_list($rpc) || ($rpc['jsonrpc'] ?? null) !== '2.0'
            || !is_string($method)
            || (array_key_exists('id', $rpc) && !is_int($id) && !is_string($id))) {
            return self::error(null, -32600, 'Invalid JSON-RPC request.', 400);
        }
        // Preserve the accepted ping-only foundation when dispatch is closed.
        if ($method === 'ping' && (is_int($id) || is_string($id))) {
            return self::success($id, (object) []);
        }
        if (!self::enabled()) {
            return self::error($id, -32601, 'Independent social dispatcher not enabled.', 403);
        }
        if ($method === 'notifications/initialized' && !array_key_exists('id', $rpc)) {
            return response('', 202)->header('Cache-Control', 'no-store');
        }
        // Notifications may not execute tools or cause business side effects.
        if (!is_int($id) && !is_string($id)) {
            return self::error(null, -32600, 'Request ID required.', 400);
        }

        if ($method === 'initialize') {
            return self::success($id, [
                'protocolVersion' => self::PROTOCOL,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'learncambodia-independent-social', 'version' => '0.1.0'],
                'instructions' => 'Independent social metadata, unpublished drafts, eligible media and explicitly approved scheduling only. No direct publication or educational operations.',
            ]);
        }
        if ($method === 'tools/list') {
            return self::success($id, ['tools' => self::catalog()]);
        }
        if ($method !== 'tools/call') {
            return self::error($id, -32601, 'Method unavailable on independent social resource.', 400);
        }
        $params = $rpc['params'] ?? null;
        $name = is_array($params) ? ($params['name'] ?? null) : null;
        $args = is_array($params) && array_key_exists('arguments', $params) ? $params['arguments'] : [];
        if (!is_array($params) || array_is_list($params) || !is_string($name)
            || !is_array($args) || ($args !== [] && array_is_list($args))) {
            return self::error($id, -32602, 'Expected a tool name and arguments object.', 400);
        }

        foreach (self::ADAPTERS as $adapter) {
            if ($adapter::supports($name)) {
                return self::call($request, $actor, $tokenId, $adapter, $id, $name, $args);
            }
        }
        return self::error($id, -32602, 'Tool unavailable on independent social resource.', 403);
    }

    private static function call(Request $request, User $actor, string $tokenId, string $adapter, mixed $id, string $name, array $args): JsonResponse
    {
        abort_unless(self::enabled() && McpOAuthIndependentSocialClient::permits(McpOAuthIndependentSocialClient::SCOPES, $actor), 403);
        $identity = Auth::guard('mcp_oauth')->user();
        $token = $identity?->currentAccessToken();
        abort_unless($identity instanceof McpOAuthUser && $token instanceof AccessToken
            && (string) $identity->getAuthIdentifier() === (string) $actor->id
            && $token->oauth_access_token_id === $tokenId, 403);

        // Use exactly the signed guard identity for scheduling's token ID.
        // The existing writers keep their nested transactions and cleanup.
        $resolver = $request->getUserResolver();
        $attributes = [
            McpOAuthSocialReadAuthorization::ACTOR_ATTRIBUTE,
            McpOAuthSocialDraftAuthorization::ACTOR_ATTRIBUTE,
            McpOAuthSocialMediaAuthorization::ACTOR_ATTRIBUTE,
            McpOAuthSocialScheduleAuthorization::ACTOR_ATTRIBUTE,
        ];
        try {
            $request->setUserResolver(static fn ($guard = null) =>
                $guard === null || $guard === 'mcp_oauth' ? $identity : $resolver($guard));
            foreach ($attributes as $key) {
                $request->attributes->set($key, $actor);
            }
            return $adapter::call($request, $id, $name, $args);
        } finally {
            foreach ($attributes as $key) {
                $request->attributes->remove($key);
            }
            $request->setUserResolver($resolver);
        }
    }

    private static function success(mixed $id, mixed $result): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result])
            ->header('Cache-Control', 'no-store');
    }

    private static function error(mixed $id, int $code, string $message, int $status): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id,
            'error' => ['code' => $code, 'message' => $message]], $status)
            ->header('Cache-Control', 'no-store');
    }
}
