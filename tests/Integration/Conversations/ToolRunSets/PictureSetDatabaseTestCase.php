<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSet;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Integration\Conversations\DelegationTreeDatabaseTestCase;

/**
 * A database test over one picture set: the parent conversation, the `delegate` rows of the set's items with their
 * stored records and the items' tool-run conversations; the set run with the doubles of
 * {@see ToolRunSetsServiceWithDoubles} (a fake provider, a counting sink, a recording item turn).
 */
abstract class PictureSetDatabaseTestCase extends DelegationTreeDatabaseTestCase
{
    protected const string PRODUCING_CALL_ID = 'call_set01';

    protected ToolRunSetsServiceWithDoubles $toolRunSetsService;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        $this->toolRunSetsService = $this->createToolRunSetsService();
    }

    protected function createToolRunSetsService(): ToolRunSetsServiceWithDoubles
    {
        return new ToolRunSetsServiceWithDoubles();
    }

    protected function onTearDown(): void
    {
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        AIConversationMessagesService::forgetClaimFencedWriteStateForNewJob();
        // only what setUp did: a skipped test (no database) never switched the rights off
        if (isset($this->toolRunSetsService)) {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The parent and `$itemCount` items of one picture set: `delegate` row 700 + n, child 800 + n in `$childRunState`
     * (IDLE = admitted, QUEUED = waiting for a slot)
     *
     * @param array<int, string> $childRunStateByNumber run state per item number; IDLE when not named
     */
    protected function insertPictureSet(int $itemCount, array $childRunStateByNumber = [], string $producingCallId = self::PRODUCING_CALL_ID, int $firstNumber = 1, ?string $folder = null): void
    {
        for ($number = $firstNumber; $number < $firstNumber + $itemCount; $number++) {
            $childRunState = $childRunStateByNumber[$number] ?? AIConversationRunState::IDLE;
            $this->insertDelegateRow(700 + $number, $number, AIConversationMessage::STATUS_RUNNING, ['subAgent' => [
                'number' => $number,
                'label' => 'picture ' . $number,
                'task' => ['kind' => AgentDelegationToolRunTask::KIND_TOOL_RUN, 'toolName' => 'generateImages', 'toolArguments' => ['prompt' => "Flat watercolour.\n\npicture {$number}", 'fileName' => 'picture ' . $number] + ($folder !== null ? ['folder' => $folder] : [])],
                'childConversationId' => 800 + $number,
                'requestedBy' => 'TOOL_RESULT',
                'requestedByToolCallId' => $producingCallId,
                'requestedByToolName' => 'generateImageSet',
                'resumesParentOnlyWhenRequestEnded' => true,
                'reportsRunEndInOneLine' => true,
                'currentRunNumber' => 1,
                'runs' => [1 => [
                    'runNumber' => 1,
                    'status' => $childRunState === AIConversationRunState::QUEUED ? DelegationSubAgentRun::STATUS_QUEUED : DelegationSubAgentRun::STATUS_RUNNING,
                    'queuedAt' => $this->formatMomentSecondsAgo(10),
                ]],
            ]]);
            $this->insertConversationOfThisEnvironment([
                'id' => 800 + $number,
                'runState' => $childRunState,
                'runToken' => $childRunState === AIConversationRunState::RUNNING ? 'token-of-a-dead-worker-' . $number : null,
                'runHeartbeatAt' => $childRunState === AIConversationRunState::RUNNING ? $this->formatMomentSecondsAgo(AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS + 60) : null,
                'purposeName' => AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION,
                'delegatedFromMessageId' => 700 + $number,
                'rootConversationId' => self::PARENT_CONVERSATION_ID,
            ]);
        }
    }

    protected function findSetOfItem(int $number): AgentToolRunSet
    {
        $itemConversation = AIConversation::getService()->find(800 + $number, useEntityRegistrCache: false);
        $agentToolRunSet = $this->toolRunSetsService->findToolRunSetOfChild($itemConversation);
        self::assertNotNull($agentToolRunSet, 'item ' . $number . ' belongs to a set');
        return $agentToolRunSet;
    }
}
