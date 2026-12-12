<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\WebSearch\Routes;

use DDD\Domain\AI\Entities\WebSearch\Routes\FetchedWebPage;
use DDD\Domain\AI\Entities\WebSearch\Routes\FetchedWebPages;
use DDD\Domain\AI\Entities\WebSearch\WebPageMarkdown;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\GuardedHttpFetchService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\GuardedHttpFetchResult;
use DDD\Infrastructure\Untrusted\GuardedHttpFetchResults;
use DDD\Infrastructure\Untrusted\HtmlMarkdown;
use DDD\Infrastructure\Untrusted\HtmlMarkdownConverter;
use stdClass;

/**
 * Reads web pages as markdown behind a host's page route (`POST …/web/urlToMarkdown`,
 * {@see \DDD\Presentation\Api\Agents\WebSearch\Controller\WebResearchRoutesTrait}). No provider, no key.
 *
 * - Every fetch goes through Core's {@see GuardedHttpFetchService}: public-URL guard per hop and per address, connect
 *   pinned to the checked address, no proxy, redirects and `<meta http-equiv="refresh">` forwards followed and checked
 *   again (counted together against `maxRedirects`), body cap, content-type allow-list, the server's charset, and a
 *   total time per call (`totalTimeoutSeconds`). Several URLs are fetched at once
 *   ({@see GuardedHttpFetchService::fetchMultiple()}). This service has no guard and no HTTP client of its own.
 * - HTML and plain text become markdown through Core's {@see HtmlMarkdownConverter} (the page's main region, escaped
 *   text, http(s) links only), cut at `pageCharCap` with {@see FetchedWebPage::TRUNCATION_LINE}. The fetched bytes
 *   never leave this service, only the markdown does.
 * - A stable outcome ({@see FetchedWebPage::STABLE_REASONS}) is cached for `cacheTtlSeconds` (APCu of the process
 *   pool; nothing where APCu is off); a timeout or a fetch failure is asked again next time.
 *
 * Settings: `AI.webSearch.routes.pages.*`, read per key ({@see Config::getSetting()}).
 */
class WebPageMarkdownService extends Service
{
    /** @var string The settings node of the page route */
    public const string SETTINGS_PATH = 'AI.webSearch.routes.pages';

    /** @var string Prefix of the cache keys of read pages */
    public const string CACHE_KEY_PREFIX = 'webSearch.routes.page.';

    /** @var string[] Content types read as HTML; an answer without a Content-Type counts as HTML */
    public const array HTML_CONTENT_TYPES = ['text/html', 'application/xhtml+xml', ''];

    /** @var string Content type read as plain text */
    public const string TEXT_CONTENT_TYPE = 'text/plain';

    /** @var string The Accept header of a page fetch */
    public const string ACCEPT_HEADER = 'text/html,application/xhtml+xml,text/plain;q=0.9,*/*;q=0.5';

    /**
     * @param string|null $url The `url` of the request body
     * @param string[]|null $urls The `urls` of the request body (wins over `url`)
     * @return string[] The distinct, trimmed URLs in the order given
     * @throws BadRequestException when there is none or more than `maxUrlsPerCall`
     */
    public function buildUrlList(?string $url, ?array $urls): array
    {
        $distinctUrls = [];
        foreach ($urls ?? [$url] as $rawUrl) {
            $trimmedUrl = is_scalar($rawUrl) ? trim((string)$rawUrl) : '';
            if ($trimmedUrl !== '' && !in_array($trimmedUrl, $distinctUrls, true)) {
                $distinctUrls[] = $trimmedUrl;
            }
        }
        if ($distinctUrls === []) {
            throw new BadRequestException('Pass `url` (one address) or `urls` (a list of addresses).');
        }
        $maxUrlsPerCall = (int)$this->findSetting('maxUrlsPerCall');
        if (count($distinctUrls) > $maxUrlsPerCall) {
            throw new BadRequestException('At most ' . $maxUrlsPerCall . ' URLs per call, this call has ' . count($distinctUrls) . '.');
        }
        return $distinctUrls;
    }

