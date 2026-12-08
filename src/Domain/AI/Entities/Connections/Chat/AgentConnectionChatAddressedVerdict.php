<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * Whether a chat message that does not mention the agent is meant for it: SURE (a turn runs), UNSURE (a turn runs,
 * the agent answers carefully) or NO (read silently), whether it is a correction, and who decided.
 */
class AgentConnectionChatAddressedVerdict extends ValueObject
{
    public const string ADDRESSED_SURE = 'SURE';
    public const string ADDRESSED_UNSURE = 'UNSURE';
    public const string ADDRESSED_NO = 'NO';

    /** @var float From this probability the message is surely meant for the agent */
    public const float SURE_THRESHOLD = 0.80;
    /** @var float From this probability the agent answers carefully */
    public const float UNSURE_THRESHOLD = 0.50;
    /** @var float From this probability the message is a correction */
    public const float CORRECTION_THRESHOLD = 0.70;

    public string $addressed = self::ADDRESSED_NO;

    public bool $isCorrection = false;

    public ?float $addressedProbability = null;

    /** @var string {@see AgentConnectionThreadMessage}::DECIDED_BY_* */
    public string $decidedBy = AgentConnectionThreadMessage::DECIDED_BY_CLASSIFIER;

    /** @var string|null Why the fallback decided (the call's outcome) */
    public ?string $fallbackReason = null;

    public static function fromProbabilities(float $addressedProbability, ?float $correctionProbability): static
    {
        $verdict = new static();
        $verdict->addressedProbability = $addressedProbability;
        $verdict->isCorrection = $correctionProbability !== null && $correctionProbability >= self::CORRECTION_THRESHOLD;
        if ($verdict->isCorrection || $addressedProbability >= self::SURE_THRESHOLD) {
            $verdict->addressed = self::ADDRESSED_SURE;
        } elseif ($addressedProbability >= self::UNSURE_THRESHOLD) {
            $verdict->addressed = self::ADDRESSED_UNSURE;
        }
        return $verdict;
    }

    /**
     * The rule when the classifier gave no answer: a message that names the agent (as a word) is UNSURE, any other
     * is read silently. Fail quiet: an outage never makes the agent talk into a conversation of others.
     */
    /** Whether the text names the agent as a word ("<agent name>, kannst du …"), case-insensitive */
    public static function namesAgent(string $messageText, string $agentName): bool
    {
        $agentName = trim($agentName);
        return $agentName !== '' && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($agentName, '/') . '(?![\p{L}\p{N}])/iu', $messageText) === 1;
    }

    /**
     * Keeps a verdict quiet while the agent stands down: after a correction ("das ist nicht für dich") a message that
     * neither mentions the agent nor calls it by name is read silently, whatever the classifier said; a new correction
     * still counts (it gets its short acknowledgement).
     */
    public function standDown(): static
    {
        if ($this->isCorrection || $this->addressed === self::ADDRESSED_NO) {
            return $this;
        }
        $this->addressed = self::ADDRESSED_NO;
        $this->decidedBy = AgentConnectionThreadMessage::DECIDED_BY_STAND_DOWN;
        return $this;
    }

    public static function fromFallbackRule(string $messageText, string $agentName, string $fallbackReason): static
    {
        $verdict = new static();
        $verdict->decidedBy = AgentConnectionThreadMessage::DECIDED_BY_FALLBACK;
        $verdict->fallbackReason = $fallbackReason;
        if (static::namesAgent($messageText, $agentName)) {
            $verdict->addressed = self::ADDRESSED_UNSURE;
        }
        return $verdict;
    }

    public function startsATurn(): bool
    {
        return $this->addressed !== self::ADDRESSED_NO;
    }

    /** The marker of the message ({@see AgentConnectionThreadMessage}::MARKER_*) */
    public function getMarker(): string
    {
        if ($this->isCorrection) {
            return AgentConnectionThreadMessage::MARKER_CORRECTION;
        }
        return match ($this->addressed) {
            self::ADDRESSED_SURE => AgentConnectionThreadMessage::MARKER_ADDRESSED_SURE,
            self::ADDRESSED_UNSURE => AgentConnectionThreadMessage::MARKER_ADDRESSED_UNSURE,
            default => AgentConnectionThreadMessage::MARKER_READ_SILENT,
        };
    }
}
