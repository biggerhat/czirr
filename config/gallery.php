<?php

return [
    // Disk holding originals + thumbnails. "gallery" is the Backblaze B2 (S3-compatible) disk;
    // set GALLERY_DISK=local to keep files on the server (dev / tests).
    'disk' => env('GALLERY_DISK', 'gallery'),

    // Per-file cap in bytes (default 4 GB). Uploads go browser -> B2 directly, so PHP limits don't apply.
    'max_bytes' => (int) env('GALLERY_MAX_BYTES', 4 * 1024 * 1024 * 1024),

    // How long signed URLs live, and how many items a page of the grid loads.
    'url_hours' => 3,
    'per_page' => 60,

    'image_mimes' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif', 'image/avif'],
    'video_mimes' => ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v'],
];
