<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Base\Entities\MessageHandlers\AppMessageHandler;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Throwable;

/**
 * The base of every worker of the agent: the framework's handler base ({@see AppMessageHandler} — `getLogger()`,
 * `logIssue()`, `logShortException()`, the fresh worker state before every job). The process state the agent's code
 * leaves behind (tool blocks, the decision-model settings, run claims, the usage envelopes, …) is reset before every
 * consumed job by the agent's worker state resetter
 * ({@see \DDD\Domain\AI\Messenger\Conversations\AgentWorkerStateResetter}), an application's own state by the
 * application's resetters — whatever the handler's base. The transports the handlers consume are
 * {@see AgentMessengerTransports}.
 *
 * A job whose row was deleted after it was queued (a conversation or message purged, an eval run torn down) is no
 * error: a handler skips a row it cannot load, and a write that a foreign key refuses because the row went away while
 * the job ran ({@see isForeignKeyViolation()}, confirmed by a fresh read) is logged at info level
 * ({@see logSkippedForDeletedRow()}), never as an error or issue.
 */
abstract class AIDomainMessageHandler extends AppMessageHandler
{
    /** Whether `$throwable` or one of its previous exceptions is a foreign key violation (MariaDB and PostgreSQL). */
    protected function isForeignKeyViolation(Throwable $throwable): bool
    {
        for ($currentThrowable = $throwable; $currentThrowable !== null; $currentThrowable = $currentThrowable->getPrevious()) {
            if ($currentThrowable instanceof ForeignKeyConstraintViolationException) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the conversation can still be read (a fresh read, not the entity registry). A read that fails counts as
     * existing: the caller then reports its original error instead of hiding it.
     */
    protected function conversationExists(int $aiConversationId): bool
    {
        try {
            return AIConversation::getService()->find($aiConversationId, useEntityRegistrCache: false) instanceof AIConversation;
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Whether the conversation message can still be read (a fresh read, not the entity registry). A read that fails
     * counts as existing: the caller then reports its original error instead of hiding it.
     */
    protected function conversationMessageExists(int $aiConversationMessageId): bool
    {
        try {
            return AIConversationMessage::getService()->find($aiConversationMessageId, false) instanceof AIConversationMessage;
        } catch (Throwable) {
            return true;
        }
    }

    protected function getAIConversationContentCodecService(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService;
    }

    /**
     * Whether the conversation is private ({@see AIConversation::isContentPrivate()}), read from its row. A failed read
     * answers true (fail-closed: a job that is off for a private conversation then does nothing).
     */
    protected function isConversationContentPrivate(int $aiConversationId): bool
    {
        try {
            return $this->getAIConversationContentCodecService()->isConversationContentPrivate($aiConversationId);
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Whether the conversation is private and its content locked now: the job skips it (no attempt counted, no error,
     * the owed work stays owed; {@see \DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException}).
     */
    protected function isConversationContentLocked(int $aiConversationId): bool
    {
        try {
            return !$this->getAIConversationContentCodecService()->isConversationContentUnlocked($aiConversationId);
        } catch (Throwable) {
            // a failed read of the mark skips nothing: every text the job writes or reads passes the codec, which
            // refuses a locked conversation itself
            return false;
        }
    }

    /**
     * Opens the issues log's private content scope while the job works on a private conversation
     * ({@see IssuesLogService::enterPrivateContentScope()}): an error inside is logged with its class and place only.
     * Returns the state to restore with {@see closePrivateContentScopeOfConversation()}; null for an open conversation.
     */
    protected function openPrivateContentScopeOfConversation(int $aiConversationId): ?bool
    {
        // a failed read of the mark opens the scope (isConversationContentPrivate() answers true)
        if (!$this->isConversationContentPrivate($aiConversationId)) {
            return null;
        }
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        return $issuesLogService->enterPrivateContentScope();
    }

    protected function closePrivateContentScopeOfConversation(?bool $privateContentScopeOpenBefore): void
    {
        $this->getAIConversationContentCodecService()->restorePrivateContentScopeOf($privateContentScopeOpenBefore);
    }

    /** Logs at info level that a job skipped a locked private conversation: never an error, nothing is counted. */
    protected function logSkippedForLockedConversation(string $jobName, int $aiConversationId): void
    {
        $this->getLogger()->info(sprintf('%s: conversation %d is private and locked; skipped, its work stays owed', $jobName, $aiConversationId));
    }

    /** Logs at info level that a job skipped its work because its row was deleted meanwhile: never an error. */
    protected function logSkippedForDeletedRow(string $jobName, string $rowName, int $rowId): void
    {
        $this->getLogger()->info(sprintf('%s: %s %d was deleted before the job finished; skipped', $jobName, $rowName, $rowId));
    }
}
