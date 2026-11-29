<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Files;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeSettings;
use DDD\Domain\AI\Entities\Files\AgentTextDiff;
use DDD\Domain\AI\Services\Files\AgentTextDiffService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The diff engine of the file changes: a unified diff that, applied to the old text, gives the new text byte for
 * byte, with the shortest edit while the texts are close and a block replacement when they are not.
 */
class AgentTextDiffServiceTest extends UnitTestCase
{
    public function testAChangedLineIsOneHunkWithThreeLinesOfContext(): void
    {
        $textBefore = "one\ntwo\nthree\nfour\nfive\nsix\nseven\neight\nnine\n";
        $textAfter = "one\ntwo\nthree\nfour\nFIVE\nsix\nseven\neight\nnine\n";

        $agentTextDiff = (new AgentTextDiffService())->buildDiff($textBefore, $textAfter, 'notes.txt', 'notes.txt');

        self::assertSame(
            "--- notes.txt\n+++ notes.txt\n@@ -2,7 +2,7 @@\n two\n three\n four\n-five\n+FIVE\n six\n seven\n eight\n",
            $agentTextDiff->unifiedDiff
        );
        self::assertSame(1, $agentTextDiff->linesAdded);
        self::assertSame(1, $agentTextDiff->linesRemoved);
        self::assertSame(1, $agentTextDiff->hunkCount);
        self::assertFalse($agentTextDiff->isBinary);
        self::assertFalse($agentTextDiff->isTooLarge);
        self::assertFalse($agentTextDiff->isCoarse);
        self::assertTrue($agentTextDiff->hasChanges());
    }

    public function testANewFileComparesAgainstNothing(): void
    {
        $agentTextDiff = (new AgentTextDiffService())->buildDiff('', "alpha\nbeta\n", '', 'new.txt');

        self::assertSame("--- /dev/null\n+++ new.txt\n@@ -0,0 +1,2 @@\n+alpha\n+beta\n", $agentTextDiff->unifiedDiff);
        self::assertSame(2, $agentTextDiff->linesAdded);
        self::assertSame(0, $agentTextDiff->linesRemoved);
    }

    public function testADeletedFileLeavesNothing(): void
    {
        $agentTextDiff = (new AgentTextDiffService())->buildDiff("alpha\nbeta\n", '', 'old.txt', '');

        self::assertSame("--- old.txt\n+++ /dev/null\n@@ -1,2 +0,0 @@\n-alpha\n-beta\n", $agentTextDiff->unifiedDiff);
        self::assertSame(0, $agentTextDiff->linesAdded);
        self::assertSame(2, $agentTextDiff->linesRemoved);
    }

    public function testIdenticalTextsHaveNoDiff(): void
    {
        $agentTextDiff = (new AgentTextDiffService())->buildDiff("same\ntext\n", "same\ntext\n", 'a.txt', 'a.txt');

        self::assertSame('', $agentTextDiff->unifiedDiff);
        self::assertFalse($agentTextDiff->hasChanges());
        self::assertTrue($agentTextDiff->wasCompared());
        self::assertSame(0, $agentTextDiff->linesAdded + $agentTextDiff->linesRemoved + $agentTextDiff->hunkCount);

        $emptyDiff = (new AgentTextDiffService())->buildDiff('', '', 'a.txt', 'a.txt');
        self::assertSame('', $emptyDiff->unifiedDiff);
    }

