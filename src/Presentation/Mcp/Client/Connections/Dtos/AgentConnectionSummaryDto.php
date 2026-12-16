<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityLevels;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMainMarks;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One connection as the agent and the screens see it: name, provider, external identity, mode, who granted it,
 * visibility, status, and per capability the level (with its capability-specific label) and the boundaries.
 */
class AgentConnectionSummaryDto extends ValueObject
{
    public int $connectionId = 0;
    public string $name = '';
    public string $provider = '';
    public ?string $externalAddress = null;
    /** @var string ACCOUNT_GRANTED or AGENT_OWNED */
    public string $ownership = '';
    public ?int $ownerAccountId = null;
    public ?int $connectedByAccountId = null;
    /** @var string OWNER_ONLY or AGENT_SPACE */
    public string $visibility = '';
    /**
     * @var string IN_PROGRESS, CONNECTED, EXPIRED, GRANT_REVOKED (the provider refused the grant's refresh: connect again,
     * since 0.25.0), PAUSED, REVOKED (disconnected) or ERROR
     */
    public string $status = '';
    /** @var string per capability the level the asking account may use and its label: "MAIL=DRAFT (draft); CALENDAR=READ (read, free/busy)" */
    public string $levels = '';
    /** @var string|null why a level is lower here than in the connection settings and what helps (e.g. a connection only for its owner in a conversation others read); null = every level as set */
    public ?string $lowerLevelNote = null;
    /**
     * @var string|null who a send through THIS connection may reach here (mail, invitations, shares, messages, posts):
     *     "any address", or "only a@example.com, b@example.com" with a clause per channel that has its own rule
     *     ("posts: only C123"); the same check the send runs. Filled by `listConnections`; null on the screens
     */
    public ?string $recipients = null;
    /**
     * @var string|null the chat channels usable here through this connection, as name, id and what the CHAT level here
     *     allows in them: `"Sales" = C-SALES (READ, SEND), C-OTHER (READ)`; `none released` when the connection
     *     releases no channel. Use the id as `channelId` in readChatThread and postChatMessage. Only for a connection
     *     with CHAT above OFF here; filled by `listConnections`, null on the screens. Since 0.31.0
     */
    public ?string $chatChannels = null;
    /**
     * @var AgentConnectionCapabilityLevels|null the same levels as data, per capability `{capability, level, ceiling}`:
     * the level usable here and its effective cap (the application's capability ceilings and the ceiling of the share
     * that reaches the account). Since 0.25.0
     */
    public ?AgentConnectionCapabilityLevels $capabilityLevels = null;
    /**
     * @var AgentConnectionMainMarks|null the agent spaces and capabilities in which this connection is the MAIN connection
     * (the one the agent uses when the person names none): in a conversation those of its space, on a screen every
     * space. Empty = main nowhere. Since 0.25.0
     */
    public ?AgentConnectionMainMarks $mainInAgentSpaces = null;
    /** @var AgentConnectionScopeBoundaries|null the connection's own boundaries; empty = the whole granted account */
    public ?AgentConnectionScopeBoundaries $scopeBoundaries = null;
    /** @var bool the owner's standard account of at least one capability (the main mark of the place "owner", `mainInAgentSpaces` names which): used after the space's main connection */
    public bool $isDefault = false;
    /** @var string|null the provider's last error as written (a detail; screens show the summary of `lastErrorKind`) */
    public ?string $lastErrorText = null;
    /**
     * @var string|null the kind of the last error (`AgentConnection::LAST_ERROR_KIND_*`: GRANT_REVOKED, EXPIRED, MERGED,
     * AUTHORIZATION, MISSING_SCOPE, RATE_LIMITED, ITEM_NOT_FOUND, PROVIDER_ERROR; SYSTEM_SECRET_MISSING for a CONNECTED
     * system connection whose secret is not set in this stage, with the variable names in `lastErrorText`); null without
     * one. Since 0.33.2
     */
    public ?string $lastErrorKind = null;
    /** @var DateTime|null when the agent last read or wrote through the connection */
    public ?DateTime $lastUsedAt = null;
    /** @var DateTime|null when the connection was first connected (its row was created) */
    public ?DateTime $connectedAt = null;
}
