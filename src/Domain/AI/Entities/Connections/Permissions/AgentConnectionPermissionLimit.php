<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One of the three limits of a level in one place, in the order the gate checks them: the connection's level, the
 * release to the place, the application's ceiling; whether it is enough for a step or stops it. Since 0.47.0.
 */
class AgentConnectionPermissionLimit extends ValueObject
{
    public const string KIND_CONNECTION_LEVEL = 'CONNECTION_LEVEL';
    public const string KIND_RELEASE = 'RELEASE';
    public const string KIND_APPLICATION_CEILING = 'APPLICATION_CEILING';

    public string $kind = self::KIND_CONNECTION_LEVEL;

    /** @var string The level this limit allows */
    public string $level = 'OFF';

    /** @var bool Enough for the step (or for the level the connection allows, without a step) */
    public bool $isEnough = true;

    /** @var string|null Why: "only for me", "not released", "only files at READ there", "the provider has not granted it" */
    public ?string $reasonKind = null;

    /** @var string|null Facts for the sentence: the release's shared capabilities ("FILES at READ"), the missing scope */
    public ?string $detail = null;
}
