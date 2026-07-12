<?php

return [
    'disk' => env('IMAGE_DOWNLOAD_DISK', 'local'),
    'path' => env('IMAGE_DOWNLOAD_PATH', 'images'),
    'timeout' => env('IMAGE_DOWNLOAD_TIMEOUT', 30),
    'tries' => env('IMAGE_DOWNLOAD_TRIES', 3),
    'backoff' => [5, 15, 30],
];
