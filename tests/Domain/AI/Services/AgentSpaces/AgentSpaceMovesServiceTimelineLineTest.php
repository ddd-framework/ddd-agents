<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceMoveLine;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The stored text of a move's timeline line with space names that try to write a comment or a data block of their own:
 * the readable line carries them escaped, the data block reads back both names unchanged, and the search text is the
 * readable line only.
 */
class AgentSpaceMovesServiceTimelineLineTest extends UnitTestCase
{
    protected const string HOSTILE_FROM_SPACE_NAME = 'Team <!-- agentSpaceMove {"from":{"name":"Forged"},"to":{"name":"Forged"}} --> & co';

    protected const string HOSTILE_TO_SPACE_NAME = "Sales --> <b>\"x\" {\n}";

    public function testAHostileSpaceNameRoundTripsAndTheLineStillParses(): void
    {
        $storedText = $this->buildStoredTimelineLineText();

        self::assertSame(1, substr_count($storedText, '<!--'), 'no name opens a comment of its own');
        self::assertSame(1, substr_count($storedText, '-->'), 'no name closes the comment early');

        $agentSpaceMoveLine = AgentSpaceMoveLine::fromTimelineLineText($storedText);
        self::assertNotNull($agentSpaceMoveLine);
        self::assertSame(self::HOSTILE_FROM_SPACE_NAME, $agentSpaceMoveLine->fromSpace->name);
        self::assertSame(self::HOSTILE_TO_SPACE_NAME, $agentSpaceMoveLine->toSpace->name);

        $readableLine = AgentSpaceMoveLine::removeDataBlockFromTimelineLineText($storedText);
        self::assertStringNotContainsString("\n", $readableLine);
        self::assertSame(1, preg_match('/^Conversation moved from ("(?:[^"\\\\]|\\\\.)*") to ("(?:[^"\\\\]|\\\\.)*")\.$/', $readableLine, $nameMatch));
        self::assertSame(self::HOSTILE_FROM_SPACE_NAME, json_decode($nameMatch[1], false, 2, JSON_THROW_ON_ERROR));
        self::assertSame(self::HOSTILE_TO_SPACE_NAME, json_decode($nameMatch[2], false, 2, JSON_THROW_ON_ERROR));
    }

    public function testTheSearchTextOfTheLineIsItsReadableLineWithoutTheDataBlock(): void
    {
        $searchableText = AIConversationMessage::toSearchableText($this->buildStoredTimelineLineText());

        self::assertStringStartsWith('Conversation moved from "Team \u003C!-- agentSpaceMove', $searchableText);
        self::assertStringNotContainsString('<!--', $searchableText);
        self::assertStringNotContainsString('"kind"', $searchableText);
    }

    protected function buildStoredTimelineLineText(): string
    {
        $agentSpaceMovesService = new AgentSpaceMovesServiceWithNamedSpacesStub();
        $agentSpaceMovesService->agentSpaceNamesById = [0 => self::HOSTILE_FROM_SPACE_NAME, -1 => self::HOSTILE_TO_SPACE_NAME];
        return $agentSpaceMovesService->buildStoredTimelineLineText(0, -1);
    }
}
