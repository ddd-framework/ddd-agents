<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubjectEntries;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChanges;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileChangeDiffGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileChangeDiffGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileChangesGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationFileChangesGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageContextCompositionGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageContextCompositionGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageSentPayloadGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationMessageSentPayloadGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStopPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStopPostResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationToolCallResultGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationToolCallResultGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationTraceGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationTraceGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationWorkedSubjectsGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationWorkedSubjectsGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use Doctrine\ORM\Exception\ORMException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The trace endpoints of the chat: what the agent did in each turn of a conversation, the files it changed, and the
 * stop of the turn that runs. An application mounts them on its conversations controller beside the other chat traits
 * (the controller sets the path prefix and the tag):
 *
 *     class AIConversationsController extends ClientController
 *     {
 *         use AgentConversationReadsTrait;
 *         use AgentConversationTraceTrait;
 *
 *     }
 *
 * and decides who reads which level by its same-path subclass of
 * {@see \DDD\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService} (`findPolicyForReader()`).
 *
 * WHICH conversation a caller reads is decided by the controller's visibility hook
 * ({@see AgentConversationControllerHooksTrait::findVisibleConversation()}), as for every chat route. The conversation
 * of a sub-agent is readable when the root of its tree is visible to the caller.
 *
 * THREE LEVELS ({@see AgentTraceOptions}), lowest first. RESULT: the answers of each turn, no step, no file change.
 * STEPS: the steps of a turn with their kind, tool, status, duration, narrated line and references, the files changed
 * with their counts. DEBUG adds arguments, results, model calls, tokens, cost, loaded skills, decisions, diff previews
 * and terminal output. Which levels a reader may read is the reader's trace view policy
 * ({@see AgentTraceViewPolicy}, from {@see AgentTraceViewPolicyService::findPolicyForReader()}, surface CHAT; package
 * default: STEPS): the server builds every read at most at its maximum, whatever the request asks for; a read that
 * names no level gets its default. The policy comes with every trace answer (`traceViewPolicy`) and with the
 * conversation read. The context composition, the sent payload and the whole result of a tool call are refused below
 * DEBUG; the file changes are empty and their diff refused at RESULT.
 *
 * Override point: {@see AgentTraceViewPolicyService} (same-path subclass). The hooks {@see self::isAgentDebugAllowed()}
 * and {@see self::findAllowedTraceDetailLevel()} stay as thin delegations to it for callers of the application; the
 * routes of this trait no longer ask them, so an application moves an override of them into the service.
 */
trait AgentConversationTraceTrait
{
    use AgentConversationControllerHooksTrait;

    /**
     * Whether the caller reads the DEBUG level of the trace (arguments, results, model calls, cost, payloads): a thin
     * delegation to the reader's trace view policy without a conversation ({@see self::findTraceViewPolicy()}). Kept
     * for callers of the application; the routes of this trait ask the policy of the conversation they read.
     *
     * @return bool
     */
    protected function isAgentDebugAllowed(): bool
    {
        return $this->findTraceViewPolicy(null)->allowsDebug();
    }

