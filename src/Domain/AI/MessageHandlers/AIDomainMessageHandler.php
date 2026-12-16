<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\Base\Entities\MessageHandlers\AppMessageHandler;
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

    /** Logs at info level that a job skipped its work because its row was deleted meanwhile: never an error. */
    protected function logSkippedForDeletedRow(string $jobName, string $rowName, int $rowId): void
    {
        $this->getLogger()->info(sprintf('%s: %s %d was deleted before the job finished; skipped', $jobName, $rowName, $rowId));
    }
}
