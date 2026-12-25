<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The wire selection behind the tool-image cap: the unit is PICTURES (not results), newest results ride whole, the
 * newest result always rides, everything that does not ride is reported as dropped (its result gets the marker).
 */
class ToolCallImageWireSelectionTest extends UnitTestCase
{
    /** @return ToolResultImage[] */
    protected function pictures(int $count, string $tag): array
    {
        $pictures = [];
        for ($i = 0; $i < $count; $i++) {
            $picture = new ToolResultImage();
            $picture->sha256 = "$tag-$i";
            $pictures[] = $picture;
        }
        return $pictures;
    }

    public function testCountsPicturesNotResultsAndKeepsResultsWhole(): void
    {
        // newest first: logo call (3 pictures), then a sheet call (2), then an older sheet call (4)
        $selection = AgentModelInput::selectToolCallImagesForWire(
            ['logo' => $this->pictures(3, 'l'), 'sheets' => $this->pictures(2, 's'), 'older' => $this->pictures(4, 'o')],
            6
        );
        self::assertSame(['sheets', 'logo'], array_keys($selection->imagesOnWireByToolCallId), 'chronological order, the older sheet does not fit under 6 pictures');
        self::assertSame(['older'], $selection->droppedToolCallIds);
        self::assertCount(3, $selection->imagesOnWireByToolCallId['logo']);
    }

    public function testTheNewestResultAlwaysRidesTruncatedToTheCap(): void
    {
        $selection = AgentModelInput::selectToolCallImagesForWire(
            ['big' => $this->pictures(9, 'b'), 'small' => $this->pictures(1, 's')],
            4
        );
        self::assertSame(['big'], array_keys($selection->imagesOnWireByToolCallId));
        self::assertCount(4, $selection->imagesOnWireByToolCallId['big'], 'truncated to the cap');
        self::assertSame(['small'], $selection->droppedToolCallIds, 'the cap is spent — the older result is dropped, not silently omitted');
    }

    public function testEverythingFitsNothingDropped(): void
    {
        $selection = AgentModelInput::selectToolCallImagesForWire(
            ['b' => $this->pictures(2, 'b'), 'a' => $this->pictures(2, 'a')],
            8
        );
        self::assertSame(['a', 'b'], array_keys($selection->imagesOnWireByToolCallId));
        self::assertSame([], $selection->droppedToolCallIds);
    }

    /**
     * Pictures leave in steps: below the ceiling nothing leaves, crossing it cuts down to the after-cut size, and the
     * following calls keep that cut until the ceiling is crossed again.
     */
    public function testCuttingInStepsMovesTheCutOnlyWhenTheCeilingIsCrossed(): void
    {
        $results = [];
        $droppedPerCall = [];
        for ($call = 1; $call <= 12; $call++) {
            $results = ["call$call" => $this->pictures(2, "c$call")] + $results; // newest first
            $selection = AgentModelInput::selectToolCallImagesForWireCuttingInSteps($results, 10, 4);
            $droppedPerCall[$call] = $selection->droppedToolCallIds;
        }
        // calls 1–5 hold 2…10 pictures; call 6 holds 12 > 10 → cut to 4 (calls 5, 6 stay)
        self::assertSame([], $droppedPerCall[5]);
        self::assertSame(['call4', 'call3', 'call2', 'call1'], $droppedPerCall[6], 'dropped newest first, as the plain cap reports them');
        self::assertSame($droppedPerCall[6], $droppedPerCall[9], 'calls 7–9 (up to 10 pictures) keep the cut of call 6');
        self::assertSame(['call8', 'call7', 'call6', 'call5', 'call4', 'call3', 'call2', 'call1'], $droppedPerCall[10], 'call 10 crosses again: cut to calls 9, 10');
        $selection = AgentModelInput::selectToolCallImagesForWireCuttingInSteps($results, 10, 4);
        self::assertSame(['call9', 'call10', 'call11', 'call12'], array_keys($selection->imagesOnWireByToolCallId), 'chronological order of the kept results');
    }

    public function testCuttingInStepsKeepsTheNewestResultTruncatedToTheCeiling(): void
    {
        $selection = AgentModelInput::selectToolCallImagesForWireCuttingInSteps(
            ['big' => $this->pictures(9, 'b'), 'small' => $this->pictures(1, 's')],
            4,
            2
        );
        self::assertSame(['big'], array_keys($selection->imagesOnWireByToolCallId));
        self::assertCount(4, $selection->imagesOnWireByToolCallId['big']);
        self::assertSame(['small'], $selection->droppedToolCallIds);
    }

    public function testCuttingInStepsWithTheAfterCutSizeAtTheCeilingDropsOneResultPerCrossing(): void
    {
        $selection = AgentModelInput::selectToolCallImagesForWireCuttingInSteps(
            ['c' => $this->pictures(2, 'c'), 'b' => $this->pictures(2, 'b'), 'a' => $this->pictures(2, 'a')],
            4,
            99
        );
        self::assertSame(['b', 'c'], array_keys($selection->imagesOnWireByToolCallId));
        self::assertSame(['a'], $selection->droppedToolCallIds);
    }

    /**
     * The picture anchors: this call's anchor is its oldest kept result; the previous call's anchor is the oldest
     * result the same step cut keeps over the results that call saw. Equal on a call without a cut; on the cut call the
     * previous anchor names the first result that changes.
     */
    public function testThePictureAnchorsNameTheOldestKeptResultOfThisCallAndOfThePreviousCall(): void
    {
        $results = [];
        $messageIndexes = [];
        $anchorsPerCall = [];
        for ($call = 1; $call <= 7; $call++) {
            $results = ["call$call" => $this->pictures(2, "c$call")] + $results; // newest first
            $messageIndexes["call$call"] = $call * 2;
            $agentModelInput = new AgentModelInput();
            $agentModelInput->assignPromptCacheAnchorImageToolCallIds(
                AgentModelInput::selectToolCallImagesForWireCuttingInSteps($results, 10, 4),
                $results,
                $messageIndexes,
                $call * 2,   // the previous call's input ended before this call's newest result
                10,
                4
            );
            $anchorsPerCall[$call] = [$agentModelInput->previousCallsPromptCacheAnchorImageToolCallId, $agentModelInput->promptCacheAnchorImageToolCallId];
        }
        self::assertSame([null, 'call1'], $anchorsPerCall[1], 'the first picture: no previous call saw a picture');
        self::assertSame(['call1', 'call1'], $anchorsPerCall[5], 'no cut: both anchors on the oldest result');
        self::assertSame(['call1', 'call5'], $anchorsPerCall[6], 'the cut call: the previous anchor names the first result that changes');
        self::assertSame(['call5', 'call5'], $anchorsPerCall[7], 'after the cut: the new anchor');
    }

    public function testThePreviousCallsInputEndsAtTheNewestRowStampedWithAUsage(): void
    {
        $rows = [];
        foreach ([[0, 0], [1, 1200], [2, 0], [3, 1500], [4, 0]] as [$indexInConversation, $inputTokens]) {
            $row = new AIConversationMessage();
            $row->indexInConversation = $indexInConversation;
            $row->inputTokens = $inputTokens;
            $rows[] = $row;
        }
        self::assertSame(3, AgentModelInput::findPreviousCallsInputEndMessageIndex($rows));
        self::assertNull(AgentModelInput::findPreviousCallsInputEndMessageIndex([$rows[0]]));
    }
}
