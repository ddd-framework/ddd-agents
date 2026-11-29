<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Files;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeSettings;
use DDD\Domain\AI\Entities\Files\AgentTextDiff;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\Service;

/**
 * The line diff of two texts as a unified diff — pure PHP, no process, no extension. One engine for every recorder of
 * a file change (a sandbox edit, a drive save, an external document).
 *
 * The comparison is the greedy shortest-edit search (Myers) over the lines between the common head and tail of the two
 * texts. It is bounded: a side that is no text ({@see isBinaryText()}) or above the limits of `AI.fileChanges` is not
 * compared, and two texts that are too different to align within {@see MAX_EDIT_DISTANCE} / {@see MAX_COMPARISON_STEPS}
 * are written as one block ({@see AgentTextDiff::$isCoarse}), so a call never waits on a diff.
 *
 * A line is compared with its line end: `a\r\n` differs from `a\n`, and a last line without a line end differs from
 * the same line with one (marked `\ No newline at end of file`, as `diff -u` does).
 */
class AgentTextDiffService extends Service
{
    public const string CONFIG_KEY = 'AI.fileChanges';

    /** @var int The edit distance up to which the shortest edit is searched; beyond it the changed part is one block. */
    public const int MAX_EDIT_DISTANCE = 1_000;

    /** @var int The line comparisons one search may make; beyond it the changed part is one block. */
    public const int MAX_COMPARISON_STEPS = 4_000_000;

    /** @var int The leading bytes a text above the byte limit is checked for a NUL byte in. */
    public const int BINARY_SNIFF_BYTES = 8_000;

    /** @var string The marker `diff -u` writes after a last line without a line end. */
    public const string NO_NEWLINE_MARKER = '\ No newline at end of file';

    /** @var string Appended to the comparison key of a last line without a line end (no text holds a NUL byte). */
    protected const string UNTERMINATED_LINE_KEY_SUFFIX = "\0";

