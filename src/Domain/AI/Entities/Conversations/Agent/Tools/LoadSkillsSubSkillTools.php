<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The sub-skills behind the skills a `load_skills` call named although they are loaded: the resident tools of their
 * loaded sub-skills (named in the "Already loaded" answer beside the skills' own tools) and one line per sub-skill not
 * loaded yet with its tools ({@see renderUnloadedSubSkillsSentence()}). Built by
 * {@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage::loadSkillsFromToolArguments()}.
 *
 * @phpstan-consistent-constructor
 */
class LoadSkillsSubSkillTools extends ValueObject
{
    /** @var int How many unloaded sub-skills the sentence names at most */
    public const int MAX_UNLOADED_SUB_SKILLS_NAMED = 6;

    /** @var int How many tools of one unloaded sub-skill the sentence names at most */
    public const int MAX_TOOLS_NAMED_PER_SUB_SKILL = 6;

    /** @var string[] The resident, callable tools of the loaded sub-skills */
    public array $residentToolNamesOfLoadedSubSkills = [];

    /** @var string[] One line per sub-skill not loaded yet: `<name> (<tool>, <tool>)` */
    public array $unloadedSubSkillLines = [];

    /**
     * Adds a sub-skill that is not loaded, with its tools (the first {@see MAX_TOOLS_NAMED_PER_SUB_SKILL}, the rest
     * counted).
     *
     * @param string[] $toolNames
     */
    public function addUnloadedSubSkill(string $subSkillName, array $toolNames): void
    {
        $toolNames = array_values(array_unique($toolNames));
        $namedToolNames = array_slice($toolNames, 0, self::MAX_TOOLS_NAMED_PER_SUB_SKILL);
        $unnamedToolCount = count($toolNames) - count($namedToolNames);
        $line = $subSkillName;
        if ($namedToolNames !== []) {
            $line .= ' (' . implode(', ', $namedToolNames) . ($unnamedToolCount > 0 ? ' and ' . $unnamedToolCount . ' more' : '') . ')';
        }
        if (!in_array($line, $this->unloadedSubSkillLines, true)) {
            $this->unloadedSubSkillLines[] = $line;
        }
    }

    /**
     * ` Not loaded yet, its sub-skills: A (t1, t2); B (t3) — load one of them by its name for those tools.`, or '' when
     * every sub-skill is loaded.
     */
    public function renderUnloadedSubSkillsSentence(): string
    {
        if ($this->unloadedSubSkillLines === []) {
            return '';
        }
        $namedLines = array_slice($this->unloadedSubSkillLines, 0, self::MAX_UNLOADED_SUB_SKILLS_NAMED);
        $unnamedCount = count($this->unloadedSubSkillLines) - count($namedLines);
        return ' Not loaded yet, its sub-skills: ' . implode('; ', $namedLines) . ($unnamedCount > 0 ? '; and ' . $unnamedCount . ' more' : '')
            . ' — load one of them by its name only when you need one of those tools.';
    }
}
