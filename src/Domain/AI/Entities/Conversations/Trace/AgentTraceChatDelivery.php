<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * Whether and when an answer of the agent reached the chat channel its conversation runs in: posted
 * (with the time and, for a member of the channel only, the provider's link) or not posted yet. Read from the outbound rows of the connection thread
 * ({@see \DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage::MARKER_AGENT_POST}); nothing is stored for it.
 *
 * @phpstan-consistent-constructor
 */
class AgentTraceChatDelivery extends ValueObject
{
    public const string STATE_POSTED = 'POSTED';

    /** The answer is newer than what the thread has posted: the post is owed (it failed or waits for the turn's end) */
    public const string STATE_NOT_POSTED = 'NOT_POSTED';

    #[Choice(choices: [self::STATE_POSTED, self::STATE_NOT_POSTED])]
    public string $state = self::STATE_POSTED;

    public ?DateTime $postedAt = null;

    /** @var string|null The provider's link to the post; only for a reader who is a member of the channel */
    public ?string $permalink = null;

    /** @var bool Whether a link exists that the reader may not see (not a member of the channel) */
    public bool $isPermalinkHidden = false;

    /** @var string|null The channel in words (`#int-support`) */
    public ?string $place = null;

    /** @var string|null The provider (`SLACK`) */
    public ?string $provider = null;
}
