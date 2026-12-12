<?php

namespace App\Support;

use App\Models\User;

/** Separate scheduling consent; each batch additionally requires password-confirmed browser approval. */
final class McpOAuthSocialScheduleAuthorization
{
    public const SCOPE = 'mcp:social-schedule';
    public const ACTOR_ATTRIBUTE = 'mcp.oauth.social_schedule_actor';

    public static function enabled(): bool
    {
        if (!McpOAuthSocialMediaAuthorization::enabled()) {
            return false;
        }
        if (app()->environment('production')) {
            $admin = config('mcp.oauth_social_schedule_production_admin_id', '');
            return config('mcp.oauth_social_schedule_production_accepted', false) === true
                && config('mcp.oauth_social_schedule_production_enabled', false) === true
                && config('mcp.oauth_social_schedule_rehearsal', false) === false
                && is_string($admin) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $admin) === 1;
        }
        return app()->environment(['local', 'testing', 'staging'])
            && config('mcp.oauth_social_schedule_rehearsal', false) === true;
    }

    public static function exactScopes(array $scopes): bool
    {
        return array_is_list($scopes) && count($scopes) === 5
            && in_array('mcp:read', $scopes, true)
            && in_array(McpOAuthSocialReadAuthorization::SCOPE, $scopes, true)
            && in_array(McpOAuthSocialDraftAuthorization::SCOPE, $scopes, true)
            && in_array(McpOAuthSocialMediaAuthorization::SCOPE, $scopes, true)
            && in_array(self::SCOPE, $scopes, true);
    }

    public static function eligible(?User $actor): bool
    {
        return self::enabled() && McpOAuthSocialMediaAuthorization::eligible($actor)
            && (!app()->environment('production')
                || (string) $actor->getAuthIdentifier() === config('mcp.oauth_social_schedule_production_admin_id', ''));
    }

    public static function permits(array $scopes, ?User $actor): bool
    {
        return self::exactScopes($scopes) && self::eligible($actor);
    }
}
