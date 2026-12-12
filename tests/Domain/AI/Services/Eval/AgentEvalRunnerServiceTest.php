<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Evals\AgentEvalArms;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalHarnessToolCall;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalRestoreBracket;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalStateAfterRunCheck;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalPreconditionNotEstablishedException;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRecordReferenceNotResolvedException;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Eval\AgentEvalHarnessPackagesService;
use DDD\Domain\AI\Services\Eval\AgentEvalRunHooksService;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalScopeWithoutOwnedAgentSpaceException;
use DDD\Domain\AI\Services\Eval\AgentEvalRunnerService;
use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * What the evaluation runner does without a model call: the owner's idle time before a follow-up, the run identity of a
 * stored conversation, the case's tool block on the process and on the conversation, the harness tool calls and the
 * restore orchestration around the agent's run, the state check after a run, the teardown of the schedules and
 * standing permissions a stored conversation created, the applicability check's account and its scope lookup, the
 * recall run's list of seeded ids, and the messages trace. The agent's run itself, the reload of a stored
 * conversation, the eviction trajectory and the seeding of a recall run make model calls or read a database and are
 * not driven here.
 */
class AgentEvalRunnerServiceTest extends IntegrationTestCase
{
    protected AgentEvalRunHooksServiceRecordingDouble $hooksDouble;

    protected MCPToolExecutorServiceScriptedDouble $executorDouble;

    protected AgentEvalProgressLinesRecorder $progressLinesRecorder;

    protected function setUp(): void
    {
        parent::setUp();
        // these cases write: the write gate allows them on whatever stage the suite runs
        Config::overrideSettingForTest(AgentEvalRunnerService::ALLOW_WRITE_CASES_SETTING, true);
        $this->hooksDouble = new AgentEvalRunHooksServiceRecordingDouble();
        $this->hooksDouble->harnessAgentSpace = $this->buildStoredAgentSpace(17);
        $this->replaceService(AgentEvalRunHooksService::class, $this->hooksDouble);
        $this->executorDouble = new MCPToolExecutorServiceScriptedDouble();
        $this->replaceService(MCPToolExecutorService::class, $this->executorDouble);
        $this->progressLinesRecorder = new AgentEvalProgressLinesRecorder();
        MCPToolExecutorService::resetToolBlocksForNewJob();
        StaticRegistry::$entityServices = [];
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        MCPToolExecutorService::resetToolBlocksForNewJob();
        StaticRegistry::$entityServices = [];
    }

    protected function buildStoredAgentSpace(int $agentSpaceId): AgentSpace
    {
        $agentSpace = new AgentSpace();
        $agentSpace->id = $agentSpaceId;
        return $agentSpace;
    }

    protected function buildScope(): AgentEvalScope
    {
        $ownerAccount = new Account();
        $ownerAccount->id = 5;
        return AgentEvalScope::forAgentSpace($this->buildStoredAgentSpace(17), $ownerAccount);
    }

    protected function buildOptions(): AgentEvalRunOptions
    {
        $agentEvalRunOptions = AgentEvalRunOptions::forArms();
        $agentEvalRunOptions->progressReporter = $this->progressLinesRecorder;
        return $agentEvalRunOptions;
    }

    protected function buildConversation(string $conversationClass = AIConversation::class): AIConversation
    {
        /** @var AIConversation $conversation */
        $conversation = (new ReflectionClass($conversationClass))->newInstanceWithoutConstructor();
        $conversation->messages = new AIConversationMessages();
        return $conversation;
    }

    protected function buildIdleRecordingMessage(?int $messageId, int $sentAtTimestamp): AgentEvalMessageRecordingPartialWrites
    {
        /** @var AgentEvalMessageRecordingPartialWrites $message */
        $message = (new ReflectionClass(AgentEvalMessageRecordingPartialWrites::class))->newInstanceWithoutConstructor();
        if ($messageId !== null) {
            $message->id = $messageId;
        }
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->sentAt = DateTime::fromTimestamp($sentAtTimestamp);
        $message->requestSnapshot = $requestSnapshot;
        return $message;
    }

    protected function buildRunnerWithoutAgentRun(): AgentEvalRunnerServiceWithoutAgentRunDouble
    {
        return new AgentEvalRunnerServiceWithoutAgentRunDouble();
    }

    public function testTheRunnerIsResolvedThroughTheContainer(): void
    {
        self::assertInstanceOf(AgentEvalRunnerService::class, DDDService::instance()->getService(AgentEvalRunnerService::class));
    }

    public function testEveryRecordedCallMovesIntoThePastAndOnlyStoredRowsAreWritten(): void
    {
        $conversation = $this->buildConversation();
        $conversation->id = 4711;
        $storedCall = $this->buildIdleRecordingMessage(11, 1_800_000_000);
        $transientCall = $this->buildIdleRecordingMessage(null, 1_800_000_600);
        /** @var AgentEvalMessageRecordingPartialWrites $ownerMessage */
        $ownerMessage = (new ReflectionClass(AgentEvalMessageRecordingPartialWrites::class))->newInstanceWithoutConstructor();
        $ownerMessage->id = 12;
        // add() takes its elements by reference: the typed handles above stay for the assertions
        $storedCallElement = $storedCall;
        $transientCallElement = $transientCall;
        $ownerMessageElement = $ownerMessage;
        $conversation->messages->add($storedCallElement, $transientCallElement, $ownerMessageElement);

        (new AgentEvalRunnerService())->simulateOwnerIdleBeforeNextTurn($conversation, 45);

        self::assertSame(1_800_000_000 - 45 * 60, $storedCall->requestSnapshot->sentAt->getTimestamp());
        self::assertSame(1_800_000_600 - 45 * 60, $transientCall->requestSnapshot->sentAt->getTimestamp());
        self::assertSame([['requestSnapshot']], $storedCall->partialWrites);
        self::assertSame([], $transientCall->partialWrites, 'a row without an id is not written');
        self::assertSame([], $ownerMessage->partialWrites, 'a message without a snapshot stays untouched');
    }

    public function testNoIdleChangesNothing(): void
    {
        $conversation = $this->buildConversation();
        $conversation->id = 4711;
        $storedCall = $this->buildIdleRecordingMessage(11, 1_800_000_000);
        $storedCallElement = $storedCall;
        $conversation->messages->add($storedCallElement);

        (new AgentEvalRunnerService())->simulateOwnerIdleBeforeNextTurn($conversation, 0);

        self::assertSame(1_800_000_000, $storedCall->requestSnapshot->sentAt->getTimestamp());
        self::assertSame([], $storedCall->partialWrites);
    }

    public function testAStoredConversationWritesTheRunIdentityFieldsTheCaseSet(): void
    {
        /** @var AgentEvalConversationRecordingPartialWrites $conversation */
        $conversation = $this->buildConversation(AgentEvalConversationRecordingPartialWrites::class);
        $conversation->id = 4711;
        $conversation->purposeName = 'Schedule.Run';
        $conversation->reportChannel = AIConversationSchedule::REPORT_CHANNEL_EMAIL;
        $conversation->initiatorType = AIConversation::INITIATOR_TYPE_ADMIN_TASK;
        $runSettings = new RunSettings();
        $runSettings->maxStepsPerTurn = 25;
        $conversation->runSettings = $runSettings;

        $this->invokePersistRunIdentityIfPersisted($conversation);

        self::assertSame([['purposeName', 'reportChannel', 'initiatorType', 'runSettings']], $conversation->partialWrites);
    }

    public function testATransientConversationAndUnsetFieldsWriteNothingExtra(): void
    {
        /** @var AgentEvalConversationRecordingPartialWrites $transientConversation */
        $transientConversation = $this->buildConversation(AgentEvalConversationRecordingPartialWrites::class);
        $transientConversation->reportChannel = AIConversationSchedule::REPORT_CHANNEL_EMAIL;
        $this->invokePersistRunIdentityIfPersisted($transientConversation);
        self::assertSame([], $transientConversation->partialWrites);

        /** @var AgentEvalConversationRecordingPartialWrites $chatConversation */
        $chatConversation = $this->buildConversation(AgentEvalConversationRecordingPartialWrites::class);
        $chatConversation->id = 4712;
        $chatConversation->runSettings = new RunSettings();
        $this->invokePersistRunIdentityIfPersisted($chatConversation);
        self::assertSame([['runSettings']], $chatConversation->partialWrites, 'a chat case has no purpose, channel or initiator to write');
    }