    /**
     * The unified diff of two texts.
     *
     * @param string $textBefore the old text ('' for a file that did not exist)
     * @param string $textAfter the new text ('' for a file that is gone)
     * @param string $pathBefore the path written into the `---` line ('' is written as /dev/null)
     * @param string $pathAfter the path written into the `+++` line ('' is written as /dev/null)
     * @param int $contextLines the unchanged lines shown around a change
     * @return AgentTextDiff
     */
    public function buildDiff(string $textBefore, string $textAfter, string $pathBefore, string $pathAfter, int $contextLines = 3): AgentTextDiff
    {
        $agentTextDiff = new AgentTextDiff();
        $settings = $this->getSettings();
        if (strlen($textBefore) > $settings->textMaxBytesPerSide || strlen($textAfter) > $settings->textMaxBytesPerSide) {
            $agentTextDiff->isTooLarge = true;
            $agentTextDiff->isBinary = str_contains(substr($textBefore, 0, self::BINARY_SNIFF_BYTES), "\0")
                || str_contains(substr($textAfter, 0, self::BINARY_SNIFF_BYTES), "\0");
            return $agentTextDiff;
        }
        if ($this->isBinaryText($textBefore) || $this->isBinaryText($textAfter)) {
            $agentTextDiff->isBinary = true;
            return $agentTextDiff;
        }
        if (substr_count($textBefore, "\n") + 1 > $settings->maxLines || substr_count($textAfter, "\n") + 1 > $settings->maxLines) {
            $agentTextDiff->isTooLarge = true;
            return $agentTextDiff;
        }
        if ($textBefore === $textAfter) {
            return $agentTextDiff;
        }
        $contextLines = max(0, $contextLines);
        $isLastLineBeforeUnterminated = false;
        $isLastLineAfterUnterminated = false;
        $linesBefore = $this->splitIntoLines($textBefore, $isLastLineBeforeUnterminated);
        $linesAfter = $this->splitIntoLines($textAfter, $isLastLineAfterUnterminated);
        $lineCountBefore = count($linesBefore);
        $lineCountAfter = count($linesAfter);

        // every distinct line gets a number, so the search compares integers
        $lineNumbersByKey = [];
        $lineIdsBefore = $this->buildLineIds($linesBefore, $isLastLineBeforeUnterminated, $lineNumbersByKey);
        $lineIdsAfter = $this->buildLineIds($linesAfter, $isLastLineAfterUnterminated, $lineNumbersByKey);
        unset($lineNumbersByKey);

        $commonHeadLength = 0;
        $shorterLineCount = min($lineCountBefore, $lineCountAfter);
        while ($commonHeadLength < $shorterLineCount && $lineIdsBefore[$commonHeadLength] === $lineIdsAfter[$commonHeadLength]) {
            $commonHeadLength++;
        }
        $commonTailLength = 0;
        while ($commonTailLength < $shorterLineCount - $commonHeadLength
            && $lineIdsBefore[$lineCountBefore - 1 - $commonTailLength] === $lineIdsAfter[$lineCountAfter - 1 - $commonTailLength]
        ) {
            $commonTailLength++;
        }
        $changedLinesBefore = [];
        $changedLinesAfter = [];
        $agentTextDiff->isCoarse = !$this->markChangedLines(
            array_slice($lineIdsBefore, $commonHeadLength, $lineCountBefore - $commonHeadLength - $commonTailLength),
            array_slice($lineIdsAfter, $commonHeadLength, $lineCountAfter - $commonHeadLength - $commonTailLength),
            $commonHeadLength,
            $changedLinesBefore,
            $changedLinesAfter
        );
        unset($lineIdsBefore, $lineIdsAfter);

        $changeBlocks = $this->buildChangeBlocks($lineCountBefore, $lineCountAfter, $changedLinesBefore, $changedLinesAfter);
        if ($changeBlocks === []) {
            return $agentTextDiff;
        }
        $unifiedDiffLines = [
            '--- ' . $this->buildHeaderPath($pathBefore),
            '+++ ' . $this->buildHeaderPath($pathAfter),
        ];
        foreach ($this->groupChangeBlocksIntoHunks($changeBlocks, $contextLines) as $hunkChangeBlocks) {
            $agentTextDiff->hunkCount++;
            $firstChangeBlock = $hunkChangeBlocks[0];
            $lastChangeBlock = $hunkChangeBlocks[count($hunkChangeBlocks) - 1];
            $hunkStartBefore = max(0, $firstChangeBlock[0] - $contextLines);
            $hunkEndBefore = min($lineCountBefore, $lastChangeBlock[0] + $lastChangeBlock[1] + $contextLines);
            $hunkStartAfter = $firstChangeBlock[2] - ($firstChangeBlock[0] - $hunkStartBefore);
            $hunkEndAfter = $lastChangeBlock[2] + $lastChangeBlock[3] + ($hunkEndBefore - ($lastChangeBlock[0] + $lastChangeBlock[1]));
            $unifiedDiffLines[] = sprintf(
                '@@ -%d,%d +%d,%d @@',
                $hunkEndBefore - $hunkStartBefore === 0 ? $hunkStartBefore : $hunkStartBefore + 1,
                $hunkEndBefore - $hunkStartBefore,
                $hunkEndAfter - $hunkStartAfter === 0 ? $hunkStartAfter : $hunkStartAfter + 1,
                $hunkEndAfter - $hunkStartAfter
            );
            $lineIndexBefore = $hunkStartBefore;
            foreach ($hunkChangeBlocks as [$blockStartBefore, $blockLengthBefore, $blockStartAfter, $blockLengthAfter]) {
                for (; $lineIndexBefore < $blockStartBefore; $lineIndexBefore++) {
                    $unifiedDiffLines[] = ' ' . $linesBefore[$lineIndexBefore];
                }
                for ($offset = 0; $offset < $blockLengthBefore; $offset++, $lineIndexBefore++) {
                    $unifiedDiffLines[] = '-' . $linesBefore[$lineIndexBefore];
                    if ($isLastLineBeforeUnterminated && $lineIndexBefore === $lineCountBefore - 1) {
                        $unifiedDiffLines[] = self::NO_NEWLINE_MARKER;
                    }
                }
                for ($offset = 0; $offset < $blockLengthAfter; $offset++) {
                    $unifiedDiffLines[] = '+' . $linesAfter[$blockStartAfter + $offset];
                    if ($isLastLineAfterUnterminated && $blockStartAfter + $offset === $lineCountAfter - 1) {
                        $unifiedDiffLines[] = self::NO_NEWLINE_MARKER;
                    }
                }
                $agentTextDiff->linesRemoved += $blockLengthBefore;
                $agentTextDiff->linesAdded += $blockLengthAfter;
            }
            for (; $lineIndexBefore < $hunkEndBefore; $lineIndexBefore++) {
                $unifiedDiffLines[] = ' ' . $linesBefore[$lineIndexBefore];
                // an unchanged last line is unterminated on both sides (the line end is part of the comparison)
                if ($isLastLineBeforeUnterminated && $lineIndexBefore === $lineCountBefore - 1) {
                    $unifiedDiffLines[] = self::NO_NEWLINE_MARKER;
                }
            }
        }
        $agentTextDiff->unifiedDiff = implode("\n", $unifiedDiffLines) . "\n";
        return $agentTextDiff;
    }

