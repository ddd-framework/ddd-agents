<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Passages of a skill file that render only while the application offers a tool, with an alternative otherwise:
 *
 *   <!-- ifToolOffered: editGoogleDoc, updateSheetRange -->
 *   - **Edit only with a yes:** `editGoogleDoc` … `updateSheetRange` …
 *   <!-- else -->
 *   - Files in a connected drive are read, never changed or commented.
 *   <!-- endif -->
 *
 * The condition holds when EVERY named tool is offered; `else` is optional; blocks nest (an `else` holding another
 * `ifToolOffered` is an else-if). A marker alone on its line is removed with its line, a marker inside a line is
 * removed alone. Rendered at load time by {@see \DDD\Domain\AI\Services\Skills\AISkillsService::renderToolGatedPassages()}
 * with the tools the application offers (the capability ceilings applied), so the body the model reads and the body
 * a lint reads ({@see \DDD\Domain\AI\Services\Skills\AISkillsService::getAISkillByName()}) are the same text. With every
 * named tool offered the text is the file without the markers and without the alternatives.
 *
 * A marker that does not fit (an `else` or `endif` without its `ifToolOffered`, a second `else`) stays as text and
 * is reported by {@see findMarkerProblems()}; an `ifToolOffered` left open ends with the text.
 *
 * @phpstan-consistent-constructor
 */
class AISkillToolGatedPassages extends ValueObject
{
    /** @var string One marker without delimiters: `<!-- ifToolOffered: a, b -->`, `<!-- else -->`, `<!-- endif -->` */
    public const string MARKER_EXPRESSION = '<!--[ \t]*(?:ifToolOffered[ \t]*:[ \t]*[A-Za-z_][A-Za-z0-9_]*(?:[ \t]*,[ \t]*[A-Za-z_][A-Za-z0-9_]*)*|else|endif)[ \t]*-->';

    /** @var string The quick check before any parsing: a text without it has no marker */
    public const string MARKER_PREFIX = '<!--';

    public const string KEYWORD_IF_TOOL_OFFERED = 'ifToolOffered';

    public const string KEYWORD_ELSE = 'else';

    public const string KEYWORD_ENDIF = 'endif';

    /** @var string[] The tools the application offers (at least those the markers name) */
    public array $offeredToolNames = [];

    /**
     * @param string[] $offeredToolNames the tools the application offers
     * @return static
     */
    public static function forOfferedToolNames(array $offeredToolNames): static
    {
        $aISkillToolGatedPassages = new static();
        $aISkillToolGatedPassages->offeredToolNames = array_values(array_unique(array_map('strval', $offeredToolNames)));
        return $aISkillToolGatedPassages;
    }

    /** Whether the text carries a gate at all (a cheap check before {@see render()}) */
    public static function hasMarkers(string $markdown): bool
    {
        return str_contains($markdown, self::MARKER_PREFIX) && preg_match('/' . self::MARKER_EXPRESSION . '/', $markdown) === 1;
    }

    /**
     * The tool names the `ifToolOffered` markers of the text name, in order of first appearance.
     *
     * @return string[]
     */
    public static function findGatedToolNames(string $markdown): array
    {
        $gatedToolNames = [];
        if (preg_match_all('/' . self::MARKER_EXPRESSION . '/', $markdown, $markerMatches) > 0) {
            foreach ($markerMatches[0] as $markerText) {
                array_push($gatedToolNames, ...self::findToolNamesOfMarker($markerText));
            }
        }
        return array_values(array_unique($gatedToolNames));
    }

    /**
     * The text with every gate decided: the passage of a met condition kept, its alternative dropped, and the other way
     * round; the markers removed. A text without markers comes back unchanged.
     */
    public function render(string $markdown): string
    {
        if (!self::hasMarkers($markdown)) {
            return $markdown;
        }
        $renderedText = '';
        /** @var bool[] $branchShownStack per open block: whether its current branch is shown */
        $branchShownStack = [];
        /** @var bool[] $conditionMetStack per open block: whether its condition is met */
        $conditionMetStack = [];
        /** @var bool[] $elseSeenStack per open block: whether its `else` was read */
        $elseSeenStack = [];
        foreach (self::splitAtMarkers($markdown) as $pieceIndex => $piece) {
            $isShown = !in_array(false, $branchShownStack, true);
            if ($pieceIndex % 2 === 0) {
                if ($isShown) {
                    $renderedText .= $piece;
                }
                continue;
            }
            $keyword = self::findKeywordOfMarker($piece);
            if ($keyword === self::KEYWORD_IF_TOOL_OFFERED) {
                $conditionMet = $this->areAllToolsOffered(self::findToolNamesOfMarker($piece));
                $conditionMetStack[] = $conditionMet;
                $branchShownStack[] = $conditionMet;
                $elseSeenStack[] = false;
                continue;
            }
            $openBlockIndex = array_key_last($branchShownStack);
            if ($openBlockIndex === null || ($keyword === self::KEYWORD_ELSE && $elseSeenStack[$openBlockIndex])) {
                // a marker without its block stays text, as written
                if ($isShown) {
                    $renderedText .= $piece;
                }
                continue;
            }
            if ($keyword === self::KEYWORD_ELSE) {
                $elseSeenStack[$openBlockIndex] = true;
                $branchShownStack[$openBlockIndex] = !$conditionMetStack[$openBlockIndex];
                continue;
            }
            array_pop($branchShownStack);
            array_pop($conditionMetStack);
            array_pop($elseSeenStack);
        }
        return $renderedText;
    }

