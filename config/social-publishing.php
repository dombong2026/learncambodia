<?php

return [
    'enabled' => env('SOCIAL_PUBLISHING_ENABLED', false),
    'linkedin_member_enabled' => env('SOCIAL_LINKEDIN_MEMBER_PUBLISHING_ENABLED', false),
    'linkedin_member_images_enabled' => env('SOCIAL_LINKEDIN_MEMBER_IMAGES_ENABLED', false),
    'linkedin_member_video_enabled' => env('SOCIAL_LINKEDIN_MEMBER_VIDEO_ENABLED', false),
    'scheduler_enabled' => env('SOCIAL_PUBLISHING_SCHEDULER_ENABLED', false),
    'timezone' => 'Asia/Phnom_Penh',
    'facebook_version' => env('SOCIAL_PUBLISHING_FACEBOOK_VERSION', 'v27.0'),
    'linkedin_version' => env('SOCIAL_PUBLISHING_LINKEDIN_VERSION', '202611'),
];
