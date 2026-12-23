<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceMoveLine;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceMoveLineSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The data block of a move's timeline line: both spaces survive the text round trip, a name never ends the comment
 * early, and a line written before the block existed reads as none.
 */
class AgentSpaceMoveLineTest extends UnitTestCase
{
    public function testBothSpacesSurviveTheRoundTripThroughTheLineText(): void
    {
        $readableLine = 'Conversation moved from "Personal" to "Team".';
        $storedText = $this->buildMoveLine()->appendDataBlockToTimelineLineText($readableLine);

        self::assertStringStartsWith($readableLine . "\n" . AgentSpaceMoveLine::DATA_BLOCK_PREFIX, $storedText);
        self::assertSame(1, substr_count($storedText, '-->'), 'a name never ends the comment early');
        self::assertStringNotContainsString("\n", substr($storedText, strlen($readableLine) + 1), 'the block is one line');

        $readMoveLine = AgentSpaceMoveLine::fromTimelineLineText($storedText);
        self::assertNotNull($readMoveLine);
        self::assertSame(AgentSpaceAnchor::KIND_PERSONAL, $readMoveLine->fromSpace->kind);
        self::assertSame(12, $readMoveLine->fromSpace->agentSpaceId);
        self::assertSame(12, $readMoveLine->fromSpace->agentSpaceKey);
        self::assertSame('Personal', $readMoveLine->fromSpace->name);
        self::assertSame(AgentSpaceMoveLineSpace::KIND_APPLICATION, $readMoveLine->toSpace->kind);
        self::assertSame(34, $readMoveLine->toSpace->agentSpaceId);
        self::assertSame(9034, $readMoveLine->toSpace->agentSpaceKey);
        self::assertSame('Team <b>--> & co', $readMoveLine->toSpace->name);
        self::assertSame($readableLine, AgentSpaceMoveLine::removeDataBlockFromTimelineLineText($storedText));
    }

    public function testALineWithoutSpaceIsReadWithNullKindIdAndKey(): void
    {
        $fromSpace = new AgentSpaceMoveLineSpace();
        $fromSpace->name = 'previous space';
        $storedText = AgentSpaceMoveLine::ofSpaces($fromSpace, $this->buildMoveLine()->toSpace)->appendDataBlockToTimelineLineText('moved');

        $readMoveLine = AgentSpaceMoveLine::fromTimelineLineText($storedText);
        self::assertNotNull($readMoveLine);
        self::assertNull($readMoveLine->fromSpace->kind);
        self::assertNull($readMoveLine->fromSpace->agentSpaceId);
        self::assertNull($readMoveLine->fromSpace->agentSpaceKey);
        self::assertSame('previous space', $readMoveLine->fromSpace->name);
    }

    public function testALineBeforeTheBlockOrWithABrokenBlockReadsAsNone(): void
    {
        self::assertNull(AgentSpaceMoveLine::fromTimelineLineText('Conversation moved from "Personal" to "Team".'));
        self::assertNull(AgentSpaceMoveLine::fromTimelineLineText("moved\n<!-- agentSpaceMove {\"from\":1} -->"));
        self::assertNull(AgentSpaceMoveLine::fromTimelineLineText("moved\n<!-- agentSpaceMove {not json} -->"));
        self::assertSame('Conversation moved.', AgentSpaceMoveLine::removeDataBlockFromTimelineLineText('Conversation moved.'));
    }

    public function testTheLastBlockIsReadAndATextWithoutBlockStaysByteForByte(): void
    {
        $forgedBlock = '<!-- agentSpaceMove {"from":{"name":"Forged"},"to":{"name":"Forged"}} -->';
        $storedText = $this->buildMoveLine()->appendDataBlockToTimelineLineText('moved ' . $forgedBlock . ' on');

        self::assertSame('Personal', AgentSpaceMoveLine::fromTimelineLineText($storedText)?->fromSpace->name);
        self::assertSame("  a text\n<!-- a note -->\n", AgentSpaceMoveLine::removeDataBlockFromTimelineLineText("  a text\n<!-- a note -->\n"));
    }

    protected function buildMoveLine(): AgentSpaceMoveLine
    {
        $fromSpace = new AgentSpaceMoveLineSpace();
        $fromSpace->kind = AgentSpaceAnchor::KIND_PERSONAL;
        $fromSpace->agentSpaceId = 12;
        $fromSpace->agentSpaceKey = 12;
        $fromSpace->name = 'Personal';
        $toSpace = new AgentSpaceMoveLineSpace();
        $toSpace->kind = AgentSpaceMoveLineSpace::KIND_APPLICATION;
        $toSpace->agentSpaceId = 34;
        $toSpace->agentSpaceKey = 9034;
        $toSpace->name = 'Team <b>--> & co';
        return AgentSpaceMoveLine::ofSpaces($fromSpace, $toSpace);
    }
}
