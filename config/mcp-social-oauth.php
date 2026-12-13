<?php

return [
    // Independent client is fail-closed. No client is registered by this file.
    'rehearsal' => (bool) env('MCP_INDEPENDENT_SOCIAL_OAUTH_REHEARSAL', false),
    'production_accepted' => (bool) env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ACCEPTED', false),
    'production_enabled' => (bool) env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ENABLED', false),
    'production_admin_id' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ADMIN_ID', ''),
    'client_id' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_CLIENT_ID', ''),
    'redirect_uri' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_REDIRECT_URI', ''),
];
