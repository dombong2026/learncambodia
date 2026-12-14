<?php

namespace App\Support;

use App\Http\Middleware\EnsureMcpOAuthStagingEnabled;
use App\Models\McpOAuthUser;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;

/** Independent, exact client/resource binding. Never changes legacy configuration. */
final class McpOAuthIndependentSocialClient
{
    public const RESOURCE = 'https://learncambodia.com/api/mcp/social-oauth';
    public const METADATA = 'https://learncambodia.com/.well-known/oauth-protected-resource/api/mcp/social-oauth';
    public const ATTRIBUTE = 'mcp.oauth.independent_social';
    public const SCOPES = ['mcp:read', 'mcp:social-read', 'mcp:social-draft', 'mcp:social-media', 'mcp:social-schedule'];

    public static function enabled(): bool
    {
        if (!EnsureMcpOAuthStagingEnabled::enabled() || !McpOAuthSocialScheduleAuthorization::enabled()) {
            return false;
        }

        $client = config('mcp-social-oauth.client_id');
        $redirect = config('mcp-social-oauth.redirect_uri');
        if (!is_string($client) || !preg_match('/\A[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\z/D', $client)
            || !is_string(config('mcp.oauth_client_id')) || config('mcp.oauth_client_id') === ''
            || strcasecmp($client, config('mcp.oauth_client_id')) === 0
            || !is_string($redirect) || !EnsureMcpOAuthStagingEnabled::productionRedirectIsValid($redirect)
            || ($redirect === config('mcp.oauth_redirect_uri') && !self::sharedCallbackAccepted())) {
            return false;
        }

        if (app()->environment('production')) {
            $admin = config('mcp-social-oauth.production_admin_id');
            if (!is_string($admin) || !preg_match('/\A[1-9][0-9]{0,18}\z/D', $admin)) {
                return false;
            }
            foreach (['read', 'draft', 'media', 'schedule'] as $family) {
                if ($admin !== config('mcp.oauth_social_'.$family.'_production_admin_id')) {
                    return false;
                }
            }
            return config('mcp-social-oauth.production_accepted', false) === true
                && config('mcp-social-oauth.production_enabled', false) === true
                && config('mcp-social-oauth.rehearsal', false) === false;
        }

        return app()->environment(['local', 'testing', 'staging'])
            && config('mcp-social-oauth.rehearsal', false) === true;
    }

    /** The compatibility exception is explicit, separately gated, and never enables OAuth. */
    public static function sharedCallbackAccepted(): bool
    {
        if (app()->environment('production')) {
            return config('mcp-social-oauth.shared_callback_production_accepted', false) === true
                && config('mcp-social-oauth.shared_callback_rehearsal', false) === false;
        }
        return app()->environment(['local', 'testing', 'staging'])
            && config('mcp-social-oauth.shared_callback_rehearsal', false) === true;
    }

    /** Select only by explicit requested resource or configured client; mismatch fails closed. */
    public static function requested(Request $request): bool
    {
        $client = config('mcp-social-oauth.client_id');
        // A disabled or misconfigured independent client must never shadow the
        // original client. The explicit social resource still fails closed.
        $legacy = config('mcp.oauth_client_id');
        return $request->input('resource') === self::RESOURCE
            || (is_string($client) && $client !== '' && is_string($legacy)
                && strcasecmp($client, $legacy) !== 0 && $request->input('client_id') === $client);
    }

    public static function binding(): array
    {
        abort_unless(self::enabled(), 404);
        return [
            'client' => config('mcp-social-oauth.client_id'),
            'redirect' => config('mcp-social-oauth.redirect_uri'),
            'resource' => self::RESOURCE,
        ];
    }

    public static function permits(array $scopes, ?User $actor): bool
    {
        return self::enabled()
            && McpOAuthSocialScheduleAuthorization::permits($scopes, $actor)
            && (!app()->environment('production')
                || (string) $actor->getAuthIdentifier() === config('mcp-social-oauth.production_admin_id'));
    }

    /** Validate the actual pre-registered public client under the caller's transaction. */
    public static function registered(array $binding, bool $lock = false): bool
    {
        $query = Passport::client()->newQuery();
        if ($lock) {
            $query->lockForUpdate();
        }
        $registered = $query->find($binding['client']);
        return $registered !== null && !$registered->revoked && !$registered->firstParty()
            && $registered->getRawOriginal('secret') === null
            && $registered->hasGrantType('authorization_code')
            && in_array($registered->provider, [null, 'mcp_oauth_users'], true)
            && $registered->redirect_uris === [$binding['redirect']];
    }

    /** Dedicated resource authorization, independent of the legacy dispatcher. */
    public static function authorized(Request $request, Closure $action): mixed
    {
        $binding = self::binding();
        abort_unless($request === app('request') && $request->is('api/mcp/social-oauth'), 403);
        $identity = Auth::guard('mcp_oauth')->user();
        $token = $identity?->currentAccessToken();
        if (!is_string($request->bearerToken()) || $request->bearerToken() === ''
            || !$identity instanceof McpOAuthUser || !$token instanceof AccessToken) {
            return response()->json(['error' => 'unauthorized'], 401)
                ->header('WWW-Authenticate', 'Bearer resource_metadata="'.self::METADATA.'", scope="'.implode(' ', self::SCOPES).'"')
                ->header('Cache-Control', 'no-store');
        }
        foreach (self::SCOPES as $scope) {
            abort_unless($identity->tokenCan($scope), 403);
        }
        abort_if($identity->tokenCan('*') || $identity->tokenCan('mcp:write'), 403);
        $id = $token->oauth_access_token_id;
        $client = $token->oauth_client_id;
        abort_unless(is_string($id) && $id !== '' && is_string($client)
            && hash_equals($binding['client'], $client), 403);

        return DB::transaction(function () use ($binding, $id, $client, $identity, $action): mixed {
            abort_unless(self::binding() === $binding && self::registered($binding, true), 403);
            $record = DB::table('oauth_access_tokens')->where('id', $id)
                ->where('client_id', $client)->where('user_id', (string) $identity->getAuthIdentifier())
                ->where('revoked', false)->where('expires_at', '>', now())
                ->lockForUpdate()->first(['id', 'scopes']);
            abort_unless($record !== null, 403);
            $scopes = json_decode($record->scopes ?? '[]', true);
            $audience = DB::table('mcp_oauth_token_audiences')->where('access_token_id', $id)
                ->where('client_id', $client)->where('user_id', $identity->getAuthIdentifier())
                ->where('resource', self::RESOURCE)->lockForUpdate()->first();
            abort_unless($audience !== null, 403);
            $actor = User::query()->lockForUpdate()->findOrFail($identity->getAuthIdentifier());
            abort_unless(is_array($scopes) && self::permits($scopes, $actor), 403);
            return $action($actor, $id);
        });
    }
}
