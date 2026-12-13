<?php

namespace App\Http\Controllers\Api;

use App\Support\McpOAuthDraftScopePolicy;
use App\Support\McpOAuthIndependentSocialClient as Social;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Foundation only: no tool execution or catalog is exposed by this resource
 * until the separately reviewed dispatcher is installed. Production gates
 * must remain closed throughout foundation acceptance.
 */
final class McpOAuthIndependentSocialResourceController
{
    public function metadata(): JsonResponse
    {
        $binding = Social::binding();
        abort_unless(Social::registered($binding), 404);
        $available = McpOAuthDraftScopePolicy::scopes();
        abort_unless(count(array_intersect(Social::SCOPES, array_keys($available))) === 5, 404);
        return response()->json([
            'resource' => Social::RESOURCE,
            'authorization_servers' => ['https://learncambodia.com'],
            'scopes_supported' => Social::SCOPES,
        ])->header('Cache-Control', 'no-store');
    }

    public function handle(Request $request): JsonResponse
    {
        return Social::authorized($request, static function () use ($request): JsonResponse {
            abort_unless($request->isJson(), 415);
            $rpc = $request->json()->all();
            if (array_is_list($rpc) || ($rpc['jsonrpc'] ?? null) !== '2.0'
                || !is_string($rpc['method'] ?? null)
                || (!is_int($rpc['id'] ?? null) && !is_string($rpc['id'] ?? null))) {
                return response()->json(['jsonrpc' => '2.0', 'id' => null,
                    'error' => ['code' => -32600, 'message' => 'Invalid JSON-RPC request.']], 400)
                    ->header('Cache-Control', 'no-store');
            }
            if ($rpc['method'] === 'ping') {
                return response()->json(['jsonrpc' => '2.0', 'id' => $rpc['id'], 'result' => (object) []])
                    ->header('Cache-Control', 'no-store');
            }
            return response()->json(['jsonrpc' => '2.0', 'id' => $rpc['id'],
                'error' => ['code' => -32601, 'message' => 'Independent social dispatcher not enabled.']], 403)
                ->header('Cache-Control', 'no-store');
        });
    }
}