    /**
     * @param string[] $urls From {@see buildUrlList()}
     * @param bool $useCache False reads every page again and rewrites the cache entry
     * @return FetchedWebPages One page per URL, in the same order; a page that could not be read carries its reason
     */
    public function fetchPages(array $urls, bool $useCache = true): FetchedWebPages
    {
        $urls = array_values($urls);
        /** @var FetchedWebPage[] $fetchedWebPagesByPosition */
        $fetchedWebPagesByPosition = [];
        $urlsToFetch = [];
        foreach ($urls as $position => $url) {
            $cachedWebPage = $useCache ? $this->findCachedPage($url) : null;
            if ($cachedWebPage !== null) {
                $fetchedWebPagesByPosition[$position] = $cachedWebPage;
                continue;
            }
            $urlsToFetch[$position] = $url;
        }
        foreach ($this->fetchUrls($urlsToFetch) as $position => $guardedHttpFetchResult) {
            $fetchedWebPage = $this->buildFetchedWebPage($urlsToFetch[$position], $guardedHttpFetchResult);
            if ($fetchedWebPage->isStableOutcome()) {
                $this->storeCachedPage($fetchedWebPage);
            }
            $fetchedWebPagesByPosition[$position] = $fetchedWebPage;
        }
        ksort($fetchedWebPagesByPosition);
        $fetchedWebPages = new FetchedWebPages();
        foreach ($fetchedWebPagesByPosition as $fetchedWebPage) {
            $fetchedWebPages->add($fetchedWebPage);
        }
        return $fetchedWebPages;
    }

    /**
     * The guarded fetches: one URL by {@see GuardedHttpFetchService::fetch()}, several at once by
     * {@see GuardedHttpFetchService::fetchMultiple()}, every one with the route's caps.
     *
     * @param string[] $urlsByPosition URL by its position in the call
     * @return GuardedHttpFetchResult[] The result by the same position
     */
    protected function fetchUrls(array $urlsByPosition): array
    {
        if ($urlsByPosition === []) {
            return [];
        }
        $guardedHttpFetchService = $this->getGuardedHttpFetchService();
        $maxBodyBytes = (int)$this->findSetting('maxBodyBytes');
        $fetchTimeoutSeconds = (float)$this->findSetting('fetchTimeoutSeconds');
        $maxRedirects = (int)$this->findSetting('maxRedirects');
        $allowedContentTypes = [...static::HTML_CONTENT_TYPES, static::TEXT_CONTENT_TYPE];
        $requestHeaders = $this->buildRequestHeaders();
        $totalTimeoutSeconds = (float)$this->findSetting('totalTimeoutSeconds');
        if (count($urlsByPosition) === 1) {
            $position = array_key_first($urlsByPosition);
            return [$position => $guardedHttpFetchService->fetch(
                $urlsByPosition[$position],
                $maxBodyBytes,
                $fetchTimeoutSeconds,
                $maxRedirects,
                $allowedContentTypes,
                $requestHeaders,
                $totalTimeoutSeconds,
                true
            )];
        }
        $guardedHttpFetchResults = $guardedHttpFetchService->fetchMultiple(
            array_values($urlsByPosition),
            $maxBodyBytes,
            $fetchTimeoutSeconds,
            $maxRedirects,
            $allowedContentTypes,
            $requestHeaders,
            $totalTimeoutSeconds,
            true,
            (int)$this->findSetting('maxConcurrency')
        );
        return array_combine(array_keys($urlsByPosition), $this->listResultsInOrder($guardedHttpFetchResults, count($urlsByPosition)));
    }

    /**
     * @param GuardedHttpFetchResults $guardedHttpFetchResults One result per URL, in the order asked
     * @param int $expectedCount How many URLs were asked
     * @return GuardedHttpFetchResult[] The results as a list of exactly that length (a missing one is a failure)
     */
    protected function listResultsInOrder(GuardedHttpFetchResults $guardedHttpFetchResults, int $expectedCount): array
    {
        $guardedHttpFetchResultList = array_values($guardedHttpFetchResults->getElements());
        for ($position = count($guardedHttpFetchResultList); $position < $expectedCount; $position++) {
            $missingResult = new GuardedHttpFetchResult();
            $missingResult->refusalReason = GuardedHttpFetchResult::REASON_FETCH_FAILED;
            $guardedHttpFetchResultList[] = $missingResult;
        }
        return array_slice($guardedHttpFetchResultList, 0, $expectedCount);
    }

