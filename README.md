# CLI Image Downloader (CID Tool)

A CLI tool for batch-downloading images from a plain text file of URLs. Built with Laravel 13, PHP 8.3+, Laravel Sail (Docker), Redis queues, and Pest PHP.

A demo video of the tool can be found [here](https://www.youtube.com/watch?v=owv-qqnzz-c).

## Requirements

- [Docker Desktop](https://www.docker.com/products/docker-desktop)
- Git

> Sail uses Docker to manage everything, so no local installation of PHP, Composer, MySQL, or Redis is necessary.

## Setup

```bash
# 1. Clone the repository
git clone git@github.com:getsafe-dev/backend-home-task-for-nyssLab.git
cd backend-home-task-for-nyssLab
git checkout Laravel-PHP-Solution

# 2. Install PHP dependencies (via Composer Docker image | no local PHP needed)
docker run --rm -v $(pwd):/opt -w /opt composer composer install

# 3. Copy environment file
cp .env.example .env

# 4. Start Sail containers (MySQL + Redis)
./vendor/bin/sail up -d

# 5. Generate application key
./vendor/bin/sail artisan key:generate

# 6. Run database migrations (creates jobs, failed_jobs, job_batches tables)
./vendor/bin/sail artisan migrate
```

## Usage

### Synchronous mode (immediate download)

```bash
./vendor/bin/sail artisan images:download demo_file.txt --sync
```

### Asynchronous mode (queued by default)

```bash
# Dispatch download jobs to the queue
./vendor/bin/sail artisan images:download demo_file.txt

# Process the queue in a separate terminal
./vendor/bin/sail artisan queue:work --queue=image-downloads
```

### Input file format

A plain text file with whitespace-separated image URLs:

```
https://example.com/image1.jpg https://example.com/image2.png
https://example.com/image3.gif

not-a-valid-url
https://example.com/image4.webp
```

Invalid URLs are immediately skipped and reported.

## Configuration

All settings are environment-driven via `config/image-downloader.php`:

| Key | Env Variable | Default | Description |
|-----|-------------|---------|-------------|
| `disk` | `IMAGE_DISK` | `local` | Storage disk for downloaded images |
| `path` | `IMAGE_PATH` | `images` | Subdirectory within the disk |
| `timeout` | `IMAGE_DOWNLOAD_TIMEOUT` | `30` | HTTP timeout in seconds |
| `tries` | `IMAGE_DOWNLOAD_TRIES` | `3` | Max retry attempts per job |
| `backoff` | — | `[5, 15, 30]` | Seconds between retries |

## Testing

```bash
# Run all tests
./vendor/bin/sail test

# Run a specific test file
./vendor/bin/sail test tests/Unit/UrlParserTest.php

# Run with coverage
./vendor/bin/sail test --coverage
```

## Architecture

```
┌──────────────────────────────────────────────────────┐
│                   Artisan Command                    │
│              images:download {file}                  │
│                  {--sync} {--disk=}                  │
└──────────┬───────────────────────────┬───────────────┘
           │ --sync                    │ async (default)
           ▼                           ▼
┌────────────────────────────┐    ┌─────────────────────────────────┐
│   ImageDownloaderService   │    │    DownloadImageJob             │
│                            │    │   (ShouldQueue)                 │
│  Http::sink() →            │    │   calls ImageDownloaderService  │
│  Storage::put()            │    │    in handle()                  │
└────────────────────────────┘    └─────────────────────────────────┘
           ▲                           ▲
           │                           │
┌──────────┴───────────────────────────┴──────────────┐
│                    UrlParser                        │
│  reads file → splits whitespace → validates URLs    │
│  returns ParsedUrlResult(validUrls, invalidUrls)    │
└─────────────────────────────────────────────────────┘
```

| Component | Responsibility                                                      |
|-----------|---------------------------------------------------------------------|
| `UrlParser` | Parse raw text, split by whitespace, validate URLs via `filter_var` |
| `ImageDownloaderService` | Download a single image via HTTP client + Storage facade            |
| `DownloadImageJob` | Queued wrapper: retryable, logged, dispatched via `Bus::batch()`    |
| `DownloadImagesCommand` | CLI entry point: orchestrates parse → validate → download/dispatch  |


## Total added/edited files

![project-structure](docs/project-structure.png)

## Design Decisions

See [`docs/decisions-and-thinking.md`](docs/decisions-and-thinking.md) for architecture decisions.

## Development

```bash
# Start containers
./vendor/bin/sail up -d

# Stop containers
./vendor/bin/sail stop

# Run tests
./vendor/bin/sail test
```

## License

MIT
