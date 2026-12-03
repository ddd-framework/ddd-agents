<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\Constraints;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;

/**
 * Send mail through ONE connection to the named recipients ({@see \DDD\Domain\AI\Entities\Mandates\AgentMandate::ACTION_CONNECTION_MAIL_SEND}).
 * Covers a send of the same connection whose every recipient (to, cc, bcc) is one of {@see $recipientAddresses}.
 */
class ConnectionMailSendMandateConstraints extends AgentMandateConstraints
{
    public const ?string ACTION_CLASS = AgentMandate::ACTION_CONNECTION_MAIL_SEND;

    /** @var int|null The connection the mail is sent through */
    public ?int $agentConnectionId = null;

    /** @var string[] The addresses the mail may reach, lower case */
    public array $recipientAddresses = [];

    /** @var bool Whether an address lies outside the team; set when the row is proposed, shown as a warning */
    public bool $containsExternalRecipients = false;

    /**
     * @param int $agentConnectionId
     * @param string[] $recipientAddresses
     * @param bool $containsExternalRecipients
     * @return static
     */
    public static function create(int $agentConnectionId, array $recipientAddresses, bool $containsExternalRecipients = false): static
    {
        $constraints = new static();
        $constraints->agentConnectionId = $agentConnectionId;
        $constraints->recipientAddresses = static::normalizeList($recipientAddresses, true);
        $constraints->containsExternalRecipients = $containsExternalRecipients;
        return $constraints;
    }

    public function covers(AgentMandateStep $agentMandateStep): bool
    {
        if ($this->agentConnectionId === null || $agentMandateStep->agentConnectionId !== $this->agentConnectionId) {
            return false;
        }
        $stepRecipients = static::normalizeList($agentMandateStep->recipients, true);
        if ($stepRecipients === []) {
            return false;
        }
        $allowedRecipients = static::normalizeList($this->recipientAddresses, true);
        foreach ($stepRecipients as $stepRecipient) {
            if (!in_array($stepRecipient, $allowedRecipients, true)) {
                return false;
            }
        }
        return true;
    }

    public function toCanonicalArray(): array
    {
        return [
            'objectType' => static::class,
            'agentConnectionId' => $this->agentConnectionId,
            'recipientAddresses' => static::normalizeList($this->recipientAddresses, true),
        ];
    }

    public function describeForOwner(): string
    {
        return 'send mail to ' . implode(', ', static::normalizeList($this->recipientAddresses, true))
            . ' (connection #' . $this->agentConnectionId . ')'
            . ($this->containsExternalRecipients ? ' — includes recipients outside the team' : '');
    }

    public function getAgentConnectionId(): ?int
    {
        return $this->agentConnectionId;
    }
}
