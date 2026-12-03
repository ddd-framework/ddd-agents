<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WorkedSubjects;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallEffect;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Subjects\DBAIConversationWorkedSubjectModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use RuntimeException;

/**
 * The worked records on both engines: a held try and the owner's click on the stored step land on ONE row (the run and
 * the owner the try stored stay, the click counts the change), and a call whose executor throws after it wrote still
 * binds its records while the call's own exception propagates.
 */
class AIConversationWorkedSubjectsDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected const int ROOT_CONVERSATION_ID = 300;

    protected const int SUB_AGENT_CONVERSATION_ID = 301;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        AIConversationWorkedSubjectsService::forgetWorkedSubjectTableCheck();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'owner@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => 12, 'email' => 'customer@example.test']);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::ROOT_CONVERSATION_ID, 'accountId' => self::ACCOUNT_ID]);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::SUB_AGENT_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'rootConversationId' => self::ROOT_CONVERSATION_ID,
        ]);
    }

    protected function onTearDown(): void
    {
        AIConversationWorkedSubjectsService::forgetWorkedSubjectTableCheck();
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    protected function buildCall(): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->name = 'setCustomerNewsletter';
        $toolCall->toolCallId = 'call_held';
        $toolCall->arguments = ['customerId' => 12];
        $toolCall->effect = ToolCallEffect::fromMcpToolEffect(new MCPToolEffect(MCPToolEffect::WRITE));
        return $toolCall;
    }

    /** @return array<string, mixed>|null */
    protected function findWorkedRow(): ?array
    {
        $row = $this->getDatabaseConnection()->fetchAssociative(
            'SELECT * FROM ' . $this->getSqlDialect()->quote(DBAIConversationWorkedSubjectModel::getTableName())
            . ' WHERE ' . $this->getSqlDialect()->quote('subjectEntityId') . ' = 12'
        );
        return $row === false ? null : $row;
    }

    public function testAHeldTryThenTheOwnersClickKeepTheRunAndTheOwnerAndCountTheChange(): void
    {
        $service = new AIConversationWorkedSubjectsService();
        $conversation = new AIConversation();
        $conversation->id = self::SUB_AGENT_CONVERSATION_ID;
        $conversation->accountId = self::ACCOUNT_ID;
        $heldProvenance = new AgentToolCallProvenance(conversationId: self::SUB_AGENT_CONVERSATION_ID, rootConversationId: self::ROOT_CONVERSATION_ID, conversation: $conversation);
        $heldProvenance->toolPackageClass = WorkedSubjectsDatabaseTestPackage::class;
        $heldProvenance->toolCallId = 'call_held';
        $heldProvenance->isWriteAwaitingOwnerClick = true;
        $service->recordWorkedSubjectsOfToolCall($this->buildCall(), new ToolResult('held for a click', true), $heldProvenance);

        // the click: the provenance the step service builds (no dialogue loaded), here with what a stale build carried
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->id = 5;
        $agentStepConfirmation->accountId = self::ACCOUNT_ID;
        $agentStepConfirmation->aiConversationId = self::SUB_AGENT_CONVERSATION_ID;
        $agentStepConfirmation->toolName = 'setCustomerNewsletter';
        $agentStepConfirmation->toolCallId = 'call_held';
        $clickProvenance = (new AgentStepConfirmationsService())->buildStoredStepProvenance($agentStepConfirmation, ['customerId' => 12]);
        self::assertSame(self::ROOT_CONVERSATION_ID, $clickProvenance->rootConversationId, 'the run of a sub-agent step is its root');
        self::assertSame(self::ACCOUNT_ID, $clickProvenance->conversationOwnerAccountId);
        $clickProvenance->toolPackageClass = WorkedSubjectsDatabaseTestPackage::class;
        // even a click that carries less (no owner, the step's conversation as root) keeps what the try stored
        $clickProvenance->conversationOwnerAccountId = null;
        $clickProvenance->rootConversationId = self::SUB_AGENT_CONVERSATION_ID;
        $service->recordWorkedSubjectsOfToolCall($this->buildCall(), new ToolResult('done'), $clickProvenance);

        $row = $this->findWorkedRow();
        self::assertNotNull($row);
        self::assertSame(self::ACCOUNT_ID, (int)$row['accountId']);
        self::assertSame(self::ROOT_CONVERSATION_ID, (int)$row['rootConversationId']);
        self::assertSame(1, (int)$row['writeCallCount']);
        self::assertSame(1, (int)$row['heldCallCount']);
    }

    public function testACallWhoseExecutorThrowsAfterItWroteStillBindsAndItsExceptionPropagates(): void
    {
        $conversation = new WorkedSubjectsDatabaseTestConversation();
        $conversation->id = self::ROOT_CONVERSATION_ID;
        $conversation->accountId = self::ACCOUNT_ID;
        $executionService = new WorkedSubjectsDatabaseTestExecutionService();
        $toolCall = $this->buildCall();
        $toolCall->toolCallId = 'call_throws';
        try {
            $executionService->executeToolCall($toolCall, $conversation);
            self::fail('the executor\'s exception propagates');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('timeout after the third reply', $runtimeException->getMessage());
        }
        self::assertNotNull($toolCall->recordChanges, 'the write was captured');
        $row = $this->findWorkedRow();
        self::assertNotNull($row, 'the record of the partial write is bound');
        self::assertSame(1, (int)$row['writeCallCount']);
        self::assertNotNull($toolCall->durationSeconds, 'the clean-up after the call ran');
    }
}
