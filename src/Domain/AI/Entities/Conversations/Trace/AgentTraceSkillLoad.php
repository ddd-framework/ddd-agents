<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What one step loaded into the context: by which cause, how many skills, and at the DEBUG level each skill with its
 * weight and its tools. Told from the loaded set of the step's row against the set of the row before; the reason of a
 * refusal is stored as text only ({@see $notLoadedText}).
 */
class AgentTraceSkillLoad extends ValueObject
{
    /** @var string The model called `load_skills` or `load_tool` */
    public const string CAUSE_MODEL = 'MODEL';

    /** @var string Skills were loaded without a call of the model (the decision model, a plan item, the structure) */
    public const string CAUSE_PRELOAD = 'PRELOAD';

    /** @var string The call of another tool loaded skills */
    public const string CAUSE_TOOL_CALL = 'TOOL_CALL';

    /** @var string The words of a load result that open the part about what was not loaded */
    public const string NOT_LOADED_MARKER = 'NOT loaded';

    /** @var string The words a load result opens with when it loaded nothing */
    public const string NOTHING_LOADED_MARKER = 'Nothing was loaded';

    /** @var int Characters of the refusal text of a load in the trace */
    public const int NOT_LOADED_TEXT_MAX_CHARS = 1000;

    /** @var int Names listed in the line of a step at most */
    public const int MAX_NAMES_IN_LINE = 6;

    /** @var string One of the CAUSE_* constants */
    public string $cause = self::CAUSE_MODEL;

    /** @var int Skills (and single tools) the step loaded */
    public int $loadedCount = 0;

    /** @var int Requested names that were not loaded */
    public int $notLoadedCount = 0;

    /** @var bool The stored flag of a `load_skills` call that loaded nothing */
    public bool $loadedNothing = false;

    /** @var bool The stored flag of a `load_skills` call that named no skill */
    public bool $namedNoSkill = false;

    /** @var string[]|null DEBUG: the names the model asked for */
    public ?array $requestedNames = null;

    /** @var AgentTraceSkillLoadEntries|null DEBUG: each skill or tool of the load */
    public ?AgentTraceSkillLoadEntries $skills = null;

    /** @var string|null DEBUG: the sentence of the stored result that says what was not loaded and why */
    public ?string $notLoadedText = null;

    /**
     * The part of a load result that says what was not loaded and why; null when the result names nothing of the kind.
     *
     * @param string $resultText the stored result of the load call
     * @return string|null
     */
    public static function extractNotLoadedText(string $resultText): ?string
    {
        foreach ([self::NOT_LOADED_MARKER, self::NOTHING_LOADED_MARKER] as $marker) {
            $markerPosition = mb_strpos($resultText, $marker);
            if ($markerPosition !== false) {
                return mb_substr(trim(mb_substr($resultText, $markerPosition)), 0, self::NOT_LOADED_TEXT_MAX_CHARS);
            }
        }
        return null;
    }

    /**
     * The line of a step that loaded skills without a call of the model.
     *
     * @param AgentTraceSkillLoadEntries $skillLoadEntries the loaded skills
     * @return string
     */
    public static function buildPreloadLine(AgentTraceSkillLoadEntries $skillLoadEntries): string
    {
        $nameTexts = [];
        foreach (array_slice($skillLoadEntries->getElements(), 0, self::MAX_NAMES_IN_LINE) as $skillLoadEntry) {
            $nameTexts[] = $skillLoadEntry->name . ' (' . (AgentTraceSkillLoadEntry::CAUSE_WORDS[$skillLoadEntry->cause] ?? 'loaded') . ')';
        }
        $moreCount = $skillLoadEntries->count() - count($nameTexts);
        return 'Loaded without a call: ' . implode(', ', $nameTexts) . ($moreCount > 0 ? ' +' . $moreCount . ' more' : '');
    }
}
