<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentToolCallReplayService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationCancelPostResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationDrivePostRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationDrivePostResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationMessageGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationRunSettingsPostRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationRunSettingsPostResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationStopPostResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationToolCallReplayPostResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationTruncatePostRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationTruncatePostResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Post;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The drive endpoints of an admin API: an admin writes into an agent conversation and runs its turn, truncates it,
 * sets run settings on it, runs a stored read-only tool call once more, stops its running turn (the conversation stays
 * open) and cancels its live run (the conversation is closed). They change conversations of other accounts, so they
 * sit behind a gate of their own; an application mounts them on its inspection controller:
 *
 *     class AdminAgentConversationsController extends AdminController
 *     {
 *         use AdminAgentConversationsInspectTrait;
 *         use AdminAgentConversationsDriveTrait;
 *
 *         protected function throwForbiddenUnlessAgentDriveAllowed(): void { … the application's platform right … }
 *     }
 *
 * WHO drives is decided by {@see self::throwForbiddenUnlessAgentDriveAllowed()}, called first by every route; the
 * default refuses everybody. After the gate the conversation is read with the entity rights lifted (in the service,
 * restored in a `finally`). Every action is recorded ({@see self::recordAgentDriveAction()}; default: a log line).
 *
 * A drive writes its message as the platform, never as the owner; the turn runs as the account of the conversation
 * (the package's admin drive). The replay of a tool call is refused unless the effect stored with the call AND the
 * effect the tool declares today are both READ; it runs as the conversation's account and stores nothing.
 *
 * Override points: {@see self::throwForbiddenUnlessAgentDriveAllowed()}, {@see self::recordAgentDriveAction()}.
 */
trait AdminAgentConversationsDriveTrait
{
    /**
     * Who may drive agent conversations. The application checks a right of its own and throws to refuse; the default
     * refuses everybody.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentDriveAllowed(): void
    {
        throw new ForbiddenException('Driving agent conversations is not available.');
    }

    /**
     * Records an action of the drive endpoints on a conversation. The default writes a log line; an application with
     * an audit trail writes there.
     *
     * @param AIConversation $conversation
     * @param string $action `drive`, `truncate`, `runSettings`, `replayToolCall`, `stop` or `cancel`
     * @return void
     */
    protected function recordAgentDriveAction(AIConversation $conversation, string $action): void
    {
        DDDService::instance()->getLogger()->notice('[AgentConversationDrive] admin action on a conversation', [
            'action' => $action,
            'conversationId' => $conversation->id ?? null,
            'conversationAccountId' => $conversation->accountId ?? null,
            'agentSpaceId' => $conversation->agentSpaceId ?? null,
            'byAccountId' => AuthService::instance()->getAccount()?->id ?? null,
        ]);
    }

    /**
     * Writes a message into an agent conversation as an admin and runs the turn, optionally with another model, a
     * lifted budget, a truncation before the message, and run settings.
     *
     * @param AdminAgentConversationDrivePostRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AIConversationAgentService $aiConversationAgentService
     * @return AdminAgentConversationDrivePostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws Throwable
     */
    #[Post('/{aiConversationId}/drive', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Admin Drive')]
    public function driveAgentConversationAsAdmin(
        AdminAgentConversationDrivePostRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AIConversationAgentService $aiConversationAgentService
    ): AdminAgentConversationDrivePostResponseDto {
        $this->throwForbiddenUnlessAgentDriveAllowed();
        if (trim($requestDto->message) === '') {
            throw new BadRequestException('A message is needed to drive the conversation.');
        }
        $conversation = $this->findDrivableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->recordAgentDriveAction($conversation, 'drive');
        $drivenConversation = $aiConversationAgentService->driveAdminConversation(
            $requestDto->aiConversationId,
            null,
            $requestDto->message,
            $requestDto->aiModelName !== null && trim($requestDto->aiModelName) !== '' ? trim($requestDto->aiModelName) : null,
            $requestDto->budgetBypass,
            $requestDto->truncateFromIndex,
            $requestDto->async,
            runSettingsOverride: $requestDto->runSettingsOverride
        );
        $responseDto = new AdminAgentConversationDrivePostResponseDto();
        $responseDto->aiConversationId = $drivenConversation->id ?? $requestDto->aiConversationId;
        $responseDto->runState = $drivenConversation->runState ?? null;
        $responseDto->isAsync = $requestDto->async;
        return $responseDto;
    }

    /**
     * Truncates an agent conversation from a position: the rows from there on (and the sub-agents they started) leave
     * the context and stay stored, marked as truncated.
     *
     * @param AdminAgentConversationTruncatePostRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AIConversationMessagesService $aiConversationMessagesService
     * @return AdminAgentConversationTruncatePostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Post('/{aiConversationId}/truncate', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Admin Truncate')]
    public function truncateAgentConversationAsAdmin(
        AdminAgentConversationTruncatePostRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AIConversationMessagesService $aiConversationMessagesService
    ): AdminAgentConversationTruncatePostResponseDto {
        $this->throwForbiddenUnlessAgentDriveAllowed();
        if ($requestDto->fromIndex < 0) {
            throw new BadRequestException('The position to truncate from is a whole number from 0.');
        }
        $conversation = $this->findDrivableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->recordAgentDriveAction($conversation, 'truncate');
        $responseDto = new AdminAgentConversationTruncatePostResponseDto();
        // the gate has decided: the rows of another account are written with the rights lifted
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $responseDto->truncatedMessageCount = $aiConversationMessagesService->truncateFrom($conversation, $requestDto->fromIndex);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $responseDto;
    }

    /**
     * Sets run settings on an agent conversation as an admin; a setting left out stays as it is.
     *
     * @param AdminAgentConversationRunSettingsPostRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AIConversationsService $aiConversationsService
     * @return AdminAgentConversationRunSettingsPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Post('/{aiConversationId}/runSettings', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Admin Run Settings')]
    public function setAgentConversationRunSettingsAsAdmin(
        AdminAgentConversationRunSettingsPostRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AIConversationsService $aiConversationsService
    ): AdminAgentConversationRunSettingsPostResponseDto {
        $this->throwForbiddenUnlessAgentDriveAllowed();
        $conversation = $this->findDrivableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->recordAgentDriveAction($conversation, 'runSettings');
        // the gate of this trait stands for the admin session the writer asks for
        $aiConversationsService->applyAdminRunSettingsOverride($conversation, $requestDto->runSettingsOverride, true);
        $responseDto = new AdminAgentConversationRunSettingsPostResponseDto();
        $responseDto->runSettings = $conversation->runSettings ?? null;
        return $responseDto;
    }

    /**
     * Runs a stored read-only tool call of an agent conversation once more and answers what the tool returns now.
     * Refused unless the effect stored with the call and the effect the tool declares today are both READ.
     *
     * @param AdminAgentConversationMessageGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AgentToolCallReplayService $agentToolCallReplayService
     * @return AdminAgentConversationToolCallReplayPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Post('/{aiConversationId}/toolCalls/{messageId}/replay', requirements: ['aiConversationId' => '\d+', 'messageId' => '\d+'])]
    #[Summary('AgentConversation Admin ToolCall Replay')]
    public function replayAgentConversationToolCallAsAdmin(
        AdminAgentConversationMessageGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AgentToolCallReplayService $agentToolCallReplayService
    ): AdminAgentConversationToolCallReplayPostResponseDto {
        $this->throwForbiddenUnlessAgentDriveAllowed();
        $conversation = $this->findDrivableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->recordAgentDriveAction($conversation, 'replayToolCall');
        $responseDto = new AdminAgentConversationToolCallReplayPostResponseDto();
        $responseDto->replay = $agentToolCallReplayService->replayReadOnlyToolCall($requestDto->aiConversationId, $requestDto->messageId);
        return $responseDto;
    }

    /**
     * Stops the turn that runs in an agent conversation. The conversation stays OPEN: the agent stops working, its
     * unfinished sub-agents are cancelled, a final message says that the turn was stopped, and its owner writes the
     * next message as before. A conversation without a running turn is left as it is. A tool call that already
     * executes is not interrupted ({@see AIConversationRunClaimsService::stopLiveTurn()}).
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AIConversationRunClaimsService $aiConversationRunClaimsService
     * @return AdminAgentConversationStopPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws Throwable
     */
    #[Post('/{aiConversationId}/stop', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Admin Stop Running Turn')]
    public function stopAgentConversationTurnAsAdmin(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AIConversationRunClaimsService $aiConversationRunClaimsService
    ): AdminAgentConversationStopPostResponseDto {
        $this->throwForbiddenUnlessAgentDriveAllowed();
        $conversation = $this->findDrivableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->recordAgentDriveAction($conversation, 'stop');
        $responseDto = new AdminAgentConversationStopPostResponseDto();
        // the gate has decided: the rows of another account are written and read with the rights lifted
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $responseDto->isStopped = $aiConversationRunClaimsService->stopLiveTurn($conversation);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        // a stop that did nothing answers the state the row holds now, not the one the conversation was loaded with
        $responseDto->runState = $responseDto->isStopped
            ? ($conversation->runState ?? null)
            : ($aiConversationRunClaimsService->findRunStateById($requestDto->aiConversationId) ?? ($conversation->runState ?? null));
        return $responseDto;
    }

    /**
     * Cancels the live run of an agent conversation. The cancel ENDS the conversation: its run state becomes CANCELLED,
     * its unfinished sub-agents are cancelled with it and a later message of its owner is refused
     * ({@see AIConversationRunClaimsService::cancelLiveRun()}). A conversation without a live run is left as it is. To
     * end only the turn and keep the conversation open, see {@see self::stopAgentConversationTurnAsAdmin()}.
     *
     * @param AdminAgentConversationGetRequestDto $requestDto
     * @param AgentConversationInspectService $agentConversationInspectService
     * @param AIConversationRunClaimsService $aiConversationRunClaimsService
     * @return AdminAgentConversationCancelPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws Throwable
     */
    #[Post('/{aiConversationId}/cancel', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AgentConversation Admin Cancel Live Run')]
    public function cancelAgentConversationRunAsAdmin(
        AdminAgentConversationGetRequestDto $requestDto,
        AgentConversationInspectService $agentConversationInspectService,
        AIConversationRunClaimsService $aiConversationRunClaimsService
    ): AdminAgentConversationCancelPostResponseDto {
        $this->throwForbiddenUnlessAgentDriveAllowed();
        $conversation = $this->findDrivableConversation($agentConversationInspectService, $requestDto->aiConversationId);
        $this->recordAgentDriveAction($conversation, 'cancel');
        $responseDto = new AdminAgentConversationCancelPostResponseDto();
        $responseDto->isCancelled = $aiConversationRunClaimsService->cancelLiveRun($conversation);
        // a cancel that did nothing answers the state the row holds now, not the one the conversation was loaded with
        $responseDto->runState = $responseDto->isCancelled
            ? ($conversation->runState ?? null)
            : ($aiConversationRunClaimsService->findRunStateById($requestDto->aiConversationId) ?? ($conversation->runState ?? null));
        return $responseDto;
    }

    /**
     * The conversation of an id for a drive action, read with the entity rights lifted (the gate has decided).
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
    protected function findDrivableConversation(AgentConversationInspectService $agentConversationInspectService, int $aiConversationId): AIConversation
    {
        $conversation = $agentConversationInspectService->findConversation($aiConversationId, true);
        if ($conversation === null) {
            throw new NotFoundException('The conversation does not exist.');
        }
        return $conversation;
    }
}
