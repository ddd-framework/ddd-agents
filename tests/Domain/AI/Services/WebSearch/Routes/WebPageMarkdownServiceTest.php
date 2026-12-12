<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes;

use DDD\Domain\AI\Entities\WebSearch\Routes\FetchedWebPage;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Untrusted\GuardedHttpFetchResult;
use DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures\WebPageMarkdownServiceWithFetchDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The page route service: one URL is one guarded fetch with the route's caps (meta refresh on, total time), several
 * URLs one batch fetch in their order; a refusal maps onto the client's reasons; the page becomes markdown through
 * Core's converter with the server's charset; the page cap cuts with the truncation line; a page without text is
 * NO_CONTENT, a short page is delivered; the URL cap refuses; the settings keep their defaults when a host's file has no `routes` node.
 */
class WebPageMarkdownServiceTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    protected static function buildArticleHtml(string $title, string $paragraphText): string
    {
        return '<html><head><title>' . $title . '</title></head><body><nav>Home | About</nav><main><h1>' . $title
            . '</h1><p>' . $paragraphText . '</p></main><footer>Footer links</footer></body></html>';
    }

    public function testOneUrlIsOneGuardedFetchWithTheRouteCapsAndBecomesMarkdown(): void
    {
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $paragraphText = str_repeat('Opening hours are from nine to five on weekdays. ', 5);
        $webPageMarkdownService->recordingGuardedHttpFetchService->answerWithPage('https://example.com/a', static::buildArticleHtml('Opening hours', $paragraphText));

        $fetchedWebPages = $webPageMarkdownService->fetchPages(['https://example.com/a']);

        $recordedCalls = $webPageMarkdownService->recordingGuardedHttpFetchService->recordedCalls;
        $this->assertCount(1, $recordedCalls);
        $this->assertSame('fetch', $recordedCalls[0]['method']);
        $this->assertTrue($recordedCalls[0]['followMetaRefresh'], 'meta refresh is followed by Core');
        $this->assertSame((float)Config::getSetting('AI.webSearch.routes.pages.totalTimeoutSeconds'), $recordedCalls[0]['totalTimeoutSeconds']);
        $this->assertSame((int)Config::getSetting('AI.webSearch.routes.pages.maxBodyBytes'), $recordedCalls[0]['maxBytes']);
        $this->assertSame((int)Config::getSetting('AI.webSearch.routes.pages.maxRedirects'), $recordedCalls[0]['maxRedirects']);
        $this->assertContains('text/plain', $recordedCalls[0]['allowedContentTypes']);
        $fetchedWebPage = $fetchedWebPages->first();
        $this->assertTrue($fetchedWebPage->ok);
        $this->assertSame(FetchedWebPage::REASON_OK, $fetchedWebPage->reason);
        $this->assertSame('Opening hours', $fetchedWebPage->title);
        $this->assertStringContainsString('Opening hours are from nine to five', $fetchedWebPage->markdown);
        $this->assertStringNotContainsString('Footer links', $fetchedWebPage->markdown, 'the main region is taken');
        $this->assertFalse($fetchedWebPage->truncated);
    }

    public function testSeveralUrlsAreOneBatchFetchAndKeepTheirOrder(): void
    {
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $recordingGuardedHttpFetchService = $webPageMarkdownService->recordingGuardedHttpFetchService;
        $recordingGuardedHttpFetchService->answerWithPage('https://example.com/one', static::buildArticleHtml('One', str_repeat('First page text for the reader. ', 5)));
        $recordingGuardedHttpFetchService->answerWithRefusal('https://internal.example/two', GuardedHttpFetchResult::REASON_BLOCKED);
        $recordingGuardedHttpFetchService->answerWithRefusal('https://example.com/three', GuardedHttpFetchResult::REASON_HTTP_ERROR, 404);

        $fetchedWebPages = $webPageMarkdownService->fetchPages(['https://example.com/one', 'https://internal.example/two', 'https://example.com/three']);

        $this->assertCount(1, $recordingGuardedHttpFetchService->recordedCalls);
        $this->assertSame('fetchMultiple', $recordingGuardedHttpFetchService->recordedCalls[0]['method']);
        $this->assertSame((int)Config::getSetting('AI.webSearch.routes.pages.maxConcurrency'), $recordingGuardedHttpFetchService->recordedCalls[0]['maxConcurrency']);
        $fetchedWebPageList = array_values($fetchedWebPages->getElements());
        $this->assertSame(['https://example.com/one', 'https://internal.example/two', 'https://example.com/three'], array_map(static fn (FetchedWebPage $fetchedWebPage): string => $fetchedWebPage->url, $fetchedWebPageList));
        $this->assertTrue($fetchedWebPageList[0]->ok);
        $this->assertSame(FetchedWebPage::REASON_BLOCKED, $fetchedWebPageList[1]->reason);
        $this->assertSame(FetchedWebPage::REASON_FETCH_FAILED, $fetchedWebPageList[2]->reason);
        $this->assertSame(404, $fetchedWebPageList[2]->statusCode);
    }

    public function testTheServersCharsetIsUsedForTheMarkdown(): void
    {
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $latinOneHtml = mb_convert_encoding(static::buildArticleHtml('Öffnungszeiten', str_repeat('Geöffnet täglich, außer an Feiertagen. ', 4)), 'ISO-8859-1', 'UTF-8');
        $webPageMarkdownService->recordingGuardedHttpFetchService->answerWithPage('https://example.com/de', $latinOneHtml, 'text/html', 'iso-8859-1');

        $fetchedWebPage = $webPageMarkdownService->fetchPages(['https://example.com/de'])->first();

        $this->assertStringContainsString('Geöffnet täglich, außer an Feiertagen', $fetchedWebPage->markdown);
    }

    public function testThePageCapCutsTheMarkdownWithTheTruncationLine(): void
    {
        Config::overrideSettingForTest('AI.webSearch.routes.pages.pageCharCap', 200);
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $webPageMarkdownService->recordingGuardedHttpFetchService->answerWithPage('https://example.com/long', static::buildArticleHtml('Long', str_repeat('A long page goes on and on. ', 100)));

        $fetchedWebPage = $webPageMarkdownService->fetchPages(['https://example.com/long'])->first();

        $this->assertTrue($fetchedWebPage->ok);
        $this->assertTrue($fetchedWebPage->truncated);
        $this->assertStringContainsString('[Page truncated at', $fetchedWebPage->markdown);
        $markdownBeforeTheLine = explode("\n\n[Page truncated at", $fetchedWebPage->markdown)[0];
        $this->assertLessThanOrEqual(200, mb_strlen($markdownBeforeTheLine));
    }

    public function testAPageWithoutTextIsNoContentAShortPageIsDeliveredAndAnUnknownTypeIsUnsupported(): void
    {
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $webPageMarkdownService->recordingGuardedHttpFetchService->answerWithPage('https://example.com/empty', '<html><body><script>app()</script></body></html>');
        $webPageMarkdownService->recordingGuardedHttpFetchService->answerWithPage('https://example.com/short', '<html><body><p>Closed today.</p></body></html>');
        $webPageMarkdownService->recordingGuardedHttpFetchService->answerWithPage('https://example.com/data', '{"a":1}', 'application/json');

        $fetchedWebPageList = array_values($webPageMarkdownService->fetchPages(['https://example.com/empty', 'https://example.com/short', 'https://example.com/data'])->getElements());

        $this->assertSame(FetchedWebPage::REASON_NO_CONTENT, $fetchedWebPageList[0]->reason);
        $this->assertFalse($fetchedWebPageList[0]->ok);
        $this->assertTrue($fetchedWebPageList[1]->ok, 'a short page is a page, not NO_CONTENT cached for an hour');
        $this->assertSame('Closed today.', $fetchedWebPageList[1]->markdown);
        $this->assertSame(FetchedWebPage::REASON_UNSUPPORTED_TYPE, $fetchedWebPageList[2]->reason);
    }

    public function testTheUrlCapRefusesACallWithTooManyDistinctUrls(): void
    {
        Config::overrideSettingForTest('AI.webSearch.routes.pages.maxUrlsPerCall', 2);
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();

        $this->assertSame(['https://a.example/', 'https://b.example/'], $webPageMarkdownService->buildUrlList(null, [' https://a.example/ ', 'https://b.example/', 'https://a.example/']));
        $this->expectException(BadRequestException::class);
        $webPageMarkdownService->buildUrlList(null, ['https://a.example/', 'https://b.example/', 'https://c.example/']);
    }

    public function testACallWithoutUrlIsRefused(): void
    {
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();

        $this->expectException(BadRequestException::class);
        $webPageMarkdownService->buildUrlList('  ', null);
    }

    public function testAHostFileWithoutTheRoutesNodeKeepsThePackageDefaults(): void
    {
        $hostWebSearchConfiguration = require dirname(__DIR__, 6) . '/config/app/AI/webSearch.php';
        unset($hostWebSearchConfiguration['routes']);
        $hostWebSearchConfiguration['enabled'] = true;
        Config::overrideSettingForTest('AI.webSearch', $hostWebSearchConfiguration);

        $this->assertSame(5, Config::getSetting(WebPageMarkdownServiceWithFetchDouble::SETTINGS_PATH . '.maxUrlsPerCall'));
        $this->assertSame(60000, Config::getSetting(WebPageMarkdownServiceWithFetchDouble::SETTINGS_PATH . '.pageCharCap'));
        $this->assertSame('https://api.perplexity.ai/search', Config::getSetting('AI.webSearch.routes.search.providerApiUrl'));
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $this->assertCount(5, $webPageMarkdownService->buildUrlList(null, ['https://a.example/', 'https://b.example/', 'https://c.example/', 'https://d.example/', 'https://e.example/']));

        Config::overrideSettingForTest('AI.webSearch.routes.pages.maxUrlsPerCall', 1);
        $this->assertSame(1, Config::getSetting(WebPageMarkdownServiceWithFetchDouble::SETTINGS_PATH . '.maxUrlsPerCall'), 'a host key wins');
        $this->assertSame(60000, Config::getSetting(WebPageMarkdownServiceWithFetchDouble::SETTINGS_PATH . '.pageCharCap'), 'the other keys keep their defaults');
    }
}
