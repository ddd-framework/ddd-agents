<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Config;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Yaml;

/**
 * The decision criteria of every root skill the package ships are one line of at most 200 characters: the decision
 * catalog lists one line per root skill, and hosts hold their catalog to that length.
 */
class RootSkillDecisionCriteriaLengthTest extends TestCase
{
    public const int MAX_ROOT_DECISION_CRITERIA_LENGTH = 200;

    public function testEveryRootSkillKeepsItsCriteriaWithinTheLimit(): void
    {
        $skillsDirectory = dirname(__DIR__, 2) . '/config/app/AI/Skills';
        $tooLongCriteria = [];
        $checkedRootSkillCount = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($skillsDirectory, RecursiveDirectoryIterator::SKIP_DOTS)) as $skillFile) {
            if ($skillFile->getExtension() !== 'md') {
                continue;
            }
            $skillText = (string)file_get_contents($skillFile->getPathname());
            if (preg_match('/^---\n(.*?)\n---\n/s', $skillText, $frontmatterMatch) !== 1) {
                continue;
            }
            $frontmatter = Yaml::parse($frontmatterMatch[1]);
            if (!is_array($frontmatter) || !isset($frontmatter['decisionCriteria'])) {
                continue;
            }
            if (($frontmatter['isSubSkill'] ?? false) === true || isset($frontmatter['subSkillOf'])) {
                continue;
            }
            $checkedRootSkillCount++;
            $decisionCriteria = (string)$frontmatter['decisionCriteria'];
            if (strlen($decisionCriteria) > self::MAX_ROOT_DECISION_CRITERIA_LENGTH || str_contains($decisionCriteria, "\n")) {
                $tooLongCriteria[] = substr($skillFile->getPathname(), strlen($skillsDirectory) + 1) . ' (' . strlen($decisionCriteria) . ')';
            }
        }
        self::assertGreaterThan(0, $checkedRootSkillCount);
        self::assertSame([], $tooLongCriteria, 'root skill criteria longer than one line of 200 characters');
    }
}
