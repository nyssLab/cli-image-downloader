<?php

namespace App\Dto\ImageDownload;

final readonly class DownloadResult
{
    private function __construct(
        public string $url,
        public bool $success,
        public ?string $filePath = null,
        public ?string $error = null,
    ) {}

    public static function success(string $url, string $filePath): self
    {
        return new self(url: $url, success: true, filePath: $filePath, error: null);
    }

    public static function failed(string $url, string $error): self
    {
        return new self(url: $url, success: false, filePath: null, error: $error);
    }
}
