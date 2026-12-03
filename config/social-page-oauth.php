<?php

return [
    'enabled' => env('SOCIAL_PAGE_OAUTH_ENABLED', false),
    'facebook' => [
        'client_id' => env('SOCIAL_PAGE_FACEBOOK_CLIENT_ID'),
        'client_secret' => env('SOCIAL_PAGE_FACEBOOK_CLIENT_SECRET'),
        'redirect_uri' => env('SOCIAL_PAGE_FACEBOOK_REDIRECT_URI'),
    ],
    'linkedin' => [
        'client_id' => env('SOCIAL_PAGE_LINKEDIN_CLIENT_ID'),
        'client_secret' => env('SOCIAL_PAGE_LINKEDIN_CLIENT_SECRET'),
        'redirect_uri' => env('SOCIAL_PAGE_LINKEDIN_REDIRECT_URI'),
    ],
];
