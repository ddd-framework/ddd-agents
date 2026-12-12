<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\WebSearch;

use DDD\Domain\AI\Exceptions\WebSearch\WebSearchProviderUnavailableException;
use DDD\Domain\AI\Services\WebSearch\Routes\PerplexityWebSearchService;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Agents\WebSearch\Dtos\WebPageMarkdownRouteRequestDto;
use DDD\Presentation\Api\Agents\WebSearch\Dtos\WebSearchRouteRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures\PerplexityWebSearchServiceWithoutProviderCalls;
use DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures\WebPageMarkdownServiceWithFetchDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The web research routes of a host: the package's access hook refuses both routes before any service is asked; a
 * host whose hook admits the caller gets `page` for `url` and `pages` for `urls`, and the search answers 503 without
 * the provider key.
 */
class WebResearchRoutesTraitTest extends UnitTestCase
{
    protected ?string $apiKeyBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->apiKeyBefore = $_ENV[PerplexityWebSearchService::ENV_API_KEY] ?? null;
        unset($_ENV[PerplexityWebSearchService::ENV_API_KEY]);
    }

    protected function tearDown(): void
    {
        if ($this->apiKeyBefore !== null) {
            $_ENV[PerplexityWebSearchService::ENV_API_KEY] = $this->apiKeyBefore;
        }
        parent::tearDown();
    }

    public function testThePackageHookRefusesThePageRouteBeforeAnyFetch(): void
    {
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $webPageMarkdownRouteRequestDto = new WebPageMarkdownRouteRequestDto();
        $webPageMarkdownRouteRequestDto->url = 'https://example.com/';

        try {
            (new WebResearchRoutesDefaultFixtureController())->readWebPagesAsMarkdown($webPageMarkdownRouteRequestDto, $webPageMarkdownService);
            $this->fail('The page route ran for a caller the package hook refuses.');
        } catch (ForbiddenException $forbiddenException) {
            $this->assertSame(403, $forbiddenException->getCode());
        }
        $this->assertSame(0, $webPageMarkdownService->fetchPagesCallCount);
        $this->assertSame([], $webPageMarkdownService->recordingGuardedHttpFetchService->recordedCalls);
    }

    public function testThePackageHookRefusesTheSearchRouteBeforeAnySearch(): void
    {
        $perplexityWebSearchService = new PerplexityWebSearchServiceWithoutProviderCalls();
        $webSearchRouteRequestDto = new WebSearchRouteRequestDto();
        $webSearchRouteRequestDto->query = 'pizza';

        $this->expectException(ForbiddenException::class);
        try {
            (new WebResearchRoutesDefaultFixtureController())->searchTheWebWithPerplexity($webSearchRouteRequestDto, $perplexityWebSearchService);
        } finally {
            $this->assertSame(0, $perplexityWebSearchService->searchQueriesCallCount);
        }
    }

    public function testAnAdmittedCallerGetsPageForUrlAndPagesForUrls(): void
    {
        $webResearchRoutesAllowingFixtureController = new WebResearchRoutesAllowingFixtureController();
        $webPageMarkdownService = new WebPageMarkdownServiceWithFetchDouble();
        $webPageMarkdownService->recordingGuardedHttpFetchService->answerWithPage(
            'https://example.com/',
            '<html><head><title>Example</title></head><body><main><p>' . str_repeat('Example page text for the reader. ', 5) . '</p></main></body></html>'
        );
        $singleUrlRequestDto = new WebPageMarkdownRouteRequestDto();
        $singleUrlRequestDto->url = 'https://example.com/';
        $urlListRequestDto = new WebPageMarkdownRouteRequestDto();
        $urlListRequestDto->urls = ['https://example.com/'];

        $singlePageAnswer = $webResearchRoutesAllowingFixtureController->readWebPagesAsMarkdown($singleUrlRequestDto, $webPageMarkdownService)->responseData;
        $pageListAnswer = $webResearchRoutesAllowingFixtureController->readWebPagesAsMarkdown($urlListRequestDto, $webPageMarkdownService)->responseData;

        $this->assertSame(2, $webResearchRoutesAllowingFixtureController->accessChecks);
        $this->assertTrue($singlePageAnswer->page->ok);
        $this->assertSame('Example', $singlePageAnswer->page->title);
        $this->assertObjectNotHasProperty('pages', $singlePageAnswer);
        $this->assertCount(1, $pageListAnswer->pages);
        $this->assertSame('https://example.com/', $pageListAnswer->pages[0]->url);
    }

    public function testTheSearchRouteAnswers503WithoutTheKey(): void
    {
        $webSearchRouteRequestDto = new WebSearchRouteRequestDto();
        $webSearchRouteRequestDto->query = 'pizza';

        $this->expectException(WebSearchProviderUnavailableException::class);
        (new WebResearchRoutesAllowingFixtureController())->searchTheWebWithPerplexity($webSearchRouteRequestDto, new PerplexityWebSearchServiceWithoutProviderCalls());
    }
}
