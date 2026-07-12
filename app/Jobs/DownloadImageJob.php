<?php

namespace App\Jobs;

use App\Services\ImageDownload\ImageDownloaderService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;

#[Tries(3)]
#[Backoff([5, 15, 30])]
final class DownloadImageJob implements ShouldQueue
{
    use Batchable, Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public readonly string $url,
    ) {}

    /**
     * Execute the job.
     *
     * Assigns ImageDownloaderService to handle the download itself.
     * In order for the queue worker to manage retries in accordance
     * with the backoff schedule, an exception is thrown if the download fails.
     */
    public function handle(ImageDownloaderService $downloader): void
    {
        $result = $downloader->download($this->url);

        if (! $result->success) {
            Log::warning('Image download failed', [
                'url' => $this->url,
                'error' => $result->error,
            ]);

            throw new \RuntimeException("Failed to download image: {$result->error}");
        }

        Log::info('Image downloaded successfully', [
            'url' => $this->url,
            'path' => $result->filePath,
        ]);
    }
}
