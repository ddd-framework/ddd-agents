<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Infrastructure\Libs\Config;
use InvalidArgumentException;
use Throwable;

/**
 * How the chat model learns what lies BELOW a skill. The skills form a hierarchy so that the catalog of the system
 * prompt does not grow with every new skill:
 *  - the catalog lists the TOP level only, one line of fixed length per skill; the line speaks for the whole
 *    sub-tree, it names no child;
 *  - a LOADED skill lists its direct sub-skills in its own block, one line each (name and purpose); they are
 *    loaded with `load_skills` like any skill;
 *  - the tools of a skill are visible once that skill is loaded, never before.
 * The cost of a request therefore depends on what is loaded, never on how many skills or tools exist. This is the
 * mode `hierarchy`, the default.
 *
 * The other modes are the arms the hierarchy was measured against; they list the TOOLS of the unloaded sub-skills
 * and grow with the number of those tools: `catalogIndex` (the sub-skill's catalog line lists its tools with their
 * summaries), `loadTool` (the `load_tool` catalog lists them), `both`, `loadToolByName` (`load_tool` lists the names,
 * one line per sub-skill), `off` (the sub-skills join the catalog with their description, nothing else).
 *
 * The setting `AI.agentSkills.subSkillToolDiscovery` selects the mode (`config/app/AI/agentSkills.php`); unset or
 * unknown = `hierarchy`. An evaluation run compares the modes in one process with `--sub-skill-tool-discovery`
 * ({@see setModeOfThisProcess()}).
 */
class SubSkillToolDiscovery
{
    public const string MODE_HIERARCHY = 'hierarchy';
    public const string MODE_OFF = 'off';
    public const string MODE_CATALOG_INDEX = 'catalogIndex';
    public const string MODE_LOAD_TOOL = 'loadTool';
    public const string MODE_LOAD_TOOL_BY_NAME = 'loadToolByName';
    public const string MODE_BOTH = 'both';

    /** @var string The setting that selects the mode */
    public const string SETTING = 'AI.agentSkills.subSkillToolDiscovery';

    /** @var string[] Every mode */
    public const array MODES = [self::MODE_HIERARCHY, self::MODE_OFF, self::MODE_CATALOG_INDEX, self::MODE_LOAD_TOOL, self::MODE_LOAD_TOOL_BY_NAME, self::MODE_BOTH];

    /** @var string|null The mode an evaluation run sets for its own process; null = the setting */
    protected static ?string $modeOfThisProcess = null;

    /** The mode in effect: the mode of this process when one is set, else the setting, else `hierarchy`. */
    public static function resolveMode(): string
    {
        if (static::$modeOfThisProcess !== null) {
            return static::$modeOfThisProcess;
        }
        try {
            $configuredMode = Config::getSetting(self::SETTING);
        } catch (Throwable) {
            $configuredMode = null;
        }
        return self::canonicalMode(is_string($configuredMode) ? $configuredMode : null) ?? self::MODE_HIERARCHY;
    }

    /** A mode in any case and with surrounding blanks → its constant; anything else → null. */
    public static function canonicalMode(?string $mode): ?string
    {
        $trimmedMode = trim((string)$mode);
        foreach (self::MODES as $knownMode) {
            if (strcasecmp($trimmedMode, $knownMode) === 0) {
                return $knownMode;
            }
        }
        return null;
    }

    /**
     * Sets the mode of this process (an arm of an evaluation run, passed on to the run's child processes as the same
     * option); null = the setting again.
     *
     * @throws InvalidArgumentException for a value that is no mode
     */
    public static function setModeOfThisProcess(?string $mode): void
    {
        if ($mode === null) {
            static::$modeOfThisProcess = null;
            return;
        }
        $canonicalMode = self::canonicalMode($mode);
        if ($canonicalMode === null) {
            throw new InvalidArgumentException('No sub-skill tool discovery mode: ' . $mode . ' (one of ' . implode(', ', self::MODES) . ')');
        }
        static::$modeOfThisProcess = $canonicalMode;
    }

    /** True: the catalog shows the top level only and a loaded skill lists its direct sub-skills in its own block. */
    public static function listsSubSkillsUnderLoadedParent(): bool
    {
        return self::resolveMode() === self::MODE_HIERARCHY;
    }

    public static function listsToolsInCatalog(): bool
    {
        return in_array(self::resolveMode(), [self::MODE_CATALOG_INDEX, self::MODE_BOTH], true);
    }

    public static function offersToolsThroughLoadTool(): bool
    {
        return in_array(self::resolveMode(), [self::MODE_LOAD_TOOL, self::MODE_LOAD_TOOL_BY_NAME, self::MODE_BOTH], true);
    }

    public static function listsSubSkillToolsByNameOnly(): bool
    {
        return self::resolveMode() === self::MODE_LOAD_TOOL_BY_NAME;
    }
}
