<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/** One turn of a chat conversation: what started it, who decided, under whose rights, model, tools, time, cost */
class AgentConnectionChatTurnTrace extends ValueObject
{
    /** @var int The index of the turn's owner row in the conversation */
    public int $ownerMessageIndex = 0;

    /** @var string The marker of the message that started it (MENTION, ADDRESSED_SURE, …) */
    public string $trigger = '';

    /** @var string MENTION, CLASSIFIER, FALLBACK or SETTINGS */
    public string $decidedBy = '';

    public ?float $addressedProbability = null;

    /** @var int|null The account whose rights the turn ran with */
    public ?int $rightsAccountId = null;

    /** @var string[] The models the turn's steps ran on */
    public array $aiModelNames = [];

    /** @var string[] The tools the turn called, in order */
    public array $toolNames = [];

    public ?DateTime $startedAt = null;

    /** @var int|null Seconds from the owner row to the turn's last row */
    public ?int $durationSeconds = null;

    public float $costInUSD = 0.0;

    /** @var string|null The Slack link of the message that started it: in its workspace where the workspace is known, else the link Slack named */
    public ?string $permalink = null;

    /** @var int|null The round of the agent conversation it is (the number the analysis shows); null when no round matches */
    public ?int $turnNumber = null;

    /** @var int How many chat messages the turn took (a burst) */
    public int $messageCount = 0;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->ownerMessageIndex);
    }
}