    /**
     * One page from its guarded fetch: the failure reason, or the body converted to markdown.
     *
     * @param string $url The URL as asked
     * @param GuardedHttpFetchResult $guardedHttpFetchResult Its fetch
     * @return FetchedWebPage The page, read or with its reason
     */
    public function buildFetchedWebPage(string $url, GuardedHttpFetchResult $guardedHttpFetchResult): FetchedWebPage
    {
        $fetchedWebPage = new FetchedWebPage();
        $fetchedWebPage->url = $url;
        $fetchedWebPage->finalUrl = isset($guardedHttpFetchResult->finalUrl) && $guardedHttpFetchResult->finalUrl !== '' ? $guardedHttpFetchResult->finalUrl : $url;
        $fetchedWebPage->statusCode = $guardedHttpFetchResult->statusCode;
        if (!$guardedHttpFetchResult->isSuccessful()) {
            $fetchedWebPage->reason = static::mapRefusalReason($guardedHttpFetchResult->refusalReason);
            return $fetchedWebPage;
        }
        $htmlMarkdown = $this->convertBodyToMarkdown($guardedHttpFetchResult, $fetchedWebPage->finalUrl);
        if ($htmlMarkdown === null) {
            $fetchedWebPage->reason = FetchedWebPage::REASON_UNSUPPORTED_TYPE;
            return $fetchedWebPage;
        }
        $this->applyMarkdown($fetchedWebPage, $htmlMarkdown, $guardedHttpFetchResult->isTruncated);
        return $fetchedWebPage;
    }

    /**
     * @param string|null $refusalReason A {@see GuardedHttpFetchResult} REASON_* value
     * @return string The page's reason: the client's codes; an error status and too many redirects are FETCH_FAILED
     */
    public static function mapRefusalReason(?string $refusalReason): string
    {
        return match ($refusalReason) {
            GuardedHttpFetchResult::REASON_BLOCKED => FetchedWebPage::REASON_BLOCKED,
            GuardedHttpFetchResult::REASON_UNRESOLVABLE => FetchedWebPage::REASON_UNRESOLVABLE,
            GuardedHttpFetchResult::REASON_TIMEOUT => FetchedWebPage::REASON_TIMEOUT,
            GuardedHttpFetchResult::REASON_UNSUPPORTED_TYPE => FetchedWebPage::REASON_UNSUPPORTED_TYPE,
            default => FetchedWebPage::REASON_FETCH_FAILED,
        };
    }

    /**
     * @param GuardedHttpFetchResult $guardedHttpFetchResult A successful fetch
     * @param string $pageUrl The URL that answered (links resolve against it)
     * @return HtmlMarkdown|null The markdown; null for a type that is neither HTML nor plain text
     */
    protected function convertBodyToMarkdown(GuardedHttpFetchResult $guardedHttpFetchResult, string $pageUrl): ?HtmlMarkdown
    {
        // one character more than the cap: the cut is then seen and marked with the truncation line
        $maxMarkdownCharacters = (int)$this->findSetting('pageCharCap') + 1;
        if ($guardedHttpFetchResult->contentType === static::TEXT_CONTENT_TYPE) {
            return HtmlMarkdownConverter::convertPlainTextToMarkdown($guardedHttpFetchResult->body, $pageUrl, $guardedHttpFetchResult->charset, $maxMarkdownCharacters);
        }
        if (!in_array($guardedHttpFetchResult->contentType, static::HTML_CONTENT_TYPES, true)) {
            return null;
        }
        return HtmlMarkdownConverter::convertHtmlToMarkdown(
            $guardedHttpFetchResult->body,
            $pageUrl,
            $guardedHttpFetchResult->charset,
            max(HtmlMarkdownConverter::DEFAULT_MAX_HTML_BYTES, (int)$this->findSetting('maxBodyBytes')),
            $maxMarkdownCharacters
        );
    }

