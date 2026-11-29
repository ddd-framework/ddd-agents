<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionActionModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The audit rows of a person's steps against the database, on both engines: the row carries the acting account and
 * the `person.*` name, and the count the agent's send limits read leaves such rows out (a row without a tool name
 * still counts).
 */
class AgentConnectionPersonStepAuditDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected AgentConnectionActionsService $agentConnectionActionsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        $this->agentConnectionActionsService = $agentConnectionActionsService;
        // a system connection: no account row is needed, the acting account of an audit row is a plain number
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->displayName = 'Team drive';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = 'local';
        $agentConnection->update();
        $this->agentConnection = $agentConnection;
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testAPersonsStepsAreAuditedButNeverCountAgainstTheSendLimits(): void
    {
        $connectionId = (int)$this->agentConnection->id;
        $oneHourAgo = (new DateTime())->modify('-1 hour');
        self::assertSame(0, $this->agentConnectionActionsService->countOutwardDoneSince($connectionId, $oneHourAgo));

        $agentStep = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createTextFile', self::ACCOUNT_ID, null);
        $this->agentConnectionActionsService->record($agentStep, AgentConnectionAction::OUTCOME_DONE, '', $agentStep->getContentHash(), null, null);
        self::assertSame(1, $this->agentConnectionActionsService->countOutwardDoneSince($connectionId, $oneHourAgo));

        $personStep = AgentConnectionOperation::createForPerson($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFolder', self::ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a'));
        $personAction = null;
        for ($stepNumber = 1; $stepNumber <= 25; $stepNumber++) {
            $personAction = $this->agentConnectionActionsService->record($personStep, AgentConnectionAction::OUTCOME_DONE, '', $personStep->getContentHash(), null, null);
        }
        self::assertSame(1, $this->agentConnectionActionsService->countOutwardDoneSince($connectionId, $oneHourAgo), 'the 25 steps of a person are not the agent\'s sends');

        $storedPersonRow = $this->findStoredRow(DBAgentConnectionActionModel::getTableName(), (int)$personAction->id);
        self::assertSame('person.createFolder', $storedPersonRow['toolName'] ?? null);
        self::assertSame(self::ACCOUNT_ID, (int)$storedPersonRow['actingAccountId']);
        self::assertSame(AgentConnectionAction::OUTCOME_DONE, $storedPersonRow['outcome']);
        self::assertNull($storedPersonRow['aiConversationId']);

        // a row without a tool name (written before tools were named) still counts
        $unnamedAction = AgentConnectionAction::newInstance();
        $unnamedAction->agentConnectionId = $connectionId;
        $unnamedAction->capability = AgentConnectionPermission::CAPABILITY_MAIL;
        $unnamedAction->operation = AgentConnectionAction::OPERATION_SEND;
        $unnamedAction->outcome = AgentConnectionAction::OUTCOME_DONE;
        $unnamedAction->update();
        self::assertSame(2, $this->agentConnectionActionsService->countOutwardDoneSince($connectionId, $oneHourAgo));
        self::assertSame(26, count($this->agentConnectionActionsService->findLatestOfConnection($connectionId, 26)->getElements()), 'the person\'s rows are in the audit');
    }
}
