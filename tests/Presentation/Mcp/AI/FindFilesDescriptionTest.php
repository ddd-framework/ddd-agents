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
        self::assertStringContainsString('place unknown → OMIT `sources`. Never list the places one by one', $description);
        self::assertStringContainsString('A space of ours goes into `spaces`, never into `sources`', $description);
        self::assertStringContainsString('a question about our', $description);
        self::assertStringContainsString('Google Drive only (a Google Doc, Sheet or Slides, "in Google") → `["google"]`', $description);
        self::assertStringContainsString('"in unserem Laufwerk"', $description);
        self::assertStringContainsString('only when the owner says OUR', $description);
        self::assertStringContainsString('"The drive" / "im Drive" without "our" may be a connected Google Drive: omit `sources`', $description);
        self::assertStringContainsString('never page to count hits', $description);
        self::assertStringContainsString('before telling the owner nothing was found', $description);
        self::assertStringContainsString('To SHOW hits (the `FileSearchResults` block): ONE call, then the block; it pages each place itself.', $description);
        self::assertStringContainsString('A continuation (in a', $description, 'paging per place');
        foreach (['"unsere Unterlagen"', 'a file you saved or made', 'a recent upload', 'a space or a folder of one', 'Google Doc', '`spaces`', '`inContent: false`', '`uploadedBy`', '`origins`', '`createdSince`'] as $expectedText) {
            self::assertStringContainsString($expectedText, $description);
        }
    }

    public function testEveryFilterIsAParameter(): void
    {
        $parameters = FindFilesSourceSelectionLiveTest::buildFindFilesToolDefinition()['function']['parameters'];

        foreach (['sources', 'spaces', 'inContent', 'createdSince', 'createdUntil', 'uploadedBy', 'origins', 'kinds', 'changedSince', 'changedUntil', 'in'] as $parameterName) {
            self::assertArrayHasKey($parameterName, $parameters['properties'] ?? [], $parameterName);
        }
        $sourcesDescription = (string)preg_replace('/\s+/', ' ', (string)$parameters['properties']['sources']['description']);
        self::assertStringContainsString('Not given: every place', $sourcesDescription);
        self::assertStringContainsString('Place unknown: omit it, never list the places', $sourcesDescription);
        self::assertStringContainsString('A space of ours goes into `spaces`, never here', $sourcesDescription);
    }
}