    /**
     * @param FetchedWebPage $fetchedWebPage The page to fill
     * @param HtmlMarkdown $htmlMarkdown The converted page
     * @param bool $bodyWasCut Whether the fetch cut the body at `maxBodyBytes`
     * @return void
     */
    protected function applyMarkdown(FetchedWebPage $fetchedWebPage, HtmlMarkdown $htmlMarkdown, bool $bodyWasCut): void
    {
        $markdown = trim($htmlMarkdown->markdown);
        // only a page without any text is NO_CONTENT (cached as a stable outcome); a short page is delivered as it is —
        // the client tells an interstitial from a short page ({@see WebPageMarkdown::downgradeBotChallengeToFailure()})
        if ($markdown === '') {
            $fetchedWebPage->reason = FetchedWebPage::REASON_NO_CONTENT;
            return;
        }
        $pageCharCap = (int)$this->findSetting('pageCharCap');
        $isTruncated = $bodyWasCut || $htmlMarkdown->isTruncated || mb_strlen($markdown) > $pageCharCap;
        if (mb_strlen($markdown) > $pageCharCap) {
            $markdown = rtrim(mb_substr($markdown, 0, $pageCharCap));
        }
        if ($isTruncated) {
            $markdown .= "\n\n" . sprintf(FetchedWebPage::TRUNCATION_LINE, number_format(mb_strlen($markdown), 0, '.', ','));
        }
        $fetchedWebPage->ok = true;
        $fetchedWebPage->reason = FetchedWebPage::REASON_OK;
        $fetchedWebPage->markdown = $markdown;
        $fetchedWebPage->truncated = $isTruncated;
        $fetchedWebPage->title = $htmlMarkdown->title !== null && trim($htmlMarkdown->title) !== '' ? trim($htmlMarkdown->title) : null;
    }

    /**
     * @return string[] The request headers of a page fetch, by name (the user agent and the accepted languages are settings)
     */
    protected function buildRequestHeaders(): array
    {
        $requestHeaders = [
            'User-Agent' => (string)$this->findSetting('userAgent'),
            'Accept' => static::ACCEPT_HEADER,
        ];
        $acceptLanguage = trim((string)($this->findSetting('acceptLanguage') ?? ''));
        if ($acceptLanguage !== '') {
            $requestHeaders['Accept-Language'] = $acceptLanguage;
        }
        return $requestHeaders;
    }

    /**
     * @param string $url A URL as asked
     * @return FetchedWebPage|null Its cached outcome
     */
    protected function findCachedPage(string $url): ?FetchedWebPage
    {
        $cachedPageJson = $this->getPageCache()?->get($this->buildCacheKey($url));
        $cachedPage = is_string($cachedPageJson) ? json_decode($cachedPageJson) : null;
        return $cachedPage instanceof stdClass ? FetchedWebPage::fromCachedAnswerObject($cachedPage, $url) : null;
    }

    /**
     * @param FetchedWebPage $fetchedWebPage A page with a stable outcome
     * @return void
     */
    protected function storeCachedPage(FetchedWebPage $fetchedWebPage): void
    {
        $this->getPageCache()?->set(
            $this->buildCacheKey($fetchedWebPage->url),
            (string)json_encode($fetchedWebPage->toAnswerObject(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            (int)$this->findSetting('cacheTtlSeconds')
        );
    }

    /**
     * @param string $url A URL as asked
     * @return string Its cache key
     */
    protected function buildCacheKey(string $url): string
    {
        return static::CACHE_KEY_PREFIX . md5($url);
    }

    /**
     * @return Cache|null The cache of read pages (APCu of the process pool), null where APCu is off (the console)
     */
    protected function getPageCache(): ?Cache
    {
        if (!function_exists('apcu_enabled') || !apcu_enabled()) {
            return null;
        }
        return Cache::instance(Cache::CACHE_GROUP_APC);
    }

    /**
     * @param string $settingName A key below `AI.webSearch.routes.pages`
     * @return mixed The host's value, else the package default (per key: a host file sets only what it changes)
     */
    protected function findSetting(string $settingName): mixed
    {
        return Config::getSetting(static::SETTINGS_PATH . '.' . $settingName);
    }

    /**
     * @return GuardedHttpFetchService Core's guarded fetch of URLs from outside
     */
    protected function getGuardedHttpFetchService(): GuardedHttpFetchService
    {
        /** @var GuardedHttpFetchService $guardedHttpFetchService */
        $guardedHttpFetchService = DDDService::instance()->getService(GuardedHttpFetchService::class);
        return $guardedHttpFetchService;
    }
}
