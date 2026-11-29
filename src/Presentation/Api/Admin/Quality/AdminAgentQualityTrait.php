<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureGroups;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualitySummary;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentAdminReadCacheService;
use DDD\Domain\AI\Services\Conversations\Quality\AgentQualityService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityEvalCasePostRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityEvalCasePostResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityEvalRunGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityEvalRunGetResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityEvalRunsGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityEvalRunsGetResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityFailuresGetResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityRangeGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualitySummaryGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The quality endpoints of an admin API: the figures of a period at a glance, the failures of a period grouped by
 * kind, the recorded evaluation runs with their cases, and the draft of an evaluation case made from a stored turn.
 * An application mounts them with one controller of its own, which sets the path prefix, the tag and the access:
 *
 *     #[Route('/ai/agentQuality')]
 *     #[Tag(group: 'AI', name: 'AgentQuality', description: 'Where the agent fails and how its evaluation runs end')]
 *     class AdminAgentQualityController extends AdminController
 *     {
 *         use AdminAgentQualityTrait;
 *
 *         protected function throwForbiddenUnlessAgentQualityAllowed(): void { … the oversight role … }
 *     }
 *
 * ACCESS. Every route calls {@see self::throwForbiddenUnlessAgentQualityAllowed()} first, which refuses by default:
 * the reads cover the conversations of every account of the environment and the evaluation records, whatever the
 * signed-in account may read elsewhere.
 *
 * NOTHING IS WRITTEN. The draft of an evaluation case is returned as JSON; keeping it as a fixture file is a person's
 * step in the application's repository.
 */
trait AdminAgentQualityTrait
{
    /**
     * The quality figures of a period: conversations with a failure, tool calls that ran into their time limit, how
     * the turns ended, how many purposed runs finished, the newest evaluation run, and the counted figures of the
     * period before. The package captures no rating of an answer: `thumbsDownCount` is null and
     * `isSatisfactionCaptured` false.
     *
     * @param AdminAgentQualityRangeGetRequestDto $requestDto
     * @return AdminAgentQualitySummaryGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    #[Get('/summary')]
    #[Summary('AgentQuality Summary')]
    public function getAgentQualitySummary(AdminAgentQualityRangeGetRequestDto $requestDto): AdminAgentQualitySummaryGetResponseDto
    {
        $this->throwForbiddenUnlessAgentQualityAllowed();
        $agentControlPanelRange = AgentControlPanelRange::forDays($requestDto->from, $requestDto->to, AgentQualityService::DEFAULT_DAYS);
        $responseDto = new AdminAgentQualitySummaryGetResponseDto();
        $cacheKey = $this->buildAgentQualityCacheKey('quality.summary', $agentControlPanelRange);
        $cachedSummary = $this->readAgentQualityCache($cacheKey);
        if ($cachedSummary instanceof AgentQualitySummary) {
            $responseDto->summary = $cachedSummary;
            return $responseDto;
        }
        $responseDto->summary = $this->getAgentQualityServiceOfEndpoints()->buildSummary($agentControlPanelRange);
        // an answer with a part that could not be read is not kept: the next request reads again
        if ($responseDto->summary->unavailableParts === []) {
            $this->writeAgentQualityCache($cacheKey, $responseDto->summary);
        }
        return $responseDto;
    }

    /**
     * The failures of a period grouped by kind (tool time limit, invalid arguments, refused by a gate, model error
     * with its code, run stuck, turn given up and the further kinds of the list) and by the tool or model, each with
     * its count and its newest conversation (id, title, time).
     *
     * @param AdminAgentQualityRangeGetRequestDto $requestDto
     * @return AdminAgentQualityFailuresGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    #[Get('/failures')]
    #[Summary('AgentQuality Failures List')]
    public function listAgentQualityFailures(AdminAgentQualityRangeGetRequestDto $requestDto): AdminAgentQualityFailuresGetResponseDto
    {
        $this->throwForbiddenUnlessAgentQualityAllowed();
        $agentControlPanelRange = AgentControlPanelRange::forDays($requestDto->from, $requestDto->to, AgentQualityService::DEFAULT_DAYS);
        $cacheKey = $this->buildAgentQualityCacheKey('quality.failures', $agentControlPanelRange);
        $agentQualityFailureGroups = $this->readAgentQualityCache($cacheKey);
        if (!$agentQualityFailureGroups instanceof AgentQualityFailureGroups) {
            $agentQualityFailureGroups = $this->getAgentQualityServiceOfEndpoints()->buildFailureGroups($agentControlPanelRange);
            if ($agentQualityFailureGroups->unavailableParts === []) {
                $this->writeAgentQualityCache($cacheKey, $agentQualityFailureGroups);
            }
        }
        $responseDto = new AdminAgentQualityFailuresGetResponseDto();
        $responseDto->rangeFrom = $agentControlPanelRange->fromDay;
        $responseDto->rangeTo = $agentControlPanelRange->toDay;
        $responseDto->failures = $agentQualityFailureGroups->groups;
        $responseDto->isTruncated = $agentQualityFailureGroups->isTruncated;
        $responseDto->unavailableParts = $agentQualityFailureGroups->unavailableParts;
        return $responseDto;
    }

    /**
     * The recorded evaluation runs, the newest first.
     *
     * @param AdminAgentQualityEvalRunsGetRequestDto $requestDto
     * @return AdminAgentQualityEvalRunsGetResponseDto
     * @throws ForbiddenException
     */
    #[Get('/evalRuns')]
    #[Summary('AgentQuality EvalRuns List')]
    public function listAgentQualityEvalRuns(AdminAgentQualityEvalRunsGetRequestDto $requestDto): AdminAgentQualityEvalRunsGetResponseDto
    {
        $this->throwForbiddenUnlessAgentQualityAllowed();
        $responseDto = new AdminAgentQualityEvalRunsGetResponseDto();
        $responseDto->evalRuns = $this->getAgentQualityServiceOfEndpoints()->findEvalRunSummaries($requestDto->limit ?? 20, $requestDto->offset ?? 0);
        return $responseDto;
    }