    protected function invokePersistRunIdentityIfPersisted(AIConversation $conversation): void
    {
        $persistRunIdentityIfPersisted = (new ReflectionClass(AgentEvalRunnerService::class))->getMethod('persistRunIdentityIfPersisted');
        $persistRunIdentityIfPersisted->invoke(new AgentEvalRunnerService(), $conversation);
    }

    public function testTheCaseToolBlockGuardsTheProcessAndRidesOnTheRunSettings(): void
    {
        $this->hooksDouble->externalWriteToolNames = ['publishEntry', 'deleteEntry'];
        $agentEvalCase = AgentEvalCase::fromArray([
            'blockedTools' => ['rebuildSite'],
            'blockedToolSimulatedErrors' => ['rebuildSite' => 'The site service is unavailable.'],
            'allowExternalWrites' => ['deleteEntry'],
        ]);
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunOptions->everyWriteToolBlocked = true;
        $agentEvalRunnerService = new AgentEvalRunnerService();

        $agentEvalRunnerService->applyToolBlockOfCase($agentEvalCase, $agentEvalRunOptions);
        $runSettings = $agentEvalRunnerService->buildEvalRunSettings($agentEvalRunOptions);

        self::assertSame(['rebuildSite', 'publishEntry'], MCPToolExecutorService::$blockedToolNames);
        self::assertSame(['rebuildSite' => 'The site service is unavailable.'], MCPToolExecutorService::$blockedToolSimulatedErrors);
        self::assertTrue(MCPToolExecutorService::$everyWriteToolBlocked);
        self::assertTrue($runSettings->evalRun);
        self::assertSame(['rebuildSite', 'publishEntry'], $runSettings->evalBlockedToolNames);
        self::assertSame(['rebuildSite' => 'The site service is unavailable.'], $runSettings->evalBlockedToolSimulatedErrors);
        self::assertTrue($runSettings->evalEveryWriteToolBlocked);
        self::assertSame(['deleteEntry'], $runSettings->evalAllowedExternalWriteToolNames, 'the outward call reads the opt-in from the run');
        self::assertTrue($runSettings->allowsEvalExternalWriteOfTool('deleteEntry'));
        self::assertFalse($runSettings->allowsEvalExternalWriteOfTool('publishEntry'));

        $agentEvalRunnerService->liftToolBlockOfCase($agentEvalRunOptions);
        self::assertSame([], $agentEvalRunOptions->allowedExternalWriteToolNames);
        self::assertSame([], MCPToolExecutorService::$blockedToolNames);
        self::assertSame([], MCPToolExecutorService::$blockedToolSimulatedErrors);
        self::assertTrue(MCPToolExecutorService::$everyWriteToolBlocked, 'the read-only switch is a setting of the whole run');
    }

    public function testTheLiftClearsTheBlockFromTheOptionsSoALaterConversationDoesNotCarryIt(): void
    {
        $agentEvalCase = AgentEvalCase::fromArray([
            'blockedTools' => ['rebuildSite'],
            'blockedToolSimulatedErrors' => ['rebuildSite' => 'The site service is unavailable.'],
        ]);
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunOptions->everyWriteToolBlocked = true;
        $agentEvalRunnerService = new AgentEvalRunnerService();
        $agentEvalRunnerService->applyToolBlockOfCase($agentEvalCase, $agentEvalRunOptions);

        $agentEvalRunnerService->liftToolBlockOfCase($agentEvalRunOptions);
        $runSettingsAfterTheLift = $agentEvalRunnerService->buildEvalRunSettings($agentEvalRunOptions);

        self::assertSame([], $agentEvalRunOptions->blockedToolNames);
        self::assertSame([], $agentEvalRunOptions->blockedToolSimulatedErrors);
        self::assertNull($runSettingsAfterTheLift->evalBlockedToolNames);
        self::assertNull($runSettingsAfterTheLift->evalBlockedToolSimulatedErrors);
        self::assertTrue($runSettingsAfterTheLift->evalEveryWriteToolBlocked, 'the read-only switch stays');
    }

    public function testTheRunSettingsCarryTheArmsOfTheOptions(): void
    {
        $agentEvalArms = AgentEvalArms::newInstance();
        $agentEvalArms->planDynamicsArm = AgentEvalArms::PLAN_DYNAMICS_ARM_GUIDE;
        $agentEvalArms->fixedReasoningEffort = 'low';

        $runSettings = (new AgentEvalRunnerService())->buildEvalRunSettings(AgentEvalRunOptions::forArms($agentEvalArms));

        self::assertTrue($runSettings->planDynamicsAskDecisionModel);
        self::assertTrue($runSettings->planDynamicsModelReceivesVerdict);
        self::assertSame('low', $runSettings->fixedReasoningEffort);
        self::assertNull($runSettings->evalBlockedToolNames, 'a run without a block leaves the row untouched');
    }

