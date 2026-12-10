<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThread;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * One external conversation: a Slack channel (scope CHANNEL, {@see $externalThreadId} null), a Slack thread (THREAD), a
 * direct message (DIRECT) or a mail's reference chain, with the agent conversation it runs in. Each row belongs to the
 * person who wrote ({@see $openedByAccountId}): every turn runs with that person's rights, so several people in one
 * Slack thread have a row each, and what the agent reads silently goes into every running row of the thread.
 * Unique per connection, channel, thread, space, person and open state ({@see $openKey}): a repeated event never opens
 * a second conversation, an ended one stays for the trace.
 *
 * @property AgentConnectionThreads $parent
 * @method AgentConnectionThreads getParent()
 * @method static AgentConnectionThreadsService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['agentConnectionId', 'externalChannelId', 'externalThreadId', 'agentSpaceKey', 'openedByAccountId', 'openKey'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentConnectionId', 'externalChannelId', 'endedAt'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['aiConversationId'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionThread::class)]
class AgentConnectionThread extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string A channel's own conversation (top-level messages) */
    public const string SCOPE_CHANNEL = 'CHANNEL';
    /** @var string A thread of a channel */
    public const string SCOPE_THREAD = 'THREAD';
    /** @var string A direct message with the agent */
    public const string SCOPE_DIRECT = 'DIRECT';

    public ?int $agentConnectionId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnection $agentConnection;

    #[Length(max: 128)]
    public ?string $externalChannelId = null;

    /** @var string|null Slack `thread_ts`, the first Message-ID of a mail chain */
    #[Length(max: 255)]
    public ?string $externalThreadId = null;

    public ?int $aiConversationId = null;

    /** @var int|null The linked account that opened the thread (the conversation's owner) */
    public ?int $openedByAccountId = null;

    public ?DateTime $lastInboundAt = null;

    /** @var int The highest message index of the conversation already posted into the thread */
    public int $postedUpToMessageIndex = -1;

    /** @var bool Only its owner reads the thread (a direct message); false = a channel with other readers */
    public bool $readByOwnerOnly = false;

    /** @var bool A turn of this thread waits for its answer to be posted back */
    public bool $answerOwed = false;

    /** @var string CHANNEL, THREAD or DIRECT; rows of older versions are THREAD (or DIRECT, {@see getEffectiveScope()}) */
    #[Length(max: 16)]
    #[Choice(choices: [self::SCOPE_CHANNEL, self::SCOPE_THREAD, self::SCOPE_DIRECT])]
    public string $scope = self::SCOPE_THREAD;

    /** @var int|null The space the conversation works in (copied from the conversation when the row is opened) */
    public ?int $agentSpaceId = null;

    /** @var int The space as a key of the unique index: the space id, 0 without one */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $agentSpaceKey = 0;

    /** @var DateTime|null The agent's last own post or the last mention of it: the start of a WATCH cooldown */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $lastAgentActivityAt = null;

    /** @var DateTime|null When the conversation ended (cooled down, or replaced); null while it runs */
    public ?DateTime $endedAt = null;

    /** @var int 0 while the row runs; the row's id once it ended, so a new row of the same thread can open */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $openKey = 0;

    /** @var int The external messages the conversation read (with or without a turn) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $messagesRead = 0;

    /** @var int The answers the agent posted into the external conversation */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $answersPosted = 0;

    /** @var int The files the conversation took */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $filesTaken = 0;

    /** @var int The messages that told the agent a message was not meant for it */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $corrections = 0;

    /** The scope as it acts: an older row of a direct message is DIRECT */
    public function getEffectiveScope(): string
    {
        if (($this->readByOwnerOnly ?? false) === true) {
            return self::SCOPE_DIRECT;
        }
        return $this->scope ?? self::SCOPE_THREAD;
    }

    public function isEnded(): bool
    {
        return ($this->endedAt ?? null) !== null;
    }

    /**
     * Whether a WATCH conversation still reads its channel at `$now`: it runs and the agent's last post or mention lies
     * less than `$cooldownMinutes` back (no activity yet: the row's last inbound counts).
     */
    public function isWithinWatchCooldown(DateTime $now, int $cooldownMinutes): bool
    {
        if ($this->isEnded()) {
            return false;
        }
        $lastActivity = $this->lastAgentActivityAt ?? ($this->lastInboundAt ?? null);
        if (!$lastActivity instanceof DateTime) {
            return false;
        }
        return $now->getTimestamp() - $lastActivity->getTimestamp() < $cooldownMinutes * 60;
    }

    /**
     * Until when a running conversation reads its place without being mentioned: under WATCH the cooldown after the
     * agent's last post or mention ({@see isWithinWatchCooldown()}); null for a direct conversation, another behaviour
     * (ALWAYS lasts, the others read only when asked) or an ended one.
     */
    public function findWatchEnd(?AgentConnectionAddress $agentConnectionAddress): ?DateTime
    {
        if ($this->isEnded() || $this->getEffectiveScope() === self::SCOPE_DIRECT) {
            return null;
        }
        if (($agentConnectionAddress?->getEffectiveBehaviour() ?? AgentConnectionAddress::BEHAVIOUR_WATCH) !== AgentConnectionAddress::BEHAVIOUR_WATCH) {
            return null;
        }
        $lastActivity = $this->lastAgentActivityAt ?? ($this->lastInboundAt ?? null);
        if (!$lastActivity instanceof DateTime) {
            return null;
        }
        $cooldownMinutes = $agentConnectionAddress?->getWatchCooldownMinutes() ?? AgentConnectionAddress::DEFAULT_WATCH_COOLDOWN_MINUTES;
        $watchEnd = clone $lastActivity;
        $watchEnd->modify('+' . $cooldownMinutes . ' minutes');
        return $watchEnd;
    }

    public function uniqueKey(): string
    {
        if (isset($this->id)) {
            return static::uniqueKeyStatic($this->id);
        }
        return static::uniqueKeyStatic(($this->agentConnectionId ?? 0) . '_' . $this->externalChannelId . '_' . $this->externalThreadId . '_' . ($this->openedByAccountId ?? 0) . '_' . ($this->agentSpaceKey ?? 0));
    }
}
