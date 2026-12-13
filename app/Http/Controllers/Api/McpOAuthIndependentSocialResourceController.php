<?php

namespace App\Http\Controllers\Api;

use App\Support\McpOAuthDraftScopePolicy;
use App\Support\McpOAuthIndependentSocialClient as Social;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Support\McpOAuthIndependentSocialDispatcher;
use Symfony\Component\HttpFoundation\Response;

/** Dedicated independent social resource with separately gated dispatch. */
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

    public function handle(Request $request): Response
    {
        return McpOAuthIndependentSocialDispatcher::handle($request);
    }
}