    /**
     * Whether a text cannot be compared line by line: it holds a NUL byte or is no valid UTF-8.
     *
     * @param string $text
     * @return bool
     */
    public function isBinaryText(string $text): bool
    {
        return str_contains($text, "\0") || !mb_check_encoding($text, 'UTF-8');
    }

    /**
     * The limits of the comparison (`AI.fileChanges`).
     *
     * @return AIConversationFileChangeSettings
     */
    public function getSettings(): AIConversationFileChangeSettings
    {
        return AIConversationFileChangeSettings::fromConfigNode($this->readConfigNode(self::CONFIG_KEY));
    }

    /** A node of the configuration (null when it is not set). */
    protected function readConfigNode(string $configKey): mixed
    {
        return Config::get($configKey);
    }

    /**
     * The lines of a text without their line ends. A text that ends with a line end has no empty last line; one that
     * does not sets `$isLastLineUnterminated`.
     *
     * @param string $text
     * @param bool $isLastLineUnterminated
     * @return string[]
     */
    protected function splitIntoLines(string $text, bool &$isLastLineUnterminated): array
    {
        $isLastLineUnterminated = false;
        if ($text === '') {
            return [];
        }
        $lines = explode("\n", $text);
        if ($lines[count($lines) - 1] === '') {
            array_pop($lines);
        } else {
            $isLastLineUnterminated = true;
        }
        return $lines;
    }

    /**
     * The number of every line: equal lines get the same number across both texts. A last line without a line end
     * gets a number of its own.
     *
     * @param string[] $lines
     * @param bool $isLastLineUnterminated
     * @param array<array-key, int> $lineNumbersByKey the numbers given so far, extended
     * @return int[]
     */
    protected function buildLineIds(array $lines, bool $isLastLineUnterminated, array &$lineNumbersByKey): array
    {
        $lineIds = [];
        $lastLineIndex = count($lines) - 1;
        foreach ($lines as $lineIndex => $line) {
            $lineKey = $isLastLineUnterminated && $lineIndex === $lastLineIndex ? $line . self::UNTERMINATED_LINE_KEY_SUFFIX : $line;
            $lineIds[] = $lineNumbersByKey[$lineKey] ??= count($lineNumbersByKey);
        }
        return $lineIds;
    }

