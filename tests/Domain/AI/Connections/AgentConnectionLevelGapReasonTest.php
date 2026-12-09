<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\SkippedDrivesAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The refusal of a step below its level names the real reason. A connection whose own MAIL level is high enough but
 * whose release to the conversation's space does not share MAIL (or caps it) is refused with the release as the reason
 * and never with "its owner raises the level": raising the connection's level changes nothing there (seen in a Slack
 * channel: MAIL at SEND_BY_RULE, the release to the space FILES at READ only). Only where the connection's own level is
 * below the step is the level named; where both hold, both are.
 */
class AgentConnectionLevelGapReasonTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 1;
    protected const int SHARED_CONVERSATION_ID = 19;
    protected const int OWN_CONVERSATION_ID = 600;
    protected const int AGENT_SPACE_ID = 2;

    public function testAReleaseThatDoesNotShareMailNamesTheReleaseAndNotTheConnectionsLevel(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_BY_RULE, [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);

        $refusal = $this->catchMailSendRefusal($operationsService, self::SHARED_CONVERSATION_ID);

        self::assertStringContainsString('allows MAIL only at level OFF here; this step needs SEND_WITH_APPROVAL', $refusal);
        self::assertStringContainsString('MAIL is SEND_BY_RULE in the connection settings but OFF here', $refusal);
        self::assertStringContainsString('shared with this space ("For the space") without MAIL (it shares FILES at READ there)', $refusal);
        self::assertStringContainsString('its owner also shares MAIL with the space', $refusal);
        self::assertStringContainsString('raising the connection\'s own level alone does not lift this limit', $refusal);
        self::assertStringNotContainsString('Its owner raises the level', $refusal);
    }

    public function testAReleaseThatCapsMailNamesItsCeiling(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_SEND_BY_RULE, [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ]);

        $refusal = $this->catchMailSendRefusal($operationsService, self::SHARED_CONVERSATION_ID);

        self::assertStringContainsString('the release of the connection to this space ("For the space") allows MAIL at most READ', $refusal);
        self::assertStringNotContainsString('Its owner raises the level', $refusal);
    }

    public function testTheConnectionsOwnLowLevelStillNamesTheLevel(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_READ, null);

        $refusal = $this->catchMailSendRefusal($operationsService, self::OWN_CONVERSATION_ID);

        self::assertStringContainsString('allows MAIL only at level READ here', $refusal);
        self::assertStringNotContainsString('Besides', $refusal, 'the release lowers nothing here');
    }

    public function testALowLevelAndAReleaseWithoutMailNameBoth(): void
    {
        $operationsService = $this->buildOperationsService(AgentConnectionPermission::LEVEL_READ, [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);

        $refusal = $this->catchMailSendRefusal($operationsService, self::SHARED_CONVERSATION_ID);

        self::assertStringContainsString('Besides: MAIL is READ in the connection settings but OFF here', $refusal);
        self::assertStringContainsString('without MAIL', $refusal);
    }

    protected function catchMailSendRefusal(SkippedDrivesAgentConnectionOperationsService $operationsService, int $conversationId): string
    {
        $agentConnectionOperation = AgentConnectionOperation::create(
            $operationsService->candidateConnections->first(),
            AgentConnectionPermission::CAPABILITY_MAIL,
            AgentConnectionAction::OPERATION_SEND,
            'sendMail',
            self::OWNER_ACCOUNT_ID,
            $this->buildCallProvenance($conversationId)
        );
        // no owner button in this test: the refusal's text alone
        $agentConnectionOperation->withholdsOwnerButtons = true;
        try {
            $operationsService->requireConnectionUsableHere($agentConnectionOperation, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        } catch (AgentConnectionRefusedException $refused) {
            return $refused->getMessage();
        }
        self::fail('The step was expected to be refused.');
    }

    /** @param array<string, string>|null $releaseCeilings the release to the space by capability; null = no release */
    protected function buildOperationsService(string $mailLevel, ?array $releaseCeilings): SkippedDrivesAgentConnectionOperationsService
    {
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::OWNER_ACCOUNT_ID] = [self::AGENT_SPACE_ID];
        $agentConnectionsService->conversationIdsReadByOthers = [self::SHARED_CONVERSATION_ID];
        foreach ([AgentConnectionPermission::CAPABILITY_MAIL => $mailLevel, AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ] as $capability => $level) {
            $agentConnectionPermission = AgentConnectionPermission::newInstance();
            $agentConnectionPermission->id = $agentConnectionsService->permissions->count() + 1;
            $agentConnectionPermission->capability = $capability;
            $agentConnectionPermission->level = $level;
            $agentConnectionsService->permissions->add($agentConnectionPermission);
        }
        if ($releaseCeilings !== null) {
            $agentConnectionRelease = AgentConnectionRelease::newInstance();
            $agentConnectionRelease->id = 2;
            $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
            $agentConnectionRelease->agentSpaceId = self::AGENT_SPACE_ID;
            $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability($releaseCeilings);
            $agentConnectionsService->releases->add($agentConnectionRelease);
        }
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 2;
        $agentConnection->provider = 'GOOGLE';
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->displayName = 'Marius (Google)';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $operationsService = new SkippedDrivesAgentConnectionOperationsService($agentConnectionsService);
        $operationsService->candidateConnections->add($agentConnection);
        return $operationsService;
    }

    protected function buildCallProvenance(int $conversationId): AgentToolCallProvenance
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;
        $sourceUserMessage->message = 'Send the answer to the partner';
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: $conversationId, toolName: 'sendMail', conversation: AIConversation::newInstance());
        $callProvenance->agentSpaceId = self::AGENT_SPACE_ID;
        $callProvenance->conversationOwnerAccountId = self::OWNER_ACCOUNT_ID;
        return $callProvenance;
    }
}
