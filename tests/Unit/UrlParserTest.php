<?php

use App\Services\ImageDownload\UrlParser;

describe('UrlParser', function () {
    beforeEach(function () {
        $this->parser = new UrlParser;
    });

    describe('valid URLs', function () {
        it('parses a single valid URL', function () {
            $result = $this->parser->parse('https://hello.org/image.jpg');

            expect($result->validUrls)->toHaveCount(1);
            expect($result->validUrls->first())->toBe('https://hello.org/image.jpg');
            expect($result->invalidUrls)->toBeEmpty();
        });

        it('parses multiple valid URLs separated by spaces', function () {
            $content = 'https://hello.org/img1.jpg https://hello.org/img2.png';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(2);
            expect($result->invalidUrls)->toBeEmpty();
        });

        it('parses URLs separated by newlines', function () {
            $content = "https://hello.org/img1.jpg\nhttps://hello.org/img2.png";
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(2);
        });

        it('parses URLs separated by multiple whitespace', function () {
            $content = "https://hello.org/img1.jpg   \t  https://hello.org/img2.png";
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(2);
        });

        it('handles URLs with query strings', function () {
            $content = 'https://hello.org/image.jpg?width=800&height=600&format=webp';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(1);
            expect($result->invalidUrls)->toBeEmpty();
        });

        it('handles URLs with fragments', function () {
            $content = 'https://hello.org/page#section';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(1);
            expect($result->invalidUrls)->toBeEmpty();
        });

        it('handles URLs with encoded characters', function () {
            $content = 'https://hello.org/photo%20with%20spaces.jpg';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(1);
            expect($result->invalidUrls)->toBeEmpty();
        });

        it('handles http URLs (not just https)', function () {
            $content = 'http://hello.org/image.jpg';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(1);
            expect($result->invalidUrls)->toBeEmpty();
        });
    });

    describe('invalid URLs', function () {
        it('filters out non-URL strings', function () {
            $content = 'not-a-valid-url';
            $result = $this->parser->parse($content);

            expect($result->invalidUrls)->toHaveCount(1);
            expect($result->invalidUrls->first())->toBe('not-a-valid-url');
            expect($result->validUrls)->toBeEmpty();
        });

        it('filters out javascript: URIs', function () {
            $content = 'javascript:alert(1)';
            $result = $this->parser->parse($content);

            expect($result->invalidUrls)->toHaveCount(1);
            expect($result->validUrls)->toBeEmpty();
        });

        it('filters out ftp:// URLs', function () {
            $content = 'ftp://files.hello.org/file.zip';
            $result = $this->parser->parse($content);

            expect($result->invalidUrls)->toHaveCount(1);
            expect($result->validUrls)->toBeEmpty();
        });

        it('filters out URLs without a scheme', function () {
            $content = '://missing-scheme';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toBeEmpty();
            expect($result->invalidUrls)->toHaveCount(1);
        });

        it('separates valid and invalid URLs in mixed content', function () {
            $content = 'https://hello.org/valid.jpg not-a-url https://hello.org/also-valid.png javascript:alert(1)';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(2);
            expect($result->invalidUrls)->toHaveCount(2);
            expect($result->invalidUrls->toArray())->toBe(['not-a-url', 'javascript:alert(1)']);
        });

        it('filters out "just-text" with no dots or scheme', function () {
            $content = 'just-text';
            $result = $this->parser->parse($content);

            expect($result->invalidUrls)->toHaveCount(1);
            expect($result->validUrls)->toBeEmpty();
        });
    });

    describe('edge cases', function () {
        it('handles empty string', function () {
            $result = $this->parser->parse('');

            expect($result->validUrls)->toBeEmpty();
            expect($result->invalidUrls)->toBeEmpty();
            expect($result->totalUrls())->toBe(0);
        });

        it('handles whitespace-only string', function () {
            $result = $this->parser->parse("   \t\n  ");

            expect($result->validUrls)->toBeEmpty();
            expect($result->invalidUrls)->toBeEmpty();
        });

        it('handles a large number of URLs', function () {
            $urls = array_map(
                fn (int $i) => "https://hello.org/image{$i}.jpg",
                range(1, 500),
            );
            $content = implode(' ', $urls);
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(500);
            expect($result->invalidUrls)->toBeEmpty();
        });

        it('handles URLs with trailing/leading whitespace', function () {
            $content = '   https://hello.org/image.jpg   ';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(1);
            expect($result->validUrls->first())->toBe('https://hello.org/image.jpg');
        });

        it('handles duplicate URLs (does not deduplicate)', function () {
            $content = 'https://hello.org/image.jpg https://hello.org/image.jpg';
            $result = $this->parser->parse($content);

            expect($result->validUrls)->toHaveCount(2);
        });
    });

    describe('ParsedUrlResult DTO methods', function () {
        it('hasValidUrls returns true when valid URLs exist', function () {
            $result = $this->parser->parse('https://hello.org/image.jpg');

            expect($result->hasValidUrls())->toBeTrue();
            expect($result->hasInvalidUrls())->toBeFalse();
        });

        it('hasInvalidUrls returns true when invalid URLs exist', function () {
            $result = $this->parser->parse('not-a-url');

            expect($result->hasInvalidUrls())->toBeTrue();
            expect($result->hasValidUrls())->toBeFalse();
        });

        it('totalUrls returns count of all URLs', function () {
            $content = 'https://hello.org/valid.jpg not-a-url https://hello.org/valid2.png';
            $result = $this->parser->parse($content);

            expect($result->totalUrls())->toBe(3);
            expect($result->validUrls->count())->toBe(2);
            expect($result->invalidUrls->count())->toBe(1);
        });

        it('totalUrls returns 0 for empty input', function () {
            $result = $this->parser->parse('');

            expect($result->totalUrls())->toBe(0);
        });
    });
});