    /**
     * Marks the lines of the two middle parts (between the common head and tail) that the shortest edit removes and
     * adds. The search stores the furthest point of every diagonal per edit distance (packed, 4 bytes each) and walks
     * back from the end. Past the limits every line of both parts is marked instead.
     *
     * @param int[] $lineIdsBefore the line numbers of the old middle part
     * @param int[] $lineIdsAfter the line numbers of the new middle part
     * @param int $lineOffset the lines before the middle part (the common head)
     * @param array<int, bool> $changedLinesBefore the removed lines by index in the old text, extended
     * @param array<int, bool> $changedLinesAfter the added lines by index in the new text, extended
     * @return bool false when the limits were hit and the parts were marked as one block
     */
    protected function markChangedLines(array $lineIdsBefore, array $lineIdsAfter, int $lineOffset, array &$changedLinesBefore, array &$changedLinesAfter): bool
    {
        $lineCountBefore = count($lineIdsBefore);
        $lineCountAfter = count($lineIdsAfter);
        if ($lineCountBefore === 0 || $lineCountAfter === 0) {
            for ($lineIndex = 0; $lineIndex < $lineCountBefore; $lineIndex++) {
                $changedLinesBefore[$lineOffset + $lineIndex] = true;
            }
            for ($lineIndex = 0; $lineIndex < $lineCountAfter; $lineIndex++) {
                $changedLinesAfter[$lineOffset + $lineIndex] = true;
            }
            return true;
        }
        $maxEditDistance = min($lineCountBefore + $lineCountAfter, static::MAX_EDIT_DISTANCE);
        $furthestPositionByDiagonal = [1 => 0];
        $packedPositionsByEditDistance = [];
        $comparisonSteps = 0;
        $foundEditDistance = null;
        for ($editDistance = 0; $editDistance <= $maxEditDistance; $editDistance++) {
            $positionsOfEditDistance = [];
            for ($diagonal = -$editDistance; $diagonal <= $editDistance; $diagonal += 2) {
                if ($diagonal === -$editDistance
                    || ($diagonal !== $editDistance && $furthestPositionByDiagonal[$diagonal - 1] < $furthestPositionByDiagonal[$diagonal + 1])
                ) {
                    $positionBefore = $furthestPositionByDiagonal[$diagonal + 1];
                } else {
                    $positionBefore = $furthestPositionByDiagonal[$diagonal - 1] + 1;
                }
                $positionAfter = $positionBefore - $diagonal;
                while ($positionBefore < $lineCountBefore && $positionAfter < $lineCountAfter
                    && $lineIdsBefore[$positionBefore] === $lineIdsAfter[$positionAfter]
                ) {
                    $positionBefore++;
                    $positionAfter++;
                    $comparisonSteps++;
                }
                $furthestPositionByDiagonal[$diagonal] = $positionBefore;
                $positionsOfEditDistance[] = $positionBefore;
                if ($positionBefore >= $lineCountBefore && $positionAfter >= $lineCountAfter) {
                    $foundEditDistance = $editDistance;
                    break;
                }
            }
            $packedPositionsByEditDistance[$editDistance] = pack('N*', ...$positionsOfEditDistance);
            if ($foundEditDistance !== null) {
                break;
            }
            $comparisonSteps += $editDistance + 1;
            if ($comparisonSteps > static::MAX_COMPARISON_STEPS) {
                break;
            }
        }
        if ($foundEditDistance === null) {
            for ($lineIndex = 0; $lineIndex < $lineCountBefore; $lineIndex++) {
                $changedLinesBefore[$lineOffset + $lineIndex] = true;
            }
            for ($lineIndex = 0; $lineIndex < $lineCountAfter; $lineIndex++) {
                $changedLinesAfter[$lineOffset + $lineIndex] = true;
            }
            return false;
        }
        $positionBefore = $lineCountBefore;
        $positionAfter = $lineCountAfter;
        for ($editDistance = $foundEditDistance; $editDistance > 0; $editDistance--) {
            // the positions of the previous edit distance: diagonal -(d-1), -(d-1)+2, … at index 1, 2, …
            $previousPositions = unpack('N*', $packedPositionsByEditDistance[$editDistance - 1]);
            $diagonal = $positionBefore - $positionAfter;
            $indexOfLowerDiagonal = intdiv($diagonal - 1 + $editDistance - 1, 2) + 1;
            $indexOfUpperDiagonal = intdiv($diagonal + 1 + $editDistance - 1, 2) + 1;
            if ($diagonal === -$editDistance
                || ($diagonal !== $editDistance && $previousPositions[$indexOfLowerDiagonal] < $previousPositions[$indexOfUpperDiagonal])
            ) {
                $previousDiagonal = $diagonal + 1;
                $previousPositionBefore = $previousPositions[$indexOfUpperDiagonal];
            } else {
                $previousDiagonal = $diagonal - 1;
                $previousPositionBefore = $previousPositions[$indexOfLowerDiagonal];
            }
            $previousPositionAfter = $previousPositionBefore - $previousDiagonal;
            // walk the run of equal lines back to the edit
            while ($positionBefore > $previousPositionBefore && $positionAfter > $previousPositionAfter) {
                $positionBefore--;
                $positionAfter--;
            }
            if ($positionBefore === $previousPositionBefore) {
                $changedLinesAfter[$lineOffset + $positionAfter - 1] = true;
            } else {
                $changedLinesBefore[$lineOffset + $positionBefore - 1] = true;
            }
            $positionBefore = $previousPositionBefore;
            $positionAfter = $previousPositionAfter;
        }
        return true;
    }

