<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\McpOAuthDraftScopePolicy;
use App\Support\McpOAuthIndependentSocialClient as Social;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bind the reviewed form to the single pending Passport consent in shared-callback mode. */
final class RequireMcpOAuthConsentBinding
{
    private const KEY = 'mcp.oauth.reviewed_consent';

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $active = Social::sharedCallbackAccepted();
        if ($request->isMethod('GET')) {
            $session->forget(self::KEY);
            if (!$active) {
                return $next($request);
            }
            // The existing authorize parameter middleware has already validated this pair.
            $response = $next($request);
            $authToken = $session->get('authToken');
            if ($response->getStatusCode() === 200 && is_string($authToken)
                && $session->has('authRequest')) {
                $session->put(self::KEY, [
                    'token_hash' => hash('sha256', $authToken),
                    'state' => $request->query('state'),
                    'client' => $request->query('client_id'),
                    'resource' => $request->query('resource'),
                    'redirect' => $request->query('redirect_uri'),
                    'scope' => $request->query('scope'),
                    'actor' => (string) $request->user('web')->getAuthIdentifier(),
                    'expires' => now()->addMinutes(10)->timestamp,
                ]);
            }
            return $response;
        }

        if (!$active && !$session->has(self::KEY)) {
            return $next($request);
        }

        // Consume before calling the native Passport controller. Stale or mismatched
        // forms cannot approve/deny a different transaction; restart consent instead.
        $review = $session->pull(self::KEY);
        $token = $request->input('auth_token');
        $sessionToken = $session->get('authToken');
        $actor = $request->user('web');
        $valid = $active && is_array($review) && $actor instanceof User
            && is_string($token) && is_string($sessionToken)
            && hash_equals($sessionToken, $token)
            && hash_equals($review['token_hash'], hash('sha256', $token))
            && $request->input('state') === $review['state']
            && $request->input('client_id') === $review['client']
            && (string) $actor->getAuthIdentifier() === $review['actor']
            && now()->timestamp <= $review['expires']
            && $session->has('authRequest');

        if ($valid && $review['resource'] === Social::RESOURCE) {
            $valid = Social::enabled();
            if ($valid) {
                $binding = Social::binding();
                $valid = $binding['client'] === $review['client']
                    && $binding['redirect'] === $review['redirect']
                    && Social::registered($binding)
                    && Social::permits(explode(' ', $review['scope']), $actor);
            }
        } elseif ($valid) {
            $valid = $review['resource'] === config('mcp.oauth_resource')
                && $review['client'] === config('mcp.oauth_client_id')
                && $review['redirect'] === config('mcp.oauth_redirect_uri')
                && McpOAuthDraftScopePolicy::permitsAuthorization($review['scope'], $actor);
        }

        if (!$valid) {
            $session->forget(['authToken', 'authRequest']);
            abort(400, 'OAuth consent changed or expired; start a fresh authorization.');
        }

        return $next($request);
    }
}
