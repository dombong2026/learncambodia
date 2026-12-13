<?php

return [
    // Independent client is fail-closed. No client is registered by this file.
    'rehearsal' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_REHEARSAL', false) === true,
    'production_accepted' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ACCEPTED', false) === true,
    'production_enabled' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ENABLED', false) === true,
    'production_admin_id' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ADMIN_ID', ''),
    'client_id' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_CLIENT_ID', ''),
    'redirect_uri' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_REDIRECT_URI', ''),
];
