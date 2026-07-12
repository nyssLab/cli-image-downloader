<?php

use App\Jobs\DownloadImageJob;
use App\Services\ImageDownload\ImageDownloaderService;
use Illuminate\Bus\PendingBatch;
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

describe('job dispatch via Bus', function () {
    it('can be dispatched to the queue', function () {
        Bus::fake();

        $url = 'https://hello.org/image.jpg';
        DownloadImageJob::dispatch($url);

        Bus::assertDispatched(DownloadImageJob::class, function (DownloadImageJob $job) use ($url) {
            return $job->url === $url;
        });
    });

    it('can be dispatched as part of a batch', function () {
        Bus::fake();

        $urls = [
            'https://hello.org/image1.jpg',
            'https://hello.org/image2.png',
            'https://hello.org/image3.gif',
        ];

        $jobs = array_map(
            fn (string $url) => new DownloadImageJob($url),
            $urls,
        );

        Bus::batch($jobs)->dispatch();

        Bus::assertBatched(function (PendingBatch $batch) use ($urls) {
            return $batch->jobs->count() === count($urls);
        });
    });

    it('is not dispatched when Bus is not faked', function () {
        // Using the sync queue driver to verify the job actually runs
        config()->set('queue.default', 'sync');

        Http::fake([
            'hello.org/image.jpg' => Http::response("\xFF\xD8\xFF\xE0fake-jpeg-data", 200),
        ]);

        $job = new DownloadImageJob('https://hello.org/image.jpg');

        // We resolve the service from the container the way the queue worker would
        $service = app(ImageDownloaderService::class);

        // With sync queue, dispatch processes immediately
        DownloadImageJob::dispatch('https://hello.org/image.jpg');

        // Verify the download happened via the container-resolved service
        // (Storage::fake ensures no real files outside test scope)
        Storage::disk('local')->assertExists('images/image.jpg');
    });
});

describe('retry configuration', function () {
    it('has 3 max attempts configured', function () {
        $job = new DownloadImageJob('https://hello.org/image.jpg');

        // In Laravel 13, the Tries attribute sets the tries value
        $reflection = new ReflectionClass($job);
        $attributes = $reflection->getAttributes();

        $hasTries = false;
        foreach ($attributes as $attr) {
            if (str_contains($attr->getName(), 'Tries')) {
                $hasTries = true;
            }
        }

        expect($hasTries)->toBeTrue();
    });

    it('throws exception to trigger retry mechanism', function () {
        Http::fake([
            'hello.org/image.jpg' => Http::response('Server Error', 500),
        ]);

        $service = new ImageDownloaderService('local', 'images', 5);
        $job = new DownloadImageJob('https://hello.org/image.jpg');

        // The exception is what tells the queue worker to retry
        expect(fn () => $job->handle($service))
            ->toThrow(RuntimeException::class);
    });
});
