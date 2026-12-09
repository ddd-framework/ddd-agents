<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * The state of one file of a conversation as the drive answers it at display time, under the reader's own drive
 * rights: released, waiting for the malware scan,
 * blocked (type policy, scanner limit) or quarantined. Never stored in ddd-agents: the drive owns it and it changes
 * after the call. A file the reader cannot see in the drive answers {@see $isVisibleToReader} false and no state.
 *
 * @phpstan-consistent-constructor
 */
class AgentConversationFileState extends ValueObject
{
    public const string STATE_RELEASED = 'RELEASED';
    public const string STATE_PENDING_SCAN = 'PENDING_SCAN';
    public const string STATE_BLOCKED = 'BLOCKED';
    public const string STATE_QUARANTINED = 'QUARANTINED';
    public const string STATE_MISSING = 'MISSING';

    /** @var string[] */
    public const array STATES = [self::STATE_RELEASED, self::STATE_PENDING_SCAN, self::STATE_BLOCKED, self::STATE_QUARANTINED, self::STATE_MISSING];

    /** @var string[] The states of a file the drive has not released ("Auffällig", the live strip's wait) */
    public const array NOT_RELEASED_STATES = [self::STATE_PENDING_SCAN, self::STATE_BLOCKED, self::STATE_QUARANTINED];

    public string $referenceKey = '';

    /** @var string|null One of the STATE_* values; null when the reader may not see it */
    #[Choice(choices: self::STATES)]
    public ?string $state = null;

    /** @var bool Whether the reader may open the file in the drive (preview, download, link) */
    public bool $isVisibleToReader = false;

    /** @var string|null The drive's reason of a blocked or quarantined file (a code, e.g. `TYPE_POLICY`) */
    public ?string $refusalReason = null;

    /** @var int|null The drive node, when the drive knows it */
    public ?int $driveNodeId = null;

    /** @var int|null The drive space of the node */
    public ?int $driveSpaceId = null;

    public static function of(string $referenceKey, ?string $state, bool $isVisibleToReader): static
    {
        $agentConversationFileState = new static();
        $agentConversationFileState->referenceKey = $referenceKey;
        $agentConversationFileState->state = $state !== null && in_array($state, self::STATES, true) ? $state : null;
        $agentConversationFileState->isVisibleToReader = $isVisibleToReader;
        return $agentConversationFileState;
    }

    public function isReleased(): bool
    {
        return $this->state === self::STATE_RELEASED;
    }

    public function isNotReleased(): bool
    {
        return in_array($this->state, self::NOT_RELEASED_STATES, true);
    }

    public function uniqueKey(): string
    {
        return $this->referenceKey;
    }
}
