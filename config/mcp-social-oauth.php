<?php

return [
    // Independent client is fail-closed. No client is registered by this file.
    'rehearsal' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_REHEARSAL', false) === true,
    'production_accepted' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ACCEPTED', false) === true,
    'production_enabled' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ENABLED', false) === true,
    'production_admin_id' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_PRODUCTION_ADMIN_ID', ''),
    'client_id' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_CLIENT_ID', ''),
    'redirect_uri' => env('MCP_INDEPENDENT_SOCIAL_OAUTH_REDIRECT_URI', ''),

    // Identical exact callbacks require separate compatibility acceptance.
    'shared_callback_rehearsal' => env('MCP_INDEPENDENT_SOCIAL_SHARED_CALLBACK_REHEARSAL', false) === true,
    'shared_callback_production_accepted' => env('MCP_INDEPENDENT_SOCIAL_SHARED_CALLBACK_PRODUCTION_ACCEPTED', false) === true,

    // Business dispatch is independently accepted and activated.
    'dispatcher_rehearsal' => env('MCP_INDEPENDENT_SOCIAL_DISPATCHER_REHEARSAL', false) === true,
    'dispatcher_production_accepted' => env('MCP_INDEPENDENT_SOCIAL_DISPATCHER_PRODUCTION_ACCEPTED', false) === true,
    'dispatcher_production_enabled' => env('MCP_INDEPENDENT_SOCIAL_DISPATCHER_PRODUCTION_ENABLED', false) === true,
];
