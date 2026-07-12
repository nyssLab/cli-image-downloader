<?php

namespace App\Services\ImageDownload;

use App\Dto\ImageDownload\DownloadResult;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

final class ImageDownloaderService
{
    public function __construct(
        private readonly string $disk,
        private readonly string $path,
        private readonly int $timeout,
    ) {}

    /**
     * Downloads an image from the given URL, stores it on disk, and returns the result.
     */
    public function download(string $url): DownloadResult
    {
        $tempFile = $this->createTempFile();

        try {
            $response = $this->fetchImage($url, $tempFile);

            if ($response->failed()) {
                return DownloadResult::failed($url, "HTTP {$response->status()}");
            }

            $filename = $this->resolveFilename($url);
            $storedPath = $this->storeFile($tempFile, $filename);

            return DownloadResult::success($url, $storedPath);
        } catch (\Exception $e) {
            return DownloadResult::failed($url, $e->getMessage());
        } finally {
            $this->cleanupTempFile($tempFile);
        }
    }

    /**
     * Creates a temporary file in the system temp directory and returns its path.
     */
    private function createTempFile(): string
    {
        return tempnam(sys_get_temp_dir(), 'img_download_');
    }

    /**
     * Streams the HTTP response body directly into the given temp file.
     */
    private function fetchImage(string $url, string $tempFile): Response
    {
        return Http::timeout($this->timeout)
            ->sink($tempFile)
            ->get($url);
    }

    /**
     * Extracts the filename from the URL path, falling back to a unique name if none is found.
     */
    private function resolveFilename(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        if ($path === null) {
            return uniqid('image_', true).'.jpg';
        }

        $basename = basename($path);

        if ($basename === '' || ! str_contains($basename, '.')) {
            return uniqid('image_', true).'.jpg';
        }

        return $basename;
    }

    /**
     * Persists the temp file to the configured disk and path, returning the stored file path.
     */
    private function storeFile(string $tempFile, string $filename): string
    {
        return Storage::disk($this->disk)
            ->putFileAs($this->path, $tempFile, $filename);
    }

    /**
     * Deletes the temp file if it still exists on disk.
     */
    private function cleanupTempFile(string $tempFile): void
    {
        if (file_exists($tempFile)) {
            unlink($tempFile);
        }
    }
}
