<?php

use App\Http\Livewire\ResponsiveImagesTool;

// Livewire merges its own defaults for every other key; this block must stay complete.
return [
    'temporary_file_upload' => [
        // Pinned to local. With null, temporary uploads follow FILESYSTEM_DRIVER: prod sets it to
        // "spaces", a disk this app doesn't define, so uploads failed; and on a real bucket disk
        // Livewire hands out presigned URLs that skip the throttle and rules below.
        'disk' => 'local',
        // The responsive images page is public, so temporary uploads get the same image rules as the
        // component, plus a tighter throttle than Livewire's default of 60 a minute.
        'rules' => ResponsiveImagesTool::IMAGE_RULES,
        'directory' => null,
        'middleware' => 'throttle:10,1',
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5,
    ],
];
