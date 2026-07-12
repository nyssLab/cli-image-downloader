<?php

use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

describe('end-to-end sync mode', function () {
    it('downloads all images from a valid file and stores them on disk', function () {
        $file = fixturePath('sample_urls.txt');

        Http::fake([
            'hello.org/image1.jpg' => Http::response(fakeImageData('jpg1'), 200, ['Content-Type' => 'image/jpeg']),
            'hello.org/image2.png' => Http::response(fakeImageData('png2'), 200, ['Content-Type' => 'image/png']),
            'hello.org/image3.gif' => Http::response(fakeImageData('gif3'), 200, ['Content-Type' => 'image/gif']),
            'hello.org/image4.webp' => Http::response(fakeImageData('webp4'), 200, ['Content-Type' => 'image/webp']),
            'hello.org/image5.jpeg' => Http::response(fakeImageData('jpeg5'), 200, ['Content-Type' => 'image/jpeg']),
            'hello.org/*' => Http::response(fakeImageData('generic'), 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->assertSuccessful();

        Storage::disk('local')->assertExists('images/image1.jpg');
        Storage::disk('local')->assertExists('images/image2.png');
        Storage::disk('local')->assertExists('images/image3.gif');
        Storage::disk('local')->assertExists('images/image4.webp');
        Storage::disk('local')->assertExists('images/image5.jpeg');
    });

    it('downloads from file with mixed separators (spaces, tabs, newlines)', function () {
        $content = "https://hello.org/tab1.jpg\t\thttps://hello.org/tab2.png\nhttps://hello.org/space1.gif https://hello.org/space2.webp";
        $file = writeTempFile($content);

        Http::fake([
            'hello.org/*' => Http::response(fakeImageData(), 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('Summary: 4 downloaded, 0 failed.')
            ->assertSuccessful();

        Storage::disk('local')->assertExists('images/tab1.jpg');
        Storage::disk('local')->assertExists('images/tab2.png');
        Storage::disk('local')->assertExists('images/space1.gif');
        Storage::disk('local')->assertExists('images/space2.webp');
    });

    it('continues downloading remaining images after one fails', function () {
        $file = writeTempFile(
            'https://hello.org/good1.jpg https://hello.org/bad.jpg https://hello.org/good2.png'
        );

        Http::fake([
            'hello.org/good1.jpg' => Http::response(fakeImageData(), 200),
            'hello.org/bad.jpg' => Http::response('Internal Server Error', 500),
            'hello.org/good2.png' => Http::response(fakeImageData(), 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('Summary: 2 downloaded, 1 failed.')
            ->assertFailed();

        Storage::disk('local')->assertExists('images/good1.jpg');
        Storage::disk('local')->assertExists('images/good2.png');
        Storage::disk('local')->assertMissing('images/bad.jpg');
    });

    it('stores downloaded images in the configured path subdirectory', function () {
        $file = writeTempFile('https://hello.org/image.jpg');

        Http::fake([
            'hello.org/image.jpg' => Http::response(fakeImageData(), 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->assertSuccessful();

        $files = Storage::disk('local')->allFiles('images');
        expect($files)->toHaveCount(1);
        expect($files[0])->toStartWith('images/');
    });
});

describe('end-to-end async mode', function () {
    it('dispatches a batch with the correct number of jobs from a fixture file', function () {
        $file = fixturePath('sample_urls.txt');

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        Bus::assertBatched(function (PendingBatch $batch) {
            return $batch->jobs->count() === 9
                && $batch->name === 'Image Downloads'
                && $batch->queue() === 'image-downloads';
        });
    });

    it('dispatches only valid URLs as DownloadImageJob instances', function () {
        $file = fixturePath('sample_urls.txt');

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        Bus::assertBatched(function (PendingBatch $batch) {
            $validJobUrls = $batch->jobs->map(fn ($job) => $job->url)->toArray();

            return collect($validJobUrls)->doesntContain('not-a-valid-url')
                && collect($validJobUrls)->doesntContain('javascript:alert(1)')
                && collect($validJobUrls)->doesntContain('ftp://files.hello.org/file.zip');
        });
    });

    it('does not make any HTTP requests in async mode', function () {
        $file = fixturePath('sample_urls.txt');

        Http::fake();
        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        Http::assertNothingSent();
    });

    it('does not store any files in async mode without a running worker', function () {
        $file = fixturePath('sample_urls.txt');

        Http::fake();
        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        expect(Storage::disk('local')->allFiles('images'))->toBeEmpty();
    });
});

describe('edge cases with fixture files', function () {
    it('handles empty fixture file gracefully', function () {
        $file = fixturePath('empty.txt');

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('0 URL(s): 0 valid, 0 invalid')
            ->expectsOutputToContain('No valid URLs to download')
            ->assertSuccessful();

        expect(Storage::disk('local')->allFiles('images'))->toBeEmpty();
    });

    it('handles all-invalid fixture file gracefully', function () {
        $file = fixturePath('all_invalid.txt');

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('6 URL(s): 0 valid, 6 invalid')
            ->expectsOutputToContain('No valid URLs to download')
            ->assertSuccessful();

        expect(Storage::disk('local')->allFiles('images'))->toBeEmpty();
    });

    it('handles single URL fixture file in sync mode', function () {
        $file = fixturePath('single_url.txt');

        Http::fake([
            'hello.org/*' => Http::response(fakeImageData(), 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('Summary: 1 downloaded, 0 failed.')
            ->assertSuccessful();

        Storage::disk('local')->assertExists('images/single-image.jpg');
    });

    it('handles single URL fixture file in async mode', function () {
        $file = fixturePath('single_url.txt');

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('Dispatched 1 download job(s)')
            ->assertSuccessful();

        Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->count() === 1);
    });
});

describe('large file handling', function () {
    it('processes 500 URLs from a large file in sync mode', function () {
        $urls = array_map(
            fn (int $i) => "https://hello.org/large-image-{$i}.jpg",
            range(1, 500),
        );
        $file = writeTempFile(implode(' ', $urls));

        Http::fake([
            'hello.org/*' => Http::response(fakeImageData(), 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('Summary: 500 downloaded, 0 failed.')
            ->assertSuccessful();

        $storedFiles = Storage::disk('local')->allFiles('images');
        expect($storedFiles)->toHaveCount(500);
    });

    it('dispatches 500 jobs as a batch in async mode', function () {
        $urls = array_map(
            fn (int $i) => "https://hello.org/large-image-{$i}.jpg",
            range(1, 500),
        );
        $file = writeTempFile(implode(' ', $urls));

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('Dispatched 500 download job(s)')
            ->assertSuccessful();

        Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->count() === 500);
    });
});

describe('full flow: parse → validate → download → store', function () {
    it('complete sync flow: invalid URLs filtered, valid URLs downloaded, files on disk', function () {
        $content = implode("\n", [
            'https://hello.org/photo1.jpg',
            'not-a-url',
            'https://hello.org/photo2.png',
            'javascript:alert(1)',
            'https://hello.org/photo3.gif',
        ]);
        $file = writeTempFile($content);

        Http::fake([
            'hello.org/photo1.jpg' => Http::response(fakeImageData('p1'), 200),
            'hello.org/photo2.png' => Http::response(fakeImageData('p2'), 200),
            'hello.org/photo3.gif' => Http::response(fakeImageData('p3'), 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('5 URL(s): 3 valid, 2 invalid')
            ->expectsOutputToContain('not-a-url')
            ->expectsOutputToContain('javascript:alert(1)')
            ->expectsOutputToContain('Summary: 3 downloaded, 0 failed.')
            ->assertSuccessful();

        Storage::disk('local')->assertExists('images/photo1.jpg');
        Storage::disk('local')->assertExists('images/photo2.png');
        Storage::disk('local')->assertExists('images/photo3.gif');
        Storage::disk('local')->assertMissing('images/not-a-url');
    });

    it('complete async flow: invalid URLs filtered, valid URLs dispatched as batch', function () {
        $content = implode("\n", [
            'https://hello.org/photo1.jpg',
            'not-a-url',
            'https://hello.org/photo2.png',
        ]);
        $file = writeTempFile($content);

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('3 URL(s): 2 valid, 1 invalid')
            ->expectsOutputToContain('not-a-url')
            ->expectsOutputToContain('Dispatched 2 download job(s)')
            ->assertSuccessful();

        Bus::assertBatched(function (PendingBatch $batch) {
            $jobUrls = $batch->jobs->map(fn ($job) => $job->url)->sort()->values()->toArray();

            return $jobUrls === [
                'https://hello.org/photo1.jpg',
                'https://hello.org/photo2.png',
            ];
        });
    });
});

/**
 * Helper: Get the path to a test fixture file.
 */
function fixturePath(string $filename): string
{
    return base_path("tests/fixtures/{$filename}");
}
