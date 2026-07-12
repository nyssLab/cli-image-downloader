<?php

namespace App\Services\ImageDownload;

use App\Dto\ImageDownload\ParsedUrlResult;

final class UrlParser
{
    /**
     * Divides whitespace-delimited content into valid and invalid collections of URLs.
     */
    public function parse(string $content): ParsedUrlResult
    {
        if (trim($content) === '') {
            return new ParsedUrlResult(collect(), collect());
        }

        $rawUrls = preg_split('/\s+/', trim($content)) ?: [];
        $rawUrls = array_filter($rawUrls, fn (string $url) => $url !== '');

        $validUrls = collect();
        $invalidUrls = collect();

        foreach ($rawUrls as $url) {
            if ($this->isValidUrl($url)) {
                $validUrls->push($url);
            } else {
                $invalidUrls->push($url);
            }
        }

        return new ParsedUrlResult($validUrls, $invalidUrls);
    }

    /**
     * Returns true only for URLs with a valid format and have an http/https scheme.
     */
    private function isValidUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return \in_array($scheme, ['http', 'https'], true);
    }
}
