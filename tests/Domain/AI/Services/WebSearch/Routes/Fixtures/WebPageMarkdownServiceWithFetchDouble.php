<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures;

use DDD\Domain\AI\Entities\WebSearch\Routes\FetchedWebPages;
use DDD\Domain\AI\Services\WebSearch\Routes\WebPageMarkdownService;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\GuardedHttpFetchService;

/** The page route service on the recording fetch double, without the page cache. */
class WebPageMarkdownServiceWithFetchDouble extends WebPageMarkdownService
{
    public RecordingGuardedHttpFetchService $recordingGuardedHttpFetchService;

    /** @var int How often the service was asked to read pages */
    public int $fetchPagesCallCount = 0;

    public function __construct()
    {
        $this->recordingGuardedHttpFetchService = new RecordingGuardedHttpFetchService();
    }

    public function fetchPages(array $urls, bool $useCache = true): FetchedWebPages
    {
        $this->fetchPagesCallCount++;
        return parent::fetchPages($urls, $useCache);
    }

    protected function getGuardedHttpFetchService(): GuardedHttpFetchService
    {
        return $this->recordingGuardedHttpFetchService;
    }

    protected function getPageCache(): ?Cache
    {
        return null;
    }
}
