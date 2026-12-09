<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\StepConfirmations;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The approval card of a stored step in a chat thread (Slack): where the bot posted it and the unguessable token its
 * buttons carry (`approval:<token>:<option>`, never an id). Stored on the step ({@see AgentStepConfirmation::$chatCard})
 * under the key `chatCard` of the `targetText` JSON column, so it needs no schema change; never shown by the API.
 */
class AgentStepChatCard extends ValueObject
{
    /** @var int The chat connection whose bot posted the card */
    public int $agentConnectionId = 0;

    /** @var string The channel of the card */
    public string $channelId = '';

    /** @var string|null The thread of the card; null = the channel's top level */
    public ?string $threadId = null;

    /** @var string The provider's id of the card (Slack `ts`): the card is updated to the outcome */
    public string $messageId = '';

    /** @var string 32 hex characters, random: the value of the card's buttons */
    public string $token = '';

    /** @var string|null The list's hash the card showed (a bundle): a click runs exactly that list */
    public ?string $bundleHash = null;

    /** @var string The kind of action the card names (POST, REMOVE, APPROVE) */
    public string $action = '';

    /** @var string|null The outcome line the card was updated to; null while it waits */
    public ?string $outcomeLine = null;

    /**
     * @var bool The card goes to the step's owner alone, as a direct message (a step on the owner's explicit request in a
     * chat thread others read, since the permissions release). Before it is posted the card holds only this mark (no message id yet).
     */
    public bool $isDirectMessage = false;

    /** A card that waits to be posted as a direct message to the step's owner */
    public static function pendingDirectMessage(): static
    {
        $agentStepChatCard = new static();
        $agentStepChatCard->isDirectMessage = true;
        return $agentStepChatCard;
    }

    /** Whether the card is posted (it has a message id) */
    public function isPosted(): bool
    {
        return $this->messageId !== '';
    }

    /** @return array<string, int|string|null> the stored value */
    public function toStoredValue(): array
    {
        return [
            'agentConnectionId' => $this->agentConnectionId, 'channelId' => $this->channelId, 'threadId' => $this->threadId,
            'messageId' => $this->messageId, 'token' => $this->token, 'bundleHash' => $this->bundleHash, 'action' => $this->action,
            'outcomeLine' => $this->outcomeLine, 'isDirectMessage' => $this->isDirectMessage,
        ];
    }

    /** The card of a stored value; null for no value or one without a token or a message id */
    public static function fromStoredValue(mixed $storedValue): ?static
    {
        if (is_array($storedValue) && ($storedValue['isDirectMessage'] ?? false) === true && ($storedValue['messageId'] ?? '') === '') {
            return static::pendingDirectMessage();
        }
        if (!is_array($storedValue) || !is_string($storedValue['token'] ?? null) || !preg_match('/^[0-9a-f]{32}$/', $storedValue['token'])
            || !is_string($storedValue['messageId'] ?? null) || $storedValue['messageId'] === ''
        ) {
            return null;
        }
        $agentStepChatCard = new static();
        $agentStepChatCard->agentConnectionId = (int)($storedValue['agentConnectionId'] ?? 0);
        $agentStepChatCard->channelId = (string)($storedValue['channelId'] ?? '');
        $agentStepChatCard->threadId = is_string($storedValue['threadId'] ?? null) ? $storedValue['threadId'] : null;
        $agentStepChatCard->messageId = $storedValue['messageId'];
        $agentStepChatCard->token = $storedValue['token'];
        $agentStepChatCard->bundleHash = is_string($storedValue['bundleHash'] ?? null) ? $storedValue['bundleHash'] : null;
        $agentStepChatCard->action = (string)($storedValue['action'] ?? '');
        $agentStepChatCard->outcomeLine = is_string($storedValue['outcomeLine'] ?? null) ? $storedValue['outcomeLine'] : null;
        $agentStepChatCard->isDirectMessage = ($storedValue['isDirectMessage'] ?? false) === true;
        return $agentStepChatCard;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->agentConnectionId . ':' . $this->messageId);
    }
}
