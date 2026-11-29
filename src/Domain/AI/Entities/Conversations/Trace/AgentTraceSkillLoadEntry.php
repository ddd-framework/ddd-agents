<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * DEBUG: one skill (or one single tool) of a skill load: whether it was loaded, by which cause, and what it weighs in
 * the context.
 */
class AgentTraceSkillLoadEntry extends ValueObject
{
    /** @var string The step loaded it */
    public const string OUTCOME_LOADED = 'LOADED';

    /** @var string It was asked for and was loaded already */
    public const string OUTCOME_ALREADY_LOADED = 'ALREADY_LOADED';

    /** @var string It was asked for and was not loaded */
    public const string OUTCOME_NOT_LOADED = 'NOT_LOADED';

    /** @var string The model asked for it with a load call */
    public const string CAUSE_MODEL = 'MODEL';

    /** @var string The decision model preloaded it */
    public const string CAUSE_DECISION_MODEL = 'DECISION_MODEL';

    /** @var string The next items of the task plan name it */
    public const string CAUSE_PLAN_ITEM = 'PLAN_ITEM';

    /** @var string The structure of the conversation loaded it (its purpose, a parent skill, a delegation's seed) */
    public const string CAUSE_STRUCTURAL = 'STRUCTURAL';

    /** @var string It is always loaded */
    public const string CAUSE_ALWAYS_LOADED = 'ALWAYS_LOADED';

    /** @var string The call of another tool loaded it */
    public const string CAUSE_TOOL_CALL = 'TOOL_CALL';

    /** @var string[] The cause in words, as the line of a step names it */
    public const array CAUSE_WORDS = [
        self::CAUSE_MODEL => 'model',
        self::CAUSE_DECISION_MODEL => 'decision model',
        self::CAUSE_PLAN_ITEM => 'plan item',
        self::CAUSE_STRUCTURAL => 'structure',
        self::CAUSE_ALWAYS_LOADED => 'always loaded',
        self::CAUSE_TOOL_CALL => 'tool call',
    ];

    /** @var string The dotted name of the skill, or the name of the tool */
    public string $name = '';

    /** @var string `SKILL` or `TOOL` */
    public string $type = LoadedCapability::TYPE_SKILL;

    /** @var string One of the OUTCOME_* constants */
    public string $outcome = self::OUTCOME_LOADED;

    /** @var string|null One of the CAUSE_* constants; null for a name that was not loaded */
    public ?string $cause = null;

    /** @var int|null Tokens its instructions (a tool: its schema) hold in the context */
    public ?int $residentTokens = null;

    /** @var int|null Tokens of the skill's instructions and its loaded tools together */
    public ?int $residentTokensWithTools = null;

    /** @var AgentTraceLoadedSkillTools The loaded tools the skill brought */
    public AgentTraceLoadedSkillTools $tools;

    public function __construct()
    {
        parent::__construct();
        $this->tools = new AgentTraceLoadedSkillTools();
    }

    /**
     * The cause of a loaded capability from what its row stored. Pure.
     *
     * @param string|null $source the stored source of the capability
     * @param bool $isAlwaysLoaded
     * @return string one of the CAUSE_* constants
     */
    public static function resolveCause(?string $source, bool $isAlwaysLoaded): string
    {
        if ($isAlwaysLoaded) {
            return self::CAUSE_ALWAYS_LOADED;
        }
        return match ($source) {
            LoadedCapability::SOURCE_DECISION_MODEL => self::CAUSE_DECISION_MODEL,
            LoadedCapability::SOURCE_PLAN_ITEM => self::CAUSE_PLAN_ITEM,
            LoadedCapability::SOURCE_STRUCTURAL => self::CAUSE_STRUCTURAL,
            default => self::CAUSE_MODEL,
        };
    }
}
