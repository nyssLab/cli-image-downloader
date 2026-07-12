<?php

use App\Dto\ImageDownload\DownloadResult;
use App\Services\ImageDownload\ImageDownloaderService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->service = new ImageDownloaderService(
        disk: 'local',
        path: 'images',
        timeout: 5,
    );
});

describe('successful downloads', function () {
    it('downloads and stores an image successfully', function () {
        $fakeImageContent = fakeImageData();

        Http::fake([
            'hello.org/image.jpg' => Http::response($fakeImageContent, 200),
        ]);

        $result = $this->service->download('https://hello.org/image.jpg');

        expect($result->success)->toBeTrue();
        expect($result->url)->toBe('https://hello.org/image.jpg');
        expect($result->filePath)->toBe('images/image.jpg');
        expect($result->error)->toBeNull();

        Storage::disk('local')->assertExists('images/image.jpg');
    });

    it('preserves the original filename from the URL', function () {
        Http::fake([
            'cdn.hello.org/photos/vacation-2024.png' => Http::response(fakeImageData(), 200),
        ]);

        $result = $this->service->download('https://cdn.hello.org/photos/vacation-2024.png');

        expect($result->success)->toBeTrue();
        expect($result->filePath)->toBe('images/vacation-2024.png');
        Storage::disk('local')->assertExists('images/vacation-2024.png');
    });

    it('handles URLs with query strings by extracting the filename from the path', function () {
        Http::fake([
            'hello.org/image.jpg*' => Http::response(fakeImageData(), 200),
        ]);

        $result = $this->service->download('https://hello.org/image.jpg?width=800&height=600');

        expect($result->success)->toBeTrue();
        expect($result->filePath)->toBe('images/image.jpg');
        Storage::disk('local')->assertExists('images/image.jpg');
    });

    it('generates a unique filename when URL path has no extension', function () {
        Http::fake([
            'hello.org/no-extension' => Http::response(fakeImageData(), 200),
        ]);

        $result = $this->service->download('https://hello.org/no-extension');

        expect($result->success)->toBeTrue();
        expect($result->filePath)->toStartWith('images/image_');
        expect($result->filePath)->toEndWith('.jpg');
    });

    it('stores multiple different images to the same disk', function () {
        Http::fake([
            'hello.org/a.jpg' => Http::response(fakeImageData('a'), 200),
            'hello.org/b.png' => Http::response(fakeImageData('b'), 200),
        ]);

        $result1 = $this->service->download('https://hello.org/a.jpg');
        $result2 = $this->service->download('https://hello.org/b.png');

        expect($result1->success)->toBeTrue();
        expect($result2->success)->toBeTrue();
        Storage::disk('local')->assertExists('images/a.jpg');
        Storage::disk('local')->assertExists('images/b.png');
    });
});

describe('failed downloads', function () {
    it('returns failure result for HTTP 404', function () {
        Http::fake([
            'hello.org/missing.jpg' => Http::response('Not Found', 404),
        ]);

        $result = $this->service->download('https://hello.org/missing.jpg');

        expect($result->success)->toBeFalse();
        expect($result->url)->toBe('https://hello.org/missing.jpg');
        expect($result->error)->toBe('HTTP 404');
        expect($result->filePath)->toBeNull();
    });

    it('returns failure result for HTTP 500', function () {
        Http::fake([
            'hello.org/server-error.jpg' => Http::response('Server Error', 500),
        ]);

        $result = $this->service->download('https://hello.org/server-error.jpg');

        expect($result->success)->toBeFalse();
        expect($result->error)->toBe('HTTP 500');
    });

    it('returns failure result for HTTP 403 Forbidden', function () {
        Http::fake([
            'hello.org/forbidden.jpg' => Http::response('Forbidden', 403),
        ]);

        $result = $this->service->download('https://hello.org/forbidden.jpg');

        expect($result->success)->toBeFalse();
        expect($result->error)->toBe('HTTP 403');
    });

    it('returns failure result for connection exception', function () {
        Http::fake(function () {
            throw new ConnectionException('Could not resolve host');
        });

        $result = $this->service->download('https://nonexistent.hello.org/image.jpg');

        expect($result->success)->toBeFalse();
        expect($result->error)->toContain('Could not resolve host');
    });
});

describe('DownloadResult DTO', function () {
    it('success factory creates correct result', function () {
        $result = DownloadResult::success('https://hello.org/img.jpg', 'images/img.jpg');

        expect($result->success)->toBeTrue();
        expect($result->url)->toBe('https://hello.org/img.jpg');
        expect($result->filePath)->toBe('images/img.jpg');
        expect($result->error)->toBeNull();
    });

    it('failed factory creates correct result', function () {
        $result = DownloadResult::failed('https://hello.org/img.jpg', 'HTTP 500');

        expect($result->success)->toBeFalse();
        expect($result->url)->toBe('https://hello.org/img.jpg');
        expect($result->filePath)->toBeNull();
        expect($result->error)->toBe('HTTP 500');
    });
});

describe('temp file cleanup', function () {
    it('cleans up the temp file after a successful download', function () {
        Http::fake([
            'hello.org/image.jpg' => Http::response(fakeImageData(), 200),
        ]);

        $this->service->download('https://hello.org/image.jpg');

        $tempFiles = glob(sys_get_temp_dir().'/img_download_*');
        expect($tempFiles)->toBeEmpty();
    });

    it('cleans up the temp file after a failed download', function () {
        Http::fake([
            'hello.org/missing.jpg' => Http::response('Not Found', 404),
        ]);

        $this->service->download('https://hello.org/missing.jpg');

        $tempFiles = glob(sys_get_temp_dir().'/img_download_*');
        expect($tempFiles)->toBeEmpty();
    });
});
