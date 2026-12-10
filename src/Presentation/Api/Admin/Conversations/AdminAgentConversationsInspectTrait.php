<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations;

use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationRunsGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationRunsGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationWorkspaceFilesGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationWorkspaceFilesGetRequestDto;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRuns;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRoundCounts;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesQuery;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesPage;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubjectEntries;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChanges;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLines;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectFilters;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSegmentCounts;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentPeriodCost;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMetric;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMetrics;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectScope;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentAdminReadCacheService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationBackgroundJobsGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationActivityGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationActivityGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationCompactionNodesGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationDelegationsGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationFileChangeDiffGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationFileChangesGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationMessageGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationMessageTextGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationMetricsGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationMetricsGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationRealtimeTokenGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationSandboxGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationStepConfirmationGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationsGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationsGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationTraceGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationTraceGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationWorkedSubjectsGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationWorkedSubjectsGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileChangeDiffGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageContextCompositionGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageSentPayloadGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationToolCallResultGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\Exception\ORMException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The inspection endpoints of an admin API: the list of agent conversations with the figures of each conversation's
 * tree, the metrics of a period, and for one conversation its header, its turn trace, its delegation view, its
 * background jobs, its file changes, its sandbox chronicle, its compaction nodes, the context composition and sent payload of a message and the
 * whole text of a message the trace cut. An application mounts them with one controller of its own, which sets the
 * path prefix, the tag and the access:
 *
 *     #[Route('/ai/agentConversations')]
 *     #[Tag(group: 'AI', name: 'AgentConversations', description: 'Inspection of the agent conversations')]
 *     class AdminAgentConversationsController extends AdminController
 *     {
 *         use AdminAgentConversationsInspectTrait;
 *
 *         protected function throwForbiddenUnlessAgentInspectAllowed(): void { … the application's oversight right … }
 *         protected function findInspectScope(?AdminAgentConversationsGetRequestDto $requestDto): AgentInspectScope { … }
 *     }
 *
 * WHO reads is decided by {@see self::throwForbiddenUnlessAgentInspectAllowed()}, called first by every route; the
 * default refuses everybody. WHICH conversations are read is decided by {@see self::findInspectScope()}: the list and
 * the metrics are narrowed to it, and a single conversation outside it answers 404 like an unknown id. The default
 * scope is the signed-in account's own conversations. After the gate the rows are read with the entity rights lifted
 * (in the service, restored in a `finally`), so an inspector needs no read right on the accounts it inspects.
 *
 * The application's own filters (a client, a site, a campaign) are no part of the package: the scope hook reads them
 * from the request and answers the agent spaces they stand for. The labels of the accounts and the agent spaces of an
 * answer come from {@see self::findInspectAccountLabels()} and {@see self::findInspectAgentSpaceLabels()}.
 *
 * Every open of a conversation of another account is recorded ({@see self::recordInspectOpen()}; default: a log line).
 *
 * The trace is answered at the level of the inspector's trace view policy ({@see self::findInspectTraceViewPolicy()}:
 * {@see AgentTraceViewPolicyService::findPolicyForReader()}, surface INSPECT; package default: DEBUG). The policy comes
 * with the header and with every trace answer (`traceViewPolicy`). The context composition, the sent payload and the
 * whole result of a tool call exist at the DEBUG level only: an inspector below DEBUG is refused there. The live events
 * and the resource figures of a sandbox session are no part of the sandbox route: the sandbox package's own
 * administration serves them while a session exists.
 *
 * Override points: {@see self::throwForbiddenUnlessAgentInspectAllowed()}, {@see self::findInspectScope()},
 * {@see self::recordInspectOpen()}, {@see self::findInspectAccountLabels()},
 * {@see self::findInspectAgentSpaceLabels()}, {@see self::buildInspectRealtimeTokenResponse()} (the inspector's grant of
 * a conversation's change signal for the live transcript; refused by default); the level:
 * {@see AgentTraceViewPolicyService} (same-path subclass — {@see self::findInspectTraceDetailLevel()} stays as a thin
 * delegation to it, the routes no longer ask it). A stored step of the transcript (`GET
 * /{aiConversationId}/stepConfirmations/{stepConfirmationId}`) is read behind the same gate, with who answered it.
 */
trait AdminAgentConversationsInspectTrait
{
    /** @var int Days of the metrics period when the request names no first day */
    protected const int INSPECT_METRICS_DEFAULT_PERIOD_DAYS = 30;

    /**
     * Who may use the inspection endpoints at all. The application checks a right of its own and throws to refuse; the
     * default refuses everybody.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentInspectAllowed(): void
    {
        throw new ForbiddenException('The inspection of agent conversations is not available.');
    }

    /**
     * Which conversations the request may read: the agent spaces and the accounts. For the list and the metrics the
     * request DTO is given, so an application maps its own filters (read from the request) to agent spaces here; for a
     * single conversation it is null. The default: the conversations of the signed-in account.
     *
     * @param AdminAgentConversationsGetRequestDto|null $requestDto the list or metrics request; null for a single conversation
     * @return AgentInspectScope
     */
    protected function findInspectScope(?AdminAgentConversationsGetRequestDto $requestDto): AgentInspectScope
    {
        $agentInspectScope = new AgentInspectScope();
        $signedInAccountId = AuthService::instance()->getAccount()?->id ?? null;
        $agentInspectScope->accountIds = $signedInAccountId !== null ? [$signedInAccountId] : [];
        return $agentInspectScope;
    }

    /**
     * Records that the caller opened a conversation. The default writes a log line when the conversation belongs to
     * another account; an application with an audit trail writes there.
     *
     * @param AIConversation $conversation
     * @return void
     */
    protected function recordInspectOpen(AIConversation $conversation): void
    {
        $signedInAccountId = AuthService::instance()->getAccount()?->id ?? null;
        if (($conversation->accountId ?? null) === $signedInAccountId) {
            return;
        }
        DDDService::instance()->getLogger()->notice('[AgentConversationInspect] conversation of another account opened', [
            'conversationId' => $conversation->id ?? null,
            'conversationAccountId' => $conversation->accountId ?? null,
            'agentSpaceId' => $conversation->agentSpaceId ?? null,
            'openedByAccountId' => $signedInAccountId,
        ]);
    }

    /**
     * The application's labels of accounts named in an answer. The default supplies none.
     *
     * @param int[] $accountIds
     * @return AgentInspectLabels
     */
    protected function findInspectAccountLabels(array $accountIds): AgentInspectLabels
    {
        return new AgentInspectLabels();
    }

    /**
     * The application's labels of agent spaces named in an answer (the name of what the space belongs to). The
     * default supplies none.
     *
     * @param int[] $agentSpaceIds
     * @return AgentInspectLabels
     */
    protected function findInspectAgentSpaceLabels(array $agentSpaceIds): AgentInspectLabels
    {
        return new AgentInspectLabels();
    }

    /**
     * The highest level an inspector reads at: a thin delegation to the inspector's trace view policy without a
     * conversation ({@see self::findInspectTraceViewPolicy()}). Kept for callers of the application; the routes ask
     * the policy of the conversation they read.
     *
     * @return string one of {@see AgentTraceOptions::DETAIL_LEVELS}
     */
    protected function findInspectTraceDetailLevel(): string
    {
        return $this->findInspectTraceViewPolicy(null)->maxDetailLevel;
    }

    /**
     * The trace view policy of the signed-in inspector for one conversation: decided by
     * {@see AgentTraceViewPolicyService::findPolicyForReader()} (surface INSPECT) — the application overrides the
     * service, not this method.
     *
     * @param AIConversation|null $conversation the conversation inspected; null for a read that names none
     * @return AgentTraceViewPolicy
     */
    protected function findInspectTraceViewPolicy(?AIConversation $conversation): AgentTraceViewPolicy
    {
        /** @var AgentTraceViewPolicyService $agentTraceViewPolicyService */
        $agentTraceViewPolicyService = DDDService::instance()->getService(AgentTraceViewPolicyService::class);
        return $agentTraceViewPolicyService->findPolicyForSignedInReader($conversation, AgentTraceViewPolicyService::SURFACE_INSPECT);
    }

    /**
     * One page of the agent conversations in the caller's scope, last activity first, with the figures of each
     * conversation's tree.
     *
     * @param AdminAgentConversationsGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationsGetResponseDto
     * @throws BadRequestException
     * @throws DBALException
     * @throws ForbiddenException
     */
    #[Get('/list')]
    #[Summary('AgentConversations Inspect List')]
    public function listInspectedAgentConversations(
        AdminAgentConversationsGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationsGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $filters = $this->buildInspectFilters($requestDto, false);
        $inspectedConversations = $agentConversationInspectService->findInspectedConversations($filters, $requestDto->limit, $requestDto->offset);
        $responseDto = new AdminAgentConversationsGetResponseDto();
        $responseDto->conversations = $inspectedConversations;
        $responseDto->hasMore = $inspectedConversations->hasMore;
        $responseDto->limit = $inspectedConversations->limit;
        $responseDto->offset = $inspectedConversations->offset;
        $responseDto->accountLabels = $this->findInspectAccountLabels($inspectedConversations->getAccountIds());
        $responseDto->agentSpaceLabels = $this->findInspectAgentSpaceLabels($inspectedConversations->getAgentSpaceIds());
        return $responseDto;
    }

    /**
     * The metrics of a period of the agent conversations in the caller's scope, each with the figure of the period of
     * equal length right before, and how many conversations each segment of the list holds under the list's filters.
     *
     * @param AdminAgentConversationMetricsGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationMetricsGetResponseDto
     * @throws BadRequestException
     * @throws DBALException
     * @throws ForbiddenException
     */
    #[Get('/metrics')]
    #[Summary('AgentConversations Inspect Metrics')]
    public function getInspectedAgentConversationMetrics(
        AdminAgentConversationMetricsGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationMetricsGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $responseDto = new AdminAgentConversationMetricsGetResponseDto();
        $responseDto->segmentCounts = $this->findInspectSegmentCounts($requestDto, $agentConversationInspectService);
        $filters = $this->buildInspectFilters($requestDto, true);
        // the filters hold the caller's scope, so the key does: two callers with different scopes never share an answer
        $cacheKey = $this->buildInspectMetricsCacheKey($filters);
        /** @var AgentAdminReadCacheService $agentAdminReadCacheService */
        $agentAdminReadCacheService = DDDService::instance()->getService(AgentAdminReadCacheService::class);
        $cachedMetrics = $this->findInspectMetricsCacheSeconds() > 0 ? $agentAdminReadCacheService->read($cacheKey) : null;
        if ($cachedMetrics instanceof AgentInspectMetrics) {
            $responseDto->metrics = $cachedMetrics;
            return $responseDto;
        }
        $responseDto->metrics = $agentConversationInspectService->buildInspectMetrics($filters);
        $this->applyPeriodCostToInspectMetrics($responseDto->metrics, $filters);
        $agentAdminReadCacheService->write($cacheKey, $responseDto->metrics, $this->findInspectMetricsCacheSeconds());
        return $responseDto;
    }

    /**
     * The header of one agent conversation: identity, model and settings, the cost and the tokens of its tree, the
     * state of its run, its task plan and how full its context is.
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationGetResponseDto
     * @throws BadRequestException
     * @throws DBALException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Header')]
    public function getInspectedAgentConversation(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->recordInspectOpen($conversation);
        $responseDto = new AdminAgentConversationGetResponseDto();
        $responseDto->header = $agentConversationInspectService->buildConversationHeader($conversation, true);
        $responseDto->traceViewPolicy = $this->findInspectTraceViewPolicy($conversation);
        if (isset($conversation->accountId)) {
            $responseDto->accountLabel = $this->findInspectAccountLabels([$conversation->accountId])->first();
        }
        if (isset($conversation->agentSpaceId)) {
            $responseDto->agentSpaceLabel = $this->findInspectAgentSpaceLabels([$conversation->agentSpaceId])->first();
        }
        return $responseDto;
    }

    /**
     * The turn trace of one agent conversation: a window of its turns with their steps.
     *
     * @param AdminAgentConversationTraceGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationTraceGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ORMException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/trace', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Turn Trace')]
    public function getInspectedAgentConversationTrace(
        AdminAgentConversationTraceGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationTraceGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $agentTraceViewPolicy = $this->findInspectTraceViewPolicy($conversation);
        $options = AgentTraceOptions::of(
            $agentTraceViewPolicy->resolveDetailLevel($requestDto->detailLevel),
            $requestDto->fromTurnNumber,
            $requestDto->limit,
            $requestDto->afterMessageIndex,
            $requestDto->includeTruncated
        );
        $options->onlySubject = $requestDto->findOnlySubject();
        $responseDto = new AdminAgentConversationTraceGetResponseDto();
        $responseDto->trace = $agentConversationInspectService->buildTurnTraces($conversation, $options, true);
        $responseDto->traceViewPolicy = $agentTraceViewPolicy;
        return $responseDto;
    }

    /**
     * The delegation view of one agent conversation: its sub-agents with their runs and totals, its batches and the
     * windows in which it waited for them.
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationDelegationsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/delegations', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Delegations')]
    public function getInspectedAgentConversationDelegations(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationDelegationsGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationDelegationsGetResponseDto();
        $responseDto->delegationTree = $agentConversationInspectService->buildDelegationTree($conversation, $this->buildInspectTraceOptions($conversation), true);
        return $responseDto;
    }

    /**
     * The background jobs of one agent conversation (of the root of its tree: a sub-agent's conversation lists its root's
     * jobs), newest first, at most 200, with every field: kind, reference, label, state, who started it, deadline,
     * checks, end, report and outcome. Empty when the inspector reads the answers only (the jobs are steps of the agent's
     * work).
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationBackgroundJobsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/backgroundJobs', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Background Jobs')]
    public function getInspectedAgentConversationBackgroundJobs(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationBackgroundJobsGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationBackgroundJobsGetResponseDto();
        $responseDto->elements = $this->buildInspectTraceOptions($conversation)->isResultOnly()
            ? AgentBackgroundJobs::newInstance()
            : $agentConversationInspectService->findBackgroundJobs($conversation, true);
        return $responseDto;
    }

    /**
     * The recorded file changes of one agent conversation, oldest first.
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationFileChangesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/fileChanges', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect File Changes')]
    public function getInspectedAgentConversationFileChanges(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationFileChangesGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationFileChangesGetResponseDto();
        $responseDto->fileChanges = new AgentTraceFileChanges();
        $options = $this->buildInspectTraceOptions($conversation);
        // the file changes are steps of the agent's work: an inspector of the answers only gets none
        if ($options->isResultOnly()) {
            return $responseDto;
        }
        $agentTraceFileChanges = $agentConversationInspectService->findFileChanges($conversation, $options->isDebug(), true);
        foreach ($agentTraceFileChanges as $agentTraceFileChange) {
            $responseDto->fileChanges->add($agentTraceFileChange);
        }
        return $responseDto;
    }

    /**
     * The files of one agent conversation for the tab "Arbeitsbereich":
     * every recorded file change, downloads included, and the files the calls' outcomes name; each with its round,
     * step, job and folder, the drive's state for the reader (under the reader's own drive rights) and the marks shown
     * and posted; the counts per round for the filter chips; the files the calls looked for and did not store. Empty when
     * the inspector reads the answers only.
     *
     * @param AdminAgentConversationWorkspaceFilesGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationWorkspaceFilesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/workspaceFiles', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Workspace Files')]
    public function getInspectedAgentConversationWorkspaceFiles(
        AdminAgentConversationWorkspaceFilesGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationWorkspaceFilesGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationWorkspaceFilesGetResponseDto();
        $responseDto->workspace = new AgentInspectConversationFilesPage();
        if ($this->buildInspectTraceOptions($conversation)->isResultOnly()) {
            return $responseDto;
        }
        $agentInspectConversationFilesQuery = new AgentInspectConversationFilesQuery();
        $agentInspectConversationFilesQuery->turnNumber = $requestDto->turnNumber;
        $agentInspectConversationFilesQuery->changeTypes = AgentInspectConversationFilesQuery::splitCodes($requestDto->changeTypes);
        $agentInspectConversationFilesQuery->states = AgentInspectConversationFilesQuery::splitCodes($requestDto->states);
        $agentInspectConversationFilesQuery->onlyPosted = (bool)($requestDto->onlyPosted ?? false);
        $agentInspectConversationFilesQuery->onlyShown = (bool)($requestDto->onlyShown ?? false);
        $agentInspectConversationFilesQuery->agentBackgroundJobId = $requestDto->agentBackgroundJobId;
        $agentInspectConversationFilesQuery->stepId = $requestDto->stepId;
        $agentInspectConversationFilesQuery->limit = $requestDto->limit;
        $agentInspectConversationFilesQuery->offset = $requestDto->offset;
        $responseDto->workspace = $agentConversationInspectService->findConversationFiles($conversation, $agentInspectConversationFilesQuery, true);
        return $responseDto;
    }

    /**
     * Every run of one agent conversation's background-job tools, newest first:
     * detached runs with their job and runs that ended in their step ("lief im Schritt"), each with the outcome of the
     * call that started it and its files; the counts per round. Empty when the inspector reads the answers only.
     *
     * @param AdminAgentConversationRunsGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationRunsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/runs', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Runs')]
    public function getInspectedAgentConversationRuns(
        AdminAgentConversationRunsGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationRunsGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationRunsGetResponseDto();
        $responseDto->runs = new AgentInspectRuns();
        $responseDto->roundCounts = new AgentInspectRoundCounts();
        if ($this->buildInspectTraceOptions($conversation)->isResultOnly()) {
            return $responseDto;
        }
        $agentInspectRunsPage = $agentConversationInspectService->findRuns($conversation, $requestDto->turnNumber, true);
        $responseDto->runs = $agentInspectRunsPage->runs;
        $responseDto->roundCounts = $agentInspectRunsPage->roundCounts;
        return $responseDto;
    }

    /**
     * The records one agent conversation (with its sub-agents when it is the root of a run) worked on, oldest first:
     * facts only — which record, how often changed or held, the first and the newest call, the record's name and link.
     * Empty when the inspector reads the answers only.
     *
     * @param AdminAgentConversationWorkedSubjectsGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService
     * @return AdminAgentConversationWorkedSubjectsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/workedSubjects', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Worked Subjects')]
    public function getInspectedAgentConversationWorkedSubjects(
        AdminAgentConversationWorkedSubjectsGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService
    ): AdminAgentConversationWorkedSubjectsGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationWorkedSubjectsGetResponseDto();
        $responseDto->workedSubjects = new AIConversationWorkedSubjectEntries();
        if ($this->buildInspectTraceOptions($conversation)->isResultOnly()) {
            return $responseDto;
        }
        $isRootOfRun = $conversation->getTreeRootConversationId() === (int)$conversation->id;
        $limit = min(max(1, $requestDto->limit ?? AIConversationWorkedSubjectsService::MAX_ROWS_PER_READ), AIConversationWorkedSubjectsService::MAX_ROWS_PER_READ);
        $page = $aIConversationWorkedSubjectsService->findWorkedSubjectsOfConversation($conversation, $isRootOfRun, $requestDto->afterId, $limit);
        $pageRows = $page->getElements();
        $responseDto->nextAfterId = count($pageRows) === $limit ? (int)end($pageRows)->id : null;
        $responseDto->workedSubjects = $aIConversationWorkedSubjectsService->describeWorkedSubjects($page);
        return $responseDto;
    }

    /**
     * One recorded file change of an agent conversation with its whole diff.
     *
     * @param AdminAgentConversationFileChangeDiffGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationFileChangeDiffGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/fileChanges/{fileChangeId}/diff', requirements: ['aiConversationId' => '\d+', 'fileChangeId' => '\d+'])]
    #[Summary('AgentConversation Inspect FileChange Diff')]
    public function getInspectedAgentConversationFileChangeDiff(
        AdminAgentConversationFileChangeDiffGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationFileChangeDiffGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $fileChange = $agentConversationInspectService->findFileChange($requestDto->fileChangeId, true);
        if ($fileChange === null || ($fileChange->aiConversationId ?? null) !== ($conversation->id ?? null)) {
            throw new NotFoundException('The conversation holds no file change with this id.');
        }
        $responseDto = new AIConversationFileChangeDiffGetResponseDto();
        $responseDto->fileChange = $agentConversationInspectService->buildTraceFileChange($fileChange, true);
        $responseDto->diff = $agentConversationInspectService->readFileChangeDiff($fileChange);
        return $responseDto;
    }

    /**
     * The sandbox view of one agent conversation from what is stored: its shell commands and file changes in time
     * order and the touched files by mount.
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationSandboxGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/sandbox', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Sandbox Chronicle')]
    public function getInspectedAgentConversationSandbox(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationSandboxGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationSandboxGetResponseDto();
        $responseDto->sandboxChronicle = $agentConversationInspectService->buildSandboxChronicle($conversation, $this->buildInspectTraceOptions($conversation), true);
        return $responseDto;
    }

    /**
     * The compaction nodes of one agent conversation, in order, each with its summary.
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationCompactionNodesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/compactionNodes', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Compaction Nodes')]
    public function getInspectedAgentConversationCompactionNodes(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationCompactionNodesGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AdminAgentConversationCompactionNodesGetResponseDto();
        $responseDto->compactionNodes = $agentConversationInspectService->findCompactionNodes($conversation, true);
        return $responseDto;
    }

    /**
     * What the model call that produced one message of an agent conversation was made of, and the compaction
     * threshold of the conversation. Any message can be asked for.
     *
     * @param AdminAgentConversationMessageGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationMessageContextCompositionGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/messages/{messageId}/contextComposition', requirements: ['aiConversationId' => '\d+', 'messageId' => '\d+'])]
    #[Summary('AgentConversation Inspect Message Context Composition')]
    public function getInspectedAgentConversationMessageContextComposition(
        AdminAgentConversationMessageGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationMessageContextCompositionGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->throwForbiddenUnlessInspectDebugLevel($conversation);
        $contextComposition = $agentConversationInspectService->buildContextComposition($conversation, $requestDto->messageId, true);
        $responseDto = new AIConversationMessageContextCompositionGetResponseDto();
        $responseDto->messageId = $requestDto->messageId;
        $responseDto->messageIndex = $contextComposition->messageIndex;
        $responseDto->composition = $contextComposition->composition;
        $responseDto->compactionThreshold = $contextComposition->compactionThreshold;
        $responseDto->isReconstructed = $contextComposition->isReconstructed;
        return $responseDto;
    }

    /**
     * The payload of the model call that produced one message of an agent conversation: the stored one, else a
     * rebuilt one.
     *
     * @param AdminAgentConversationMessageGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationMessageSentPayloadGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/messages/{messageId}/sentPayload', requirements: ['aiConversationId' => '\d+', 'messageId' => '\d+'])]
    #[Summary('AgentConversation Inspect Message Sent Payload')]
    public function getInspectedAgentConversationMessageSentPayload(
        AdminAgentConversationMessageGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationMessageSentPayloadGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->throwForbiddenUnlessInspectDebugLevel($conversation);
        $sentPayload = $agentConversationInspectService->buildSentPayload($conversation, $requestDto->messageId, true);
        $responseDto = new AIConversationMessageSentPayloadGetResponseDto();
        $responseDto->payload = $sentPayload->payload;
        $responseDto->isStoredPayload = $sentPayload->isStoredPayload;
        return $responseDto;
    }

    /**
     * The whole stored result of one tool call of an agent conversation: the read behind a result the trace cut.
     *
     * @param AdminAgentConversationMessageGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationToolCallResultGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/toolCalls/{messageId}/result', requirements: ['aiConversationId' => '\d+', 'messageId' => '\d+'])]
    #[Summary('AgentConversation Inspect ToolCall Result')]
    public function getInspectedAgentConversationToolCallResult(
        AdminAgentConversationMessageGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationToolCallResultGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->throwForbiddenUnlessInspectDebugLevel($conversation);
        $responseDto = new AIConversationToolCallResultGetResponseDto();
        $responseDto->messageId = $requestDto->messageId;
        $responseDto->result = $agentConversationInspectService->readToolCallResult($conversation, $requestDto->messageId, true);
        $responseDto->resultChars = mb_strlen($responseDto->result);
        return $responseDto;
    }

    /**
     * One message of an agent conversation with its whole text (the owner's message, a text of the assistant, a
     * signal): the read behind a text the trace cut. Open at both levels, like the texts of the trace.
     *
     * @param AdminAgentConversationMessageGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationMessageTextGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ORMException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/messages/{messageId}/text', requirements: ['aiConversationId' => '\d+', 'messageId' => '\d+'])]
    #[Summary('AgentConversation Inspect Message Text')]
    public function getInspectedAgentConversationMessageText(
        AdminAgentConversationMessageGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationMessageTextGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $options = $this->buildInspectTraceOptions($conversation);
        // a truncated row is part of an admin's trace at the debug level only, so only there its text is read
        $options->includeTruncated = $options->isDebug();
        $responseDto = new AdminAgentConversationMessageTextGetResponseDto();
        $responseDto->message = $agentConversationInspectService->readMessageWithWholeText($conversation, $requestDto->messageId, $options, true);
        return $responseDto;
    }

    /**
     * One stored step of an inspected conversation, read-only: the step an `OwnerStepConfirmation` widget of an answer
     * names, with its status, its result once run, its bundle as stored and who answered it (the account label of
     * {@see self::findInspectAccountLabels()}). The transcript of the inspection shows it in place of the owner's Run
     * and Discard; nothing is claimed, expired or run by this read. 404 for a conversation outside the inspector's
     * scope and for a step of another conversation.
     *
     * @param AdminAgentConversationStepConfirmationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AgentStepConfirmationsService $agentStepConfirmationsService
     * @return AIConversationStepConfirmationGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/stepConfirmations/{stepConfirmationId}', requirements: ['aiConversationId' => '\d+', 'stepConfirmationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Step Confirmation')]
    public function getInspectedAgentConversationStepConfirmation(
        AdminAgentConversationStepConfirmationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AgentStepConfirmationsService $agentStepConfirmationsService
    ): AIConversationStepConfirmationGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $agentStepConfirmation = $agentStepConfirmationsService->findStepOfConversation((int)$conversation->id, $requestDto->stepConfirmationId);
        if (!$agentStepConfirmation instanceof AgentStepConfirmation) {
            throw new NotFoundException('The step does not exist.');
        }
        $responseDto = new AIConversationStepConfirmationGetResponseDto();
        $responseDto->agentStepConfirmation = $agentStepConfirmation;
        $responseDto->bundleSteps = $agentStepConfirmationsService->findStepsOfBundle($agentStepConfirmation);
        $responseDto->bundleHash = AgentStepConfirmation::computeBundleHash($responseDto->bundleSteps);
        $answeredByAccountId = $agentStepConfirmation->answeredByAccountId ?? null;
        if ($answeredByAccountId !== null) {
            foreach ($this->findInspectAccountLabels([$answeredByAccountId])->getElements() as $accountLabel) {
                if ($accountLabel->id === $answeredByAccountId && $accountLabel->label !== '') {
                    // a label people read: text-direction and invisible characters shown as code points
                    $responseDto->answeredByName = UnsafeNameCharacters::escapeUnsafeNameCharacters($accountLabel->label);
                }
            }
        }
        return $responseDto;
    }

    /**
     * The read grant of an inspected conversation's change signal: the inspection follows a running conversation live
     * (run status, new steps and messages) through the same signal as the owner's chat, read-only. The transport is the
     * application's ({@see self::buildInspectRealtimeTokenResponse()}); without it the route answers 404 and the screen
     * falls back to reading at an interval.
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AdminAgentConversationRealtimeTokenGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/realtimeToken', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Realtime Token')]
    public function getInspectedAgentConversationRealtimeToken(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AdminAgentConversationRealtimeTokenGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        return $this->buildInspectRealtimeTokenResponse($conversation);
    }

    /**
     * What the inspected conversation's running turn is doing, read-only: the step lines of the turn (the line the
     * owner's chat narrated where it did, else the step in words; never a narrator call, so looking costs no model
     * call), whether the turn runs, the background jobs whose end is not reported yet. The same answer as the owner's
     * activity read; no Stop. No lines and no jobs when the inspector reads the answers only.
     *
     * @param AdminAgentConversationActivityGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationActivityGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/activity', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Inspect Activity')]
    public function getInspectedAgentConversationActivity(
        AdminAgentConversationActivityGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationActivityGetResponseDto {
        $this->throwForbiddenUnlessAgentInspectAllowed();
        $conversation = $this->findInspectableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $readerActivity = $agentConversationInspectService->findReaderActivity($conversation, $requestDto->turnMessageId, true);
        $responseDto = new AIConversationActivityGetResponseDto();
        $responseDto->turnMessageId = $readerActivity->turnMessageId;
        $responseDto->turnRunning = $readerActivity->turnRunning;
        // a reader of the answers only sees neither the steps nor the background jobs (as the background jobs route)
        $isResultOnly = $this->buildInspectTraceOptions($conversation)->isResultOnly();
        $responseDto->elements = $isResultOnly ? new AgentActivityLines() : $readerActivity->elements;
        $responseDto->runningBackgroundJobs = $isResultOnly ? AgentBackgroundJobs::newInstance() : $readerActivity->runningBackgroundJobs;
        if (!$isResultOnly) {
            // the live strip of the conversation view
            $responseDto->livePhases = $readerActivity->livePhases;
            $responseDto->turnStartedAt = $readerActivity->turnStartedAt;
            $responseDto->stepCount = $readerActivity->stepCount;
            $responseDto->pendingScanFileCount = $readerActivity->pendingScanFileCount;
            $responseDto->taskPlanItemCount = $readerActivity->taskPlanItemCount;
            $responseDto->taskPlanDoneItemCount = $readerActivity->taskPlanDoneItemCount;
            $responseDto->taskPlanCurrentItemTitle = $readerActivity->taskPlanCurrentItemTitle;
        }
        return $responseDto;
    }

    /**
     * The token of the application's realtime transport for a conversation the inspector may read. The default has no
     * transport and answers 404 (the screen reads at an interval instead).
     *
     * @param AIConversation $conversation a conversation inside the inspector's scope
     * @return AdminAgentConversationRealtimeTokenGetResponseDto
     * @throws NotFoundException
     */
    protected function buildInspectRealtimeTokenResponse(AIConversation $conversation): AdminAgentConversationRealtimeTokenGetResponseDto
    {
        throw new NotFoundException('The application has no realtime signal for an inspection.');
    }

    /**
     * The conversation of an id inside the caller's scope; an unknown id and one outside the scope answer alike. The
     * conversation of a sub-agent is inside the scope when it lies in it by its own account and space.
     *
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param int $aiConversationId
     * @return AIConversation
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    protected function findInspectableConversation(AgentConversationInspectService $agentConversationInspectService, int $aiConversationId): AIConversation
    {
        $conversation = $agentConversationInspectService->findConversation($aiConversationId, true);
        if ($conversation === null
            || !$this->findInspectScope(null)->containsConversationOf($conversation->accountId ?? null, $conversation->agentSpaceId ?? null)) {
            throw new NotFoundException('The conversation does not exist.');
        }
        return $conversation;
    }

    /**
     * The filters of a list or metrics request, narrowed to the caller's scope.
     *
     * @param AdminAgentConversationsGetRequestDto $requestDto
     * @param bool $withDefaultPeriod whether a request without a first day gets the default period (the metrics)
     * @return AgentInspectFilters
     * @throws BadRequestException a day that is no `YYYY-MM-DD`, an unknown segment
     */
    protected function buildInspectFilters(AdminAgentConversationsGetRequestDto $requestDto, bool $withDefaultPeriod): AgentInspectFilters
    {
        $filters = new AgentInspectFilters();
        $firstDay = $this->parseInspectDay($requestDto->from);
        $lastDay = $this->parseInspectDay($requestDto->to);
        if ($withDefaultPeriod && $firstDay === null) {
            $lastDay ??= $this->parseInspectDay(gmdate('Y-m-d'));
            $firstDay = DateTime::fromTimestamp($lastDay->getTimestamp() - (self::INSPECT_METRICS_DEFAULT_PERIOD_DAYS - 1) * 86400);
        }
        if ($withDefaultPeriod && $lastDay === null) {
            $lastDay = $this->parseInspectDay(gmdate('Y-m-d'));
        }
        $filters->activeFrom = $firstDay;
        // the last day is inclusive: the period ends at the start of the day after
        $filters->activeUntil = $lastDay !== null ? DateTime::fromTimestamp($lastDay->getTimestamp() + 86400) : null;
        if ($filters->activeFrom !== null && $filters->activeUntil !== null && $filters->activeUntil->getTimestamp() <= $filters->activeFrom->getTimestamp()) {
            throw new BadRequestException('The last day of the period lies before its first day.');
        }
        $filters->accountIds = $this->parseInspectIdList($requestDto->accountIds);
        $filters->agentSpaceIds = $this->parseInspectIdList($requestDto->agentSpaceIds);
        $filters->purposeName = $this->parseInspectText($requestDto->purposeName);
        $runStates = array_values(array_filter(array_map('trim', explode(',', (string)$requestDto->runStates)), static fn (string $runState): bool => $runState !== ''));
        $filters->runStates = $runStates !== [] ? $runStates : null;
        $filters->origin = $this->parseInspectText($requestDto->origin);
        $filters->chatChannelId = $this->parseInspectText($requestDto->chatChannelId);
        $filters->modelName = $this->parseInspectText($requestDto->modelName);
        $filters->toolName = $this->parseInspectText($requestDto->toolName);
        $filters->loadedSkillName = $this->parseInspectText($requestDto->loadedSkillName);
        $filters->minimumCostInUSD = $requestDto->minimumCostInUSD;
        $filters->searchTerm = $this->parseInspectText($requestDto->search);
        $segment = $this->parseInspectText($requestDto->segment) ?? AgentInspectFilters::SEGMENT_ALL;
        if (!in_array($segment, AgentInspectFilters::SEGMENTS, true)) {
            throw new BadRequestException('Unknown segment: one of ' . implode(', ', AgentInspectFilters::SEGMENTS) . ' is expected.');
        }
        $filters->segment = $segment;
        $sortOrder = $this->parseInspectText($requestDto->sortBy) ?? AgentInspectFilters::SORT_LAST_ACTIVITY;
        if (!in_array($sortOrder, AgentInspectFilters::SORT_ORDERS, true)) {
            throw new BadRequestException('Unknown order: one of ' . implode(', ', AgentInspectFilters::SORT_ORDERS) . ' is expected.');
        }
        $filters->sortOrder = $sortOrder;
        // the population of every admin figure: this environment, evaluation runs only when asked for
        $filters->includesEvalRuns = $requestDto->includeEvalRuns;
        $filters->environment = AIConversationsService::currentEnvironment();
        $this->findInspectScope($requestDto)->applyToFilters($filters);
        return $filters;
    }

    /**
     * The cost of the metrics strip: without a narrowing filter the one cost figure of the period, read by the same
     * method as the control-panel statistics ({@see AgentControlPanelStatisticsService::findPeriodCost()}, with the
     * application's usage log of {@see self::findAIUsagePerBucketOfInspectMetrics()}), so both screens answer the same
     * number for the same window; the average follows. A narrowed list keeps the cost of the selected conversations'
     * trees ({@see AgentInspectMetrics::COST_SOURCE_CONVERSATION_TREES}): the usage log knows no list filter.
     *
     * @param AgentInspectMetrics $agentInspectMetrics
     * @param AgentInspectFilters $filters
     * @return void
     * @throws DBALException
     */
    protected function applyPeriodCostToInspectMetrics(AgentInspectMetrics $agentInspectMetrics, AgentInspectFilters $filters): void
    {
        if ($this->isInspectListNarrowedBeyondThePopulation($filters) || $filters->activeFrom === null || $filters->activeUntil === null) {
            $agentInspectMetrics->costSource = AgentInspectMetrics::COST_SOURCE_CONVERSATION_TREES;
            return;
        }
        /** @var AgentControlPanelStatisticsService $agentControlPanelStatisticsService */
        $agentControlPanelStatisticsService = DDDService::instance()->getService(AgentControlPanelStatisticsService::class);
        $population = AgentConversationPopulation::of($filters->environment, $filters->includesEvalRuns);
        $periodCost = $this->findPeriodCostOfInspectWindow($agentControlPanelStatisticsService, $population, $filters->activeFrom, $filters->activeUntil);
        $previousCostInUSD = null;
        if ($agentInspectMetrics->previousActiveFrom !== null && $agentInspectMetrics->previousActiveUntil !== null) {
            $previousCostInUSD = $this->findPeriodCostOfInspectWindow(
                $agentControlPanelStatisticsService,
                $population,
                $agentInspectMetrics->previousActiveFrom,
                $agentInspectMetrics->previousActiveUntil
            )->costInUSD;
        }
        $agentInspectMetrics->costInUSD = AgentInspectMetric::of($periodCost->costInUSD, $previousCostInUSD);
        $agentInspectMetrics->costSource = $periodCost->costSource;
        $agentInspectMetrics->costDataAvailableFrom = $periodCost->costDataAvailableFrom;
        $conversationCount = $agentInspectMetrics->conversationCount->value ?? null;
        $previousConversationCount = $agentInspectMetrics->conversationCount->previousValue ?? null;
        $agentInspectMetrics->averageCostInUSD = AgentInspectMetric::of(
            $periodCost->costInUSD !== null && $conversationCount > 0 ? round($periodCost->costInUSD / $conversationCount, 6) : null,
            $previousCostInUSD !== null && $previousConversationCount > 0 ? round($previousCostInUSD / $previousConversationCount, 6) : null
        );
    }

    /**
     * The period cost of a window of the strip (`$until` is exclusive, the statistics' end inclusive).
     *
     * @param AgentControlPanelStatisticsService $agentControlPanelStatisticsService
     * @param AgentConversationPopulation $population
     * @param DateTime $from
     * @param DateTime $until
     * @return AgentPeriodCost
     * @throws DBALException
     */
    protected function findPeriodCostOfInspectWindow(
        AgentControlPanelStatisticsService $agentControlPanelStatisticsService,
        AgentConversationPopulation $population,
        DateTime $from,
        DateTime $until
    ): AgentPeriodCost {
        $to = (clone $until)->modify('-1 second');
        return $agentControlPanelStatisticsService->findPeriodCost($from, $to, $population, $this->findAIUsagePerBucketOfInspectMetrics($from, $to));
    }

    /**
     * Override point: the application's usage log of a window of the metrics strip — the same answer as the control
     * panel's `findAIUsagePerBucket()` of that window (granularity `DAY`). Default: empty, the cost comes from the
     * message rows, as the control panel's does without a usage log.
     *
     * @param DateTime $from
     * @param DateTime $to the end of the window (inclusive)
     * @return AgentAIUsagePerBucket
     */
    protected function findAIUsagePerBucketOfInspectMetrics(DateTime $from, DateTime $to): AgentAIUsagePerBucket
    {
        return new AgentAIUsagePerBucket();
    }

    /**
     * Whether a list filter beyond the period and the population (environment, evaluation runs) and the segment ALL
     * narrows the list: then the period cost of the population is not the cost of the list.
     *
     * @param AgentInspectFilters $filters
     * @return bool
     */
    protected function isInspectListNarrowedBeyondThePopulation(AgentInspectFilters $filters): bool
    {
        return $filters->accountIds !== null
            || $filters->agentSpaceIds !== null
            || !$filters->includesAccountLevelConversations
            || $filters->purposeName !== null
            || $filters->runStates !== null
            || $filters->origin !== null
            || $filters->modelName !== null
            || $filters->toolName !== null
            || $filters->loadedSkillName !== null
            || $filters->minimumCostInUSD !== null
            || ($filters->searchTerm !== null && trim($filters->searchTerm) !== '')
            || $filters->segment !== AgentInspectFilters::SEGMENT_ALL;
    }

    /**
     * For how many seconds the metrics of a period and a set of filters are served from the cache. Default:
     * {@see AgentAdminReadCacheService::FIGURES_TTL_SECONDS}; 0 = every request reads the tables.
     *
     * @return int
     */
    protected function findInspectMetricsCacheSeconds(): int
    {
        return AgentAdminReadCacheService::FIGURES_TTL_SECONDS;
    }

    /**
     * The cache key of the metrics of a set of filters: every filter, the period to the second.
     *
     * @param AgentInspectFilters $filters
     * @return string
     */
    protected function buildInspectMetricsCacheKey(AgentInspectFilters $filters, string $figuresName = 'inspect.metrics'): string
    {
        $filterValues = [];
        foreach (get_object_vars($filters) as $filterName => $filterValue) {
            $filterValues[$filterName] = $filterValue instanceof \DateTimeInterface ? $filterValue->format('Y-m-d H:i:s') : $filterValue;
        }
        return AgentAdminReadCacheService::buildCacheKey($figuresName, $filterValues);
    }

    /**
     * How many conversations each segment of the list holds under the list's filters of the request (its period as the
     * list reads it), cached like the metrics.
     *
     * @param AdminAgentConversationsGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AgentInspectSegmentCounts
     * @throws BadRequestException
     * @throws DBALException
     */
    protected function findInspectSegmentCounts(
        AdminAgentConversationsGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService
    ): AgentInspectSegmentCounts {
        $listFilters = $this->buildInspectFilters($requestDto, false);
        // the segment and the order do not change a count: one cache entry serves every segment and order
        $listFilters->segment = AgentInspectFilters::SEGMENT_ALL;
        $listFilters->sortOrder = AgentInspectFilters::SORT_LAST_ACTIVITY;
        $cacheKey = $this->buildInspectMetricsCacheKey($listFilters, 'inspect.segmentCounts');
        /** @var AgentAdminReadCacheService $agentAdminReadCacheService */
        $agentAdminReadCacheService = DDDService::instance()->getService(AgentAdminReadCacheService::class);
        $cachedSegmentCounts = $this->findInspectMetricsCacheSeconds() > 0 ? $agentAdminReadCacheService->read($cacheKey) : null;
        if ($cachedSegmentCounts instanceof AgentInspectSegmentCounts) {
            return $cachedSegmentCounts;
        }
        $segmentCounts = $agentConversationInspectService->countInspectedConversationsBySegment($listFilters);
        $agentAdminReadCacheService->write($cacheKey, $segmentCounts, $this->findInspectMetricsCacheSeconds());
        return $segmentCounts;
    }

    /**
     * Refuses the reads that exist at the DEBUG level only (the context composition, the sent payload, the whole
     * result of a tool call) for an inspector whose trace view policy does not reach DEBUG
     * ({@see self::findInspectTraceViewPolicy()}).
     *
     * @param AIConversation|null $conversation the conversation inspected; null = the policy without a conversation
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessInspectDebugLevel(?AIConversation $conversation = null): void
    {
        if (!$this->buildInspectTraceOptions($conversation)->isDebug()) {
            throw new ForbiddenException('This view needs the debug level of the inspection.');
        }
    }

    /**
     * @param AIConversation|null $conversation the conversation inspected; null = the policy without a conversation
     * @return AgentTraceOptions The options of the views beside the trace, at the inspector's highest level
     */
    protected function buildInspectTraceOptions(?AIConversation $conversation = null): AgentTraceOptions
    {
        return AgentTraceOptions::of($this->findInspectTraceViewPolicy($conversation)->maxDetailLevel);
    }

    /**
     * @param string|null $day `YYYY-MM-DD`
     * @return DateTime|null the start of the day in UTC; null for no value
     * @throws BadRequestException
     */
    protected function parseInspectDay(?string $day): ?DateTime
    {
        $day = $day !== null ? trim($day) : '';
        if ($day === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $dayParts) !== 1 || !checkdate((int)$dayParts[2], (int)$dayParts[3], (int)$dayParts[1])) {
            throw new BadRequestException('A day is expected as YYYY-MM-DD.');
        }
        return DateTime::fromTimestamp((int)gmmktime(0, 0, 0, (int)$dayParts[2], (int)$dayParts[3], (int)$dayParts[1]));
    }

    /**
     * @param string|null $idList ids separated by commas
     * @return int[]|null null for no value
     * @throws BadRequestException
     */
    protected function parseInspectIdList(?string $idList): ?array
    {
        $idList = $idList !== null ? trim($idList) : '';
        if ($idList === '') {
            return null;
        }
        $ids = [];
        foreach (explode(',', $idList) as $idText) {
            $idText = trim($idText);
            if ($idText === '') {
                continue;
            }
            if (!ctype_digit($idText) || strlen($idText) > 18) {
                throw new BadRequestException('Ids are expected as whole numbers separated by commas.');
            }
            $ids[] = (int)$idText;
        }
        return array_values(array_unique($ids));
    }

    /**
     * @param string|null $text
     * @return string|null the trimmed text; null for no value
     */
    protected function parseInspectText(?string $text): ?string
    {
        $text = $text !== null ? trim($text) : '';
        return $text !== '' ? $text : null;
    }
}