    /**
     * One recorded evaluation run with a page of its cases.
     *
     * @param AdminAgentQualityEvalRunGetRequestDto $requestDto
     * @return AdminAgentQualityEvalRunGetResponseDto
     * @throws BadRequestException for a verdict that does not exist
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException `eval_run_not_found`
     * @throws ReflectionException
     */
    #[Get('/evalRuns/{evalRunId}', requirements: ['evalRunId' => '\d+'])]
    #[Summary('AgentQuality EvalRun Details')]
    public function getAgentQualityEvalRun(AdminAgentQualityEvalRunGetRequestDto $requestDto): AdminAgentQualityEvalRunGetResponseDto
    {
        $this->throwForbiddenUnlessAgentQualityAllowed();
        $verdicts = $this->readAgentQualityVerdictFilter($requestDto->verdicts);
        $agentQualityService = $this->getAgentQualityServiceOfEndpoints();
        $agentEvalSuiteRun = $agentQualityService->findEvalRun($requestDto->evalRunId);
        if (!$agentEvalSuiteRun instanceof AgentEvalSuiteRun) {
            throw new NotFoundException('eval_run_not_found');
        }
        $responseDto = new AdminAgentQualityEvalRunGetResponseDto();
        $responseDto->evalRun = $agentQualityService->buildEvalRunSummary($agentEvalSuiteRun);
        $responseDto->cases = $agentQualityService->findCasesOfEvalRun($agentEvalSuiteRun, $verdicts, $requestDto->top ?? 200, $requestDto->skip ?? 0);
        $responseDto->caseCount = $agentQualityService->countCasesOfEvalRun($agentEvalSuiteRun, $verdicts);
        return $responseDto;
    }

