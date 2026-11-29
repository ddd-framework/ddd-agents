<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * How often each skill was asked for in a period, counted from the stored calls of the skill-loading tool: the loads
 * the MODEL asked for. A skill a purpose preloads, a skill preloaded by a decision and a skill loaded through a
 * widget search write no such call and are not counted. The elements are the skills, the most loaded first.
 *
 * @phpstan-consistent-constructor
 * @property AISkillCatalogSkillLoadCount[] $elements
 * @method AISkillCatalogSkillLoadCount[] getElements()
 * @method AISkillCatalogSkillLoadCount|null first()
 * @method AISkillCatalogSkillLoadCount|null getByUniqueKey(string $uniqueKey)
 */
class AISkillCatalogSkillLoadCounts extends ObjectSet
{
    /** @var int The calls of the skill-loading tool that were counted */
    public int $countedCallCount = 0;

    /** @var bool True when the period holds more calls than one read counts: the newest calls were counted */
    public bool $isTruncated = false;

    /**
     * The counts of the argument texts of skill-loading calls. An argument text is the stored JSON of the call's
     * arguments (an object with `skill_names`); a text that cannot be read counts as a call without skills.
     *
     * @param array<int, string|null> $argumentTexts
     * @param string $skillNamesArgument the name of the argument that lists the skills
     * @return static
     */
    public static function fromArgumentTexts(array $argumentTexts, string $skillNamesArgument = 'skill_names'): static
    {
        $loadCountsBySkillName = [];
        foreach ($argumentTexts as $argumentText) {
            $arguments = is_string($argumentText) ? json_decode($argumentText, true) : null;
            if (is_string($arguments)) {
                // arguments stored as a JSON string of the JSON object
                $arguments = json_decode($arguments, true);
            }
            $skillNames = is_array($arguments) ? ($arguments[$skillNamesArgument] ?? null) : null;
            if (!is_array($skillNames)) {
                continue;
            }
            foreach (array_unique(array_filter($skillNames, 'is_string')) as $skillName) {
                $skillName = trim($skillName);
                if ($skillName !== '') {
                    $loadCountsBySkillName[$skillName] = ($loadCountsBySkillName[$skillName] ?? 0) + 1;
                }
            }
        }
        // the most loaded first, equal counts by name
        ksort($loadCountsBySkillName);
        arsort($loadCountsBySkillName);
        $skillLoadCounts = new static();
        $skillLoadCounts->countedCallCount = count($argumentTexts);
        foreach ($loadCountsBySkillName as $skillName => $loadCount) {
            $skillLoadCount = new AISkillCatalogSkillLoadCount();
            $skillLoadCount->skillName = (string)$skillName;
            $skillLoadCount->loadCount = $loadCount;
            $skillLoadCounts->add($skillLoadCount);
        }
        return $skillLoadCounts;
    }
}
