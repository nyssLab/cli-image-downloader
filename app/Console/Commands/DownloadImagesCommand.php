<?php

namespace App\Console\Commands;

use App\Jobs\DownloadImageJob;
use App\Services\ImageDownload\ImageDownloaderService;
use App\Services\ImageDownload\UrlParser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;

#[Signature('images:download {file : Path to a text file containing image URLs} {--sync : Download synchronously without queue} {--disk= : Override the storage disk}')]
#[Description('Download images from a list of whitespace-separated URLs in a text file')]
final class DownloadImagesCommand extends Command
{
    public function handle(UrlParser $parser, ImageDownloaderService $downloader): int
    {
        $file = $this->argument('file');

        if (! $this->fileExists($file) || ! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $content = file_get_contents($file);
        $result = $parser->parse($content);

        $this->info("Found {$result->totalUrls()} URL(s): {$result->validUrls->count()} valid, {$result->invalidUrls->count()} invalid.");

        $this->reportInvalidUrls($result->invalidUrls);

        if (! $result->hasValidUrls()) {
            $this->warn('No valid URLs to download.');

            return self::SUCCESS;
        }

        if ($this->option('sync')) {
            return $this->downloadSync($result->validUrls, $downloader);
        }

        return $this->downloadAsync($result->validUrls);
    }

    private function downloadSync(Collection $urls, ImageDownloaderService $downloader): int
    {
        $success = 0;
        $failed = 0;
        $results = collect();

        foreach ($urls as $url) {
            $this->line("Downloading: {$url}");

            $result = $downloader->download($url);
            $results->push($result);

            if ($result->success) {
                $this->info("  ✓ Saved to: {$result->filePath}");
                $success++;
            } else {
                $this->error("  ✗ Failed: {$result->error}");
                $failed++;
            }
        }

        $this->newLine();
        $this->info("Summary: {$success} downloaded, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function downloadAsync(Collection $urls): int
    {
        $jobs = $urls->map(fn (string $url) => new DownloadImageJob($url))->toArray();

        $batch = Bus::batch($jobs)
            ->onQueue('image-downloads')
            ->name('Image Downloads')
            ->dispatch();

        $this->info("Dispatched {$urls->count()} download job(s) to the queue.");
        $this->info("Batch ID: {$batch->id}");

        return self::SUCCESS;
    }

    private function fileExists(string $file): bool
    {
        return file_exists($file) && is_readable($file);
    }

    private function reportInvalidUrls(Collection $invalidUrls): void
    {
        if ($invalidUrls->isEmpty()) {
            return;
        }

        $this->warn("Skipping {$invalidUrls->count()} invalid URL(s):");
        $invalidUrls->each(fn (string $url) => $this->line("  - {$url}"));
    }
}
