<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Skills;

use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkillToolsNotOfferedVariants;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The frontmatter key `whenToolsNotOffered`: the first entry none of whose tools is offered replaces the routing texts
 * it carries, the others stay; with an offered tool in every entry nothing is replaced. The lint reports every shape
 * the loader would silently ignore and a replacement beyond the limits of the original keys.
 */
class AISkillToolsNotOfferedVariantsTest extends UnitTestCase
{
    protected const array MAIL_VARIANTS = [
        ['tools' => ['draftMail', 'sendMail'], 'shortDescription' => 'read only', 'decisionCriteria' => 'Read mail.'],
        ['tools' => ['sendMail'], 'shortDescription' => 'drafts, no send'],
    ];

    protected const array FRONTMATTER = [
        'description' => 'search, read, draft, send',
        'shortDescription' => 'mail: draft and send',
        'decisionCriteria' => 'Read, draft or send mail.',
    ];

    public function testTheFirstEntryWithNoOfferedToolWins(): void
    {
        $aISkillToolsNotOfferedVariants = AISkillToolsNotOfferedVariants::fromFrontmatterValue(self::MAIL_VARIANTS);
        self::assertSame(['draftMail', 'sendMail'], $aISkillToolsNotOfferedVariants->getAllToolNames());

        $readOnlyFrontmatter = $aISkillToolsNotOfferedVariants->findFirstApplyingVariant([])->applyToFrontmatter(self::FRONTMATTER);
        self::assertSame('read only', $readOnlyFrontmatter['shortDescription']);
        self::assertSame('Read mail.', $readOnlyFrontmatter['decisionCriteria']);
        self::assertSame('search, read, draft, send', $readOnlyFrontmatter['description'], 'a key the entry does not carry stays');

        $draftOnlyFrontmatter = $aISkillToolsNotOfferedVariants->findFirstApplyingVariant(['draftMail'])->applyToFrontmatter(self::FRONTMATTER);
        self::assertSame('drafts, no send', $draftOnlyFrontmatter['shortDescription']);
        self::assertSame('Read, draft or send mail.', $draftOnlyFrontmatter['decisionCriteria']);

        self::assertNull($aISkillToolsNotOfferedVariants->findFirstApplyingVariant(['draftMail', 'sendMail']), 'everything offered: the file values');
        self::assertNull($aISkillToolsNotOfferedVariants->findFirstApplyingVariant(['sendMail']), 'one tool of each entry offered: no entry applies');
    }

    public function testAValueThatIsNoListOfEntriesReplacesNothing(): void
    {
        self::assertSame(0, AISkillToolsNotOfferedVariants::fromFrontmatterValue(['tools' => ['sendMail'], 'shortDescription' => 'x'])->count());
        self::assertSame(0, AISkillToolsNotOfferedVariants::fromFrontmatterValue('sendMail')->count());
        self::assertSame(0, AISkillToolsNotOfferedVariants::fromFrontmatterValue([['shortDescription' => 'no tools']])->count());
    }

    public function testTheWellFormedValueHasNoProblems(): void
    {
        self::assertSame([], AISkillToolsNotOfferedVariants::findShapeProblems(self::MAIL_VARIANTS));
    }

    public function testTheLintReportsBadShapes(): void
    {
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems(['tools' => ['sendMail'], 'shortDescription' => 'a map, no list']));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([]));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems('sendMail'));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['shortDescription' => 'no tools']]));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => [], 'shortDescription' => 'x']]));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => 'sendMail', 'shortDescription' => 'x']]));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail', 3], 'shortDescription' => 'x']]));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail']]]), 'replaces nothing');
        $unknownKeyProblems = AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'salesTriggers' => 'x', 'shortDescription' => 'x']]);
        self::assertCount(1, $unknownKeyProblems);
        self::assertStringContainsString("unknown key 'salesTriggers'", $unknownKeyProblems[0]);
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'shortDescription' => '']]));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'description' => ['x']]]));
    }

    public function testTheLintHoldsTheReplacementsToTheLimitsOfTheOriginals(): void
    {
        $tooLongCriteria = str_repeat('a', AISkill::MAX_DECISION_CRITERIA_CHARS + 1);
        $tooLongProblems = AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'decisionCriteria' => $tooLongCriteria]]);
        self::assertCount(1, $tooLongProblems);
        self::assertStringContainsString('more than ' . AISkill::MAX_DECISION_CRITERIA_CHARS, $tooLongProblems[0]);
        self::assertSame([], AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'decisionCriteria' => str_repeat('ä', AISkill::MAX_DECISION_CRITERIA_CHARS)]]), 'characters, not bytes');

        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'decisionCriteria' => "Read mail.\nOr search it."]]));
        self::assertCount(1, AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'shortDescription' => "read\nsearch"]]));
        self::assertSame([], AISkillToolsNotOfferedVariants::findShapeProblems([['tools' => ['sendMail'], 'description' => "Read mail.\nSearch it."]]), 'a description may run over lines');
    }
}
