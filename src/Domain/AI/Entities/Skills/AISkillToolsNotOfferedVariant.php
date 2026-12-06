<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * ONE entry of a skill file's frontmatter key `whenToolsNotOffered` ({@see AISkillToolsNotOfferedVariants}): the
 * routing texts of the skill while NONE of the named tools is offered by the application (a capability ceiling hides
 * them, their package is not bound):
 *
 *   whenToolsNotOffered:
 *     - tools: [editGoogleDoc, updateSheetRange, commentOnGoogleFile]
 *       shortDescription: "connected drives: read Docs, Sheets and Slides structured, and their comments"
 *       decisionCriteria: "Read a Google Doc, Sheet or Slides deck or its comments: …"
 *
 * A key the entry does not carry keeps the file's value. Applied by
 * {@see \DDD\Domain\AI\Services\Skills\AISkillsService::applyToolsNotOfferedVariant()}.
 *
 * @phpstan-consistent-constructor
 */
class AISkillToolsNotOfferedVariant extends ValueObject
{
    /** @var int The entry's place in the list (0 = first): the first matching entry wins */
    public int $position = 0;

    /** @var string[] The tools of the condition: the entry applies while none of them is offered */
    public array $toolNames = [];

    /** @var string|null The replacement `shortDescription`; null keeps the file's */
    public ?string $shortDescription = null;

    /** @var string|null The replacement `decisionCriteria`; null keeps the file's */
    public ?string $decisionCriteria = null;

    /** @var string|null The replacement `description`; null keeps the file's */
    public ?string $description = null;

    /**
     * One entry from its frontmatter map; null when the map is no entry (no `tools` list of names). Values of a
     * replaceable key that are no string are ignored (the lint reports them).
     *
     * @param array<string, mixed> $frontmatterEntry
     */
    public static function fromFrontmatterEntry(array $frontmatterEntry, int $position): ?static
    {
        $toolNames = [];
        foreach ((array)($frontmatterEntry[AISkillToolsNotOfferedVariants::KEY_TOOLS] ?? []) as $toolName) {
            if (is_string($toolName) && trim($toolName) !== '') {
                $toolNames[] = trim($toolName);
            }
        }
        if ($toolNames === []) {
            return null;
        }
        $aISkillToolsNotOfferedVariant = new static();
        $aISkillToolsNotOfferedVariant->position = $position;
        $aISkillToolsNotOfferedVariant->toolNames = array_values(array_unique($toolNames));
        foreach (AISkillToolsNotOfferedVariants::REPLACEABLE_KEYS as $replaceableKey) {
            if (isset($frontmatterEntry[$replaceableKey]) && is_string($frontmatterEntry[$replaceableKey])) {
                $aISkillToolsNotOfferedVariant->$replaceableKey = $frontmatterEntry[$replaceableKey];
            }
        }
        return $aISkillToolsNotOfferedVariant;
    }

    /**
     * Whether the entry applies: none of its tools is among `$offeredToolNames`.
     *
     * @param string[] $offeredToolNames
     */
    public function appliesForOfferedToolNames(array $offeredToolNames): bool
    {
        return array_intersect($this->toolNames, $offeredToolNames) === [];
    }

    /**
     * The frontmatter with the keys this entry carries replaced; the other keys unchanged.
     *
     * @param array<string, mixed> $frontmatter
     * @return array<string, mixed>
     */
    public function applyToFrontmatter(array $frontmatter): array
    {
        foreach (AISkillToolsNotOfferedVariants::REPLACEABLE_KEYS as $replaceableKey) {
            if ($this->$replaceableKey !== null) {
                $frontmatter[$replaceableKey] = $this->$replaceableKey;
            }
        }
        return $frontmatter;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic((string)$this->position);
    }
}