    public function testAHarnessCallLiftsTheCaseBlockOnlyWhenAskedAndPutsItBack(): void
    {
        MCPToolExecutorService::$blockedToolNames = ['restoreEntry'];
        MCPToolExecutorService::$blockedToolSimulatedErrors = ['restoreEntry' => 'Simulated.'];
        MCPToolExecutorService::$everyWriteToolBlocked = true;
        $provenance = AgentToolCallProvenance::forEvalHarness($this->buildStoredAgentSpace(17));
        $liftedCall = AgentEvalHarnessToolCall::forTool(AgentEvalHarnessToolCall::STEP_WRITE, 'restoreEntry', ['entryId' => 3, 'spaceKey' => 'case']);
        $unliftedCall = AgentEvalHarnessToolCall::forTool(AgentEvalHarnessToolCall::STEP_STATE_READ, 'getEntry', ['entryId' => 3], true);
        $this->executorDouble->scriptResult('restoreEntry', '{"restored":true}');
        $this->executorDouble->scriptResult('getEntry', 'refused', true);
        $agentEvalRunnerService = new AgentEvalRunnerService();

        $agentEvalRunnerService->executeHarnessToolCall($liftedCall, ['TestPackage'], $provenance, ['spaceKey' => 'filled'], true);
        $agentEvalRunnerService->executeHarnessToolCall($unliftedCall, ['TestPackage'], $provenance, ['spaceKey' => 'filled'], false);

        [$liftedExecution, $unliftedExecution] = $this->executorDouble->executedCalls;
        self::assertSame([], $liftedExecution['blockedToolNames']);
        self::assertSame([], $liftedExecution['blockedToolSimulatedErrors']);
        self::assertTrue($liftedExecution['everyWriteToolBlocked'], 'the read-only switch is never lifted');
        self::assertSame(['spaceKey' => 'filled', 'entryId' => 3], $liftedExecution['arguments'], 'the platform\'s argument wins over the case');
        self::assertSame($provenance, $liftedExecution['provenance']);
        self::assertSame(['restoreEntry'], $unliftedExecution['blockedToolNames']);
        self::assertSame(['spaceKey' => 'filled', 'outputFormat' => 'structured', 'entryId' => 3], $unliftedExecution['arguments']);
        self::assertSame(['restoreEntry'], MCPToolExecutorService::$blockedToolNames, 'the block is back after the lifted call');
        self::assertSame(['restoreEntry' => 'Simulated.'], MCPToolExecutorService::$blockedToolSimulatedErrors);
        self::assertSame('{"restored":true}', $liftedCall->getResultContent());
        self::assertTrue($unliftedCall->resultIsError);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildRestoreCaseFields(): array
    {
        return [
            'id' => 'entry.edit',
            'prompt' => 'Change the entry title.',
            'blockedTools' => ['restoreEntry'],
            'restore' => [
                'setup' => [
                    ['tool' => 'createEntry', 'args' => ['title' => 'Seed A'], 'undo' => ['tool' => 'deleteEntry', 'argsFromResult' => ['entryId' => ['path' => 'entry.id']]]],
                    ['tool' => 'createEntry', 'args' => ['title' => 'Seed B'], 'undo' => ['tool' => 'deleteEntry', 'argsFromResult' => ['entryId' => ['path' => 'entry.id']]]],
                ],
                'readTool' => 'getEntry',
                'readArgs' => ['entryId' => 9],
                'capture' => ['entryId' => 'entry.id', 'title' => 'entry.title'],
                'writeTool' => 'restoreEntry',
                'after' => ['tool' => 'rebuildSite'],
            ],
        ];
    }

    protected function scriptRestoreCaseResults(): void
    {
        $this->executorDouble->scriptResult('createEntry', '{"structuredContent":{"entry":{"id":101}}}');
        $this->executorDouble->scriptResult('createEntry', '{"structuredContent":{"entry":{"id":102}}}');
        $this->executorDouble->scriptResult('getEntry', '{"structuredContent":{"entry":{"id":9,"title":"Before"}}}');
        $this->executorDouble->scriptResult('deleteEntry', '{"structuredContent":{"deleted":true}}');
        $this->executorDouble->scriptResult('deleteEntry', '{"structuredContent":{"deleted":false}}');
    }

    public function testARestoreCasePreparesCapturesRunsTheAgentAndRestoresInOrder(): void
    {
        $this->scriptRestoreCaseResults();
        $this->hooksDouble->harnessToolCallArguments = ['spaceKey' => 17];
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());

        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'restoreEntry', 'rebuildSite', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertSame(['Change the entry title.'], $agentEvalRunnerService->agentRuns);
        self::assertSame([['restoreEntry']], $agentEvalRunnerService->blockedToolNamesPerAgentRun, 'the case block guards the agent run');
        foreach ($this->executorDouble->executedCalls as $executedCall) {
            self::assertSame([], $executedCall['blockedToolNames'], 'the restore calls run with the block lifted: ' . $executedCall['toolName']);
            self::assertSame(17, $executedCall['arguments']['spaceKey']);
        }
        self::assertSame(['spaceKey' => 17, 'entryId' => 9, 'title' => 'Before'], $this->executorDouble->executedCalls[3]['arguments'], 'the revert writes the captured values');
        self::assertSame(['spaceKey' => 17, 'outputFormat' => 'structured', 'entryId' => 102], $this->executorDouble->executedCalls[5]['arguments'], 'the last created is removed first');
        self::assertSame(101, $this->executorDouble->executedCalls[6]['arguments']['entryId']);
        self::assertSame([
            'restore setup createEntry: {"structuredContent":{"entry":{"id":101}}}',
            'restore setup createEntry: {"structuredContent":{"entry":{"id":102}}}',
            'restore capture getEntry: {"entryId":9,"title":"Before"}',
            'restore write restoreEntry: {}',
            'restore after rebuildSite: {}',
            'restore undo deleteEntry: {"structuredContent":{"deleted":true}}',
            'restore undo deleteEntry: [ERROR] {"structuredContent":{"deleted":false}}',
            'restore release: nothing held',
        ], $this->progressLinesRecorder->progressLines);
        self::assertSame(
            ['findOrStoreAgentSpaceForHarnessToolCalls', 'getHarnessToolCallArguments', 'getExternalWriteToolNames', 'getExternalWriteToolNames', 'releaseHostHoldsAfterHarnessCalls'],
            $this->hooksDouble->hookCalls,
            'the space is stored once before the first harness call; the block is resolved for the case and for its agent run'
        );
        $harnessProvenance = $this->executorDouble->executedCalls[0]['provenance'];
        self::assertInstanceOf(AgentToolCallProvenance::class, $harnessProvenance);
        self::assertTrue($harnessProvenance->isEvalHarnessCall);
        self::assertSame(17, $harnessProvenance->agentSpaceId);
        self::assertSame([], MCPToolExecutorService::$blockedToolNames, 'the case block is lifted after the case');
        self::assertSame(5, AuthService::instance()->getAccount()?->id, 'the run works in the name of the scope\'s owner');
    }

    public function testAFailedPreparationStepEndsTheCaseBeforeTheAgentAndRemovesWhatWasCreated(): void
    {
        $this->executorDouble->scriptResult('createEntry', '{"structuredContent":{"entry":{"id":101}}}');
        $this->executorDouble->scriptResult('createEntry', '{"content":[{"text":"quota used up"}]}', true);
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        try {
            $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());
            self::fail('a failed preparation step must end the case');
        } catch (AgentEvalPreconditionNotEstablishedException $preconditionNotEstablished) {
            self::assertSame("the preparation step 'createEntry' of the case failed, the agent was not run: quota used up", $preconditionNotEstablished->getMessage());
        }
        self::assertSame([], $agentEvalRunnerService->agentRuns);
        self::assertSame(['createEntry', 'createEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertSame(101, $this->executorDouble->executedCalls[2]['arguments']['entryId']);
        self::assertNotContains('releaseHostHoldsAfterHarnessCalls', $this->hooksDouble->hookCalls, 'nothing ran after the preparation');
        self::assertSame([], MCPToolExecutorService::$blockedToolNames);
    }

    public function testAFailedRevertStillRemovesWhatThePreparationCreated(): void
    {
        $this->scriptRestoreCaseResults();
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        $agentEvalRestoreBracket = $this->invokeOpenRestoreBracket($agentEvalRunnerService, AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $agentEvalRunOptions);
        $this->executorDouble->failingToolName = 'restoreEntry';

        try {
            $this->invokeCloseRestoreBracket($agentEvalRunnerService, $agentEvalRestoreBracket, $agentEvalRunOptions);
            self::fail('the failed revert must reach the caller');
        } catch (RuntimeException $revertFailure) {
            self::assertSame('executor unreachable', $revertFailure->getMessage());
        }
        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'restoreEntry', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames(), 'the removals run after the failed revert');
    }