    /**
     * Drafts an evaluation case from the turn that holds a message of a conversation: the owner's text of the turn as
     * the prompt, the conversation's space and purpose, the skills and tools of the turn as the expectation. Returns
     * the case and a fixture file with it as JSON; writes nothing.
     *
     * @param AdminAgentQualityEvalCasePostRequestDto $requestDto
     * @return AdminAgentQualityEvalCasePostResponseDto
     * @throws BadRequestException when neither `messageId` nor `messageIndex` is sent
     * @throws ForbiddenException
     * @throws NotFoundException `conversation_not_found`, `message_not_found`, `turn_has_no_owner_message`
     * @throws \Doctrine\DBAL\Exception
     */
    #[Post('/evalCases')]
    #[Summary('AgentQuality EvalCase Draft')]
    public function draftAgentQualityEvalCase(AdminAgentQualityEvalCasePostRequestDto $requestDto): AdminAgentQualityEvalCasePostResponseDto
    {
        $this->throwForbiddenUnlessAgentQualityAllowed();
        $responseDto = new AdminAgentQualityEvalCasePostResponseDto();
        $responseDto->evalCase = $this->getAgentQualityServiceOfEndpoints()->buildEvalCaseDraft(
            $requestDto->conversationId,
            $requestDto->messageId,
            $requestDto->messageIndex
        );
        return $responseDto;
    }

    /**
     * The access hook of every quality route, called first. Refuses by default; the application overrides it and
     * returns for the accounts that may read the quality figures of every account's conversations.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentQualityAllowed(): void
    {
        throw new ForbiddenException('The agent quality view is not available for this account.');
    }

    /**
     * For how many seconds the assembled figures and failure groups of a period are served from the cache. Default:
     * {@see AgentAdminReadCacheService::FIGURES_TTL_SECONDS}; 0 = every request reads the tables.
     *
     * @return int
     */
    protected function findAgentQualityCacheSeconds(): int
    {
        return AgentAdminReadCacheService::FIGURES_TTL_SECONDS;
    }

    /**
     * The cache key of a quality read of a period: the read, the two days and the population the reads count.
     *
     * @param string $readName
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return string
     */
    protected function buildAgentQualityCacheKey(string $readName, AgentControlPanelRange $agentControlPanelRange): string
    {
        return AgentAdminReadCacheService::buildCacheKey($readName, [
            'from' => $agentControlPanelRange->fromDay->format('Y-m-d'),
            'to' => $agentControlPanelRange->toDay->format('Y-m-d'),
            'population' => AgentConversationPopulation::ofCurrentEnvironment()->buildCacheKeyPart(),
        ]);
    }

    /**
     * The cached answer of a quality read; null on a miss or with the cache switched off.
     *
     * @param string $cacheKey
     * @return mixed
     */
    protected function readAgentQualityCache(string $cacheKey): mixed
    {
        if ($this->findAgentQualityCacheSeconds() < 1) {
            return null;
        }
        /** @var AgentAdminReadCacheService $agentAdminReadCacheService */
        $agentAdminReadCacheService = DDDService::instance()->getService(AgentAdminReadCacheService::class);
        return $agentAdminReadCacheService->read($cacheKey);
    }

    /**
     * Stores the answer of a quality read for {@see self::findAgentQualityCacheSeconds()} seconds.
     *
     * @param string $cacheKey
     * @param mixed $answer
     * @return void
     */
    protected function writeAgentQualityCache(string $cacheKey, mixed $answer): void
    {
        /** @var AgentAdminReadCacheService $agentAdminReadCacheService */
        $agentAdminReadCacheService = DDDService::instance()->getService(AgentAdminReadCacheService::class);
        $agentAdminReadCacheService->write($cacheKey, $answer, $this->findAgentQualityCacheSeconds());
    }

    /**
     * The verdicts a comma-separated filter names; null when it names none.
     *
     * @param string|null $verdictFilter
     * @return string[]|null
     * @throws BadRequestException for a verdict that does not exist
     */
    protected function readAgentQualityVerdictFilter(?string $verdictFilter): ?array
    {
        $verdicts = [];
        foreach (explode(',', (string)$verdictFilter) as $verdict) {
            $verdict = strtoupper(trim($verdict));
            if ($verdict === '') {
                continue;
            }
            if (!in_array($verdict, AgentEvalSuiteCase::VERDICTS, true)) {
                throw new BadRequestException('`verdicts` holds only ' . implode(', ', AgentEvalSuiteCase::VERDICTS) . '.');
            }
            $verdicts[$verdict] = $verdict;
        }
        return $verdicts === [] ? null : array_values($verdicts);
    }

    protected function getAgentQualityServiceOfEndpoints(): AgentQualityService
    {
        /** @var AgentQualityService $agentQualityService */
        $agentQualityService = DDDService::instance()->getService(AgentQualityService::class);
        return $agentQualityService;
    }
}
