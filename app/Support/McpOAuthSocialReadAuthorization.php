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

/** Dedicated, non-mutating social READ grant; never inherits draft WRITE authority. */
final class McpOAuthSocialReadAuthorization
{
    public const SCOPE = 'mcp:social-read';
    public const ACTOR_ATTRIBUTE = 'mcp.oauth.social_read_actor';

    public static function enabled(): bool
    {
        if (!EnsureMcpOAuthStagingEnabled::enabled()) {
            return false;
        }
        if (app()->environment('production')) {
            $admin = config('mcp.oauth_social_read_production_admin_id', '');
            return config('mcp.oauth_social_read_production_accepted', false) === true
                && config('mcp.oauth_social_read_production_enabled', false) === true
                && config('mcp.oauth_social_read_rehearsal', false) === false
                && is_string($admin) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $admin) === 1;
        }
        return app()->environment(['local', 'testing', 'staging'])
            && config('mcp.oauth_social_read_rehearsal', false) === true;
    }

    public static function exactScopes(array $scopes): bool
    {
        return array_is_list($scopes) && count($scopes) === 2
            && in_array('mcp:read', $scopes, true)
            && in_array(self::SCOPE, $scopes, true);
    }

    public static function eligible(?User $actor): bool
    {
        return self::enabled() && $actor !== null && $actor->isActiveAccount()
            && AdminAccess::can($actor, 'social-publishing') && $actor->hasVerifiedEmail()
            && $actor->two_factor_confirmed_at !== null && $actor->hasEnabledTwoFactorAuthentication()
            && (!app()->environment('production')
                || (string) $actor->getAuthIdentifier() === config('mcp.oauth_social_read_production_admin_id', ''));
    }

    public static function permits(array $scopes, ?User $actor): bool
    {
        return self::exactScopes($scopes) && self::eligible($actor);
    }

    /** Hold live OAuth and account records through the private READ and audit. */
    public static function authorized(Request $request, Closure $action): mixed
    {
        abort_unless(self::enabled(), 403);
        abort_unless($request === app('request') && is_string($request->bearerToken())
            && $request->bearerToken() !== '', 401);
        $identity = Auth::guard('mcp_oauth')->user();
        $token = $identity?->currentAccessToken();
        abort_unless($identity instanceof McpOAuthUser && $token instanceof AccessToken
            && $identity->tokenCan('mcp:read') && $identity->tokenCan(self::SCOPE)
            && !$identity->tokenCan('*') && !$identity->tokenCan('mcp:write'), 403);
        $draft = $identity->tokenCan(McpOAuthSocialDraftAuthorization::SCOPE);
        abort_if($draft && !McpOAuthSocialDraftAuthorization::enabled(), 403);
        $media = $identity->tokenCan(McpOAuthSocialMediaAuthorization::SCOPE);
        abort_if($media && (!$draft || !McpOAuthSocialMediaAuthorization::enabled()), 403);
        $schedule = $identity->tokenCan(McpOAuthSocialScheduleAuthorization::SCOPE);
        abort_if($schedule && (!$media || !McpOAuthSocialScheduleAuthorization::enabled()), 403);
        $id = $token->oauth_access_token_id;
        $client = $token->oauth_client_id;
        $configured = config('mcp.oauth_client_id');
        $resource = config('mcp.oauth_resource');
        abort_unless(is_string($id) && $id !== '' && is_string($client)
            && is_string($configured) && $configured !== '' && hash_equals($configured, $client)
            && $resource === 'https://learncambodia.com/api/mcp/oauth', 403);

        return DB::transaction(function () use ($identity, $id, $client, $resource, $action, $draft, $media, $schedule): mixed {
            $registered = Passport::client()->newQuery()->lockForUpdate()->find($client);
            abort_unless($registered !== null && !$registered->revoked && !$registered->firstParty()
                && $registered->getRawOriginal('secret') === null
                && $registered->hasGrantType('authorization_code')
                && in_array($registered->provider, [null, 'mcp_oauth_users'], true)
                && $registered->redirect_uris === [config('mcp.oauth_redirect_uri')], 403);

            $record = DB::table('oauth_access_tokens')->where('id', $id)
                ->where('client_id', $client)->where('user_id', (string) $identity->getAuthIdentifier())
                ->where('revoked', false)->where('expires_at', '>', now())
                ->lockForUpdate()->first(['id', 'scopes']);
            abort_unless($record !== null, 403);
            $scopes = json_decode($record->scopes ?? '[]', true);
            abort_unless(is_array($scopes) && ($schedule ? McpOAuthSocialScheduleAuthorization::exactScopes($scopes)
                : ($media ? McpOAuthSocialMediaAuthorization::exactScopes($scopes)
                    : ($draft ? McpOAuthSocialDraftAuthorization::exactScopes($scopes) : self::exactScopes($scopes)))), 403);
            $binding = DB::table('mcp_oauth_token_audiences')->where('access_token_id', $id)
                ->where('client_id', $client)->where('user_id', $identity->getAuthIdentifier())
                ->where('resource', $resource)->lockForUpdate()->first();
            abort_unless($binding !== null, 403);
            $actor = User::query()->lockForUpdate()->findOrFail($identity->getAuthIdentifier());
            abort_unless(self::eligible($actor), 403);
            abort_if($draft && !McpOAuthSocialDraftAuthorization::eligible($actor), 403);
            abort_if($media && !McpOAuthSocialMediaAuthorization::eligible($actor), 403);
            abort_if($schedule && !McpOAuthSocialScheduleAuthorization::eligible($actor), 403);
            return $action($actor, $scopes);
        });
    }
}