    public function testALastLineWithoutALineEndIsMarked(): void
    {
        $agentTextDiffService = new AgentTextDiffService();

        $lineEndAdded = $agentTextDiffService->buildDiff("one\ntwo", "one\ntwo\n", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,2 +1,2 @@\n one\n-two\n\\ No newline at end of file\n+two\n", $lineEndAdded->unifiedDiff);
        self::assertSame(1, $lineEndAdded->linesAdded);
        self::assertSame(1, $lineEndAdded->linesRemoved);

        $lineEndRemoved = $agentTextDiffService->buildDiff("one\ntwo\n", "one\ntwo", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,2 +1,2 @@\n one\n-two\n+two\n\\ No newline at end of file\n", $lineEndRemoved->unifiedDiff);

        // the unterminated last line is unchanged context on both sides
        $changeAbove = $agentTextDiffService->buildDiff("one\ntwo\nthree", "ONE\ntwo\nthree", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,3 +1,3 @@\n-one\n+ONE\n two\n three\n\\ No newline at end of file\n", $changeAbove->unifiedDiff);

        $appended = $agentTextDiffService->buildDiff('one', "one\ntwo", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,1 +1,2 @@\n-one\n\\ No newline at end of file\n+one\n+two\n\\ No newline at end of file\n", $appended->unifiedDiff);
    }

    public function testWindowsLineEndsArePartOfTheLine(): void
    {
        $agentTextDiffService = new AgentTextDiffService();

        $sameWindowsText = $agentTextDiffService->buildDiff("one\r\ntwo\r\n", "one\r\ntwo\r\n", 'a.txt', 'a.txt');
        self::assertFalse($sameWindowsText->hasChanges());

        $oneLineChanged = $agentTextDiffService->buildDiff("one\r\ntwo\r\nthree\r\n", "one\r\nTWO\r\nthree\r\n", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,3 +1,3 @@\n one\r\n-two\r\n+TWO\r\n three\r\n", $oneLineChanged->unifiedDiff);
        self::assertSame(1, $oneLineChanged->linesAdded);

        // converting the line ends changes every line
        $converted = $agentTextDiffService->buildDiff("one\r\ntwo\r\n", "one\ntwo\n", 'a.txt', 'a.txt');
        self::assertSame(2, $converted->linesAdded);
        self::assertSame(2, $converted->linesRemoved);
        self::assertFalse($converted->isBinary);
    }

    public function testAWhitespaceOnlyChangeIsAChange(): void
    {
        $agentTextDiff = (new AgentTextDiffService())->buildDiff("if (a) {\n    b();\n}\n", "if (a) {\n\tb();\n}\n", 'a.php', 'a.php');

        self::assertSame("--- a.php\n+++ a.php\n@@ -1,3 +1,3 @@\n if (a) {\n-    b();\n+\tb();\n }\n", $agentTextDiff->unifiedDiff);

        $trailingSpace = (new AgentTextDiffService())->buildDiff("a\nb\n", "a \nb\n", 'a.txt', 'a.txt');
        self::assertSame(1, $trailingSpace->linesAdded);
        self::assertSame(1, $trailingSpace->linesRemoved);

        $blankLineAdded = (new AgentTextDiffService())->buildDiff("a\nb\n", "a\n\nb\n", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,2 +1,3 @@\n a\n+\n b\n", $blankLineAdded->unifiedDiff);
    }

    public function testDistantChangesAreSeparateHunksAndCloseOnesShareOne(): void
    {
        $linesBefore = [];
        for ($lineNumber = 1; $lineNumber <= 40; $lineNumber++) {
            $linesBefore[] = "line $lineNumber";
        }
        $linesAfter = $linesBefore;
        $linesAfter[4] = 'changed 5';
        $linesAfter[9] = 'changed 10';   // 4 unchanged lines between: one hunk with the first
        $linesAfter[29] = 'changed 30';  // far away: its own hunk
        $textBefore = implode("\n", $linesBefore) . "\n";
        $textAfter = implode("\n", $linesAfter) . "\n";

        $agentTextDiff = (new AgentTextDiffService())->buildDiff($textBefore, $textAfter, 'a.txt', 'a.txt');

        self::assertSame(2, $agentTextDiff->hunkCount);
        self::assertStringContainsString("@@ -2,12 +2,12 @@\n", $agentTextDiff->unifiedDiff);
        self::assertStringContainsString("@@ -27,7 +27,7 @@\n", $agentTextDiff->unifiedDiff);
        self::assertSame(3, $agentTextDiff->linesAdded);
        self::assertSame(3, $agentTextDiff->linesRemoved);
        self::assertSame($textAfter, self::applyUnifiedDiff($textBefore, $agentTextDiff->unifiedDiff));

        $withoutContext = (new AgentTextDiffService())->buildDiff($textBefore, $textAfter, 'a.txt', 'a.txt', 0);
        self::assertSame(3, $withoutContext->hunkCount);
        self::assertStringContainsString("@@ -5,1 +5,1 @@\n-line 5\n+changed 5\n", $withoutContext->unifiedDiff);
    }

    public function testAnInsertionAtTheStartAndAnAppendAtTheEnd(): void
    {
        $agentTextDiffService = new AgentTextDiffService();

        $prepended = $agentTextDiffService->buildDiff("b\nc\n", "a\nb\nc\n", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,2 +1,3 @@\n+a\n b\n c\n", $prepended->unifiedDiff);

        $appended = $agentTextDiffService->buildDiff("a\nb\n", "a\nb\nc\n", 'a.txt', 'a.txt');
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,2 +1,3 @@\n a\n b\n+c\n", $appended->unifiedDiff);

        $pureInsertWithoutContext = $agentTextDiffService->buildDiff("a\nb\n", "a\nx\nb\n", 'a.txt', 'a.txt', 0);
        self::assertSame("--- a.txt\n+++ a.txt\n@@ -1,0 +2,1 @@\n+x\n", $pureInsertWithoutContext->unifiedDiff);
    }

    public function testBinaryContentIsNotCompared(): void
    {
        $agentTextDiffService = new AgentTextDiffService();

        $withNulByte = $agentTextDiffService->buildDiff("text\n", "PK\x03\x04\0\0binary", 'a.zip', 'a.zip');
        self::assertTrue($withNulByte->isBinary);
        self::assertSame('', $withNulByte->unifiedDiff);
        self::assertFalse($withNulByte->wasCompared());

        $invalidUtf8 = $agentTextDiffService->buildDiff("caf\xE9\n", "cafe\n", 'a.txt', 'a.txt');
        self::assertTrue($invalidUtf8->isBinary);

        self::assertFalse($agentTextDiffService->isBinaryText("grüße ✓\n"));
        self::assertTrue($agentTextDiffService->isBinaryText("\xFF\xFE"));
    }

    public function testASideAboveTheLimitsIsNotCompared(): void
    {
        $agentTextDiffService = new AgentTextDiffService();
        $settings = $agentTextDiffService->getSettings();
        self::assertSame(AIConversationFileChangeSettings::DEFAULT_TEXT_MAX_BYTES_PER_SIDE, $settings->textMaxBytesPerSide);
        self::assertSame(400_000, $settings->textMaxBytesPerSide);
        self::assertSame(20_000, $settings->maxLines);

        $aboveTheByteLimit = $agentTextDiffService->buildDiff(str_repeat('a', 400_001), "small\n", 'a.txt', 'a.txt');
        self::assertTrue($aboveTheByteLimit->isTooLarge);
        self::assertFalse($aboveTheByteLimit->isBinary);
        self::assertSame('', $aboveTheByteLimit->unifiedDiff);

        $atTheByteLimit = $agentTextDiffService->buildDiff(str_repeat('a', 400_000), "small\n", 'a.txt', 'a.txt');
        self::assertFalse($atTheByteLimit->isTooLarge);

        $aboveTheLineLimit = $agentTextDiffService->buildDiff(str_repeat("x\n", 20_001), "small\n", 'a.txt', 'a.txt');
        self::assertTrue($aboveTheLineLimit->isTooLarge);

        $largeBinary = $agentTextDiffService->buildDiff("\0\0" . str_repeat('a', 400_001), '', 'a.bin', 'a.bin');
        self::assertTrue($largeBinary->isTooLarge);
        self::assertTrue($largeBinary->isBinary);
    }

    public function testALargeTextWithAFewChangesKeepsTheShortestEdit(): void
    {
        $linesBefore = [];
        for ($lineNumber = 1; $lineNumber <= 15_000; $lineNumber++) {
            $linesBefore[] = "row $lineNumber of the file";
        }
        $linesAfter = $linesBefore;
        $linesAfter[100] = 'changed row';
        array_splice($linesAfter, 7_000, 3);
        array_splice($linesAfter, 12_000, 0, ['inserted one', 'inserted two']);
        $textBefore = implode("\n", $linesBefore) . "\n";
        $textAfter = implode("\n", $linesAfter) . "\n";

        $startedAt = microtime(true);
        $agentTextDiff = (new AgentTextDiffService())->buildDiff($textBefore, $textAfter, 'big.txt', 'big.txt');
        $elapsedSeconds = microtime(true) - $startedAt;

        self::assertFalse($agentTextDiff->isCoarse);
        self::assertSame(3, $agentTextDiff->hunkCount);
        self::assertSame(3, $agentTextDiff->linesAdded);
        self::assertSame(4, $agentTextDiff->linesRemoved);
        self::assertSame($textAfter, self::applyUnifiedDiff($textBefore, $agentTextDiff->unifiedDiff));
        self::assertLessThan(2.0, $elapsedSeconds);
    }

    public function testTwoLargeUnrelatedTextsBecomeOneBlockWithinTheWorkLimit(): void
    {
        $linesBefore = [];
        $linesAfter = [];
        for ($lineNumber = 1; $lineNumber <= 6_000; $lineNumber++) {
            $linesBefore[] = "old $lineNumber";
            $linesAfter[] = "new $lineNumber";
        }
        $textBefore = "head\n" . implode("\n", $linesBefore) . "\ntail\n";
        $textAfter = "head\n" . implode("\n", $linesAfter) . "\ntail\n";

        $startedAt = microtime(true);
        $agentTextDiff = (new AgentTextDiffService())->buildDiff($textBefore, $textAfter, 'big.txt', 'big.txt');
        $elapsedSeconds = microtime(true) - $startedAt;

        self::assertTrue($agentTextDiff->isCoarse);
        self::assertSame(1, $agentTextDiff->hunkCount);
        self::assertSame(6_000, $agentTextDiff->linesAdded);
        self::assertSame(6_000, $agentTextDiff->linesRemoved);
        self::assertStringContainsString("@@ -1,6002 +1,6002 @@\n head\n-old 1\n", $agentTextDiff->unifiedDiff);
        self::assertSame($textAfter, self::applyUnifiedDiff($textBefore, $agentTextDiff->unifiedDiff));
        self::assertLessThan(3.0, $elapsedSeconds);
    }

    public function testRandomEditsGiveTheShortestEditAndApplyCleanly(): void
    {
        mt_srand(20261128);
        $agentTextDiffService = new AgentTextDiffService();
        $alphabet = ['a', 'b', 'c', 'd', 'e', ''];
        for ($round = 0; $round < 400; $round++) {
            $linesBefore = [];
            $linesAfter = [];
            for ($lineIndex = mt_rand(0, 14); $lineIndex > 0; $lineIndex--) {
                $linesBefore[] = $alphabet[mt_rand(0, 5)];
            }
            for ($lineIndex = mt_rand(0, 14); $lineIndex > 0; $lineIndex--) {
                $linesAfter[] = $alphabet[mt_rand(0, 5)];
            }
            $textBefore = implode("\n", $linesBefore) . ($linesBefore !== [] && mt_rand(0, 3) > 0 ? "\n" : '');
            $textAfter = implode("\n", $linesAfter) . ($linesAfter !== [] && mt_rand(0, 3) > 0 ? "\n" : '');

            $agentTextDiff = $agentTextDiffService->buildDiff($textBefore, $textAfter, 'a.txt', 'a.txt', mt_rand(0, 3));

            if ($textBefore === $textAfter) {
                self::assertSame('', $agentTextDiff->unifiedDiff, "round $round");
                continue;
            }
            self::assertSame($textAfter, self::applyUnifiedDiff($textBefore, $agentTextDiff->unifiedDiff), "round $round:\n" . $agentTextDiff->unifiedDiff);
            self::assertSame(
                self::shortestEditLength(self::splitWithLineEnds($textBefore), self::splitWithLineEnds($textAfter)),
                $agentTextDiff->linesAdded + $agentTextDiff->linesRemoved,
                "round $round: not the shortest edit"
            );
            self::assertSame(substr_count($agentTextDiff->unifiedDiff, "\n@@ "), $agentTextDiff->hunkCount, "round $round");
        }
    }

    public function testAPathIsWrittenOnOneLine(): void
    {
        $agentTextDiff = (new AgentTextDiffService())->buildDiff("a\n", "b\n", "odd\nname.txt", 'renamed.txt');

        self::assertStringStartsWith("--- odd name.txt\n+++ renamed.txt\n", $agentTextDiff->unifiedDiff);
        self::assertInstanceOf(AgentTextDiff::class, $agentTextDiff);
    }

    /**
     * Applies a unified diff to a text the strict way: every context and removed line must be the line of the text at
     * the position the hunk header names.
     */
    protected static function applyUnifiedDiff(string $textBefore, string $unifiedDiff): string
    {
        $linesBefore = self::splitWithLineEnds($textBefore);
        $diffLines = explode("\n", rtrim($unifiedDiff, "\n"));
        self::assertStringStartsWith('--- ', $diffLines[0]);
        self::assertStringStartsWith('+++ ', $diffLines[1]);
        $resultLines = [];
        $positionBefore = 0;
        $expectedBefore = 0;
        $expectedAfter = 0;
        $lastTarget = null;
        for ($diffLineIndex = 2, $diffLineCount = count($diffLines); $diffLineIndex < $diffLineCount; $diffLineIndex++) {
            $diffLine = $diffLines[$diffLineIndex];
            if (preg_match('/^@@ -(\d+),(\d+) \+(\d+),(\d+) @@$/', $diffLine, $hunkHeader) === 1) {
                self::assertSame(0, $expectedBefore, 'the previous hunk held as many old lines as its header says');
                self::assertSame(0, $expectedAfter, 'the previous hunk held as many new lines as its header says');
                $hunkStartBefore = (int)$hunkHeader[2] === 0 ? (int)$hunkHeader[1] : (int)$hunkHeader[1] - 1;
                self::assertGreaterThanOrEqual($positionBefore, $hunkStartBefore);
                while ($positionBefore < $hunkStartBefore) {
                    $resultLines[] = $linesBefore[$positionBefore++];
                }
                self::assertSame(count($resultLines), (int)$hunkHeader[4] === 0 ? (int)$hunkHeader[3] : (int)$hunkHeader[3] - 1, 'the new start of the hunk');
                $expectedBefore = (int)$hunkHeader[2];
                $expectedAfter = (int)$hunkHeader[4];
                continue;
            }
            if ($diffLine === AgentTextDiffService::NO_NEWLINE_MARKER) {
                if ($lastTarget === 'after' || $lastTarget === 'both') {
                    $resultLines[count($resultLines) - 1] = substr($resultLines[count($resultLines) - 1], 0, -1);
                }
                if ($lastTarget === 'before' || $lastTarget === 'both') {
                    self::assertStringEndsNotWith("\n", $linesBefore[$positionBefore - 1]);
                }
                continue;
            }
            $marker = $diffLine[0] ?? '';
            $lineWithEnd = substr($diffLine, 1) . "\n";
            $hasNoLineEnd = ($diffLines[$diffLineIndex + 1] ?? null) === AgentTextDiffService::NO_NEWLINE_MARKER;
            if ($marker === ' ' || $marker === '-') {
                self::assertSame($hasNoLineEnd ? substr($lineWithEnd, 0, -1) : $lineWithEnd, $linesBefore[$positionBefore] ?? null, "old line $positionBefore");
                $positionBefore++;
                $expectedBefore--;
            }
            if ($marker === ' ' || $marker === '+') {
                $resultLines[] = $lineWithEnd;
                $expectedAfter--;
            }
            $lastTarget = $marker === ' ' ? 'both' : ($marker === '-' ? 'before' : 'after');
        }
        self::assertSame(0, $expectedBefore);
        self::assertSame(0, $expectedAfter);
        while ($positionBefore < count($linesBefore)) {
            $resultLines[] = $linesBefore[$positionBefore++];
        }
        return implode('', $resultLines);
    }

    /** @return string[] the lines of a text, each with its line end */
    protected static function splitWithLineEnds(string $text): array
    {
        if ($text === '') {
            return [];
        }
        return preg_split('/(?<=\n)/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * The length of the shortest edit of two line lists, from the longest common subsequence (the plain table).
     *
     * @param string[] $linesBefore
     * @param string[] $linesAfter
     */
    protected static function shortestEditLength(array $linesBefore, array $linesAfter): int
    {
        $lineCountBefore = count($linesBefore);
        $lineCountAfter = count($linesAfter);
        $commonLengths = array_fill(0, $lineCountBefore + 1, array_fill(0, $lineCountAfter + 1, 0));
        for ($indexBefore = 1; $indexBefore <= $lineCountBefore; $indexBefore++) {
            for ($indexAfter = 1; $indexAfter <= $lineCountAfter; $indexAfter++) {
                $commonLengths[$indexBefore][$indexAfter] = $linesBefore[$indexBefore - 1] === $linesAfter[$indexAfter - 1]
                    ? $commonLengths[$indexBefore - 1][$indexAfter - 1] + 1
                    : max($commonLengths[$indexBefore - 1][$indexAfter], $commonLengths[$indexBefore][$indexAfter - 1]);
            }
        }
        return $lineCountBefore + $lineCountAfter - 2 * $commonLengths[$lineCountBefore][$lineCountAfter];
    }
}
