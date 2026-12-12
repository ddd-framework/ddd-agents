<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\WebSearch\Controller;

use DDD\Domain\AI\Exceptions\WebSearch\WebSearchProviderUnavailableException;
use DDD\Domain\AI\Services\WebSearch\Routes\PerplexityWebSearchService;
use DDD\Domain\AI\Services\WebSearch\Routes\WebPageMarkdownService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Agents\WebSearch\Dtos\WebPageMarkdownRouteRequestDto;
use DDD\Presentation\Api\Agents\WebSearch\Dtos\WebSearchRouteRequestDto;
use DDD\Presentation\Api\Batch\Base\Dtos\BatchReponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Post;
use stdClass;

/**
 * The two routes the web research client calls on the host's own batch API (`AI.webSearch.endpoints`, relative paths
 * through the Argus gateway): `POST …/web/urlToMarkdown` (pages as markdown, no provider) and
 * `POST …/web/perplexity/search` (the search provider with the host's key). A host mounts them with one batch controller
 * of its own, which sets the path prefix, the tag and the access:
 *
 *     #[Route('/web')]
 *     #[Tag(group: 'AI', name: 'WebResearch', description: 'Web search and page reading for the agent')]
 *     class BatchWebController extends HttpController
 *     {
 *         use WebResearchRoutesTrait;
 *
 *         protected function throwForbiddenUnlessWebResearchAccessAllowed(): void { … the host's rule … }
 *     }
 *
 * and points `AI.webSearch.endpoints` at them (`POST:/web/urlToMarkdown`, `POST:/web/perplexity/search`).
 *
 * ACCESS. Every route calls {@see self::throwForbiddenUnlessWebResearchAccessAllowed()} first, before any service
 * call, and the package default refuses (403): the page route makes the server fetch URLs a model chose, the search
 * route spends the host's provider key. The host decides who may call them (e.g. a platform administrator holding the
 * role its batch firewall requires); the hook complements `access_control`, it does not replace it.
 *
 * Answers: `{status, data: {page}}` (or `{data: {pages}}` for a `urls` list) and `{status, data: {results, id, query,
 * cached, billing}}` (or `{data: {queries, billing}}` for a `queries` list). A page that cannot be read is an answer with
 * `ok` false and its reason, never an HTTP error; the search answers 503 without the provider key.
 */
trait WebResearchRoutesTrait
{
    /**
     * Reads up to `AI.webSearch.routes.pages.maxUrlsPerCall` pages as markdown. A page that cannot be read is an answer
     * with `ok` false and its reason (BLOCKED, UNRESOLVABLE, NO_CONTENT, TIMEOUT, FETCH_FAILED, UNSUPPORTED_TYPE).
     *
     * @param WebPageMarkdownRouteRequestDto $requestDto
     * @param WebPageMarkdownService $webPageMarkdownService
     * @return BatchReponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    #[Post('/urlToMarkdown')]
    #[Summary('WebPage To Markdown')]
    public function readWebPagesAsMarkdown(
        WebPageMarkdownRouteRequestDto $requestDto,
        WebPageMarkdownService $webPageMarkdownService
    ): BatchReponseDto {
        $this->throwForbiddenUnlessWebResearchAccessAllowed();
        $urls = $webPageMarkdownService->buildUrlList($requestDto->url, $requestDto->urls);
        $fetchedWebPages = $webPageMarkdownService->fetchPages($urls, !$requestDto->noCache);

        $responseData = new stdClass();
        if ($requestDto->urls !== null) {
            $responseData->pages = $fetchedWebPages->toAnswerObjects();
        } else {
            $responseData->page = $fetchedWebPages->first()?->toAnswerObject();
        }
        $responseDto = new BatchReponseDto();
        $responseDto->responseData = $responseData;
        return $responseDto;
    }

    /**
     * Ranked pages with query-relevant excerpts for up to `AI.webSearch.routes.search.maxQueriesPerCall` queries at
     * once. Answers 503 without the provider key, 400 for a bad body, 503 as well when the only query was not answered.
     *
     * @param WebSearchRouteRequestDto $requestDto
     * @param PerplexityWebSearchService $perplexityWebSearchService
     * @return BatchReponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws WebSearchProviderUnavailableException
     */
    #[Post('/perplexity/search')]
    #[Summary('WebSearch Perplexity Search')]
    public function searchTheWebWithPerplexity(
        WebSearchRouteRequestDto $requestDto,
        PerplexityWebSearchService $perplexityWebSearchService
    ): BatchReponseDto {
        $this->throwForbiddenUnlessWebResearchAccessAllowed();
        $webSearchRouteRequest = $requestDto->toWebSearchRouteRequest();
        $webSearchProviderRequests = $perplexityWebSearchService->buildProviderRequests($webSearchRouteRequest);
        $webSearchQueryAnswers = $perplexityWebSearchService->searchQueries($webSearchProviderRequests, !$requestDto->noCache);
        $searchType = $webSearchProviderRequests->first()->searchType;

        $billing = new stdClass();
        $billing->requests = $webSearchQueryAnswers->countBillableRequests();
        $billing->mode = $searchType;
        $billing->feeUsd = $perplexityWebSearchService->calculateFeeUsd($webSearchQueryAnswers, $searchType);

        $responseData = new stdClass();
        if (!$webSearchRouteRequest->isQueryList) {
            $webSearchQueryAnswer = $webSearchQueryAnswers->first();
            if (!$webSearchQueryAnswer->isAnswered()) {
                throw new WebSearchProviderUnavailableException('The search engine did not answer: ' . $webSearchQueryAnswer->failureReason);
            }
            $responseData->id = $webSearchQueryAnswer->searchId;
            $responseData->results = $webSearchQueryAnswer->resultRows->toAnswerObjects();
            $responseData->query = $webSearchQueryAnswer->providerRequest->query;
            $responseData->cached = $webSearchQueryAnswer->cached;
        } else {
            $responseData->queries = $webSearchQueryAnswers->toAnswerObjects();
        }
        $responseData->billing = $billing;
        $responseDto = new BatchReponseDto();
        $responseDto->responseData = $responseData;
        return $responseDto;
    }

    /**
     * The access hook of both routes, called first. Refuses by default (403); the host overrides it with its own rule
     * for the callers of its batch API, e.g. a signed-in platform administrator who holds the batch role.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessWebResearchAccessAllowed(): void
    {
        throw new ForbiddenException('The web research routes are not available for this caller.');
    }
}
