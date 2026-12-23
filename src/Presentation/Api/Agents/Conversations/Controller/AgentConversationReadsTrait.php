<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionLayerStatus;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\AgentActivityLinesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentReasoningEffortDecisionsService;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\AI\Services\Drives\AgentFileSearchResultsService;
use DDD\Domain\Base\Entities\QueryOptions\FiltersOptions;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AgentAccountRealtimeMessagesGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AgentAccountRealtimeMessagesGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationActivityGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationActivityGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileSearchGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileSearchMoreRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileSearchGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageContextGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageContextGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageSearchGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageSearchGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessagesGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessagesGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationRunStateGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationRunStateGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationSearchGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationSearchGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationsGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationsGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The read routes of the agent chat for an application's conversations controller (routes relative to the
 * controller's `#[Route]`): the conversation, its run state (the polling read), its messages page, the activity lines
 * of a turn, the in-conversation search, the context around one message, the search across conversations, the list
 * of the caller's conversations, the account-level realtime read (a client that shows no conversation) and the file
 * search widget's reads (the stored `findFiles` search of a call, and the same search run again). Every body is a protected `build…Response()` an application calls from its own
 * redeclared route. Error outcomes: an unknown, foreign or hidden id is NotFoundException (HTTP 404, the web client's
 * `notFound`); a refusal of the application's gate ({@see self::authorizeConversationAccess()}) is ForbiddenException
 * (HTTP 403, `forbidden`).
 */
trait AgentConversationReadsTrait
{
    use AgentConversationControllerHooksTrait;

