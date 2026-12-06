<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The frontmatter key `whenToolsNotOffered` of a skill file: a list of entries, each naming tools and the routing
 * texts (`shortDescription`, `decisionCriteria`, `description`) that replace the file's while NONE of those tools is
 * offered. The FIRST entry whose condition holds wins; without one the file's values stay.
 *
 *   whenToolsNotOffered:
 *     - tools: [draftMail, sendMail]          # READ: neither offered
 *       shortDescription: "mail of connected mailboxes: search and read threads"
 *     - tools: [sendMail]                     # DRAFT: no send
 *       shortDescription: "mail of connected mailboxes: search, read threads, save drafts"
 *
 * Order the entries from the narrowest offer to the widest. "None offered" rather than "any not offered": an entry
 * describes what the skill still does, and that holds only when every tool its texts leave out is really absent.
 * Read by {@see \DDD\Domain\AI\Services\Skills\AISkillsService::applyToolsNotOfferedVariant()} in
 * {@see \DDD\Domain\AI\Services\Skills\AISkillsService::getAISkillByName()}, so the catalog, the sub-skill lines, the
 * decision model and a lint of the effective skill read the replaced values. Checked by {@see findShapeProblems()}.
 *
 * @property AISkillToolsNotOfferedVariant[] $elements
 * @method AISkillToolsNotOfferedVariant[] getElements()
 * @phpstan-consistent-constructor
 */
class AISkillToolsNotOfferedVariants extends ObjectSet
{
    public const string FRONTMATTER_KEY = 'whenToolsNotOffered';

    public const string KEY_TOOLS = 'tools';

    /** @var string[] The frontmatter keys an entry may replace */
    public const array REPLACEABLE_KEYS = ['shortDescription', 'decisionCriteria', 'description'];

    /** The entries of a frontmatter value; entries without a `tools` list are left out (the lint reports them) */
    public static function fromFrontmatterValue(mixed $frontmatterValue): static
    {
        $aISkillToolsNotOfferedVariants = new static();
        if (!is_array($frontmatterValue) || !array_is_list($frontmatterValue)) {
            return $aISkillToolsNotOfferedVariants;
        }
        foreach ($frontmatterValue as $position => $frontmatterEntry) {
            if (!is_array($frontmatterEntry)) {
                continue;
            }
            $aISkillToolsNotOfferedVariant = AISkillToolsNotOfferedVariant::fromFrontmatterEntry($frontmatterEntry, $position);
            if ($aISkillToolsNotOfferedVariant !== null) {
                $aISkillToolsNotOfferedVariants->add($aISkillToolsNotOfferedVariant);
            }
        }
        return $aISkillToolsNotOfferedVariants;
    }

    /**
     * Every tool any entry names, in order of first appearance.
     *
     * @return string[]
     */
    public function getAllToolNames(): array
    {
        $allToolNames = [];
        foreach ($this->getElements() as $aISkillToolsNotOfferedVariant) {
            array_push($allToolNames, ...$aISkillToolsNotOfferedVariant->toolNames);
        }
        return array_values(array_unique($allToolNames));
    }

    /**
     * The first entry none of whose tools is offered; null when every entry has an offered tool.
     *
     * @param string[] $offeredToolNames
     */
    public function findFirstApplyingVariant(array $offeredToolNames): ?AISkillToolsNotOfferedVariant
    {
        foreach ($this->getElements() as $aISkillToolsNotOfferedVariant) {
            if ($aISkillToolsNotOfferedVariant->appliesForOfferedToolNames($offeredToolNames)) {
                return $aISkillToolsNotOfferedVariant;
            }
        }
        return null;
    }

    /**
     * The problems of a `whenToolsNotOffered` value, for the skill-file lint: not a list of maps, an entry without a
     * non-empty `tools` list of names, an unknown key in an entry, an entry that replaces nothing, a replacement that is
     * no non-empty string, a `shortDescription` or `decisionCriteria` over more than one line, a `decisionCriteria`
     * longer than {@see AISkill::MAX_DECISION_CRITERIA_CHARS}.
     *
     * @return string[]
     */
    public static function findShapeProblems(mixed $frontmatterValue): array
    {
        $key = self::FRONTMATTER_KEY;
        if (!is_array($frontmatterValue) || !array_is_list($frontmatterValue) || $frontmatterValue === []) {
            return ["'$key' is not a non-empty list of entries (- tools: [toolName, …], then the replaced keys)"];
        }
        $problems = [];
        foreach ($frontmatterValue as $position => $frontmatterEntry) {
            $entryLabel = "'$key' entry " . ($position + 1);
            if (!is_array($frontmatterEntry) || array_is_list($frontmatterEntry)) {
                $problems[] = "$entryLabel is not a map of tools and replaced keys";
                continue;
            }
            if (!self::isNonEmptyListOfToolNames($frontmatterEntry[self::KEY_TOOLS] ?? null)) {
                $problems[] = "$entryLabel: '" . self::KEY_TOOLS . "' is not a non-empty list of tool names";
            }
            foreach (array_diff(array_keys($frontmatterEntry), [self::KEY_TOOLS, ...self::REPLACEABLE_KEYS]) as $unknownKey) {
                $problems[] = "$entryLabel: unknown key '$unknownKey' (replaceable: " . implode(', ', self::REPLACEABLE_KEYS) . ')';
            }
            if (array_intersect(array_keys($frontmatterEntry), self::REPLACEABLE_KEYS) === []) {
                $problems[] = "$entryLabel replaces nothing (name at least one of " . implode(', ', self::REPLACEABLE_KEYS) . ')';
            }
            foreach (self::REPLACEABLE_KEYS as $replaceableKey) {
                if (!array_key_exists($replaceableKey, $frontmatterEntry)) {
                    continue;
                }
                $replacementValue = $frontmatterEntry[$replaceableKey];
                if (!is_string($replacementValue) || trim($replacementValue) === '') {
                    $problems[] = "$entryLabel: '$replaceableKey' is not a non-empty string";
                    continue;
                }
                if ($replaceableKey !== 'description' && preg_match('/\R/', trim($replacementValue)) === 1) {
                    $problems[] = "$entryLabel: '$replaceableKey' runs over more than one line";
                }
                if ($replaceableKey === 'decisionCriteria' && mb_strlen(trim($replacementValue)) > AISkill::MAX_DECISION_CRITERIA_CHARS) {
                    $problems[] = "$entryLabel: 'decisionCriteria' has " . mb_strlen(trim($replacementValue)) . ' characters, more than ' . AISkill::MAX_DECISION_CRITERIA_CHARS;
                }
            }
        }
        return $problems;
    }

    /** Whether a value is a non-empty list of non-blank strings */
    protected static function isNonEmptyListOfToolNames(mixed $value): bool
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            return false;
        }
        foreach ($value as $toolName) {
            if (!is_string($toolName) || trim($toolName) === '') {
                return false;
            }
        }
        return true;
    }
}