    /**
     * The turn trace of one conversation: a window of its turns with their steps.
     *
     * @param AIConversationTraceGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationTraceGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ORMException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/trace', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Turn Trace')]
    public function getAIConversationTrace(
        AIConversationTraceGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationTraceGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $conversation = $this->findTraceableConversation($aiConversationsService, $agentConversationInspectService, $requestDto->aiConversationId);
        $agentTraceViewPolicy = $this->findTraceViewPolicy($conversation);
        $options = AgentTraceOptions::of(
            $agentTraceViewPolicy->resolveDetailLevel($requestDto->detailLevel),
            $requestDto->fromTurnNumber,
            $requestDto->limit,
            $requestDto->afterMessageIndex
        );
        $options->onlySubject = $requestDto->findOnlySubject();
        $responseDto = new AIConversationTraceGetResponseDto();
        $responseDto->trace = $agentConversationInspectService->buildTurnTraces($conversation, $options, $this->isReadThroughTreeRoot($conversation));
        $responseDto->traceViewPolicy = $agentTraceViewPolicy;
        return $responseDto;
    }

    /**
     * The recorded file changes of one conversation, oldest first.
     *
     * @param AIConversationFileChangesGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationFileChangesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/fileChanges', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation File Changes')]
    public function getAIConversationFileChanges(
        AIConversationFileChangesGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationFileChangesGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $conversation = $this->findTraceableConversation($aiConversationsService, $agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AIConversationFileChangesGetResponseDto();
        $responseDto->fileChanges = new AgentTraceFileChanges();
        $agentTraceViewPolicy = $this->findTraceViewPolicy($conversation);
        // the file changes are steps of the agent's work: a reader of the answers only gets none
        if ($agentTraceViewPolicy->isResultOnly()) {
            return $responseDto;
        }
        $agentTraceFileChanges = $agentConversationInspectService->findFileChanges($conversation, $agentTraceViewPolicy->allowsDebug(), $this->isReadThroughTreeRoot($conversation));
        foreach ($agentTraceFileChanges as $agentTraceFileChange) {
            $responseDto->fileChanges->add($agentTraceFileChange);
        }
        return $responseDto;
    }

    /**
     * The records one conversation worked on (with its sub-agents when it is the root of a run), oldest first: the
     * records its writing calls changed or tried to change, as the loop bound them. Facts only; a record the caller
     * cannot read is left out. Empty at the RESULT level (the records are steps of the agent's work).
     *
     * @param AIConversationWorkedSubjectsGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService
     * @return AIConversationWorkedSubjectsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/{aiConversationId}/workedSubjects', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Worked Subjects')]
    public function getAIConversationWorkedSubjects(
        AIConversationWorkedSubjectsGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService,
        AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService
    ): AIConversationWorkedSubjectsGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $conversation = $this->findTraceableConversation($aiConversationsService, $agentConversationInspectService, $requestDto->aiConversationId);
        $responseDto = new AIConversationWorkedSubjectsGetResponseDto();
        $responseDto->workedSubjects = new AIConversationWorkedSubjectEntries();
        if ($this->findTraceViewPolicy($conversation)->isResultOnly()) {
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
     * One recorded file change with its whole diff. The diff is part of what the conversation's owner sees of the
     * agent's work, so it needs no debug right; its credentials are shortened.
     *
     * @param AIConversationFileChangeDiffGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentConversationInspectService $agentConversationInspectService
     * @return AIConversationFileChangeDiffGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/fileChanges/{fileChangeId}/diff', requirements: ['fileChangeId' => '\d+'])]
    #[Summary('AIConversationFileChange Diff')]
    public function getAIConversationFileChangeDiff(
        AIConversationFileChangeDiffGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationFileChangeDiffGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        // the row is found without rights, then the caller must see its conversation: an unknown id and a foreign one
        // answer alike
        $fileChange = $agentConversationInspectService->findFileChange($requestDto->fileChangeId, true);
        if ($fileChange === null || !isset($fileChange->aiConversationId)) {
            throw new NotFoundException('The file change does not exist.');
        }
        $conversation = $this->findTraceableConversation($aiConversationsService, $agentConversationInspectService, $fileChange->aiConversationId);
        if ($this->findTraceViewPolicy($conversation)->isResultOnly()) {
            throw new ForbiddenException('This view needs the steps level of the trace.');
        }
        $responseDto = new AIConversationFileChangeDiffGetResponseDto();
        $responseDto->fileChange = $agentConversationInspectService->buildTraceFileChange($fileChange, true);
        $responseDto->diff = $agentConversationInspectService->readFileChangeDiff($fileChange);
        return $responseDto;
    }

    /**
     * What the model call that produced one message was made of: the segments with their labels and tokens, and the
     * compaction threshold. DEBUG only.
     *
     * @param AIConversationMessageContextCompositionGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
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
    #[Summary('AIConversation Message Context Composition')]
    public function getAIConversationMessageContextComposition(
        AIConversationMessageContextCompositionGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationMessageContextCompositionGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $conversation = $this->findTraceableConversation($aiConversationsService, $agentConversationInspectService, $requestDto->aiConversationId);
        $this->throwForbiddenUnlessTraceDebugAllowed($conversation);
        $contextComposition = $agentConversationInspectService->buildContextComposition($conversation, $requestDto->messageId, $this->isReadThroughTreeRoot($conversation));
        $responseDto = new AIConversationMessageContextCompositionGetResponseDto();
        $responseDto->messageId = $requestDto->messageId;
        $responseDto->messageIndex = $contextComposition->messageIndex;
        $responseDto->composition = $contextComposition->composition;
        $responseDto->compactionThreshold = $contextComposition->compactionThreshold;
        $responseDto->isReconstructed = $contextComposition->isReconstructed;
        return $responseDto;
    }

    /**
     * The payload of the model call that produced one message: the stored one, else a rebuilt one. DEBUG only.
     *
     * @param AIConversationMessageSentPayloadGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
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
    #[Summary('AIConversation Message Sent Payload')]
    public function getAIConversationMessageSentPayload(
        AIConversationMessageSentPayloadGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationMessageSentPayloadGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $conversation = $this->findTraceableConversation($aiConversationsService, $agentConversationInspectService, $requestDto->aiConversationId);
        $this->throwForbiddenUnlessTraceDebugAllowed($conversation);
        $sentPayload = $agentConversationInspectService->buildSentPayload($conversation, $requestDto->messageId, $this->isReadThroughTreeRoot($conversation));
        $responseDto = new AIConversationMessageSentPayloadGetResponseDto();
        $responseDto->payload = $sentPayload->payload;
        $responseDto->isStoredPayload = $sentPayload->isStoredPayload;
        return $responseDto;
    }

    /**
     * The whole stored result of one tool call: the read behind a result the trace cut. DEBUG only.
     *
     * @param AIConversationToolCallResultGetRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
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
    #[Summary('AIConversation ToolCall Result')]
    public function getAIConversationToolCallResult(
        AIConversationToolCallResultGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService
    ): AIConversationToolCallResultGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $conversation = $this->findTraceableConversation($aiConversationsService, $agentConversationInspectService, $requestDto->aiConversationId);
        $this->throwForbiddenUnlessTraceDebugAllowed($conversation);
        $responseDto = new AIConversationToolCallResultGetResponseDto();
        $responseDto->messageId = $requestDto->messageId;
        $responseDto->result = $agentConversationInspectService->readToolCallResult($conversation, $requestDto->messageId, $this->isReadThroughTreeRoot($conversation));
        $responseDto->resultChars = mb_strlen($responseDto->result);
        return $responseDto;
    }

    /**
     * Stops the turn that runs in one conversation the caller sees. The conversation stays OPEN: the agent stops
     * working, its unfinished sub-agents are cancelled, a final message says that the turn was stopped, and the next
     * message of the owner starts a turn like any other. A conversation without a running turn is left as it is. A tool
     * call that already executes is not interrupted: what it does outside the conversation stays done
     * ({@see AIConversationRunClaimsService::stopLiveTurn()}). The chat has no route that closes a conversation.
     *
     * @param AIConversationStopPostRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AIConversationRunClaimsService $aiConversationRunClaimsService
     * @return AIConversationStopPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws NotFoundException
     * @throws Throwable
     */
    #[Post('/{aiConversationId}/stop', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Stop Running Turn')]
    public function stopAIConversationTurn(
        AIConversationStopPostRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationRunClaimsService $aiConversationRunClaimsService
    ): AIConversationStopPostResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $aiConversationsService->throwErrors = true;
        // the conversation itself must be the caller's (write rights): the run of a sub-agent ends with the turn of its
        // root, never alone; a reader of a shared conversation gets 404
        $conversation = $this->findWritableConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        $responseDto = new AIConversationStopPostResponseDto();
        $responseDto->isStopped = $aiConversationRunClaimsService->stopLiveTurn($conversation);
        // a stop that did nothing answers the state the row holds now, not the one the conversation was loaded with
        $responseDto->runState = $responseDto->isStopped
            ? ($conversation->runState ?? null)
            : ($aiConversationRunClaimsService->findRunStateById($requestDto->aiConversationId) ?? ($conversation->runState ?? null));
        return $responseDto;
    }

    /**
     * The conversation of an id for a trace read: the conversation itself when the caller sees it, the conversation
     * of a sub-agent when the caller sees the root of its tree. An unknown, a foreign and a hidden id answer alike.
     *
     * @param AIConversationsService $aiConversationsService
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param int $aiConversationId
     * @return AIConversation
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    protected function findTraceableConversation(
        AIConversationsService $aiConversationsService,
        AgentConversationInspectService $agentConversationInspectService,
        int $aiConversationId
    ): AIConversation {
        $aiConversationsService->throwErrors = true;
        // read without rights only to learn whether the id is a sub-agent's: nothing of it is answered before the
        // visibility hook has passed
        $conversationWithoutRights = $agentConversationInspectService->findConversation($aiConversationId, true);
        if ($conversationWithoutRights === null) {
            throw new NotFoundException('The conversation does not exist.');
        }
        if (!$this->isReadThroughTreeRoot($conversationWithoutRights)) {
            return $this->findVisibleConversation($aiConversationsService, $aiConversationId);
        }
        $this->findVisibleConversation($aiConversationsService, $conversationWithoutRights->getTreeRootConversationId());
        return $conversationWithoutRights;
    }

    /**
     * Whether a conversation is read through the root of its tree: the conversation of a sub-agent. Its rows are then
     * read with the entity rights lifted, after the root has passed the visibility hook.
     *
     * @param AIConversation $conversation
     * @return bool
     */
    protected function isReadThroughTreeRoot(AIConversation $conversation): bool
    {
        return isset($conversation->rootConversationId) && $conversation->rootConversationId !== ($conversation->id ?? null);
    }

    /**
     * The highest detail level the caller may read ({@see AgentTraceOptions::DETAIL_LEVELS}): a thin delegation to the
     * reader's trace view policy without a conversation ({@see self::findTraceViewPolicy()}).
     *
     * @return string
     */
    protected function findAllowedTraceDetailLevel(): string
    {
        return $this->findTraceViewPolicy(null)->maxDetailLevel;
    }

    /**
     * @return void
     * @throws ForbiddenException when the caller may not read the DEBUG level (the policy without a conversation)
     */
    protected function throwForbiddenUnlessAgentDebugAllowed(): void
    {
        if (!$this->isAgentDebugAllowed()) {
            throw new ForbiddenException('This view needs the debug right of the agent.');
        }
    }

    /**
     * @param AIConversation $conversation the conversation read
     * @return void
     * @throws ForbiddenException when the reader's trace view policy of the conversation does not reach DEBUG
     */
    protected function throwForbiddenUnlessTraceDebugAllowed(AIConversation $conversation): void
    {
        if (!$this->findTraceViewPolicy($conversation)->allowsDebug()) {
            throw new ForbiddenException('This view needs the debug right of the agent.');
        }
    }
}
