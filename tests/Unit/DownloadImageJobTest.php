<?php

use App\Jobs\DownloadImageJob;
use App\Services\ImageDownload\ImageDownloaderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Log::spy();
});

describe('job construction', function () {
    it('stores the URL as a readonly property', function () {
        $job = new DownloadImageJob('https://hello.org/image.jpg');

        expect($job->url)->toBe('https://hello.org/image.jpg');
    });

    it('can be serialized and unserialized (queued)', function () {
        $job = new DownloadImageJob('https://hello.org/image.jpg');

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        expect($unserialized->url)->toBe('https://hello.org/image.jpg');
    });
});

describe('successful job execution', function () {
    it('downloads the image via the downloader service', function () {
        Http::fake([
            'hello.org/image.jpg' => Http::response("\xFF\xD8\xFF\xE0fake-jpeg-data", 200),
        ]);

        $service = new ImageDownloaderService('local', 'images', 5);
        $job = new DownloadImageJob('https://hello.org/image.jpg');

        $job->handle($service);

        Storage::disk('local')->assertExists('images/image.jpg');
    });

    it('logs a success message on completion', function () {
        Http::fake([
            'hello.org/image.jpg' => Http::response("\xFF\xD8\xFF\xE0fake-jpeg-data", 200),
        ]);

        $service = new ImageDownloaderService('local', 'images', 5);
        $job = new DownloadImageJob('https://hello.org/image.jpg');

        Log::shouldReceive('info')
            ->once()
            ->withArgs(function (string $message, array $context) {
                return $message === 'Image downloaded successfully'
                    && $context['url'] === 'https://hello.org/image.jpg'
                    && $context['path'] === 'images/image.jpg';
            });

        $job->handle($service);
    });
});

describe('failed job execution', function () {
    it('throws RuntimeException when download fails', function () {
        Http::fake([
            'hello.org/missing.jpg' => Http::response('Not Found', 404),
        ]);

        $service = new ImageDownloaderService('local', 'images', 5);
        $job = new DownloadImageJob('https://hello.org/missing.jpg');

        expect(fn () => $job->handle($service))
            ->toThrow(RuntimeException::class, 'Failed to download image: HTTP 404');
    });

    it('logs a warning when download fails', function () {
        Http::fake([
            'hello.org/missing.jpg' => Http::response('Not Found', 404),
        ]);

        $service = new ImageDownloaderService('local', 'images', 5);
        $job = new DownloadImageJob('https://hello.org/missing.jpg');

        try {
            $job->handle($service);
        } catch (RuntimeException $e) {
            // Expected — we just want to verify the log
        }

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context) {
                return $message === 'Image download failed'
                    && $context['url'] === 'https://hello.org/missing.jpg'
                    && $context['error'] === 'HTTP 404';
            });
    });

    it('does not store any file when download fails', function () {
        Http::fake([
            'hello.org/missing.jpg' => Http::response('Not Found', 404),
        ]);

        $service = new ImageDownloaderService('local', 'images', 5);
        $job = new DownloadImageJob('https://hello.org/missing.jpg');

        try {
            $job->handle($service);
        } catch (RuntimeException $e) {
            // Expected
        }

        $files = Storage::disk('local')->allFiles('images');
        expect($files)->toBeEmpty();
    });
});
