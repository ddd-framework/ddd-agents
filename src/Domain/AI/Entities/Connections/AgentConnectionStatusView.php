<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One connection as the `ConnectionStatus` widget shows it, read live for the viewer in a conversation's space: name,
 * provider, address, status, the level per capability, the default flag, why a level is lower here, the last error
 * and whether the viewer may manage it (reconnect, settings). Facts only; no secret, no scope string.
 */
class AgentConnectionStatusView extends ValueObject
{
    public int $connectionId = 0;

    /** @var string The connection's name as the owner knows it */
    public string $name = '';

    /** @var string GOOGLE, MICROSOFT, IMAP, SLACK, FAKE … */
    public string $provider = '';

    public ?string $externalAddress = null;

    /** @var string CONNECTED, EXPIRED, PAUSED, ERROR, REVOKED */
    public string $status = '';

    /** @var string OWNER_ONLY or AGENT_SPACE */
    public string $visibility = '';

    /** @var bool The connection is the default of its capabilities */
    public bool $isDefault = false;

    /** @var bool The connection belongs to the agent (a system identity), not to a person */
    public bool $isAgentOwned = false;

    /** @var bool The viewer may manage it (its owner): reconnect and settings */
    public bool $mayManage = false;

    /** @var AgentConnectionCapabilityLevels|null The level per capability the viewer may use here */
    public ?AgentConnectionCapabilityLevels $levels = null;

    /** @var string|null Why a level is lower here than in the connection settings, and what helps */
    public ?string $lowerLevelNote = null;

    /** @var string|null The provider's last error (status ERROR) */
    public ?string $lastErrorText = null;

    public ?DateTime $lastErrorAt = null;

    /** @var DateTime|null When the agent last read or wrote through it */
    public ?DateTime $lastUsedAt = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->connectionId);
    }
}
