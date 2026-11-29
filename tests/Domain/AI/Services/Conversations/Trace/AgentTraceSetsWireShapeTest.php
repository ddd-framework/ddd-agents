<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectedConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectedConversations;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabel;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectTouchedFile;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectTouchedMount;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceActivityLine;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceActivityLines;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceEntityReference;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationsGetResponseDto;
use PHPUnit\Framework\TestCase;

/**
 * The trace and inspect value objects hold their lists as object sets: on the wire each list is an object with its
 * items under `elements` (the form the web binding reads), a set with facts of its own carries them beside it.
 */
class AgentTraceSetsWireShapeTest extends TestCase
{
    public function testTheTurnTraceSerialisesItsTurnsStepsAndReferencesUnderElements(): void
    {
        $agentTraceStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_TOOL_CALL);
        $agentTraceEntityReference = AgentTraceEntityReference::of('worldId', 7);
        $agentTraceStep->entityReferences->add($agentTraceEntityReference);
        $agentTurnTrace = new AgentTurnTrace();
        $agentTurnTrace->turnNumber = 3;
        $agentTurnTrace->steps->add($agentTraceStep);
        $agentTurnTraces = new AgentTurnTraces();
        $agentTurnTraces->totalTurnCount = 3;
        $agentTurnTraces->add($agentTurnTrace);

        $wire = json_decode((string)json_encode($agentTurnTraces->toObject()), true);

        self::assertSame(3, $wire['totalTurnCount'], 'the paging facts stand beside the turns');
        self::assertSame(3, $wire['elements'][0]['turnNumber']);
        self::assertSame('TOOL_CALL', $wire['elements'][0]['steps']['elements'][0]['kind']);
        self::assertSame(['argumentName' => 'worldId', 'id' => 7], array_intersect_key($wire['elements'][0]['steps']['elements'][0]['entityReferences']['elements'][0], ['argumentName' => 1, 'id' => 1]));
        self::assertSame([], $wire['elements'][0]['queuedMessages']['elements'], 'an empty set is an empty list');
        self::assertSame(1, $agentTurnTraces->getSteps()->count());
    }

    public function testTheListAnswerCarriesItsConversationsAndLabelsAsSets(): void
    {
        $agentInspectedConversation = new AgentInspectedConversation();
        $agentInspectedConversation->aiConversationId = 11;
        $agentInspectedConversation->accountId = 5;
        $agentInspectedConversations = new AgentInspectedConversations();
        $agentInspectedConversations->hasMore = true;
        $agentInspectedConversations->add($agentInspectedConversation);
        $agentInspectLabels = new AgentInspectLabels();
        $agentInspectLabel = AgentInspectLabel::of(5, 'Person 5');
        $agentInspectLabels->add($agentInspectLabel);
        $responseDto = new AdminAgentConversationsGetResponseDto();
        $responseDto->conversations = $agentInspectedConversations;
        $responseDto->accountLabels = $agentInspectLabels;
        $responseDto->agentSpaceLabels = new AgentInspectLabels();

        $wire = json_decode((string)json_encode($responseDto->toObject()), true);

        self::assertSame(11, $wire['conversations']['elements'][0]['aiConversationId']);
        self::assertSame('Person 5', $wire['accountLabels']['elements'][0]['label']);
        self::assertSame([], $wire['agentSpaceLabels']['elements']);
        self::assertSame([5], $agentInspectedConversations->getAccountIds());
    }

    public function testATouchedMountFindsItsFileByPath(): void
    {
        $agentInspectTouchedFile = new AgentInspectTouchedFile();
        $agentInspectTouchedFile->path = 'reports/a.md';
        $agentInspectTouchedMount = new AgentInspectTouchedMount();
        $agentInspectTouchedMount->files->add($agentInspectTouchedFile);

        self::assertSame($agentInspectTouchedFile, $agentInspectTouchedMount->files->findByPath('reports/a.md'));
        self::assertNull($agentInspectTouchedMount->files->findByPath('reports/b.md'));
    }

    public function testTheLineOfAnEndedCallWinsOverALaterRunningOne(): void
    {
        $agentTraceActivityLines = new AgentTraceActivityLines();
        $agentTraceActivityLines->keepLine($this->buildLine(9, 'Reading', 'running'));
        $agentTraceActivityLines->keepLine($this->buildLine(9, 'Read 3 rows', 'finished'));
        $agentTraceActivityLines->keepLine($this->buildLine(9, 'Reading again', 'running'));

        self::assertSame(1, $agentTraceActivityLines->count());
        self::assertSame('Read 3 rows', $agentTraceActivityLines->findOfMessageId(9)?->line);
        self::assertNull($agentTraceActivityLines->findOfMessageId(10));
    }

    /**
     * @param int $toolCallMessageId
     * @param string $line
     * @param string $state
     * @return AgentTraceActivityLine
     */
    protected function buildLine(int $toolCallMessageId, string $line, string $state): AgentTraceActivityLine
    {
        $agentTraceActivityLine = new AgentTraceActivityLine();
        $agentTraceActivityLine->toolCallMessageId = $toolCallMessageId;
        $agentTraceActivityLine->line = $line;
        $agentTraceActivityLine->state = $state;
        return $agentTraceActivityLine;
    }
}