    /**
     * Lists the caller's conversations that are visible to it.
     *
     * @param AIConversationsGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @return AIConversationsGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    #[Get('/listAllConversations')]
    #[Summary('AIConversations list')]
    public function listAllConversations(
        AIConversationsGetRequestDto &$requestDto,
        AIConversationsService $aiConversationsService
    ): AIConversationsGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildAllConversationsListResponse($requestDto, $aiConversationsService);
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function buildAllConversationsListResponse(
        AIConversationsGetRequestDto &$requestDto,
        AIConversationsService $aiConversationsService
    ): AIConversationsGetResponseDto {
        /** @var AIConversations $aiConversationsClassName the repository reads the options of the application's class */
        $aiConversationsClassName = $this->getClassNameTheApplicationUsesFor(AIConversations::class);
        $aiConversationsClassName::getDefaultQueryOptions()->setQueryOptionsFromRequestDto($requestDto);
        $aiConversationsService->throwErrors = true;
        $this->hideAgentForensicsUnlessImpersonating();
        $responseDto = new AIConversationsGetResponseDto();
        $agentSpaceConversationsFilter = $this->buildAgentSpaceConversationsFilterOfRequest($requestDto);
        $responseDto->aiConversations = $aiConversationsService->findAllVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter);
        // the query fetch-joins the relations a database load serves; a relation loaded by a method or another
        // repository (e.g. `expand=agentSpace(expand=agentSpaceChoice)`) is loaded only here
        $responseDto->aiConversations->expand();
        $responseDto->totalCount = $aiConversationsService->countVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter);
        if ($requestDto->includeCountsByAgentSpace) {
            $responseDto->countsByAgentSpace = $aiConversationsService->countVisibleToCustomerByAgentSpaceWithEvalRuns($requestDto->includeEvalRunConversations);
        }
        if ($requestDto->includeCountsByAgentSpaceKind) {
            $responseDto->countsByAgentSpaceKind = $aiConversationsService->countVisibleToCustomerByAgentSpaceKindWithEvalRuns($requestDto->includeEvalRunConversations);
        }
        return $responseDto;
    }

    /**
     * One keyset page of the caller's own conversation messages for the chat (QueryOptions: `orderBy`, `top`, the keyset
     * filter `indexInConversation lt 'X'`, `expand`). The owning-conversation scope is AND-merged server-side; the read
     * rights confine the page to the caller's account.
     *
     * @param AIConversationMessagesGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AIConversationMessagesService $aiConversationMessagesService
     * @return AIConversationMessagesGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \JsonException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    #[Get('/{aiConversationId}/messages', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Messages')]
    public function getAIConversationMessages(
        AIConversationMessagesGetRequestDto &$requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationMessagesService $aiConversationMessagesService
    ): AIConversationMessagesGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationMessagesPageResponse($requestDto, $aiConversationsService, $aiConversationMessagesService);
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \JsonException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function buildConversationMessagesPageResponse(
        AIConversationMessagesGetRequestDto &$requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationMessagesService $aiConversationMessagesService
    ): AIConversationMessagesGetResponseDto {
        $aiConversationsService->throwErrors = true;
        $aiConversationMessagesService->throwErrors = true;

        // 404 on an unknown id AND a rights check in one call: the customer can only find() its OWN conversation, so a
        // foreign/unknown id 404s here.
        $aiConversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        // Recover-on-read, customer path: opening/scrolling the chat loads messages — use that presence signal to nudge a
        // stuck conversation back to life, exactly like the conversation read (best-effort, self-limiting).
        $aiConversationsService->recoverIfStuck($aiConversation);

        // `summary` is a lazy model-generated load — hide it (the expanded delegation children are full
        // AIConversations) so no per-row model call can be triggered.
        $this->hidePropertiesOnEveryObjectOfClass(AIConversation::class, 'summary');
        $this->hideAgentForensicsUnlessImpersonating();

        // getDefaultQueryOptions() is per-class static + worker-lifetime cached → snapshot + restore so this request's
        // filter/top/orderBy never leak into a later message load on the same worker.
        /** @var AIConversationMessages $aiConversationMessagesClassName the repository reads the options of the application's class */
        $aiConversationMessagesClassName = $this->getClassNameTheApplicationUsesFor(AIConversationMessages::class);
        $aiConversationMessagesClassName::setDefaultQueryOptionsSnapshot();
        try {
            $queryOptions = $aiConversationMessagesClassName::getDefaultQueryOptions();
            // $top / $orderBy / $expand + the client's keyset cursor ($filter=indexInConversation lt 'X') from the DTO.
            $queryOptions->setQueryOptionsFromRequestDto($requestDto);

            // AND-connect the MANDATORY owning-conversation scope on top of whatever the client filtered, so a page
            // can never span the customer's OTHER conversations.
            $scopeFilters = FiltersOptions::fromString("aiConversationId eq '{$requestDto->aiConversationId}'");
            $queryOptions->addFiltersConnectedByAnd($scopeFilters);

            $messages = $aiConversationMessagesService->findAll();
            // Apply the client's $expand (the delegation child tree, eager-loaded large).
            $messages->expand();
            $this->hideParentConversationAndLoadedCapabilitiesOnMessageRows($messages);

            $responseDto = new AIConversationMessagesGetResponseDto();
            $responseDto->messages = $messages;
            // A full page (count == the applied $top) means an older page may exist → keep the scroll-up lazy-load armed.
            $appliedTop = $queryOptions->getTop();
            $responseDto->hasMoreOlder = $appliedTop !== null && count($messages->getElements()) >= $appliedTop;
        } finally {
            $aiConversationMessagesClassName::restoreDefaultQueryOptionsSnapshot();
        }
        return $responseDto;
    }

    /**
     * What the agent is doing for the customer right now: the activity lines of one turn, one element per tool call the
     * customer is told about, with a generated sentence per element (cached by element and state).
     *
     * @param AIConversationActivityGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AIConversationMessagesService $aiConversationMessagesService
     * @param AgentActivityLinesService $agentActivityLinesService
     * @return AIConversationActivityGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    #[Get('/{aiConversationId}/activity', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Activity Lines')]
    public function getAIConversationActivity(
        AIConversationActivityGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationMessagesService $aiConversationMessagesService,
        AgentActivityLinesService $agentActivityLinesService
    ): AIConversationActivityGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $aIUsageEnvelopeContext = $this->openConversationEnvelopeIfNoneIsOpen(AgentAIUsageScope::ENVELOPE_AI_CONVERSATION_ACTIVITY);
        try {
            return $this->buildConversationActivityResponse($requestDto, $aiConversationsService, $aiConversationMessagesService, $agentActivityLinesService);
        } finally {
            $this->closeConversationEnvelope($aIUsageEnvelopeContext);
        }
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    protected function buildConversationActivityResponse(
        AIConversationActivityGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationMessagesService $aiConversationMessagesService,
        AgentActivityLinesService $agentActivityLinesService
    ): AIConversationActivityGetResponseDto {
        $aiConversationsService->throwErrors = true;
        $aiConversationMessagesService->throwErrors = true;
        $conversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        $this->hidePropertiesOnEveryObjectOfClass(AIConversation::class, 'summary');
        // the open chat is a reader — the turn narrates its steps for it while this stamp is fresh
        $agentActivityLinesService->markReaderPresent($conversation->getTreeRootConversationId());
        // the rows of the followed turn only — never the whole history
        $conversation->messages = $aiConversationMessagesService->findTurnMessages($conversation, $requestDto->turnMessageId);

        $responseDto = new AIConversationActivityGetResponseDto();
        $responseDto->turnMessageId = $agentActivityLinesService->resolveTurnMessageId($conversation, $requestDto->turnMessageId);
        $responseDto->elements = $agentActivityLinesService->findOrNarrateLinesForTurn($conversation, $responseDto->turnMessageId);
        $responseDto->turnRunning = $agentActivityLinesService->isTurnRunning($conversation, $responseDto->elements);
        $responseDto->runningBackgroundJobs = $this->findRunningBackgroundJobsOfActivity($conversation);
        return $responseDto;
    }

    /**
     * The background jobs of the conversation whose end is not reported yet (the lines with a Stop in the chat), oldest
     * first; the provider's reference, the workspace, the outcome and the model's call id stay off the wire. The jobs
     * belong to the root of a tree: the activity of a sub-agent's conversation lists none (its jobs stand in the
     * activity of its root, the conversation the owner reads).
     *
     * @param AIConversation $conversation the conversation of the activity read, visible to the caller
     * @return AgentBackgroundJobs
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function findRunningBackgroundJobsOfActivity(AIConversation $conversation): AgentBackgroundJobs
    {
        if ($conversation->getTreeRootConversationId() !== (int)$conversation->id) {
            return AgentBackgroundJobs::newInstance();
        }
        $this->hidePropertiesOnEveryObjectOfClass(AgentBackgroundJob::class, 'reference', 'workspaceKey', 'outcome', 'toolCallId');
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        return $agentBackgroundJobsService->findUnreportedJobsOfRootConversation($conversation);
    }

    /**
     * IN-conversation semantic search: this conversation's messages matching a free-text query (hybrid message +
     * compaction-node recall, reranked).
     *
     * @param AIConversationMessageSearchGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param SemanticSearchService $semanticSearchService
     * @return AIConversationMessageSearchGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    #[Get('/{aiConversationId}/messages/search', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation In-Conversation Search')]
    public function searchAIConversationMessages(
        AIConversationMessageSearchGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        SemanticSearchService $semanticSearchService
    ): AIConversationMessageSearchGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $aIUsageEnvelopeContext = $this->openConversationEnvelopeIfNoneIsOpen(self::AGENT_CONVERSATION_SEARCH_ENVELOPE_SCOPE);
        try {
            return $this->buildConversationMessageSearchResponse($requestDto, $aiConversationsService, $semanticSearchService);
        } finally {
            $this->closeConversationEnvelope($aIUsageEnvelopeContext);
        }
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    protected function buildConversationMessageSearchResponse(
        AIConversationMessageSearchGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        SemanticSearchService $semanticSearchService
    ): AIConversationMessageSearchGetResponseDto {
        $aiConversationsService->throwErrors = true;
        $conversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        $this->hidePropertiesOnEveryObjectOfClass(AIConversation::class, 'summary');
        $responseDto = new AIConversationMessageSearchGetResponseDto();
        $responseDto->hits = $semanticSearchService->searchWithinConversation(
            $conversation,
            $requestDto->query,
            $requestDto->limit ?? 10,
            $requestDto->excerptChars ?? SemanticSearchService::DEFAULT_EXCERPT_CHARS
        );
        return $responseDto;
    }

    /**
     * The conversational context AROUND one message: the anchor + the dialogue before/after it, within three token
     * budgets. Rights-gated (own messages only); no model call.
     *
     * @param AIConversationMessageContextGetRequestDto $requestDto
     * @param AIConversationMessagesService $aiConversationMessagesService
     * @return AIConversationMessageContextGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     */
    #[Get('/messages/{messageId}/context', requirements: ['messageId' => '\d+'])]
    #[Summary('AIConversation Message Context Window')]
    public function getAIConversationMessageContext(
        AIConversationMessageContextGetRequestDto $requestDto,
        AIConversationMessagesService $aiConversationMessagesService
    ): AIConversationMessageContextGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationMessageContextResponse($requestDto, $aiConversationMessagesService);
    }

    /** @throws \DDD\Infrastructure\Exceptions\NotFoundException */
    protected function buildConversationMessageContextResponse(
        AIConversationMessageContextGetRequestDto $requestDto,
        AIConversationMessagesService $aiConversationMessagesService
    ): AIConversationMessageContextGetResponseDto {
        $window = $aiConversationMessagesService->loadMessageContext(
            $requestDto->messageId,
            $requestDto->capContentTokens ?? AIConversationMessagesService::MESSAGE_CONTEXT_DEFAULT_CAP_TOKENS,
            $requestDto->capLeftTokens,
            $requestDto->capRightTokens
        );
        if ($window === null) {
            throw new NotFoundException("Message {$requestDto->messageId} not found.");
        }
        $responseDto = new AIConversationMessageContextGetResponseDto();
        $responseDto->window = $window;
        return $responseDto;
    }

    /**
     * Search across the conversations of the authenticated account, results grouped by conversation; with
     * `agentSpaceId` / `agentSpaceKind` only the conversations of that history filter (as the list).
     *
     * @param AIConversationSearchGetRequestDto $requestDto
     * @param SemanticSearchService $semanticSearchService
     * @return AIConversationSearchGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException when no account is authenticated
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \ReflectionException
     */
    #[Get('/search')]
    #[Summary('AIConversations Overall Search')]
    public function searchAIConversations(
        AIConversationSearchGetRequestDto $requestDto,
        SemanticSearchService $semanticSearchService
    ): AIConversationSearchGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $aIUsageEnvelopeContext = $this->openConversationEnvelopeIfNoneIsOpen(self::AGENT_CONVERSATION_SEARCH_ENVELOPE_SCOPE);
        try {
            return $this->buildConversationsSearchResponse($requestDto, $semanticSearchService);
        } finally {
            $this->closeConversationEnvelope($aIUsageEnvelopeContext);
        }
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException when no account is authenticated
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \ReflectionException
     */
    protected function buildConversationsSearchResponse(
        AIConversationSearchGetRequestDto $requestDto,
        SemanticSearchService $semanticSearchService
    ): AIConversationSearchGetResponseDto {
        $authAccount = AuthService::instance()->getAccount();
        $responseDto = new AIConversationSearchGetResponseDto();
        if (!$authAccount instanceof Account || !isset($authAccount->id)) {
            throw new ForbiddenException('No authenticated account');
        }
        $agentSpaceConversationsFilter = null;
        if ($requestDto->agentSpaceId !== null || $requestDto->agentSpaceKind !== null || $requestDto->includeEvalRunConversations) {
            $agentSpaceConversationsFilter = $this->buildAgentSpaceConversationsFilter($requestDto->agentSpaceId, $requestDto->agentSpaceKind, null, false);
            $agentSpaceConversationsFilter->includeEvalRunConversations = $requestDto->includeEvalRunConversations;
        }
        $responseDto->conversations = $semanticSearchService->searchAcrossConversationsGroupedWithHistoryFilter(
            $authAccount,
            $requestDto->query,
            $requestDto->limit ?? 10,
            $requestDto->excerptChars ?? SemanticSearchService::DEFAULT_EXCERPT_CHARS,
            $agentSpaceConversationsFilter
        );
        return $responseDto;
    }

    /**
     * The conversation without its messages page (the metadata read): recover-on-read, the progress steps of a purposed
     * conversation, the reader's trace view policy (`traceViewPolicy`, {@see self::findTraceViewPolicy()}), whether the
     * reader may write into it (`isWritableByReader`, {@see self::isConversationWritableByReader()}) and the resolved
     * decision-layer line in an admin session.
     *
     * @param AIConversationGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentReasoningEffortDecisionsService $agentReasoningEffortDecisionsService
     * @return AIConversationGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    #[Get('/{aiConversationId}', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Details')]
    public function getAIConversation(
        AIConversationGetRequestDto &$requestDto,
        AIConversationsService $aiConversationsService,
        AgentReasoningEffortDecisionsService $agentReasoningEffortDecisionsService
    ): AIConversationGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationResponse($requestDto, $aiConversationsService, $agentReasoningEffortDecisionsService);
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function buildConversationResponse(
        AIConversationGetRequestDto &$requestDto,
        AIConversationsService $aiConversationsService,
        AgentReasoningEffortDecisionsService $agentReasoningEffortDecisionsService
    ): AIConversationGetResponseDto {
        $aiConversationsService->throwErrors = true;
        $this->hideAgentForensicsUnlessImpersonating();
        $responseDto = new AIConversationGetResponseDto();
        /** @var AIConversation $aiConversationClassName the loaded conversation reads the options of the application's class */
        $aiConversationClassName = $this->getClassNameTheApplicationUsesFor(AIConversation::class);
        $aiConversationClassName::getDefaultQueryOptions()->setQueryOptionsFromRequestDto($requestDto);
        $aiConversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        // Recover-on-read, customer path: a client polls this read for runState, so the poll IS the presence signal —
        // a conversation that looks stuck is nudged back to life by the read itself (best-effort, self-limiting).
        $aiConversationsService->recoverIfStuck($aiConversation);
        $aiConversation->expand();
        // The customer-facing stepper: the derived progress view of a purposed conversation's task plan — the
        // customer's ONLY view of the plan. Empty set = the frontend renders no stepper.
        $aiConversation->customerProgressSteps = $aiConversation->buildCustomerProgressSteps();
        $this->hideParentConversationAndLoadedCapabilitiesOnEmbeddedMessages($aiConversation);
        $responseDto->aiConversation = $aiConversation;
        // what the reader may see of the turn trace: the client builds its view switch from it
        $responseDto->traceViewPolicy = $this->findTraceViewPolicy($aiConversation);
        // whether the reader may write into it (the rule of the write routes): the client shows it read-only otherwise
        $responseDto->isWritableByReader = $this->isConversationWritableByReader($aiConversationsService, $aiConversation);
        if ($this->isAdminSession()) {
            // the admin session shows the same resolved line as the admin console — admins only.
            $responseDto->decisionLayer = AgentDecisionLayerStatus::forConversation($aiConversation, null, $agentReasoningEffortDecisionsService->buildReasoningEffortLimitsForConversation($aiConversation));
        }
        return $responseDto;
    }

    /**
     * The run state of one conversation — the read a polling client repeats (2 s while a turn runs): run state, owed-turn
     * mark, newest stored message id, title and summary; no messages, no expand, no lazy generation. Recover-on-read like
     * the conversation read (the poll is the presence signal).
     * A reader who may not write into the conversation ({@see self::isConversationWritableByReader()}) gets the run state
     * alone: its client is not recorded and it gets no client tool request, mailbox or credential. A writer's client is
     * recorded under the writer's own account and gets only a client tool request meant for it (of a turn its account
     * started); the realtime mailbox and the listener credential go to the conversation's own account only
     * ({@see self::isSignedInAccountTheConversationAccount()}), every other writer polls.
     *
     * @param AIConversationRunStateGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AIConversationMessagesService $aiConversationMessagesService
     * @return AIConversationRunStateGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    #[Get('/{aiConversationId}/runState', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Run State')]
    public function getAIConversationRunState(
        AIConversationRunStateGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationMessagesService $aiConversationMessagesService
    ): AIConversationRunStateGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationRunStateResponse($requestDto, $aiConversationsService, $aiConversationMessagesService);
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function buildConversationRunStateResponse(
        AIConversationRunStateGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationMessagesService $aiConversationMessagesService
    ): AIConversationRunStateGetResponseDto {
        $aiConversationsService->throwErrors = true;
        $aiConversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        $aiConversationsService->recoverIfStuck($aiConversation);
        $aiConversation->lastMessageId = $aiConversationMessagesService->findHighestMessageId($aiConversation);
        $responseDto = AIConversationRunStateGetResponseDto::fromConversation($aiConversation);
        // A reader of a colleague's conversation (no write right, the rule of the write routes) keeps the read-only run
        // state and follows it by polling: no client statement, no client tool request, no mailbox, no credential.
        if (!$this->isConversationWritableByReader($aiConversationsService, $aiConversation)) {
            return $responseDto;
        }
        // A writer's client is recorded under the writer's own account and gets only the requests of a turn it started.
        $this->stampUIClientOfConversation($aiConversation, $requestDto->clientId ?? null, $requestDto->findUIState(), false);
        $responseDto->clientToolRequest = $this->findClientToolRequestDeliveryOfClient($aiConversation, $requestDto->clientId ?? null);
        // The mailbox (which also reads the conversation account's own mailbox) and the listener credential belong to the
        // conversation's account: a writer of another account (parent account, reseller, admin) polls instead.
        if (!$this->isSignedInAccountTheConversationAccount($aiConversation)) {
            return $responseDto;
        }
        $responseDto->realtimeMessages = $this->findRealtimeMessageDeliveriesOfClient($aiConversation, $requestDto->clientId ?? null);
        $responseDto->realtimeListenerCredential = $this->findRealtimeListenerCredentialOfConversation($aiConversation);
        return $responseDto;
    }

    /**
     * The account-level realtime read of the signed-in account — the read a client that shows no conversation repeats
     * while no transport is bound: the open messages of the realtime port addressed to the account
     * ({@see \DDD\Domain\AI\Entities\Conversations\Realtime\AgentRealtimeAudience::forAccount()}; for every client of
     * the account or the reading `clientId`; expired ones left out) and the listener credential without a conversation.
     * The same gate and delivery as the run-state read; a message of another account is never read. A read that states
     * its `clientId` (the query parameter of the run-state read) also states that client's presence for the account
     * ({@see self::stampUIClientOfAccount()}), so a message to the account's clients is sent while only a polling
     * client is open; a read without one states nothing.
     *
     * @param AgentAccountRealtimeMessagesGetRequestDto $requestDto
     * @return AgentAccountRealtimeMessagesGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException when no account is authenticated
     */
    #[Get('/realtimeMessages')]
    #[Summary('AgentRealtime Account Messages')]
    public function getAccountRealtimeMessages(AgentAccountRealtimeMessagesGetRequestDto $requestDto): AgentAccountRealtimeMessagesGetResponseDto
    {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildAccountRealtimeMessagesResponse($requestDto);
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException when no account is authenticated
     */
    protected function buildAccountRealtimeMessagesResponse(AgentAccountRealtimeMessagesGetRequestDto $requestDto): AgentAccountRealtimeMessagesGetResponseDto
    {
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount instanceof Account || !isset($authAccount->id)) {
            throw new ForbiddenException('No authenticated account');
        }
        $accountId = (int)$authAccount->id;
        $this->stampUIClientOfAccount($accountId, $requestDto->clientId ?? null);
        $responseDto = new AgentAccountRealtimeMessagesGetResponseDto();
        $responseDto->realtimeMessages = $this->findRealtimeMessageDeliveriesOfAccountClient($accountId, $requestDto->clientId ?? null);
        $responseDto->realtimeListenerCredential = $this->findRealtimeListenerCredentialOfAccount($accountId);
        return $responseDto;
    }

    /**
     * The `findFiles` search of one tool call of the conversation, for the file search widget (`FileSearchResults`):
     * read under the rights of the CALLER (the person viewing the widget), never those of the agent or of the call —
     * a hit the caller may not open is left out and counted. An unknown, foreign or hidden conversation, and a call
     * that stored no search, answer 404.
     *
     * @param AIConversationFileSearchGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentFileSearchResultsService $agentFileSearchResultsService
     * @return AIConversationFileSearchGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    #[Get('/{aiConversationId}/fileSearches/{toolCallId}', requirements: ['aiConversationId' => '\d+', 'toolCallId' => '[A-Za-z0-9_.:-]{1,128}'])]
    #[Summary('AIConversation File Search')]
    public function getAIConversationFileSearch(
        AIConversationFileSearchGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentFileSearchResultsService $agentFileSearchResultsService
    ): AIConversationFileSearchGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationFileSearchResponse($requestDto, $aiConversationsService, $agentFileSearchResultsService, false);
    }

    /**
     * The same `findFiles` search run again fresh (its arguments, no continuation), under the caller's rights; nothing
     * is written into the conversation. A search refused now (a place no longer mounted) answers 400.
     *
     * @param AIConversationFileSearchGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentFileSearchResultsService $agentFileSearchResultsService
     * @return AIConversationFileSearchGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    #[Post('/{aiConversationId}/fileSearches/{toolCallId}/searchAgain', requirements: ['aiConversationId' => '\d+', 'toolCallId' => '[A-Za-z0-9_.:-]{1,128}'])]
    #[Summary('AIConversation File Search Again')]
    public function searchAIConversationFilesAgain(
        AIConversationFileSearchGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentFileSearchResultsService $agentFileSearchResultsService
    ): AIConversationFileSearchGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationFileSearchResponse($requestDto, $aiConversationsService, $agentFileSearchResultsService, true);
    }

    /**
     * The next page of ONE place of the `findFiles` search (the widget's "More" of a set): the stored arguments with
     * the continuation of that place's set, under the caller's rights; the answer holds that place's set only. Nothing
     * is written into the conversation. A continuation that expired or belongs to another conversation answers 400.
     *
     * @param AIConversationFileSearchMoreRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentFileSearchResultsService $agentFileSearchResultsService
     * @return AIConversationFileSearchGetResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    #[Post('/{aiConversationId}/fileSearches/{toolCallId}/moreOfPlace', requirements: ['aiConversationId' => '\d+', 'toolCallId' => '[A-Za-z0-9_.:-]{1,128}'])]
    #[Summary('AIConversation File Search More Of Place')]
    public function findMoreAIConversationFileSearchHitsOfPlace(
        AIConversationFileSearchMoreRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentFileSearchResultsService $agentFileSearchResultsService
    ): AIConversationFileSearchGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $throwErrorsBefore = $aiConversationsService->enableThrowErrors();
        try {
            $conversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        } finally {
            $aiConversationsService->restoreThrowErrors($throwErrorsBefore);
        }
        $responseDto = new AIConversationFileSearchGetResponseDto();
        $responseDto->fileSearch = $agentFileSearchResultsService->findMoreHitsOfResultSet($conversation, $requestDto->toolCallId, $requestDto->continuation);
        return $responseDto;
    }

    /**
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \ReflectionException
     */
    protected function buildConversationFileSearchResponse(
        AIConversationFileSearchGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentFileSearchResultsService $agentFileSearchResultsService,
        bool $searchAgain
    ): AIConversationFileSearchGetResponseDto {
        $throwErrorsBefore = $aiConversationsService->enableThrowErrors();
        try {
            $conversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        } finally {
            $aiConversationsService->restoreThrowErrors($throwErrorsBefore);
        }
        $responseDto = new AIConversationFileSearchGetResponseDto();
        $responseDto->fileSearch = $searchAgain
            ? $agentFileSearchResultsService->searchFilesAgain($conversation, $requestDto->toolCallId)
            : $agentFileSearchResultsService->findFileSearchResultOfToolCall($conversation, $requestDto->toolCallId);
        return $responseDto;
    }
}
