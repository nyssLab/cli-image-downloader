<?php

use App\Jobs\DownloadImageJob;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

describe('file validation', function () {
    it('fails when file does not exist', function () {
        $this->artisan('images:download', ['file' => '/nonexistent/file.txt'])
            ->expectsOutputToContain('File not found')
            ->assertFailed();
    });

    it('fails when file path is a directory', function () {
        $this->artisan('images:download', ['file' => storage_path()])
            ->expectsOutputToContain('File not found')
            ->assertFailed();
    });
});

describe('URL parsing and reporting', function () {
    it('reports valid and invalid URL counts', function () {
        $file = writeTempFile(
            'https://hello.org/image1.jpg not-a-url https://hello.org/image2.png'
        );

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('3 URL(s): 2 valid, 1 invalid')
            ->assertSuccessful();
    });

    it('lists invalid URLs in the output', function () {
        $file = writeTempFile('https://hello.org/image.jpg javascript:alert(1)');

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('Skipping 1 invalid URL(s):')
            ->expectsOutputToContain('javascript:alert(1)')
            ->assertSuccessful();
    });

    it('handles empty file gracefully', function () {
        $file = writeTempFile('');

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('0 URL(s): 0 valid, 0 invalid')
            ->expectsOutputToContain('No valid URLs to download')
            ->assertSuccessful();
    });

    it('handles file with only invalid URLs', function () {
        $file = writeTempFile('not-a-url javascript:alert(1) ftp://files.hello.org/f.zip');

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('3 URL(s): 0 valid, 3 invalid')
            ->expectsOutputToContain('No valid URLs to download')
            ->assertSuccessful();
    });
});

describe('synchronous mode (--sync)', function () {
    it('downloads images sequentially in sync mode', function () {
        $file = writeTempFile(
            "https://hello.org/image1.jpg\nhttps://hello.org/image2.png"
        );

        Http::fake([
            'hello.org/image1.jpg' => Http::response("\xFF\xD8\xFF\xE0fake-jpeg-1", 200),
            'hello.org/image2.png' => Http::response("\x89PNGfake-png-2", 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('Downloading: https://hello.org/image1.jpg')
            ->expectsOutputToContain('Downloading: https://hello.org/image2.png')
            ->expectsOutputToContain('Summary: 2 downloaded, 0 failed.')
            ->assertSuccessful();

        Storage::disk('local')->assertExists('images/image1.jpg');
        Storage::disk('local')->assertExists('images/image2.png');
    });

    it('reports failures in sync mode without stopping', function () {
        $file = writeTempFile(
            'https://hello.org/ok.jpg https://hello.org/missing.jpg'
        );

        Http::fake([
            'hello.org/ok.jpg' => Http::response("\xFF\xD8\xFF\xE0fake-jpeg", 200),
            'hello.org/missing.jpg' => Http::response('Not Found', 404),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('Summary: 1 downloaded, 1 failed.')
            ->assertFailed();
    });

    it('handles a single URL in sync mode', function () {
        $file = writeTempFile('https://hello.org/single.jpg');

        Http::fake([
            'hello.org/single.jpg' => Http::response("\xFF\xD8\xFF\xE0fake-jpeg", 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('Summary: 1 downloaded, 0 failed.')
            ->assertSuccessful();

        Storage::disk('local')->assertExists('images/single.jpg');
    });
});

describe('asynchronous mode (default)', function () {
    it('dispatches jobs to the queue as a batch', function () {
        $file = writeTempFile(
            'https://hello.org/img1.jpg https://hello.org/img2.png https://hello.org/img3.gif'
        );

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->expectsOutputToContain('Dispatched 3 download job(s) to the queue.')
            ->assertSuccessful();

        Bus::assertBatched(function ($batch) {
            return $batch->jobs->count() === 3
                && $batch->name === 'Image Downloads';
        });
    });

    it('dispatches DownloadImageJob instances with correct URLs', function () {
        $file = writeTempFile('https://hello.org/image.jpg');

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        Bus::assertBatched(function ($batch) {
            $job = $batch->jobs->first();

            return $job instanceof DownloadImageJob
                && $job->url === 'https://hello.org/image.jpg';
        });
    });

    it('uses image-downloads queue', function () {
        $file = writeTempFile('https://hello.org/image.jpg');

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        Bus::assertBatched(function ($batch) {
            return $batch->queue() === 'image-downloads';
        });
    });

    it('does not download images in async mode', function () {
        $file = writeTempFile('https://hello.org/image.jpg');

        Http::fake();

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        Http::assertNothingSent();

        $files = Storage::disk('local')->allFiles('images');
        expect($files)->toBeEmpty();
    });
});

describe('mixed valid and invalid URLs', function () {
    it('downloads valid URLs and skips invalid ones in sync mode', function () {
        $file = writeTempFile(
            "https://hello.org/good.jpg\nnot-a-url\nhttps://hello.org/also-good.png"
        );

        Http::fake([
            'hello.org/good.jpg' => Http::response("\xFF\xD8\xFF\xE0fake-jpeg-1", 200),
            'hello.org/also-good.png' => Http::response("\x89PNGfake-png-2", 200),
        ]);

        $this->artisan('images:download', ['file' => $file, '--sync' => true])
            ->expectsOutputToContain('3 URL(s): 2 valid, 1 invalid')
            ->expectsOutputToContain('Skipping 1 invalid URL(s):')
            ->expectsOutputToContain('not-a-url')
            ->expectsOutputToContain('Summary: 2 downloaded, 0 failed.')
            ->assertSuccessful();

        Storage::disk('local')->assertExists('images/good.jpg');
        Storage::disk('local')->assertExists('images/also-good.png');
    });

    it('dispatches only valid URLs in async mode', function () {
        $file = writeTempFile(
            'https://hello.org/good.jpg not-a-url https://hello.org/also-good.png'
        );

        Bus::fake();

        $this->artisan('images:download', ['file' => $file])
            ->assertSuccessful();

        Bus::assertBatched(function ($batch) {
            return $batch->jobs->count() === 2;
        });
    });
});
