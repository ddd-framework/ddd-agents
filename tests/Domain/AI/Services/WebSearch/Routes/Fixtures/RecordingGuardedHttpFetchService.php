<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures;

use DDD\Infrastructure\Services\GuardedHttpFetchService;
use DDD\Infrastructure\Untrusted\GuardedHttpFetchResult;
use DDD\Infrastructure\Untrusted\GuardedHttpFetchResults;

/**
 * Core's guarded fetch without network: answers the result the test set per URL and records every call with its
 * arguments (`fetch` or `fetchMultiple`).
 */
class RecordingGuardedHttpFetchService extends GuardedHttpFetchService
{
    /** @var GuardedHttpFetchResult[] The answer per URL */
    public array $resultsByUrl = [];

    /** @var array<int, array<string, mixed>> One entry per call: `method` and the arguments by name */
    public array $recordedCalls = [];

    public function fetch(
        string $url,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        float $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
        int $maxRedirects = self::DEFAULT_MAX_REDIRECTS,
        array $allowedContentTypes = [],
        array $requestHeaders = [],
        ?float $totalTimeoutSeconds = null,
        bool $followMetaRefresh = false,
        array $crossOriginRequestHeaderNames = []
    ): GuardedHttpFetchResult {
        $this->recordedCalls[] = ['method' => 'fetch', 'urls' => [$url], 'maxBytes' => $maxBytes, 'timeoutSeconds' => $timeoutSeconds,
            'maxRedirects' => $maxRedirects, 'allowedContentTypes' => $allowedContentTypes, 'requestHeaders' => $requestHeaders,
            'totalTimeoutSeconds' => $totalTimeoutSeconds, 'followMetaRefresh' => $followMetaRefresh];
        return $this->findResultForUrl($url);
    }

    public function fetchMultiple(
        array $urls,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        float $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
        int $maxRedirects = self::DEFAULT_MAX_REDIRECTS,
        array $allowedContentTypes = [],
        array $requestHeaders = [],
        ?float $totalTimeoutSeconds = null,
        bool $followMetaRefresh = false,
        int $maxConcurrency = self::DEFAULT_MAX_CONCURRENCY,
        array $crossOriginRequestHeaderNames = []
    ): GuardedHttpFetchResults {
        $this->recordedCalls[] = ['method' => 'fetchMultiple', 'urls' => $urls, 'maxBytes' => $maxBytes, 'timeoutSeconds' => $timeoutSeconds,
            'maxRedirects' => $maxRedirects, 'allowedContentTypes' => $allowedContentTypes, 'requestHeaders' => $requestHeaders,
            'totalTimeoutSeconds' => $totalTimeoutSeconds, 'followMetaRefresh' => $followMetaRefresh, 'maxConcurrency' => $maxConcurrency];
        $guardedHttpFetchResults = new GuardedHttpFetchResults();
        foreach ($urls as $url) {
            $guardedHttpFetchResult = $this->findResultForUrl($url);
            $guardedHttpFetchResults->add($guardedHttpFetchResult);
        }
        return $guardedHttpFetchResults;
    }

    /**
     * @param string $url
     * @param string $body
     * @param string $contentType
     * @param string|null $charset
     * @return void
     */
    public function answerWithPage(string $url, string $body, string $contentType = 'text/html', ?string $charset = null): void
    {
        $guardedHttpFetchResult = new GuardedHttpFetchResult();
        $guardedHttpFetchResult->requestedUrl = $url;
        $guardedHttpFetchResult->finalUrl = $url;
        $guardedHttpFetchResult->statusCode = 200;
        $guardedHttpFetchResult->contentType = $contentType;
        $guardedHttpFetchResult->charset = $charset;
        $guardedHttpFetchResult->body = $body;
        $this->resultsByUrl[$url] = $guardedHttpFetchResult;
    }

    /**
     * @param string $url
     * @param string $refusalReason A GuardedHttpFetchResult REASON_* value
     * @param int|null $statusCode
     * @return void
     */
    public function answerWithRefusal(string $url, string $refusalReason, ?int $statusCode = null): void
    {
        $guardedHttpFetchResult = new GuardedHttpFetchResult();
        $guardedHttpFetchResult->requestedUrl = $url;
        $guardedHttpFetchResult->finalUrl = $url;
        $guardedHttpFetchResult->statusCode = $statusCode;
        $guardedHttpFetchResult->refusalReason = $refusalReason;
        $this->resultsByUrl[$url] = $guardedHttpFetchResult;
    }

    protected function findResultForUrl(string $url): GuardedHttpFetchResult
    {
        if (isset($this->resultsByUrl[$url])) {
            return $this->resultsByUrl[$url];
        }
        $guardedHttpFetchResult = new GuardedHttpFetchResult();
        $guardedHttpFetchResult->requestedUrl = $url;
        $guardedHttpFetchResult->finalUrl = $url;
        $guardedHttpFetchResult->refusalReason = GuardedHttpFetchResult::REASON_FETCH_FAILED;
        return $guardedHttpFetchResult;
    }
}
