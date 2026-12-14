<?php

// Shared configuration for the disposable, signed HTTP contention fixture.
final class IndependentSocialContentionFixture
{
    public const DATABASE = 'mcp_smm7d5c_qa';
    public const LEGACY = 'https://learncambodia.com/api/mcp/oauth';
    public const LEGACY_CALLBACK = 'https://chatgpt.com/connector_platform_oauth_redirect';
    public const SOCIAL_CALLBACK = 'https://chatgpt.com/connector/oauth/social_contention_fixture';
    public const PATH = '/api/mcp/social-oauth';

    public static function guard(): void
    {
        if (PHP_SAPI !== 'cli' || getenv('CI') !== 'true' || getenv('APP_ENV') !== 'testing'
            || getenv('MCP_SMM7D5C_CONCURRENCY') !== '1' || getenv('DB_CONNECTION') !== 'mysql'
            || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_DATABASE') !== self::DATABASE
            || getenv('DB_USERNAME') !== 'smm7d5c_qa' || getenv('DB_URL') !== '') {
            throw new RuntimeException('Disposable CI environment required.');
        }
    }

    public static function databaseGuard(): void
    {
        if (!app()->environment('testing') || config('database.default') !== 'mysql'
            || config('database.connections.mysql.host') !== '127.0.0.1'
            || config('database.connections.mysql.username') !== 'smm7d5c_qa'
            || config('database.connections.mysql.url')
            || \Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== self::DATABASE) {
            throw new RuntimeException('Effective MySQL fixture isolation failed.');
        }
    }

    public static function configure(string $legacy, string $social): void
    {
        config()->set([
            'mcp.gateway_enabled'=>true, 'mcp.oauth_provider_staging_enabled'=>true,
            'mcp.oauth_ready'=>true, 'mcp.oauth_provider_accepted'=>true,
            'mcp.oauth_discovery_enabled'=>true, 'mcp.remote_writes_enabled'=>false,
            'mcp.oauth_resource'=>self::LEGACY, 'mcp.oauth_redirect_uri'=>self::LEGACY_CALLBACK,
            'mcp.oauth_client_id'=>$legacy, 'mcp-social-oauth.client_id'=>$social,
            'mcp-social-oauth.redirect_uri'=>self::SOCIAL_CALLBACK,
            'mcp-social-oauth.rehearsal'=>true, 'mcp-social-oauth.dispatcher_rehearsal'=>true,
            'mcp.oauth_draft_writes_accepted'=>true, 'mcp.oauth_draft_writes_enabled'=>true,
            'mcp.oauth_draft_scope_issuance_enabled'=>true,
            'mcp.oauth_native_course_builder_rehearsal'=>true, 'mcp.oauth_draft_media_rehearsal'=>true,
            'mcp.oauth_curriculum_edit_rehearsal'=>true, 'mcp.oauth_assessment_rehearsal'=>true,
            'mcp.oauth_assessment_media_rehearsal'=>true, 'mcp.oauth_assessment_advanced_rehearsal'=>true,
            'mcp.oauth_assessment_audio_rehearsal'=>true, 'mcp.oauth_assessment_guest_rehearsal'=>true,
            'guest-assessment.rehearsal'=>true,
            'filesystems.managed'=>'local','filesystems.disks.local.driver'=>'local',
            'mcp.oauth_social_read_rehearsal'=>true, 'mcp.oauth_social_draft_rehearsal'=>true,
            'mcp.oauth_social_media_rehearsal'=>true, 'mcp.oauth_social_schedule_rehearsal'=>true,
            'social-publishing.enabled'=>true, 'social-publishing.scheduler_enabled'=>true,
            'social-publishing.timezone'=>'Asia/Phnom_Penh',
        ]);
        \Laravel\Passport\Passport::tokensCan(\App\Support\McpOAuthDraftScopePolicy::scopes());
        \Illuminate\Support\Facades\Http::fake();
        \Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout=12');
    }
}
