<?php

namespace App\Dto\ImageDownload;

use Illuminate\Support\Collection;

final readonly class ParsedUrlResult
{
    public function __construct(
        public Collection $validUrls,
        public Collection $invalidUrls,
    ) {}

    /**
     * Returns true when at least one valid URL was parsed.
     */
    public function hasValidUrls(): bool
    {
        return $this->validUrls->isNotEmpty();
    }

    /**
     * Returns true if any of the URLs failed validation.
     */
    public function hasInvalidUrls(): bool
    {
        return $this->invalidUrls->isNotEmpty();
    }

    /**
     * Returns the combined count of valid/invalid URLs.
     */
    public function totalUrls(): int
    {
        return $this->validUrls->count() + $this->invalidUrls->count();
    }
}
