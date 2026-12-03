<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;

/**
 * One outward step of an owner-absent run as the schedule gate sees it
 * ({@see \DDD\Domain\AI\Services\Mandates\AgentMandatesService::decideScheduleStep()}): its action class and the ids
 * the permission rows of an order are matched against. Built by the three call sites: the connection gate
 * ({@see forConnectionStep()}), the owner-consent step and the mandate gate of a tagged tool ({@see forToolCall()}).
 */
class AgentMandateStep extends ValueObject
{
    /** @var string|null The action class of the step; null = no class can cover it (never covered) */
    public ?string $actionClass = null;

    /** @var string|null The tool that makes the step */
    public ?string $toolName = null;

    /** @var string|null The connection operation (SEND, CREATE, UPDATE …) or null outside a connection */
    public ?string $operation = null;

    /** @var int|null The connection the step goes through */
    public ?int $agentConnectionId = null;

    /** @var string[] Every address the step reaches, lower case */
    public array $recipients = [];

    /** @var string[] The target folder of a file step first, then its parents up to the drive root */
    public array $folderIdChain = [];

    /** @var string|null The provider's id of the drive of a file step */
    public ?string $driveId = null;

    /** @var string[] The channels a chat post reaches */
    public array $channelIds = [];

    /** @var bool A removal (delete, trash, merge, move) is never covered by a permission row */
    public bool $isRemoval = false;

    /** @var array<array-key, mixed> The tool's arguments, for a host's constraints of its own action classes */
    #[HideProperty]
    public array $toolArguments = [];

    /**
     * A step of a tool that is gated by an action class (owner consent, `MCPToolRequiresMandate`).
     *
     * @param string|null $actionClass
     * @param string|null $toolName
     * @param array<array-key, mixed> $toolArguments
     * @return static
     */
    public static function forToolCall(?string $actionClass, ?string $toolName, array $toolArguments = []): static
    {
        $agentMandateStep = new static();
        $agentMandateStep->actionClass = $actionClass;
        $agentMandateStep->toolName = $toolName;
        $agentMandateStep->toolArguments = $toolArguments;
        return $agentMandateStep;
    }

    /**
     * A step through a connection.
     *
     * @param string|null $actionClass
     * @param string $toolName
     * @param string $operation
     * @param int $agentConnectionId
     * @return static
     */
    public static function forConnectionStep(?string $actionClass, string $toolName, string $operation, int $agentConnectionId): static
    {
        $agentMandateStep = new static();
        $agentMandateStep->actionClass = $actionClass;
        $agentMandateStep->toolName = $toolName;
        $agentMandateStep->operation = $operation;
        $agentMandateStep->agentConnectionId = $agentConnectionId;
        return $agentMandateStep;
    }

    /** One line for logs and refusals: the class and the ids of the step. */
    public function describe(): string
    {
        $parts = [($this->actionClass ?? 'no class') . ($this->operation !== null ? ' ' . $this->operation : '')];
        if ($this->agentConnectionId !== null) {
            $parts[] = 'connection #' . $this->agentConnectionId;
        }
        if ($this->recipients !== []) {
            $parts[] = 'to ' . implode(', ', $this->recipients);
        }
        if ($this->folderIdChain !== []) {
            $parts[] = 'folder ' . $this->folderIdChain[0];
        }
        if ($this->channelIds !== []) {
            $parts[] = 'channel ' . implode(', ', $this->channelIds);
        }
        return implode(' · ', $parts);
    }
}
