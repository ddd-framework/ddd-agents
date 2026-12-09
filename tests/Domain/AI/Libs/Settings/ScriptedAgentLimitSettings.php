<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Libs\Settings;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;

/** The limit settings over scripted values instead of the config files: the bounds and the fallbacks without a host */
class ScriptedAgentLimitSettings extends AgentLimitSettings
{
    /** @var array<string, mixed> setting path => value; a missing path is not set */
    public static array $scriptedValuesByPath = [];

    protected static function readSettingValue(string $settingPath): mixed
    {
        return static::$scriptedValuesByPath[$settingPath] ?? null;
    }
}
