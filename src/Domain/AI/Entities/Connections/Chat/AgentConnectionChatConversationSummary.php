<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/** One chat conversation in the admin list: where, whose, which state, its counters, model and cost */
class AgentConnectionChatConversationSummary extends ValueObject
{
    /** @var int The most characters of {@see $title} */
    public const int TITLE_MAXIMUM_LENGTH = 140;

    public int $agentConnectionThreadId = 0;

    public int $aiConversationId = 0;

    public string $channelId = '';

    /** @var string|null `#name` of a named channel */
    public ?string $channelLabel = null;

    public ?string $externalThreadId = null;

    /** @var string CHANNEL, THREAD or DIRECT */
    public string $scope = '';

    /** @var string RUNNING, ENDED or LASTING */
    public string $state = '';

    /** @var int|null The person the conversation belongs to (every turn runs with this account's rights) */
    public ?int $accountId = null;

    /** @var string|null The person's name as Slack shows it (newest message) */
    public ?string $authorName = null;

    /**
     * @var string|null What the conversation is about: the text of its opening message (the first one with an author),
     * capped at {@see TITLE_MAXIMUM_LENGTH} characters (untrusted, shown escaped). Hidden (null) for a DIRECT
     * conversation of another person
     */
    public ?string $title = null;

    /** @var int|null The space; shown to those who may manage the connection only */
    public ?int $agentSpaceId = null;

    /** @var string|null The model of the conversation's newest answer */
    public ?string $aiModelName = null;

    public ?DateTime $openedAt = null;

    public ?DateTime $lastInboundAt = null;

    public ?DateTime $lastAgentActivityAt = null;

    public ?DateTime $endedAt = null;

    /** @var int The messages the agent read in the conversation, as counted while it ran (older rows: more than {@see $roundCount} + {@see $readAlongCount}) */
    public int $messagesRead = 0;

    /** @var int The rounds people started in the conversation (a burst of messages starts one round) */
    public int $roundCount = 0;

    /** @var int The messages the agent read along without answering them */
    public int $readAlongCount = 0;

    public int $answersPosted = 0;

    public int $filesTaken = 0;

    public int $corrections = 0;

    public float $costInUSD = 0.0;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->agentConnectionThreadId);
    }
}