    /**
     * The runs of removed and added lines, in order: `[startBefore, lengthBefore, startAfter, lengthAfter]`.
     *
     * @param int $lineCountBefore
     * @param int $lineCountAfter
     * @param array<int, bool> $changedLinesBefore
     * @param array<int, bool> $changedLinesAfter
     * @return array<int, array{0: int, 1: int, 2: int, 3: int}>
     */
    protected function buildChangeBlocks(int $lineCountBefore, int $lineCountAfter, array $changedLinesBefore, array $changedLinesAfter): array
    {
        $changeBlocks = [];
        $lineIndexBefore = 0;
        $lineIndexAfter = 0;
        while ($lineIndexBefore < $lineCountBefore || $lineIndexAfter < $lineCountAfter) {
            if ($lineIndexBefore < $lineCountBefore && $lineIndexAfter < $lineCountAfter
                && !isset($changedLinesBefore[$lineIndexBefore]) && !isset($changedLinesAfter[$lineIndexAfter])
            ) {
                $lineIndexBefore++;
                $lineIndexAfter++;
                continue;
            }
            $blockStartBefore = $lineIndexBefore;
            $blockStartAfter = $lineIndexAfter;
            while ($lineIndexBefore < $lineCountBefore && isset($changedLinesBefore[$lineIndexBefore])) {
                $lineIndexBefore++;
            }
            while ($lineIndexAfter < $lineCountAfter && isset($changedLinesAfter[$lineIndexAfter])) {
                $lineIndexAfter++;
            }
            if ($lineIndexBefore === $blockStartBefore && $lineIndexAfter === $blockStartAfter) {
                // one side ended on an unmarked line of the other: the rest is one block (never an endless walk)
                $lineIndexBefore = $lineCountBefore;
                $lineIndexAfter = $lineCountAfter;
            }
            $changeBlocks[] = [$blockStartBefore, $lineIndexBefore - $blockStartBefore, $blockStartAfter, $lineIndexAfter - $blockStartAfter];
        }
        return $changeBlocks;
    }

    /**
     * The change blocks grouped into hunks: two blocks share a hunk when the unchanged lines between them fit into
     * the context of both.
     *
     * @param array<int, array{0: int, 1: int, 2: int, 3: int}> $changeBlocks
     * @param int $contextLines
     * @return array<int, array<int, array{0: int, 1: int, 2: int, 3: int}>>
     */
    protected function groupChangeBlocksIntoHunks(array $changeBlocks, int $contextLines): array
    {
        $hunks = [];
        $hunkChangeBlocks = [];
        $endOfPreviousBlockBefore = null;
        foreach ($changeBlocks as $changeBlock) {
            if ($endOfPreviousBlockBefore !== null && $changeBlock[0] - $endOfPreviousBlockBefore > 2 * $contextLines) {
                $hunks[] = $hunkChangeBlocks;
                $hunkChangeBlocks = [];
            }
            $hunkChangeBlocks[] = $changeBlock;
            $endOfPreviousBlockBefore = $changeBlock[0] + $changeBlock[1];
        }
        if ($hunkChangeBlocks !== []) {
            $hunks[] = $hunkChangeBlocks;
        }
        return $hunks;
    }

    /** The path of a header line: on one line, `/dev/null` for a side without a file. */
    protected function buildHeaderPath(string $path): string
    {
        $path = trim(str_replace(["\r", "\n"], ' ', $path));
        return $path !== '' ? $path : '/dev/null';
    }
}
