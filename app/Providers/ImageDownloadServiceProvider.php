<?php

namespace App\Providers;

use App\Services\ImageDownload\ImageDownloaderService;
use Illuminate\Support\ServiceProvider;

class ImageDownloadServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ImageDownloaderService::class, function ($app) {
            $config = $app['config'];

            return new ImageDownloaderService(
                disk: $config->get('image-downloader.disk', 'local'),
                path: $config->get('image-downloader.path', 'images'),
                timeout: (int) $config->get('image-downloader.timeout', 30),
            );
        });
    }
}
