<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Tests\Agents\Live\FindFilesSourceSelectionLiveTest;
use PHPUnit\Framework\TestCase;

/**
 * The description of `findFiles` steers the model: it says that without `sources` every place is searched and that
 * this is slow, when to pass the own drive, a connected drive or `all`, and it documents every filter parameter.
 * (The live test {@see FindFilesSourceSelectionLiveTest} proves the steering against a real model.)
 */
class FindFilesDescriptionTest extends TestCase
{
    public function testTheDescriptionSaysWhereItSearchesWithoutSourcesAndWhenToNarrow(): void
    {
        $toolDefinition = FindFilesSourceSelectionLiveTest::buildFindFilesToolDefinition();
        $description = $toolDefinition['function']['description'];

        self::assertStringContainsString('Without `sources` it searches EVERY place', $description);
        self::assertStringContainsString('That is slow', $description);
        self::assertStringContainsString('our drive → `["own"]`', $description);
        foreach (['"unsere Unterlagen"', 'a file you saved or made', 'a recent upload', 'a space or a folder of one', 'Google Doc', 'only when the place is unknown', '`spaces`', '`inContent: false`', '`uploadedBy`', '`origins`', '`createdSince`'] as $expectedText) {
            self::assertStringContainsString($expectedText, $description);
        }
    }

    public function testEveryFilterIsAParameter(): void
    {
        $parameters = FindFilesSourceSelectionLiveTest::buildFindFilesToolDefinition()['function']['parameters'];

        foreach (['sources', 'spaces', 'inContent', 'createdSince', 'createdUntil', 'uploadedBy', 'origins', 'kinds', 'changedSince', 'changedUntil', 'in'] as $parameterName) {
            self::assertArrayHasKey($parameterName, $parameters['properties'] ?? [], $parameterName);
        }
        self::assertStringContainsString('Not given: every place', (string)preg_replace('/\s+/', ' ', (string)$parameters['properties']['sources']['description']));
    }
}
