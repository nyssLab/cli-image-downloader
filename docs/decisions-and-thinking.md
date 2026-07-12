# Design Decisions and Thinking Process

A demo video of the tool can be found [here](https://www.youtube.com/watch?v=owv-qqnzz-c).

## Architecture

![class-relationships](class-relationships.png)


#### Parse Phase (top):

- `DownloadImagesCommand` calls `UrlParser` to parse file content
- `UrlParser` returns a `ParsedUrlResult` (holds valid + invalid URLs)

#### Two paths from the command:

- Sync path (left arrow): `DownloadImagesCommand` calls `ImageDownloaderService` directly with`download(url)`, gets a `DownloadResult` back
- Async path (right arrow): `DownloadImagesCommand` dispatches via `Bus::batch`, which creates `DownloadImageJob` instances

#### Download Phase (bottom):

- `DownloadImageJob` receives `ImageDownloaderService` via container injection in its handle() method
- `ImageDownloaderService` returns a `DownloadResult` (success or failure)
- The dashed arrow shows the job also reads the result to decide whether to log success or throw an exception

#### Colors mean:

- Blue = Command (entry point)
- Green/Red = Services (do the work)
- Green/Orange = DTOs (data carriers)
- Purple = Job (queued wrapper)
- Gray = Bus (dispatch mechanism)


## Two Modes: Sync and Async

- Sync mode (`--sync` flag) downloads images one at a time in the current process.
- Async mode (default) dispatches jobs to a Redis queue and exits instantly.

## Why Bus::batch Instead of Individual Dispatch

- `Bus::batch()` groups jobs together with a metadata record in the `job_batches` table.
  - This provides you with a completion callback and batch-level progress tracking (i.e., how many of the 500 jobs are completed).
- The downloads may be completed using individual `dispatch()` operations, but there would be no way to monitor overall progress or determine when the batch was complete.

## Why Http::sink for Downloads

The `sink()` method streams the HTTP response directly to a file on disk instead of loading the entire image into memory first.

## Config-Driven Settings

With environment variable fallbacks, all settings (storage disk, path, timeout, retry count, and backoff schedule) are taken from `config/image-downloader.php`.

## What I Would Add Next

- **Laravel Horizon** for a dashboard to track job throughput and queue health
- **Progress bar** in sync mode utilizing the included `SymfonOutput` progress bar component in Laravel
- To confirm that downloaded files are real images rather than HTML error pages, use **image validation**.
- Support for **S3 storage**, which just needs a `.env` change. Because of the configuration-driven design
- Using the `->then()` batch callback, a **webhook or notification** is sent when a batch is finished.
