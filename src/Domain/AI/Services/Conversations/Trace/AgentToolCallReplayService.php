<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallDecodedResult;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentToolCallReplay;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Services\AccountsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * Runs a stored tool call once more, for an admin who wants to see what the tool answers now. Only a call that read:
 * the effect stored with the call AND the effect the tool declares today must both be READ. The tool runs as the
 * account of the conversation, under that account's rights, with the skills that were loaded at the call; nothing is
 * written to the conversation.
 *
 * AUTHORIZATION IS THE CALLER'S: a controller calls this only after its own gate has passed. The call runs inside the
 * request, with no time limit of its own beside the tool's; what the tool books while it runs (a search fee) is booked.
 */
class AgentToolCallReplayService extends Service
{
    /**
     * Runs the stored tool call of a message again and answers what the tool returns now.
     *
     * @param int $aiConversationId
     * @param int $messageId the stored tool-call message
     * @return AgentToolCallReplay
     * @throws BadRequestException the conversation has no account to run the tool as
     * @throws ForbiddenException the call is not a read by its stored effect or by the tool's effect today
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException the conversation, the message or the account does not exist
     * @throws ReflectionException
     */
    public function replayReadOnlyToolCall(int $aiConversationId, int $messageId): AgentToolCallReplay
    {
        // the stored state is read with the rights lifted (the caller's gate has decided); the tool itself runs below
        // with the rights of the conversation's account in force
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AIConversationsService $conversationsService */
            $conversationsService = DDDService::instance()->getService(AIConversationsService::class);
            $conversation = $conversationsService->find($aiConversationId);
            if ($conversation === null) {
                throw new NotFoundException('The conversation does not exist.');
            }
            $storedMessages = $conversation->findMessagesInOrder()?->getRowsSortedByIndex() ?? [];
            $storedToolCallMessage = null;
            $messagesUpToTheCall = AIConversationMessages::newInstance();
            foreach ($storedMessages as $storedMessage) {
                if (($storedMessage->truncatedAt ?? null) !== null) {
                    // a truncated row is no part of the context the call ran in today, and is never run again
                    continue;
                }
                $messagesUpToTheCall->add($storedMessage);
                if (isset($storedMessage->id) && $storedMessage->id === $messageId) {
                    $storedToolCallMessage = $storedMessage;
                    break;
                }
            }
            if ($storedToolCallMessage === null
                || ($storedToolCallMessage->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL
                || !isset($storedToolCallMessage->toolCall)) {
                throw new NotFoundException('The conversation holds no tool call with this message id.');
            }
            $storedToolCall = $storedToolCallMessage->toolCall;
            $this->throwForbiddenUnlessReadOnly($storedToolCall);
            if (!isset($conversation->accountId)) {
                throw new BadRequestException('The conversation has no account the tool could run as.');
            }
            /** @var AccountsService $accountsService */
            $accountsService = DDDService::instance()->getService(AccountsService::class);
            $conversationAccount = $accountsService->find($conversation->accountId);
            if ($conversationAccount === null) {
                throw new NotFoundException('The account of the conversation does not exist.');
            }
            // the tool sees the conversation as it was at the call: the rows up to it, the skills loaded there
            $conversation->messages = $messagesUpToTheCall;
            /** @var AgentSpacesService $agentSpacesService */
            $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
            $agentSpacesService->attachAgentSpaceRelations($conversation, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }

        $replayedToolCall = new ToolCall();
        $replayedToolCall->toolCallId = 'replay_' . $messageId;
        $replayedToolCall->name = $storedToolCall->name;
        $replayedToolCall->arguments = is_array($storedToolCall->arguments ?? null) ? $storedToolCall->arguments : [];

        $accountBeforeReplay = AuthService::instance()->getAccount();
        AuthService::instance()->setAccount($conversationAccount);
        try {
            /** @var AgentToolCallExecutionService $toolCallExecutionService */
            $toolCallExecutionService = DDDService::instance()->getService(AgentToolCallExecutionService::class);
            $toolResult = $toolCallExecutionService->executeToolCall($replayedToolCall, $conversation);
        } finally {
            AuthService::instance()->setAccount($accountBeforeReplay);
        }

        $decodedContentText = ToolCallDecodedResult::fromResultText($toolResult->content)->contentText;
        $resultText = RequestSnapshot::shortenSecretsInText($decodedContentText !== '' ? $decodedContentText : $toolResult->content);
        $agentToolCallReplay = new AgentToolCallReplay();
        $agentToolCallReplay->messageId = $messageId;
        $agentToolCallReplay->toolName = $storedToolCall->name ?? null;
        $agentToolCallReplay->argumentsJson = RequestSnapshot::shortenSecretsInText($replayedToolCall->argumentsAsJson());
        $agentToolCallReplay->resultChars = mb_strlen($resultText);
        $agentToolCallReplay->isResultCut = $agentToolCallReplay->resultChars > AgentTraceStep::RESULT_MAX_CHARS;
        $agentToolCallReplay->result = $agentToolCallReplay->isResultCut ? mb_substr($resultText, 0, AgentTraceStep::RESULT_MAX_CHARS) : $resultText;
        $agentToolCallReplay->isError = $toolResult->isError;
        $agentToolCallReplay->durationMs = ($replayedToolCall->durationSeconds ?? null) !== null ? (int)round((float)$replayedToolCall->durationSeconds * 1000) : null;
        $storedContentText = $storedToolCall->getDecodedResult()->contentText;
        $storedResultText = RequestSnapshot::shortenSecretsInText($storedContentText !== '' ? $storedContentText : (string)($storedToolCall->result ?? ''));
        $agentToolCallReplay->isSameAsStoredResult = $storedResultText === $resultText;
        return $agentToolCallReplay;
    }

    /**
     * Whether a stored call may be run again: it carries a stored effect, that effect is READ, and the tool declares
     * READ today.
     *
     * @param ToolCall $storedToolCall
     * @return bool
     */
    public function isReplayable(ToolCall $storedToolCall): bool
    {
        $toolName = (string)($storedToolCall->name ?? '');
        return $toolName !== ''
            && $storedToolCall->isEffectStamped()
            && $storedToolCall->effect->effect === MCPToolEffect::READ
            && MCPToolEffectCatalog::isReadOnlyToolName($toolName);
    }

    /**
     * @param ToolCall $storedToolCall
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessReadOnly(ToolCall $storedToolCall): void
    {
        if (!$this->isReplayable($storedToolCall)) {
            throw new ForbiddenException('Only a tool call that read can be run again: the effect stored with the call and the effect the tool declares today must both be READ.');
        }
    }
}
