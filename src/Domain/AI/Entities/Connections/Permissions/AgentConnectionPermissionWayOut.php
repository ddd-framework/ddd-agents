<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One way out of a refusal, as the explainer offers it. Since 0.47.0.
 */
class AgentConnectionPermissionWayOut extends ValueObject
{
    /** @var string Take a connection marked "for the agent" that may act there */
    public const string KIND_USE_AGENT_CONNECTION = 'USE_AGENT_CONNECTION';
    /** @var string Release this connection's capability to the place (only its owner) */
    public const string KIND_RELEASE = 'RELEASE';
    /** @var string Ask for this one step yourself (only the owner of a personal connection) */
    public const string KIND_OWNER_REQUEST = 'OWNER_REQUEST';
    /** @var string Continue in the personal space */
    public const string KIND_CONTINUE_PERSONAL = 'CONTINUE_PERSONAL';
    /** @var string Ask the connection's owner (someone else's connection) */
    public const string KIND_ASK_OWNER = 'ASK_OWNER';
    /** @var string Consent at the provider */
    public const string KIND_PROVIDER_CONSENT = 'PROVIDER_CONSENT';
    /** @var string Read the application's ceilings (nobody raises them here) */
    public const string KIND_VIEW_CEILINGS = 'VIEW_CEILINGS';
    /** @var string Raise the connection's own level (only its owner) */
    public const string KIND_RAISE_LEVEL = 'RAISE_LEVEL';

    public string $kind = self::KIND_RELEASE;

    public ?int $agentConnectionId = null;

    public ?string $connectionLabel = null;

    public ?string $connectionAddress = null;

    /** @var string|null The level the way gives (the smallest that is enough) */
    public ?string $level = null;
}
