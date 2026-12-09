<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Which releases count when an account reaches a connection. In a conversation only a release to the conversation's
 * own space counts (what the agent reads there is seen by that space's readers); the owner reaches its own connection
 * without a release only in a conversation nobody else reads. The management screens and approval answers see the
 * releases of every space the account is a member of.
 */
#[Exclude]
class AgentConnectionReach
{
    public ?int $agentSpaceId = null;

    /** @var int|null The conversation the reach serves; whether others read it decides the owner's own access */
    public ?int $aIConversationId = null;

    public bool $acrossMemberSpaces = false;

    /**
     * @var int|null The chat conversation (Slack) whose own chat connection this reach may use without a release
     * ({@see AgentConnectionAccess::asOriginChat()}): set only for a call of a turn that came in through a chat
     * connection, and for a step approved there; null for every other reach, which then never asks for chat threads
     */
    public ?int $originChatConversationId = null;

    /**
     * @var string|null A person's request for ONE released drive root (an external space): only a release whose roots
     * hold it counts, so the level and the roots come from the same release
     */
    public ?string $driveRootItemId = null;

    /**
     * @var int|null The connection the owner named for this one step in his own message ("mit meinem Account"): set by
     * the gate for a step of a tool call whose `connection` argument named it, written by the acting account
     * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperation::$isConnectionNamedByCall}). Only then may a
     * personal connection be used on its owner's request ({@see AgentConnectionAccess::KIND_OWNER_REQUEST}). Since 0.47.0.
     */
    public ?int $ownerRequestedConnectionId = null;

    /** @var string|null The operation of that one step */
    public ?string $ownerRequestedOperation = null;

    /** @var string|null The capability of that one step */
    public ?string $ownerRequestedCapability = null;

    /** The reach of a tool call: its conversation's space and the conversation itself */
    public static function ofCall(?AgentToolCallProvenance $callProvenance): static
    {
        $agentConnectionReach = static::inSpace($callProvenance?->agentSpaceId);
        $agentConnectionReach->aIConversationId = $callProvenance?->conversationId ?? $callProvenance?->rootConversationId;
        if (($callProvenance?->sourceUserMessage?->ownerDevice?->kind ?? null) === OwnerDevice::KIND_CHAT_CONNECTION) {
            $agentConnectionReach->originChatConversationId = $agentConnectionReach->aIConversationId;
        }
        return $agentConnectionReach;
    }

    /** Work of `$agentSpaceId` outside a conversation (a trigger); null = no space (only own connections) */
    public static function inSpace(?int $agentSpaceId): static
    {
        $agentConnectionReach = new static();
        $agentConnectionReach->agentSpaceId = $agentSpaceId;
        return $agentConnectionReach;
    }

    /** The management view: every space the account is a member of */
    public static function acrossMemberSpaces(): static
    {
        $agentConnectionReach = new static();
        $agentConnectionReach->acrossMemberSpaces = true;
        return $agentConnectionReach;
    }

    /**
     * A person's request in a management screen (never a tool call): every space the account is a member of, and with
     * `$driveRootItemId` only the releases whose roots hold that drive root
     */
    public static function ofPerson(?string $driveRootItemId = null): static
    {
        $agentConnectionReach = static::acrossMemberSpaces();
        $agentConnectionReach->driveRootItemId = $driveRootItemId;
        return $agentConnectionReach;
    }

    /** A copy of this reach for another drive root (null = no root named) */
    public function withDriveRoot(?string $driveRootItemId): static
    {
        $agentConnectionReach = clone $this;
        $agentConnectionReach->driveRootItemId = $driveRootItemId;
        return $agentConnectionReach;
    }

    /** A copy of this reach that carries the owner's request for one step with `$agentConnectionId` */
    public function withOwnerRequest(int $agentConnectionId, string $capability, string $operation): static
    {
        $agentConnectionReach = clone $this;
        $agentConnectionReach->ownerRequestedConnectionId = $agentConnectionId;
        $agentConnectionReach->ownerRequestedCapability = $capability;
        $agentConnectionReach->ownerRequestedOperation = $operation;
        return $agentConnectionReach;
    }

    /** Whether a release to `$releasedAgentSpaceId` (of which the account is a member) counts for this reach */
    public function admitsReleaseTo(int $releasedAgentSpaceId): bool
    {
        return $this->acrossMemberSpaces || ($this->agentSpaceId !== null && $this->agentSpaceId === $releasedAgentSpaceId);
    }
}
