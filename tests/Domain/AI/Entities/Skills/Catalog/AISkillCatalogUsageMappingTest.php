<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPurposeUsage;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCount;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCounts;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogTokenCount;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogToolComponents;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * What the skill catalog endpoints put on the wire beside the catalog itself: the token figures of a tool as lists,
 * the usage of a purpose, and the skill loads counted from the stored calls of the skill-loading tool.
 */
class AISkillCatalogUsageMappingTest extends IntegrationTestCase
{
    public function testTheTokenFiguresOfAToolAreAlsoListsOfNameAndTokens(): void
    {
        $components = AISkillCatalogToolComponents::make(120, 40, ['recordId' => 12, 'filters' => 30], ['Filter' => 25], 13);

        self::assertSame(['recordId' => 12, 'filters' => 30], $components->parameters, 'the keyed maps stay as they were');
        self::assertSame(['Filter' => 25], $components->defs);
        self::assertSame(
            [['recordId', 12], ['filters', 30]],
            array_map(static fn(AISkillCatalogTokenCount $tokenCount): array => [$tokenCount->name, $tokenCount->tokens], $components->parameterTokens->getElements())
        );
        self::assertSame(
            [['Filter', 25]],
            array_map(static fn(AISkillCatalogTokenCount $tokenCount): array => [$tokenCount->name, $tokenCount->tokens], $components->defTokens->getElements())
        );
    }

    public function testTheTokenListsOfAToolWithoutParametersAreSetsOnTheWire(): void
    {
        $serializedComponents = json_decode((string)json_encode(AISkillCatalogToolComponents::make(20, 15, [], [], 5)->toObject(forPersistence: false)), true);

        self::assertSame([], $serializedComponents['parameterTokens']['elements']);
        self::assertSame([], $serializedComponents['defTokens']['elements']);
    }

    public function testTheTokenListsSerializeAsNameAndTokens(): void
    {
        $serializedComponents = json_decode(
            (string)json_encode(AISkillCatalogToolComponents::make(120, 40, ['recordId' => 12], ['Filter' => 25], 13)->toObject(forPersistence: false)),
            true
        );

        self::assertSame('recordId', $serializedComponents['parameterTokens']['elements'][0]['name']);
        self::assertSame(12, $serializedComponents['parameterTokens']['elements'][0]['tokens']);
        self::assertSame('Filter', $serializedComponents['defTokens']['elements'][0]['name']);
        self::assertSame(120, $serializedComponents['total']);
    }

    public function testThePurposeUsageCarriesTheDefinitionAndTheFinishRate(): void
    {
        $purpose = AIConversationPurpose::newInstance();
        $purpose->name = 'Reports.Monthly';
        $purpose->description = 'Writes the monthly report.';
        $purpose->preloadSkillNames = [3 => 'Reports.Monthly'];
        $purpose->allowedLoadSkillNames = ['Reports.Monthly', 'Files.Documents'];

        $purposeUsage = AISkillCatalogPurposeUsage::forPurpose('Reports.Monthly', $purpose, true, 8, 6);

        self::assertTrue($purposeUsage->isDefined);
        self::assertSame('Writes the monthly report.', $purposeUsage->description);
        self::assertSame(['Reports.Monthly'], $purposeUsage->preloadSkillNames);
        self::assertSame(['Reports.Monthly', 'Files.Documents'], $purposeUsage->allowedLoadSkillNames);
        self::assertTrue($purposeUsage->isScheduleRunPurpose);
        self::assertSame([8, 6, 0.75], [$purposeUsage->runCount, $purposeUsage->finishedRunCount, $purposeUsage->finishRate]);
    }

    public function testAPurposeWithoutADefinitionOrARunIsListedWithoutARate(): void
    {
        $purposeUsage = AISkillCatalogPurposeUsage::forPurpose('Reports.Gone', null, false, 0, 4);

        self::assertFalse($purposeUsage->isDefined);
        self::assertSame('', $purposeUsage->description);
        self::assertSame([], $purposeUsage->preloadSkillNames);
        self::assertSame(0, $purposeUsage->finishedRunCount, 'never more finished runs than runs');
        self::assertNull($purposeUsage->finishRate);
    }

    public function testTheSkillLoadsAreCountedFromTheArgumentsOfTheStoredCalls(): void
    {
        $skillLoadCounts = AISkillCatalogSkillLoadCounts::fromArgumentTexts([
            '{"skill_names":["Reports.Monthly","Files.Documents"]}',
            '{"skill_names":["Reports.Monthly","Reports.Monthly"]}',
            // arguments stored as a JSON string of the JSON object
            json_encode('{"skill_names":["Files.Documents"," Reports.Monthly "]}'),
            '{"skill_names":"Reports.Monthly"}',
            '{"other":["Reports.Monthly"]}',
            'not json',
            null,
        ]);

        self::assertSame(7, $skillLoadCounts->countedCallCount);
        self::assertSame(
            [['Reports.Monthly', 3], ['Files.Documents', 2]],
            array_map(static fn(AISkillCatalogSkillLoadCount $loadCount): array => [$loadCount->skillName, $loadCount->loadCount], $skillLoadCounts->getElements()),
            'the most loaded first; a skill named twice in one call counts once'
        );
        self::assertFalse($skillLoadCounts->isTruncated);
    }

    public function testEqualLoadCountsAreListedByName(): void
    {
        $skillLoadCounts = AISkillCatalogSkillLoadCounts::fromArgumentTexts(['{"skill_names":["B.Skill","A.Skill"]}']);

        self::assertSame(['A.Skill', 'B.Skill'], array_map(static fn(AISkillCatalogSkillLoadCount $loadCount): string => $loadCount->skillName, $skillLoadCounts->getElements()));
    }
}
