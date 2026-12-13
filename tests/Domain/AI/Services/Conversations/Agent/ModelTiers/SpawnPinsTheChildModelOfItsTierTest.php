<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ModelTiers;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentSubAgentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateToolArguments;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The spawn's model choice: an agent task's tier becomes the child's pinned model (the profile's `modelName`, so the
 * child's `aiModelNameOverride`), read against the model the parent runs on this turn; a tier above the parent leaves
 * the child on the parent's model; a model a requesting tool pinned stays; a tool run chooses nothing.
 */
class SpawnPinsTheChildModelOfItsTierTest extends UnitTestCase
{
    public function testTheTierOfAModelCallPinsItsModel(): void
    {
        $agentSubAgentRequest = $this->requestOfModelCall('FAST');

        (new SpawnServiceWithModelTiersDouble())->chooseModelOfSubAgentRequestForTest($this->parentOn('TEST.STRONG'), $agentSubAgentRequest, null);

        self::assertSame('TEST.FAST', $agentSubAgentRequest->childModelName);
        self::assertSame('FAST', $agentSubAgentRequest->modelChoice?->tier);
    }

    public function testTheTurnsModelOverrideIsTheParentsModel(): void
    {
        $agentSubAgentRequest = $this->requestOfModelCall('STRONG');

        (new SpawnServiceWithModelTiersDouble())->chooseModelOfSubAgentRequestForTest($this->parentOn('TEST.STRONG'), $agentSubAgentRequest, 'TEST.BALANCED');

        self::assertNull($agentSubAgentRequest->childModelName, 'capped: the child inherits the parent\'s model');
        self::assertSame('TEST.BALANCED', $agentSubAgentRequest->modelChoice?->modelName);
        self::assertStringStartsWith('Tier STRONG is above your tier (BALANCED)', (string)$agentSubAgentRequest->modelChoice?->note);
    }

    public function testTheFinalCheckOfAFastParentRunsOnTheHighestTier(): void
    {
        $agentSubAgentRequest = AgentSubAgentRequest::forModelCall(DelegateToolArguments::fromToolCallArguments(['task' => 'Look at every page of the PDF', 'skill_names' => ['Documents.Build'], 'finalCheck' => true]));

        (new SpawnServiceWithModelTiersDouble())->chooseModelOfSubAgentRequestForTest($this->parentOn('TEST.FAST'), $agentSubAgentRequest, null);

        self::assertTrue($agentSubAgentRequest->isFinalCheck);
        self::assertSame('TEST.STRONG', $agentSubAgentRequest->childModelName, 'a final check is not capped at the parent');
        self::assertSame('STRONG', $agentSubAgentRequest->modelChoice?->tier);
        self::assertTrue($agentSubAgentRequest->buildDelegateCallArguments()['finalCheck'] ?? false);
    }

    public function testAModelPinnedByARequestingToolStays(): void
    {
        $agentSubAgentRequest = $this->requestOfModelCall('FAST');
        $agentSubAgentRequest->childModelName = 'TEST.BALANCED';

        (new SpawnServiceWithModelTiersDouble())->chooseModelOfSubAgentRequestForTest($this->parentOn('TEST.STRONG'), $agentSubAgentRequest, null);

        self::assertSame('TEST.BALANCED', $agentSubAgentRequest->childModelName);
        self::assertSame('BALANCED', $agentSubAgentRequest->modelChoice?->tier);
        self::assertNull($agentSubAgentRequest->modelChoice?->note);
    }

    public function testAToolRunChoosesNoModel(): void
    {
        $agentSubAgentRequest = AgentSubAgentRequest::forPurposeStep(AgentDelegationToolRunTask::fromArgumentItem(['toolName' => 'generateImages', 'toolArguments' => '{}']));

        (new SpawnServiceWithModelTiersDouble())->chooseModelOfSubAgentRequestForTest($this->parentOn('TEST.STRONG'), $agentSubAgentRequest, null);

        self::assertNull($agentSubAgentRequest->modelChoice);
        self::assertNull($agentSubAgentRequest->childModelName);
    }

    protected function requestOfModelCall(string $tier): AgentSubAgentRequest
    {
        return AgentSubAgentRequest::forModelCall(DelegateToolArguments::fromToolCallArguments(['task' => 'Build the document', 'skill_names' => ['Documents.Build'], 'tier' => $tier]));
    }

    protected function parentOn(string $aiModelName): AIConversation
    {
        $parentConversation = AIConversation::newInstance();
        $parentConversation->aiModelNameOverride = $aiModelName;
        return $parentConversation;
    }
}