    public function testAMarkdownRenderedPreparationResultFeedsItsUndoThroughTheStoredIds(): void
    {
        $this->executorDouble->scriptResult('createEntry', '{"content":[{"type":"text","text":"Created entry #101."}],"resultIdentifiers":{"entry":{"id":101}}}');
        $this->executorDouble->scriptResult('createEntry', '{"content":[{"type":"text","text":"Created entry #102."}],"resultIdentifiers":{"entry":{"id":102}}}');
        $this->executorDouble->scriptResult('getEntry', '{"structuredContent":{"entry":{"id":9,"title":"Before"}}}');
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());

        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'restoreEntry', 'rebuildSite', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertSame(102, $this->executorDouble->executedCalls[5]['arguments']['entryId']);
        self::assertSame(101, $this->executorDouble->executedCalls[6]['arguments']['entryId']);
    }

    public function testAnUndoThatCannotReadItsIdIsReportedAndTheOthersStillRun(): void
    {
        $this->executorDouble->scriptResult('createEntry', '{"structuredContent":{"entry":{"id":101}}}');
        $this->executorDouble->scriptResult('createEntry', '{"content":[{"type":"text","text":"Created."}]}');
        $this->executorDouble->scriptResult('getEntry', '{"structuredContent":{"entry":{"id":9,"title":"Before"}}}');
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());

        self::assertContains(
            'restore undo deleteEntry: [ERROR] not run: entryId could not be read from the result of createEntry (argsFromResult); what that step created stays',
            $this->progressLinesRecorder->progressLines
        );
        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'restoreEntry', 'rebuildSite', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertSame(101, $this->executorDouble->executedCalls[5]['arguments']['entryId']);
    }

    public function testAPreparationStepWithoutItsExpectedTextStillRemovesWhatItCreated(): void
    {
        $this->executorDouble->scriptResult('createEntry', '{"structuredContent":{"entry":{"id":101}}}');
        $caseFields = $this->buildRestoreCaseFields();
        $caseFields['restore']['setup'] = [
            ['tool' => 'createEntry', 'args' => ['title' => 'Seed A'], 'resultContains' => ['Seed A'], 'undo' => ['tool' => 'deleteEntry', 'argsFromResult' => ['entryId' => ['path' => 'entry.id']]]],
        ];
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        try {
            $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($caseFields), $this->buildOptions());
            self::fail('a step without its expected text ends the case');
        } catch (AgentEvalPreconditionNotEstablishedException) {
        }
        self::assertSame(['createEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertSame(101, $this->executorDouble->executedCalls[1]['arguments']['entryId']);
    }

    public function testAWriteCaseIsSkippedBeforeAnyWriteWhereTheSettingIsFalse(): void
    {
        Config::overrideSettingForTest(AgentEvalRunnerService::ALLOW_WRITE_CASES_SETTING, false);
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        try {
            $agentEvalRunnerService->runCase($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());
            self::fail('a write case must be refused where write cases are not allowed');
        } catch (AgentEvalPreconditionNotEstablishedException $writeCasesNotAllowed) {
            $agentEvalNotApplicableReason = $writeCasesNotAllowed->buildNotApplicableReason();
            self::assertSame(AgentEvalNotApplicableReason::REASON_WRITE_CASES_NOT_ALLOWED, $agentEvalNotApplicableReason->getReason());
            self::assertTrue($agentEvalNotApplicableReason->isSkipped());
            self::assertSame('skipped: write cases not allowed here — the setting AI.evalSuite.allowWriteCases is false', $agentEvalNotApplicableReason->getDetail());
        }
        self::assertSame([], $this->executorDouble->getExecutedToolNames(), 'no preparation step ran');
        self::assertSame([], $agentEvalRunnerService->agentRuns);
        self::assertSame(0, $this->hooksDouble->writeCasesRefusalChecks, 'the host is asked only when the setting allows');
    }

    public function testTheHostVetoesWriteCasesAndAVetoThatThrowsRefusesToo(): void
    {
        $this->hooksDouble->writeCasesRefusalReason = 'database app_prod is not an evaluation database';
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        try {
            $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());
            self::fail('the host veto must refuse the case');
        } catch (AgentEvalPreconditionNotEstablishedException $vetoed) {
            self::assertSame('skipped: write cases not allowed here — database app_prod is not an evaluation database', $vetoed->buildNotApplicableReason()->getDetail());
        }

        $this->hooksDouble->writeCasesRefusalReason = null;
        $this->hooksDouble->writeCasesRefusalErrorMessage = 'database unknown';
        try {
            $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());
            self::fail('a veto that throws must refuse the case');
        } catch (AgentEvalPreconditionNotEstablishedException $vetoFailed) {
            self::assertStringContainsString('the host check of write cases failed (RuntimeException): database unknown', $vetoFailed->getMessage());
        }
        self::assertSame([], $this->executorDouble->getExecutedToolNames());
    }

    public function testAReadCaseRunsWhereWriteCasesAreNotAllowed(): void
    {
        Config::overrideSettingForTest(AgentEvalRunnerService::ALLOW_WRITE_CASES_SETTING, false);
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunOptions->everyWriteToolBlocked = true;
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        $agentEvalRunnerService->runCase($this->buildScope(), AgentEvalCase::fromArray(['id' => 'entry.read', 'prompt' => 'Show the entry.']), $agentEvalRunOptions);

        self::assertSame(['Show the entry.'], $agentEvalRunnerService->agentRuns);
        self::assertFalse($agentEvalRunnerService->doesRunOfCaseWrite(AgentEvalCase::fromArray(['id' => 'entry.read', 'prompt' => 'Show the entry.']), $agentEvalRunOptions));
    }

    public function testWithoutTheSettingWriteCasesAreRefusedOnAProductionStageOnly(): void
    {
        Config::overrideSettingForTest(AgentEvalRunnerService::ALLOW_WRITE_CASES_SETTING, null);
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        try {
            foreach (['prod' => false, 'Production' => false, 'LIVE' => false, 'dev' => true, 'staging' => true, null => true] as $stage => $allowsWriteCases) {
                Config::setStage($stage === '' ? null : (string)$stage);
                self::assertSame($allowsWriteCases, $agentEvalRunnerService->findReasonToRefuseWriteCases($this->buildScope()) === null, 'stage ' . ($stage === '' ? 'unset' : $stage));
            }
            Config::setStage('prod');
            self::assertSame(
                'APP_STAGE prod is a production stage and AI.evalSuite.allowWriteCases is not set to true',
                $agentEvalRunnerService->findReasonToRefuseWriteCases($this->buildScope())
            );
            Config::overrideSettingForTest(AgentEvalRunnerService::ALLOW_WRITE_CASES_SETTING, true);
            self::assertNull($agentEvalRunnerService->findReasonToRefuseWriteCases($this->buildScope()), 'an explicit true allows on production too');
        } finally {
            Config::resetStage();
        }
    }

    public function testAWriteCaseOnAProductionStageIsSkippedBeforeAnyWrite(): void
    {
        Config::overrideSettingForTest(AgentEvalRunnerService::ALLOW_WRITE_CASES_SETTING, null);
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        Config::setStage('prod');
        try {
            $agentEvalRunnerService->runCase($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());
            self::fail('a write case must be refused on a production stage');
        } catch (AgentEvalPreconditionNotEstablishedException $writeCasesNotAllowed) {
            self::assertTrue($writeCasesNotAllowed->isWriteCasesNotAllowed());
        } finally {
            Config::resetStage();
        }
        self::assertSame([], $this->executorDouble->getExecutedToolNames());
    }

    public function testACaptureThatLeavesAnIdUnreadEndsTheCase(): void
    {
        $this->executorDouble->scriptResult('createEntry', '{"structuredContent":{"entry":{"id":101}}}');
        $this->executorDouble->scriptResult('createEntry', '{"structuredContent":{"entry":{"id":102}}}');
        $this->executorDouble->scriptResult('getEntry', '{"structuredContent":{"entry":{"title":"Before"}}}');
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        try {
            $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());
            self::fail('a capture without the id must end the case');
        } catch (RuntimeException $captureFailure) {
            self::assertSame("The capture read 'getEntry' found no entryId, the case was not run.", $captureFailure->getMessage());
        }
        self::assertSame([], $agentEvalRunnerService->agentRuns);
        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertStringStartsWith('restore capture getEntry: [ERROR] no value for entryId — ', $this->progressLinesRecorder->progressLines[2]);
    }

    public function testAnAgentRunThatThrowsIsRestoredAllTheSame(): void
    {
        $this->scriptRestoreCaseResults();
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        $agentEvalRunnerService->agentRunErrorMessage = 'model unavailable';

        try {
            $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $this->buildOptions());
            self::fail('the agent run error must reach the caller');
        } catch (RuntimeException $agentRunError) {
            self::assertSame('model unavailable', $agentRunError->getMessage());
        }
        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'restoreEntry', 'rebuildSite', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertContains('releaseHostHoldsAfterHarnessCalls', $this->hooksDouble->hookCalls);
        self::assertSame([], MCPToolExecutorService::$blockedToolNames);
    }

    protected function invokeOpenRestoreBracket(AgentEvalRunnerService $agentEvalRunnerService, AgentEvalCase $agentEvalCase, AgentEvalRunOptions $agentEvalRunOptions): AgentEvalRestoreBracket
    {
        $openRestoreBracket = (new ReflectionClass(AgentEvalRunnerService::class))->getMethod('openRestoreBracket');
        /** @var AgentEvalRestoreBracket $agentEvalRestoreBracket */
        $agentEvalRestoreBracket = $openRestoreBracket->invoke($agentEvalRunnerService, $this->buildScope(), $agentEvalCase, $agentEvalRunOptions);
        return $agentEvalRestoreBracket;
    }

    protected function invokeCloseRestoreBracket(AgentEvalRunnerService $agentEvalRunnerService, AgentEvalRestoreBracket $agentEvalRestoreBracket, AgentEvalRunOptions $agentEvalRunOptions): void
    {
        $closeRestoreBracket = (new ReflectionClass(AgentEvalRunnerService::class))->getMethod('closeRestoreBracket');
        $closeRestoreBracket->invoke($agentEvalRunnerService, $agentEvalRestoreBracket, $this->buildScope(), $agentEvalRunOptions);
    }

    public function testAnOpenedBracketHoldsWhatTheCloseNeedsAndKeepsTheCaseBlockUntilItCloses(): void
    {
        $this->scriptRestoreCaseResults();
        $this->hooksDouble->harnessToolCallArguments = ['spaceKey' => 17];
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        $agentEvalRestoreBracket = $this->invokeOpenRestoreBracket($agentEvalRunnerService, AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $agentEvalRunOptions);

        self::assertSame(['createEntry', 'createEntry', 'getEntry'], $this->executorDouble->getExecutedToolNames(), 'opening prepares and captures, nothing more');
        self::assertSame(['entryId' => 9, 'title' => 'Before'], $agentEvalRestoreBracket->capturedValues);
        self::assertSame(2, $agentEvalRestoreBracket->undoCalls->count());
        self::assertSame([MCPToolExecutorService::class], $agentEvalRestoreBracket->packageClasses);
        self::assertSame(['spaceKey' => 17], $agentEvalRestoreBracket->argumentsFilledByThePlatform);
        self::assertSame(17, $agentEvalRestoreBracket->harnessToolCallProvenance->agentSpaceId);
        self::assertInstanceOf(DateTime::class, $agentEvalRestoreBracket->harnessCallsStartedAt);
        self::assertSame(['restoreEntry'], MCPToolExecutorService::$blockedToolNames, 'the case block guards whatever runs inside the bracket');
        self::assertSame(5, AuthService::instance()->getAccount()?->id);

        $this->invokeCloseRestoreBracket($agentEvalRunnerService, $agentEvalRestoreBracket, $agentEvalRunOptions);

        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'restoreEntry', 'rebuildSite', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertSame(['spaceKey' => 17, 'entryId' => 9, 'title' => 'Before'], $this->executorDouble->executedCalls[3]['arguments']);
        self::assertSame(102, $this->executorDouble->executedCalls[5]['arguments']['entryId'], 'the last created is removed first');
        self::assertSame('restore release: nothing held', $this->progressLinesRecorder->progressLines[7]);
        self::assertSame([], MCPToolExecutorService::$blockedToolNames, 'closing lifts the case block');
        self::assertSame([], $agentEvalRunOptions->blockedToolNames);
    }

    public function testAFailedOpeningLiftsTheCaseBlockItApplied(): void
    {
        $this->executorDouble->scriptResult('createEntry', '{"content":[{"text":"quota used up"}]}', true);
        $agentEvalRunOptions = $this->buildOptions();

        try {
            $this->invokeOpenRestoreBracket($this->buildRunnerWithoutAgentRun(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $agentEvalRunOptions);
            self::fail('a failed preparation step must end the case');
        } catch (AgentEvalPreconditionNotEstablishedException) {
        }
        self::assertSame([], MCPToolExecutorService::$blockedToolNames);
        self::assertSame([], $agentEvalRunOptions->blockedToolNames);
        self::assertNotContains('releaseHostHoldsAfterHarnessCalls', $this->hooksDouble->hookCalls);
    }

    public function testAFailedRestoreCallStillLiftsTheCaseBlockWhenTheBracketCloses(): void
    {
        $this->scriptRestoreCaseResults();
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        $agentEvalRestoreBracket = $this->invokeOpenRestoreBracket($agentEvalRunnerService, AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $agentEvalRunOptions);
        $this->executorDouble->failingToolName = 'restoreEntry';

        try {
            $this->invokeCloseRestoreBracket($agentEvalRunnerService, $agentEvalRestoreBracket, $agentEvalRunOptions);
            self::fail('the failed restore call must reach the caller');
        } catch (RuntimeException $restoreFailure) {
            self::assertSame('executor unreachable', $restoreFailure->getMessage());
        }
        self::assertSame([], MCPToolExecutorService::$blockedToolNames, 'the block is lifted all the same');
        self::assertNotContains('releaseHostHoldsAfterHarnessCalls', $this->hooksDouble->hookCalls, 'the release follows the restore, as before the split');
    }

    public function testADriftedSourceSkipsTheCaseBeforeItsRestoreAndTheAgent(): void
    {
        $this->executorDouble->scriptResult('checkSourceDrift', '{"structuredContent":{"drifted":true,"detail":"17 pictures expected, 21 found"}}');
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        $caseFields = $this->buildRestoreCaseFields() + ['drift' => ['tool' => 'checkSourceDrift', 'args' => ['url' => 'https://example.com/']]];

        try {
            $agentEvalRunnerService->runCase($this->buildScope(), AgentEvalCase::fromArray($caseFields), $this->buildOptions());
            self::fail('a drifted source must end the case');
        } catch (AgentEvalPreconditionNotEstablishedException $preconditionNotEstablished) {
            self::assertSame(AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED, $preconditionNotEstablished->buildNotApplicableReason()->getReason());
        }
        self::assertSame(['checkSourceDrift'], $this->executorDouble->getExecutedToolNames(), 'no preparation step after a drifted source');
        self::assertSame([], $agentEvalRunnerService->agentRuns);
        self::assertSame('structured', $this->executorDouble->executedCalls[0]['arguments']['outputFormat']);
        self::assertTrue($this->executorDouble->executedCalls[0]['provenance']->isEvalHarnessCall);
        self::assertSame([], MCPToolExecutorService::$blockedToolNames, 'no case block is left behind');
    }

    public function testASourceThatHoldsIsCheckedOnceAndTheRestoreCaseRunsOn(): void
    {
        $this->executorDouble->scriptResult('checkSourceDrift', '{"structuredContent":{"drifted":false,"detail":"as measured"}}');
        $this->scriptRestoreCaseResults();
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        $caseFields = $this->buildRestoreCaseFields() + ['drift' => ['tool' => 'checkSourceDrift']];

        $agentEvalRunnerService->runCase($this->buildScope(), AgentEvalCase::fromArray($caseFields), $this->buildOptions());

        self::assertSame(['checkSourceDrift', 'createEntry', 'createEntry', 'getEntry', 'restoreEntry', 'rebuildSite', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames(), 'runWithRestore calls back in without a second check');
        self::assertSame(['Change the entry title.'], $agentEvalRunnerService->agentRuns);
        self::assertSame('restore drift checkSourceDrift: {"structuredContent":{"drifted":false,"detail":"as measured"}}', $this->progressLinesRecorder->progressLines[0]);
    }

    public function testTheHarnessReachesTheModulesHarnessOnlyPackagesOnce(): void
    {
        $agentEvalHarnessPackagesServiceDouble = new AgentEvalHarnessPackagesServiceDouble();
        $agentEvalHarnessPackagesServiceDouble->harnessPackageClasses = [AgentEvalHarnessPackagesServiceDouble::class, MCPToolExecutorService::class];
        $this->replaceService(AgentEvalHarnessPackagesService::class, $agentEvalHarnessPackagesServiceDouble);

        self::assertSame([MCPToolExecutorService::class, AgentEvalHarnessPackagesServiceDouble::class], $this->buildRunnerWithoutAgentRun()->getHarnessPackageClasses());
    }

    public function testWithoutAHarnessPackagesProviderTheHarnessReachesEverySkillsPackagesOnly(): void
    {
        $this->replaceService(AgentEvalHarnessPackagesService::class, new AgentEvalHarnessPackagesService());
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        $packageClassesOfEverySkill = new ReflectionMethod($agentEvalRunnerService, 'getPackageClassesOfEverySkill');

        self::assertSame($packageClassesOfEverySkill->invoke($agentEvalRunnerService), $agentEvalRunnerService->getHarnessPackageClasses());
    }

    public function testRunCasePicksTheRestoreOrchestrationOnlyForACaseWithARestoreBlock(): void
    {
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        $agentEvalRunnerService->runCase($this->buildScope(), AgentEvalCase::fromArray(['prompt' => 'Read the entries.']), $this->buildOptions());

        self::assertSame(['Read the entries.'], $agentEvalRunnerService->agentRuns);
        self::assertSame([], $this->executorDouble->executedCalls);
        self::assertNotContains('findOrStoreAgentSpaceForHarnessToolCalls', $this->hooksDouble->hookCalls, 'a case without harness calls stores no agent space');
    }

    public function testARecordReferenceIsResolvedOnceByTheHostAndKeepsANumberWhereItIsTheWholeString(): void
    {
        $this->hooksDouble->recordReferenceValues = ['entry:Spring opening' => 41, 'site:Main' => 'main-site'];
        $agentEvalCase = AgentEvalCase::fromArray([
            'id' => 'entry.ref',
            'prompt' => 'Rename entry {{ref:entry:Spring opening}} on {{ref:site:Main}}.',
            'expect' => ['tool' => 'renameEntry', 'argsContain' => ['entryId' => '{{ref:entry: Spring opening }}']],
            'restore' => ['readTool' => 'getEntry', 'readArgs' => ['entryId' => '{{ref:entry:Spring opening}}']],
        ]);

        $resolvedCase = (new AgentEvalRunnerService())->resolveRecordReferencesOfCase($this->buildScope(), $agentEvalCase);

        self::assertSame('Rename entry 41 on main-site.', $resolvedCase->getPrompt());
        self::assertSame(['entryId' => 41], $resolvedCase->getExpect()['argsContain'], 'a whole-string token keeps the number');
        self::assertSame(41, $resolvedCase->getRestore()['readArgs']['entryId']);
        self::assertSame(['resolveRecordReference', 'resolveRecordReference'], $this->hooksDouble->hookCalls, 'one resolution per kind and name');

        $caseWithoutReference = AgentEvalCase::fromArray(['id' => 'plain', 'prompt' => 'No reference.']);
        self::assertSame($caseWithoutReference, (new AgentEvalRunnerService())->resolveRecordReferencesOfCase($this->buildScope(), $caseWithoutReference));
    }

    public function testARecordReferenceTheHostCannotResolveFailsTheCaseNamingTheReference(): void
    {
        $previousAccount = new Account();
        $previousAccount->id = 77;
        AuthService::instance()->setAccount($previousAccount);

        try {
            (new AgentEvalRunnerService())->resolveRecordReferencesOfCase($this->buildScope(), AgentEvalCase::fromArray(['prompt' => 'Open {{ref:entry:Gone}}.']));
            self::fail('an unresolved reference must throw');
        } catch (AgentEvalRecordReferenceNotResolvedException $recordReferenceNotResolved) {
            self::assertNotInstanceOf(AgentEvalPreconditionNotEstablishedException::class, $recordReferenceNotResolved, 'never a not-applicable case');
            self::assertSame(
                "record reference {{ref:entry:Gone}} does not resolve: no entry named 'Gone' in this scope (read as account 5)",
                $recordReferenceNotResolved->getMessage()
            );
        }
        self::assertSame(77, AuthService::instance()->getAccount()?->id, 'the account authenticated before is authenticated again after the failure');
    }

    public function testARecordReferenceIsResolvedInTheNameOfTheCasesAccountAndTheAccountBeforeIsBack(): void
    {
        $previousAccount = new Account();
        $previousAccount->id = 77;
        AuthService::instance()->setAccount($previousAccount);
        // the record is behind read rights: only the scope's owner (account 5) sees it
        $this->hooksDouble->rightsScopedRecordReferenceValues = ['5:entry:Private draft' => 93];

        $resolvedCase = (new AgentEvalRunnerService())->resolveRecordReferencesOfCase(
            $this->buildScope(),
            AgentEvalCase::fromArray(['prompt' => 'Open {{ref:entry:Private draft}}.', 'expect' => ['argsContain' => ['entryId' => '{{ref:entry:Private draft}}']]])
        );

        self::assertSame('Open 93.', $resolvedCase->getPrompt());
        self::assertSame(['entryId' => 93], $resolvedCase->getExpect()['argsContain']);
        self::assertSame([5], $this->hooksDouble->authenticatedAccountIdsDuringRecordReferenceResolution, 'resolved as the case\'s account');
        self::assertSame(77, AuthService::instance()->getAccount()?->id, 'the account authenticated before is authenticated again');
    }

    public function testTheStateCheckInsideARestoreBracketReadsBeforeTheRevertWriteWithTheHarnessPackages(): void
    {
        $this->scriptRestoreCaseResults();
        $this->executorDouble->scriptResult('getEntry', '{"structuredContent":{"entry":{"id":9,"title":"After"}}}');
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        $agentEvalRunnerService->conversationOfAgentRun = $this->buildConversation();
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunOptions->stateAfterRunCheckInsideRestore = AgentEvalStateAfterRunCheck::fromStateAfterRunBlock([
            'readTool' => 'getEntry',
            'args' => ['entryId' => 9],
            'fields' => ['entry.title' => ['equals' => 'Before']],
        ]);

        $agentEvalRunnerService->runWithRestore($this->buildScope(), AgentEvalCase::fromArray($this->buildRestoreCaseFields()), $agentEvalRunOptions);

        self::assertSame(['createEntry', 'createEntry', 'getEntry', 'getEntry', 'restoreEntry', 'rebuildSite', 'deleteEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames(), 'capture, agent, state read, then the revert write');
        self::assertSame([MCPToolExecutorService::class], $this->executorDouble->executedCalls[3]['packageClasses'], 'the harness packages: every skill\'s');
        self::assertNotNull($agentEvalRunOptions->stateAfterRunFailuresInsideRestore);
        self::assertCount(1, $agentEvalRunOptions->stateAfterRunFailuresInsideRestore, 'the read saw what the agent wrote, not the restored value');
        self::assertStringContainsString('After', $agentEvalRunOptions->stateAfterRunFailuresInsideRestore[0]);
        self::assertNull($agentEvalRunOptions->stateAfterRunCheckInsideRestore, 'the check is taken when it runs');
    }

    public function testTheStateCheckLiftsTheCaseBlockForItsReadAndCleanupAndAlwaysCleansUp(): void
    {
        MCPToolExecutorService::$blockedToolNames = ['getEntry', 'deleteEntry'];
        MCPToolExecutorService::$blockedToolSimulatedErrors = ['getEntry' => 'Simulated.'];
        $this->hooksDouble->harnessToolCallArguments = ['spaceKey' => 17];
        $this->executorDouble->scriptResult('getEntry', '{"structuredContent":{"entry":{"title":"A very long title"}}}');
        $this->executorDouble->scriptResult('deleteEntry', '{"structuredContent":{"deleted":true}}');
        $agentEvalStateAfterRunCheck = AgentEvalStateAfterRunCheck::fromStateAfterRunBlock([
            'readTool' => 'getEntry',
            'args' => ['entryId' => 7],
            'fields' => ['entry.title' => ['maxLength' => 5, 'matches' => 'title$', 'notMatches' => 'a/b']],
            'cleanup' => ['writeTool' => 'deleteEntry', 'args' => ['entryId' => 7]],
        ]);

        $failures = (new AgentEvalRunnerService())->evaluateStateAfterRun($this->buildConversation(), $this->buildScope(), $agentEvalStateAfterRunCheck, ['TestPackage'], $this->buildOptions());

        self::assertSame(['stateAfterRun[entry.title].maxLength(5) failed — value: "A very long title" (17 chars)'], $failures);
        self::assertSame(['getEntry', 'deleteEntry'], $this->executorDouble->getExecutedToolNames());
        self::assertSame(['spaceKey' => 17, 'outputFormat' => 'structured', 'entryId' => 7], $this->executorDouble->executedCalls[0]['arguments']);
        self::assertSame([], $this->executorDouble->executedCalls[0]['blockedToolNames'], 'the read runs with the case block lifted');
        self::assertSame([], $this->executorDouble->executedCalls[0]['blockedToolSimulatedErrors']);
        self::assertSame([], $this->executorDouble->executedCalls[1]['blockedToolNames'], 'the cleanup runs with the case block lifted');
        self::assertSame(['getEntry', 'deleteEntry'], MCPToolExecutorService::$blockedToolNames, 'the block is back after the check: the caller lifts it');
        self::assertSame(['getEntry' => 'Simulated.'], MCPToolExecutorService::$blockedToolSimulatedErrors);
        self::assertSame(['restore cleanup deleteEntry: {"structuredContent":{"deleted":true}}'], $this->progressLinesRecorder->progressLines);
    }

    public function testAnUnreadArgumentFailsTheStateCheckWithoutARead(): void
    {
        $agentEvalStateAfterRunCheck = AgentEvalStateAfterRunCheck::fromStateAfterRunBlock([
            'readTool' => 'getEntry',
            'argsFromToolResult' => ['entryId' => ['tool' => 'createEntry', 'regex' => '\\[#(\\d+)']],
            'cleanup' => ['writeTool' => 'deleteEntry', 'argsFromToolResult' => ['entryId' => ['tool' => 'createEntry', 'regex' => '\\[#(\\d+)']]],
        ]);

        $failures = (new AgentEvalRunnerService())->evaluateStateAfterRun($this->buildConversation(), $this->buildScope(), $agentEvalStateAfterRunCheck, ['TestPackage'], $this->buildOptions());

        self::assertSame(["stateAfterRun: could not resolve 'entryId' from the agent's tool results"], $failures);
        self::assertSame([], $this->executorDouble->executedCalls, 'no read, and no cleanup without a target');
        self::assertNotContains('findOrStoreAgentSpaceForHarnessToolCalls', $this->hooksDouble->hookCalls);
    }

    protected function buildMandate(int $mandateId, string $status, ?int $sourceConversationId, ?int $supersededByMandateId = null): AgentMandate
    {
        /** @var AgentMandate $agentMandate */
        $agentMandate = (new ReflectionClass(AgentMandate::class))->newInstanceWithoutConstructor();
        $agentMandate->id = $mandateId;
        $agentMandate->status = $status;
        $agentMandate->sourceConversationId = $sourceConversationId;
        $agentMandate->supersededByMandateId = $supersededByMandateId;
        $agentMandate->actionClass = 'replyToFeedback';
        $agentMandate->validUntil = null;
        return $agentMandate;
    }

    protected function buildSchedule(int $scheduleId, ?int $createdByConversationId): AIConversationSchedule
    {
        /** @var AIConversationSchedule $aIConversationSchedule */
        $aIConversationSchedule = (new ReflectionClass(AIConversationSchedule::class))->newInstanceWithoutConstructor();
        $aIConversationSchedule->id = $scheduleId;
        $aIConversationSchedule->createdByConversationId = $createdByConversationId;
        return $aIConversationSchedule;
    }

    public function testTheTeardownClosesWhatTheTreeCreatedAndReadsTheMandatesOnce(): void
    {
        $agentSpacesServiceDouble = new AgentSpacesServiceWithKnownSpacesDouble();
        $agentSpacesServiceDouble->agentSpacesById[17] = $this->buildStoredAgentSpace(17);
        $this->replaceService(AgentSpacesService::class, $agentSpacesServiceDouble);
        $schedulesServiceDouble = new AIConversationSchedulesServiceWithKnownSchedulesDouble();
        $schedulesServiceDouble->knownSchedules = [$this->buildSchedule(31, 900), $this->buildSchedule(32, 555), $this->buildSchedule(33, 902)];
        $this->replaceService(AIConversationSchedulesService::class, $schedulesServiceDouble);
        $mandatesServiceDouble = new AgentMandatesServiceWithKnownMandatesDouble();
        $mandatesServiceDouble->knownMandates = [
            $this->buildMandate(41, AgentMandate::STATUS_SUPERSEDED, 555, 42),
            $this->buildMandate(42, AgentMandate::STATUS_ACTIVE, 902),
            $this->buildMandate(43, AgentMandate::STATUS_ACTIVE, 555),
        ];
        $this->replaceService(AgentMandatesService::class, $mandatesServiceDouble);
        $this->hooksDouble->hostTeardownLines = ['entry 7 removed'];
        $conversation = $this->buildConversation();
        $conversation->id = 900;
        $conversation->accountId = 5;
        $conversation->agentSpaceId = 17;
        /** @var AIConversationMessage $childMessage */
        $childMessage = (new ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
        $childMessage->aiConversationId = 902;
        $conversation->messages->add($childMessage);
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunOptions->recordBuiltConversation($conversation);

        $closedLines = (new AgentEvalRunnerService())->tearDownResidueOfRun($agentEvalRunOptions);

        self::assertSame([31, 33], $schedulesServiceDouble->deletedScheduleIds);
        self::assertSame(1, $mandatesServiceDouble->mandateReads, 'the mandates are read once');
        self::assertSame([['id' => 42, 'status' => AgentMandate::STATUS_REVOKED], ['id' => 41, 'status' => AgentMandate::STATUS_ACTIVE]], $mandatesServiceDouble->mandateWrites);
        self::assertSame([[900, 902]], $this->hooksDouble->conversationIdsOfTreePerHostTeardown);
        self::assertSame([
            'schedule 31 deleted',
            'schedule 33 deleted',
            'mandate 42 replyToFeedback closed',
            'mandate 41 replyToFeedback active again',
            'entry 7 removed',
        ], $closedLines);
        self::assertSame([
            'restore teardown: schedule 31 deleted',
            'restore teardown: schedule 33 deleted',
            'restore teardown: mandate 42 replyToFeedback closed',
            'restore teardown: mandate 41 replyToFeedback active again',
            'restore teardown: entry 7 removed',
        ], $this->progressLinesRecorder->progressLines);
        self::assertSame([], (new AgentEvalRunnerService())->tearDownResidueOfRun($agentEvalRunOptions), 'the built conversation is torn down once');
    }

    public function testAFailedTeardownStepIsReportedAndTheNextOneRuns(): void
    {
        $agentSpacesServiceDouble = new AgentSpacesServiceWithKnownSpacesDouble();
        $agentSpacesServiceDouble->agentSpacesById[17] = $this->buildStoredAgentSpace(17);
        $this->replaceService(AgentSpacesService::class, $agentSpacesServiceDouble);
        $schedulesServiceDouble = new AIConversationSchedulesServiceWithKnownSchedulesDouble();
        $schedulesServiceDouble->readErrorMessage = 'schedules table unreachable';
        $this->replaceService(AIConversationSchedulesService::class, $schedulesServiceDouble);
        $mandatesServiceDouble = new AgentMandatesServiceWithKnownMandatesDouble();
        $this->replaceService(AgentMandatesService::class, $mandatesServiceDouble);
        $conversation = $this->buildConversation();
        $conversation->id = 900;
        $conversation->accountId = 5;
        $conversation->agentSpaceId = 17;

        $closedLines = (new AgentEvalRunnerService())->tearDownResidueOfConversation($conversation, $this->buildOptions());

        self::assertSame(['schedules: schedules table unreachable'], $closedLines);
        self::assertSame(['restore teardown: [ERROR] schedules: schedules table unreachable'], $this->progressLinesRecorder->progressLines);
        self::assertSame(1, $mandatesServiceDouble->mandateReads);
        self::assertContains('tearDownHostResidueOfConversation', $this->hooksDouble->hookCalls);
    }

    public function testATransientConversationLeavesNoMarkAndAnAccountLevelConversationReachesOnlyTheHostsTeardown(): void
    {
        $transientConversation = $this->buildConversation();
        $transientConversation->agentSpaceId = 17;
        $agentEvalRunnerService = new AgentEvalRunnerService();

        self::assertSame([], $agentEvalRunnerService->tearDownResidueOfConversation($transientConversation, $this->buildOptions()));
        self::assertSame(['restore teardown: skipped — a transient conversation leaves no mark on what it created'], $this->progressLinesRecorder->progressLines);
        self::assertNotContains('tearDownHostResidueOfConversation', $this->hooksDouble->hookCalls);

        $accountLevelConversation = $this->buildConversation();
        $accountLevelConversation->id = 901;
        self::assertSame([], $agentEvalRunnerService->tearDownResidueOfConversation($accountLevelConversation, $this->buildOptions()), 'no space: no schedules or mandates to close');
        self::assertSame(['tearDownHostResidueOfConversation'], array_values(array_intersect($this->hooksDouble->hookCalls, ['tearDownHostResidueOfConversation'])), 'the host\'s teardown runs for an account-level conversation');
    }

    public function testAFailedApplicabilityCheckLeavesTheCaseApplicableAndTheAccountAsItWas(): void
    {
        $previousAccount = new Account();
        $previousAccount->id = 77;
        AuthService::instance()->setAccount($previousAccount);
        $this->hooksDouble->ineligibleScopeErrorMessage = 'eligibility unreadable';

        $notApplicableReason = (new AgentEvalRunnerService())->findNotApplicableReasonForCase($this->buildScope(), AgentEvalCase::fromArray(['id' => 'c']), $this->buildOptions());

        self::assertNull($notApplicableReason);
        self::assertSame([5], $this->hooksDouble->authenticatedAccountIdsDuringEligibilityRead, 'the check reads in the name of the scope\'s owner');
        self::assertSame(77, AuthService::instance()->getAccount()?->id, 'the account authenticated before is authenticated again');
        self::assertSame(['applicability check failed (RuntimeException): eligibility unreadable'], $this->progressLinesRecorder->progressLines);
    }

    public function testAScopeThatCannotBeResolvedLeavesTheCaseApplicableAndIsReportedAsAFailedCheck(): void
    {
        $previousAccount = new Account();
        $previousAccount->id = 77;
        AuthService::instance()->setAccount($previousAccount);

        $notApplicableReason = (new AgentEvalRunnerService())->resolveScopeAndFindNotApplicableReasonForCase(AgentEvalCase::fromArray(['id' => 'c']), null, $this->buildOptions());

        self::assertNull($notApplicableReason);
        self::assertSame([], $this->hooksDouble->authenticatedAccountIdsDuringEligibilityRead, 'without a scope nothing is read');
        self::assertSame(77, AuthService::instance()->getAccount()?->id);
        self::assertSame(
            ["applicability check failed (" . AgentEvalScopeWithoutOwnedAgentSpaceException::class . "): The case 'c' names no agent space and the caller gave none."],
            $this->progressLinesRecorder->progressLines
        );
    }

    public function testAResolvedScopeIsCheckedLikeAScopeTheCallerHolds(): void
    {
        $agentSpacesServiceDouble = new AgentSpacesServiceWithKnownSpacesDouble();
        $agentSpacesServiceDouble->agentSpacesById[17] = $this->buildStoredAgentSpace(17);
        $ownerAccount = new Account();
        $ownerAccount->id = 5;
        $agentSpacesServiceDouble->ownerAccountsByAgentSpaceId[17] = $ownerAccount;
        $this->replaceService(AgentSpacesService::class, $agentSpacesServiceDouble);
        $this->hooksDouble->ineligibleScopeReason = 'LOCKED (unpaid)';

        $notApplicableReason = (new AgentEvalRunnerService())->resolveScopeAndFindNotApplicableReasonForCase(AgentEvalCase::fromArray(['id' => 'c']), 17, $this->buildOptions());

        self::assertInstanceOf(AgentEvalNotApplicableReason::class, $notApplicableReason);
        self::assertSame(AgentEvalNotApplicableReason::REASON_SCOPE_NOT_ELIGIBLE, $notApplicableReason->getReason());
        self::assertSame([5], $this->hooksDouble->authenticatedAccountIdsDuringEligibilityRead, 'the caller\'s agent space is the scope');
        self::assertSame([], $this->progressLinesRecorder->progressLines);
    }

    public function testARecallRunStartsItsOwnListOfSeededIds(): void
    {
        $agentEvalRunOptions = $this->buildOptions();
        $agentEvalRunOptions->recordSeededConversationId(99);
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();

        $agentEvalRunOutcome = $agentEvalRunnerService->runCrossConversationRecallWithSeed(
            $this->buildScope(),
            AgentEvalCase::fromArray(['id' => 'recall', 'prompt' => 'What did I tell you about the dogs?']),
            $agentEvalRunOptions
        );

        self::assertSame([[]], $agentEvalRunnerService->seededConversationIdsPerDrive, 'the ids of an earlier call are gone before the drive');
        self::assertSame([], $agentEvalRunOptions->getSeededConversationIds());
        self::assertSame([], $agentEvalRunOutcome->getSeededConversationIds());
    }

    /**
     * The harness writes and deletes a recall seed as an operator: a seed of another account (`ownerOperatorKind`) is
     * a row the scope's owner may neither write nor delete, and a refused delete would leave it behind unseen. The
     * rights restrictions are active again after the run.
     */
    public function testARecallSeedIsWrittenAndDeletedWithTheRightsRestrictionsLifted(): void
    {
        $conversationsServiceDouble = new AgentEvalConversationsServiceRecordingRightsDouble();
        $this->replaceService(AIConversationsService::class, $conversationsServiceDouble);
        $agentEvalRunnerService = $this->buildRunnerWithoutAgentRun();
        self::assertTrue(DatabaseRepoEntity::getApplyRightsRestrictions());

        $agentEvalRunnerService->runCrossConversationRecallWithSeed(
            $this->buildScope(),
            AgentEvalCase::fromArray([
                'id' => 'recall',
                'prompt' => 'What did my colleague tell you about the dogs?',
                // a blank text writes no message: only the conversation row is written
                'seedConversations' => [['messages' => [['role' => 'USER', 'text' => ' ']]]],
            ]),
            $this->buildOptions()
        );

        self::assertSame([[500]], $agentEvalRunnerService->seededConversationIdsPerDrive);
        self::assertSame([false], $conversationsServiceDouble->rightsRestrictionsActivePerWrite, 'the seed is written as an operator');
        self::assertSame([false], $conversationsServiceDouble->rightsRestrictionsActivePerDelete, 'the seed is deleted as an operator');
        self::assertTrue(DatabaseRepoEntity::getApplyRightsRestrictions(), 'the rights restrictions are back after the run');
    }

    public function testAnIneligibleScopeMakesTheCaseNotApplicableAndTheAccountIsBack(): void
    {
        $noAccount = null;
        AuthService::instance()->setAccount($noAccount);
        $this->hooksDouble->ineligibleScopeReason = 'LOCKED (unpaid)';

        $notApplicableReason = (new AgentEvalRunnerService())->findNotApplicableReasonForCase($this->buildScope(), AgentEvalCase::fromArray(['id' => 'c']), $this->buildOptions());

        self::assertInstanceOf(AgentEvalNotApplicableReason::class, $notApplicableReason);
        self::assertSame(AgentEvalNotApplicableReason::REASON_SCOPE_NOT_ELIGIBLE, $notApplicableReason->getReason());
        self::assertNull(AuthService::instance()->getAccount());
        self::assertSame([], $this->progressLinesRecorder->progressLines);
    }

    public function testATransientConversationIsEvaluatedAsItIs(): void
    {
        $conversation = $this->buildConversation();

        $agentEvalRunOutcome = (new AgentEvalRunnerService())->reloadIfPersisted($conversation);

        self::assertSame($conversation, $agentEvalRunOutcome->getConversation());
        self::assertSame([], $agentEvalRunOutcome->getReloadDiagnostics());
    }

    public function testTheMessagesTraceLeavesOutTheConversationBackReference(): void
    {
        $conversation = $this->buildConversation();
        $conversation->id = 900;
        /** @var AIConversationMessage $ownerMessage */
        $ownerMessage = (new ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
        $ownerMessage->role = AIConversationMessage::ROLE_USER;
        $ownerMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerMessage->message = 'Hello';
        $ownerMessage->aiConversation = $conversation;
        $conversation->messages->add($ownerMessage);

        $messagesTrace = (new AgentEvalRunnerService())->buildMessagesTraceWithoutConversationBackReference($conversation->messages);

        self::assertIsArray($messagesTrace, 'the serializer gives the set as an array');
        self::assertCount(1, $messagesTrace['elements']);
        self::assertSame('Hello', $messagesTrace['elements'][0]['message']);
        self::assertSame('USER', $messagesTrace['elements'][0]['role']);
        self::assertArrayNotHasKey('aiConversation', $messagesTrace['elements'][0]);
    }
}
