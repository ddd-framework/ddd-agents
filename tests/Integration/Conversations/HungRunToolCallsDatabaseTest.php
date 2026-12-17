<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCallModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobProviderService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The reaper's end of the calls a HUNG turn left without an outcome, on both engines: a call still PENDING or RUNNING
 * of a conversation whose turn has given no sign of life past the hung threshold gets the final state FAILED with the
 * reason, so no row stays PENDING for good (a call that ran minutes past its limit had its own outcome write refused).
 * A turn that is alive keeps its rows; a `delegate` call and a call that runs as a background job are left to their own
 * machinery; an answered call is never touched.
 */
class HungRunToolCallsDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 300;

    protected const int HUNG_AFTER_SECONDS = 300;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheUnansweredCallsOfAHungTurnEndFailedWithTheReason(): void
    {
        $this->insertRunningConversation(self::HUNG_AFTER_SECONDS + 240);
        $this->insertToolCallRow(1, 1, ['name' => 'copyFiles', 'toolCallId' => 'call-173', 'status' => AIConversationMessage::STATUS_PENDING, 'arguments' => ['paths' => ['external/1']]]);
        $this->insertToolCallRow(2, 2, ['name' => 'readDocuments', 'toolCallId' => 'call-forked', 'status' => AIConversationMessage::STATUS_RUNNING]);
        $this->insertToolCallRow(3, 3, ['name' => 'listFiles', 'toolCallId' => 'call-answered', 'status' => AIConversationMessage::STATUS_COMPLETED, 'result' => 'the files']);
        $this->insertToolCallRow(4, 4, ['name' => DelegateTool::NAME, 'toolCallId' => 'call-delegate', 'status' => AIConversationMessage::STATUS_PENDING]);
        $this->insertToolCallRow(5, 5, ['name' => 'readDocuments', 'toolCallId' => 'call-in-a-job', 'status' => AIConversationMessage::STATUS_PENDING]);
        $this->insertBackgroundToolCallOfRow(5);

        $endedCount = $this->getMessagesService()->failToolCallsLeftUnresolvedByHungRun(self::CONVERSATION_ID, self::HUNG_AFTER_SECONDS);

        self::assertSame(2, $endedCount);
        foreach ([1, 2] as $endedMessageId) {
            $storedToolCall = $this->findStoredToolCall($endedMessageId);
            self::assertSame(AIConversationMessage::STATUS_FAILED, $storedToolCall['status']);
            self::assertSame(AIConversationMessagesService::HUNG_RUN_TOOL_CALL_RESULT, $storedToolCall['result']);
        }
        self::assertSame(['paths' => ['external/1']], $this->findStoredToolCall(1)['arguments'], 'nothing else of the call changes');
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $this->findStoredToolCall(3)['status']);
        self::assertSame('the files', $this->findStoredToolCall(3)['result']);
        self::assertSame(AIConversationMessage::STATUS_PENDING, $this->findStoredToolCall(4)['status'], 'a delegate call is ended by its sub-agent record');
        self::assertSame(AIConversationMessage::STATUS_PENDING, $this->findStoredToolCall(5)['status'], 'a call of a background job is answered by the job\'s reaper');
    }

    public function testATurnThatIsAliveKeepsItsCalls(): void
    {
        $this->insertRunningConversation(20);
        $this->insertToolCallRow(1, 1, ['name' => 'copyFiles', 'toolCallId' => 'call-running', 'status' => AIConversationMessage::STATUS_PENDING]);

        self::assertSame(0, $this->getMessagesService()->failToolCallsLeftUnresolvedByHungRun(self::CONVERSATION_ID, self::HUNG_AFTER_SECONDS));
        self::assertSame(AIConversationMessage::STATUS_PENDING, $this->findStoredToolCall(1)['status']);
    }

    protected function getMessagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    protected function insertRunningConversation(int $heartbeatSecondsAgo): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::CONVERSATION_ID,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => 'token-of-the-hung-worker',
            'runHeartbeatAt' => (new DateTime())->modify('-' . $heartbeatSecondsAgo . ' seconds')->format('Y-m-d H:i:s'),
            'agentWorkingState' => json_encode(['environment' => AIConversationsService::currentEnvironment()]),
        ]);
    }

    /** @param array<string, mixed> $storedToolCall */
    protected function insertToolCallRow(int $messageId, int $indexInConversation, array $storedToolCall): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => self::CONVERSATION_ID,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_ASSISTANT,
            'message' => '',
            'toolCall' => json_encode($storedToolCall, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    protected function insertBackgroundToolCallOfRow(int $messageId): void
    {
        $this->insertRow(DBAgentBackgroundJobModel::getTableName(), [
            'id' => 70,
            'rootConversationId' => self::CONVERSATION_ID,
            'startedByConversationId' => self::CONVERSATION_ID,
            'toolCallMessageId' => $messageId,
            'accountId' => 1,
            'kind' => AgentToolCallBackgroundJobProviderService::KIND,
            'reference' => (string)$messageId,
            'label' => 'readDocuments',
            'state' => AgentBackgroundJob::STATE_RUNNING,
            'delivery' => AgentBackgroundJob::DELIVERY_RESUME,
            'startedAt' => (new DateTime())->modify('-60 seconds')->format('Y-m-d H:i:s'),
            'deadlineAt' => (new DateTime())->modify('+600 seconds')->format('Y-m-d H:i:s'),
            'checkCount' => 0,
        ]);
        $this->insertRow(DBAgentBackgroundToolCallModel::getTableName(), [
            'agentBackgroundJobId' => 70,
            'rootConversationId' => self::CONVERSATION_ID,
            'accountId' => 1,
            'toolCallMessageId' => $messageId,
            'toolName' => 'readDocuments',
            'argumentsHash' => md5('{}'),
            'gatePass' => json_encode(['toolPackageClass' => 'Some\\Package', 'gatedArguments' => []]),
            'deliveryMode' => AgentBackgroundToolCall::DELIVERY_ATTACHED,
        ]);
    }

    /** @return array<string, mixed> The `toolCall` document of a stored message row */
    protected function findStoredToolCall(int $messageId): array
    {
        $storedMessageRow = $this->findStoredRow(DBAIConversationMessageModel::getTableName(), $messageId);
        self::assertNotNull($storedMessageRow);
        return json_decode((string)$storedMessageRow['toolCall'], true, 512, JSON_THROW_ON_ERROR);
    }
}
