<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentDelegationRequestFromToolResult;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Files\Images\AgentImageSetItem;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageSetGenerateRequestDto;
use PHPUnit\Framework\TestCase;

/**
 * A sub-agent may start a picture set (its items run in one worker message without a model, the sub-agent gets the
 * set's end as a root does); every other request of a sub-agent's tool result keeps the one-level rule.
 */
class SubAgentToolRunSetGateTest extends TestCase
{
    protected function buildSubAgent(?string $purposeName = null): AIConversation
    {
        $subAgentConversation = new AIConversation();
        $subAgentConversation->id = 120;
        $subAgentConversation->rootConversationId = 100;
        $subAgentConversation->delegatedFromMessageId = 700;
        $subAgentConversation->purposeName = $purposeName;
        return $subAgentConversation;
    }

    protected function buildPictureSetRequest(): AgentDelegationRequestFromToolResult
    {
        $agentImageSetGenerateRequestDto = new AgentImageSetGenerateRequestDto();
        $agentImageSetGenerateRequestDto->sharedDescription = 'Flat watercolour, soft pastel background';
        foreach (['lion', 'zebra'] as $label) {
            $agentImageSetItem = new AgentImageSetItem();
            $agentImageSetItem->label = $label;
            $agentImageSetItem->prompt = 'a ' . $label;
            $agentImageSetGenerateRequestDto->items[] = $agentImageSetItem;
        }
        $structuredContent = AgentImageGenerationMCPPackage::buildImageSetStructuredContent(AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet($agentImageSetGenerateRequestDto), false);
        return AgentDelegationRequestFromToolResult::fromStructuredContent($structuredContent, 120);
    }

    public function testASubAgentMayStartAPictureSetInAWorker(): void
    {
        $toolRunSetGateSpawnService = new ToolRunSetGateSpawnService();
        $subAgentConversation = $this->buildSubAgent();
        self::assertTrue($subAgentConversation->isDelegation());

        self::assertTrue($toolRunSetGateSpawnService->allowsSubAgentToStartToolRunSet($subAgentConversation, $this->buildPictureSetRequest(), true));
        self::assertFalse($toolRunSetGateSpawnService->allowsSubAgentToStartToolRunSet($subAgentConversation, $this->buildPictureSetRequest(), false), 'not on the sync path');
    }

    public function testAToolRunAndARequestThatIsNoSetOfToolRunsKeepTheOneLevelRule(): void
    {
        $toolRunSetGateSpawnService = new ToolRunSetGateSpawnService();
        self::assertFalse($toolRunSetGateSpawnService->allowsSubAgentToStartToolRunSet(
            $this->buildSubAgent(AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION),
            $this->buildPictureSetRequest(),
            true
        ), 'a tool run starts nothing');
        $modelTasksRequest = AgentDelegationRequestFromToolResult::fromStructuredContent(['delegationTasks' => [['task' => 'write a page'], ['task' => 'write another page']], 'delegationReportsRunEndsInOneLine' => true], 120);
        self::assertTrue($modelTasksRequest->declaresTasks);
        self::assertFalse($toolRunSetGateSpawnService->allowsSubAgentToStartToolRunSet($this->buildSubAgent(), $modelTasksRequest, true), 'sub-agents with a model stay one level');
    }

    public function testARootsPictureSetDoesNotParkTheTurnAndEverythingElseDoes(): void
    {
        $toolRunSetGateSpawnService = new ToolRunSetGateSpawnService();
        $rootConversation = new AIConversation();
        $rootConversation->id = 100;
        self::assertFalse($rootConversation->isDelegation());

        self::assertTrue($toolRunSetGateSpawnService->runsToolRunSetWithoutParking($rootConversation, $this->buildPictureSetRequest(), true), 'the root keeps its steps while the set runs');
        self::assertFalse($toolRunSetGateSpawnService->runsToolRunSetWithoutParking($rootConversation, $this->buildPictureSetRequest(), false), 'the sync path runs the set inline');
        self::assertFalse($toolRunSetGateSpawnService->runsToolRunSetWithoutParking($this->buildSubAgent(), $this->buildPictureSetRequest(), true), 'a sub-agent parks: its answer would end its run');
        $modelTasksRequest = AgentDelegationRequestFromToolResult::fromStructuredContent(['delegationTasks' => [['task' => 'write a page'], ['task' => 'write another page']], 'delegationReportsRunEndsInOneLine' => true], 100);
        self::assertFalse($toolRunSetGateSpawnService->runsToolRunSetWithoutParking($rootConversation, $modelTasksRequest, true), 'model-led sub-agents park as before');
    }
}
