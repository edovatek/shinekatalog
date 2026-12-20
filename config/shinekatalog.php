<?php

return [
    'media_disk' => env('SHINEKATALOG_MEDIA_DISK', 'public'),
    'ffmpeg_binary' => env('SHINEKATALOG_FFMPEG_BINARY', 'ffmpeg'),
    'ffprobe_binary' => env('SHINEKATALOG_FFPROBE_BINARY', 'ffprobe'),
    'frontend_url' => env('SHINEKATALOG_FRONTEND_URL', 'http://localhost:5173'),
    'domain_target' => env('SHINEKATALOG_DOMAIN_TARGET', 'customers.shinekatalog.com'),
    'superadmin' => [
        'name' => env('SHINEKATALOG_SUPERADMIN_NAME'),
        'email' => env('SHINEKATALOG_SUPERADMIN_EMAIL'),
        'password' => env('SHINEKATALOG_SUPERADMIN_PASSWORD'),
    ],
];