    /**
     * The problems of the markers of a text, for the skill-file lint: an `else` or `endif` without its `ifToolOffered`,
     * a second `else` in one block, an `ifToolOffered` never closed, and an HTML comment that starts like a marker but
     * does not parse (a gate that silently is no gate).
     *
     * @return string[]
     */
    public static function findMarkerProblems(string $markdown): array
    {
        $problems = [];
        if (preg_match_all('/<!--[ \t]*(?:ifToolOffered|else|endif)\b.*?-->/s', $markdown, $commentMatches) > 0) {
            foreach ($commentMatches[0] as $commentText) {
                if (preg_match('/^' . self::MARKER_EXPRESSION . '$/', $commentText) !== 1) {
                    $problems[] = "the marker '$commentText' does not parse (expected <!-- ifToolOffered: toolName, … -->, <!-- else --> or <!-- endif -->)";
                }
            }
        }
        /** @var bool[] $elseSeenStack per open block: whether its `else` was read */
        $elseSeenStack = [];
        foreach (self::splitAtMarkers($markdown) as $pieceIndex => $piece) {
            if ($pieceIndex % 2 === 0) {
                continue;
            }
            $keyword = self::findKeywordOfMarker($piece);
            if ($keyword === self::KEYWORD_IF_TOOL_OFFERED) {
                $elseSeenStack[] = false;
                continue;
            }
            $openBlockIndex = array_key_last($elseSeenStack);
            if ($openBlockIndex === null) {
                $problems[] = '<!-- ' . $keyword . ' --> without an open <!-- ifToolOffered: … -->';
                continue;
            }
            if ($keyword === self::KEYWORD_ELSE) {
                if ($elseSeenStack[$openBlockIndex]) {
                    $problems[] = 'a second <!-- else --> in one <!-- ifToolOffered: … --> block';
                }
                $elseSeenStack[$openBlockIndex] = true;
                continue;
            }
            array_pop($elseSeenStack);
        }
        if ($elseSeenStack !== []) {
            $problems[] = count($elseSeenStack) . ' <!-- ifToolOffered: … --> without <!-- endif -->';
        }
        return $problems;
    }

    /**
     * The text cut at its markers: text, marker, text, … (even indexes text, odd indexes markers). A marker alone on its
     * line (only blanks beside it) is cut out with its whole line and line break, so removing it leaves no empty line.
     *
     * @return string[]
     */
    protected static function splitAtMarkers(string $markdown): array
    {
        $markerPattern = '/((?m:^[ \t]*' . self::MARKER_EXPRESSION . '[ \t]*(?:\r\n|\n|\r|\z))|' . self::MARKER_EXPRESSION . ')/';
        return preg_split($markerPattern, $markdown, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$markdown];
    }

    /** The keyword of one marker text (`ifToolOffered`, `else` or `endif`) */
    protected static function findKeywordOfMarker(string $markerText): string
    {
        return preg_match('/<!--[ \t]*(ifToolOffered|else|endif)/', $markerText, $keywordMatch) === 1 ? $keywordMatch[1] : '';
    }

    /**
     * The tool names of one `ifToolOffered` marker; [] for another marker.
     *
     * @return string[]
     */
    protected static function findToolNamesOfMarker(string $markerText): array
    {
        if (preg_match('/ifToolOffered[ \t]*:([^>]*?)[ \t]*-->/', $markerText, $toolNamesMatch) !== 1) {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $toolNamesMatch[1])), static fn (string $toolName): bool => $toolName !== ''));
    }

    /** @param string[] $toolNames */
    protected function areAllToolsOffered(array $toolNames): bool
    {
        if ($toolNames === []) {
            return false;
        }
        foreach ($toolNames as $toolName) {
            if (!in_array($toolName, $this->offeredToolNames, true)) {
                return false;
            }
        }
        return true;
    }
}
