<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LoopExits;

use DDD\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls\AgentEchoedToolCall;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationSpawnService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationOwnerReportDeliveryService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DoneCriterionRecheck\RecordingTurnEventsService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseBackgroundJobsServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseEventLog;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseOwnerReportDeliveryServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseRunClaimsServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseWakingWorkServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * A tool call the model echoed as visible text in the real loop (`AIConversationAgentService::appendTurn()`): the echo
 * of a real call of the same response never reaches the stored text, an echo-only prose leaves no empty row, a kept
 * echo (other arguments, a tool not called) stays as written and runs nothing; each step with an echo records the turn
 * event `echoedToolCallText`. Only the model, the tool execution, the row writes, the claims and the turn events are
 * doubles.
 */
class EchoedToolCallTextInTheLoopTest extends IntegrationTestCase
{
    protected const int CONVERSATION_ID = 5202;

    /** The shape the model wrote: the call as JSON, then its own commentary, in one text segment. */
    protected const string ECHO_WITH_COMMENTARY = '{"name":"saveAssets","arguments":{"assetIds":[11,12],"names":["a.png","b.png"],"folder":"Pictures"}} Hm tool status line not required for write; commentary tool call invoked.';

    /** @var array<string, mixed> the real call's arguments, in another key order than the echo */
    protected const array SAVE_ASSETS_ARGUMENTS = ['folder' => 'Pictures', 'names' => ['a.png', 'b.png'], 'assetIds' => [11, 12]];

    protected LoopExitAgentServiceDouble $agentService;

    protected LoopExitModelCallsServiceDouble $modelCallsService;

    protected LoopExitToolCallExecutionServiceDouble $toolCallExecutionService;

    protected LoopExitMessagesServiceDouble $messagesService;

    protected RecordingTurnEventsService $turnEventsService;

    protected function setUp(): void
    {
        parent::setUp();
        $eventLog = new RunReleaseEventLog();
        $this->agentService = new LoopExitAgentServiceDouble();
        $this->modelCallsService = new LoopExitModelCallsServiceDouble();
        $this->toolCallExecutionService = new LoopExitToolCallExecutionServiceDouble();
        $this->messagesService = new LoopExitMessagesServiceDouble($eventLog);
        $this->turnEventsService = new RecordingTurnEventsService();
        $this->replaceService(AIConversationAgentService::class, $this->agentService);
        $this->replaceService(AIConversationModelCallsService::class, $this->modelCallsService);
        $this->replaceService(AgentToolCallExecutionService::class, $this->toolCallExecutionService);
        $this->replaceService(AIConversationMessagesService::class, $this->messagesService);
        $this->replaceService(AIConversationRunClaimsService::class, new LoopExitRunClaimsServiceDouble($eventLog));
        $this->replaceService(AIConversationsService::class, new LoopExitConversationsServiceDouble($eventLog));
        $this->replaceService(AIConversationRealtimeSignalService::class, new LoopExitRealtimeSignalServiceDouble($eventLog));
        $this->replaceService(AIConversationDelegationSpawnService::class, new LoopExitDelegationSpawnServiceDouble($eventLog));
        $this->replaceService(AIConversationOwnerReportDeliveryService::class, new RunReleaseOwnerReportDeliveryServiceDouble($eventLog));
        $this->replaceService(AgentWakingWorkService::class, new RunReleaseWakingWorkServiceDouble());
        $this->replaceService(AgentBackgroundJobsService::class, new RunReleaseBackgroundJobsServiceDouble());
        $this->replaceService(AgentBackgroundJobNotificationsService::class, new LoopExitBackgroundJobNotificationsServiceDouble($eventLog));
        $this->replaceService(AgentToolCallBackgroundJobsService::class, new LoopExitToolCallBackgroundJobsServiceDouble());
        $this->replaceService(AIConversationTurnEventsService::class, $this->turnEventsService);
        StaticRegistry::$entityServices = [];
    }

    protected function tearDown(): void
    {
        StaticRegistry::$entityServices = [];
        parent::tearDown();
    }

    /** The shape of the report: echo plus commentary, the same call for real right after — no text row, one event. */
    public function testTheEchoAndItsCommentaryLeaveNoRowAndTheEventNamesTheToolAndTheCharacters(): void
    {
        $this->runLoopOn([
            ['text' => self::ECHO_WITH_COMMENTARY, 'toolCalls' => [['saveAssets', self::SAVE_ASSETS_ARGUMENTS]]],
            ['text' => 'Both pictures are saved.'],
        ]);

        self::assertSame([['TEXT', null, 'Both pictures are saved.']], $this->findPersistedRowsOtherThanToolCalls(), 'no empty bubble, no echo');
        self::assertSame(['saveAssets'], $this->toolCallExecutionService->executedToolNames, 'the real call ran once');
        self::assertSame([[
            'kind' => AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT,
            'subject' => 'step:1:' . RunReleaseRunClaimsServiceDouble::RUN_TOKEN,
            'payload' => [
                'removedCharacterCount' => mb_strlen(self::ECHO_WITH_COMMENTARY),
                'textEmptied' => true,
                'warning' => false,
                'echoes' => [[
                    'toolName' => 'saveAssets', 'outcome' => AgentEchoedToolCall::OUTCOME_REMOVED, 'removedCharacterCount' => mb_strlen(self::ECHO_WITH_COMMENTARY),
                    'removedWithFence' => false, 'removedWithCommentary' => true,
                ]],
            ],
        ]], $this->findEchoEvents());
    }

    public function testTheProseAroundTheEchoIsStoredWithoutTheEcho(): void
    {
        $this->runLoopOn([
            ['text' => "I save both pictures now.\n\n```json\n" . self::buildEcho() . "\n```\n\nThey land in Pictures.", 'toolCalls' => [['saveAssets', self::SAVE_ASSETS_ARGUMENTS]]],
            ['text' => 'Done.'],
        ]);

        self::assertSame([
            ['TEXT', null, "I save both pictures now.\n\nThey land in Pictures."],
            ['TEXT', null, 'Done.'],
        ], $this->findPersistedRowsOtherThanToolCalls());
        self::assertSame(AgentEchoedToolCall::OUTCOME_REMOVED, $this->findEchoEvents()[0]['payload']['echoes'][0]['outcome']);
        self::assertTrue($this->findEchoEvents()[0]['payload']['echoes'][0]['removedWithFence']);
    }

    public function testAnEchoWithOtherArgumentsStaysAndIsWarned(): void
    {
        $echoWithOtherArguments = '{"name":"saveAssets","arguments":{"assetIds":[11],"names":["a.png"],"folder":"Pictures"}} commentary';
        $this->runLoopOn([
            ['text' => $echoWithOtherArguments, 'toolCalls' => [['saveAssets', self::SAVE_ASSETS_ARGUMENTS]]],
            ['text' => 'Done.'],
        ]);

        self::assertSame([['TEXT', null, $echoWithOtherArguments], ['TEXT', null, 'Done.']], $this->findPersistedRowsOtherThanToolCalls());
        $echoEvents = $this->findEchoEvents();
        self::assertCount(1, $echoEvents);
        self::assertTrue($echoEvents[0]['payload']['warning']);
        self::assertSame(0, $echoEvents[0]['payload']['removedCharacterCount']);
        self::assertSame(AgentEchoedToolCall::OUTCOME_KEPT_ARGUMENTS_DIFFER, $echoEvents[0]['payload']['echoes'][0]['outcome']);
    }

    public function testAnEchoOfAToolTheResponseDidNotCallStaysWarnedAndRunsNothing(): void
    {
        $echoOfUncalledTool = '{"name":"deleteAssets","arguments":{"assetIds":[11,12]}}';
        $this->runLoopOn([
            ['text' => $echoOfUncalledTool, 'toolCalls' => [['saveAssets', self::SAVE_ASSETS_ARGUMENTS]]],
            // a response without any call: the echo is its final text, nothing of it runs
            ['text' => $echoOfUncalledTool],
        ]);

        self::assertSame([['TEXT', null, $echoOfUncalledTool], ['TEXT', null, $echoOfUncalledTool]], $this->findPersistedRowsOtherThanToolCalls());
        self::assertSame(['saveAssets'], $this->toolCallExecutionService->executedToolNames, 'the echoed tool never ran');
        $echoEvents = $this->findEchoEvents();
        self::assertCount(2, $echoEvents, 'the tool step and the final text each warn');
        foreach ($echoEvents as $echoEvent) {
            self::assertTrue($echoEvent['payload']['warning']);
            self::assertSame(AgentEchoedToolCall::OUTCOME_KEPT_NOT_CALLED, $echoEvent['payload']['echoes'][0]['outcome']);
            self::assertSame('deleteAssets', $echoEvent['payload']['echoes'][0]['toolName']);
        }
    }

    public function testAStepWithoutAnEchoRecordsNothing(): void
    {
        $this->runLoopOn([
            ['text' => 'Saving the pictures.', 'toolCalls' => [['saveAssets', self::SAVE_ASSETS_ARGUMENTS]]],
            ['text' => 'Done.'],
        ]);

        self::assertSame([['TEXT', null, 'Saving the pictures.'], ['TEXT', null, 'Done.']], $this->findPersistedRowsOtherThanToolCalls());
        self::assertSame([], $this->findEchoEvents());
    }

    protected static function buildEcho(): string
    {
        return '{"name":"saveAssets","arguments":{"assetIds":[11,12],"names":["a.png","b.png"],"folder":"Pictures"}}';
    }

    /** @param array<int, array<string, mixed>> $modelResponses */
    protected function runLoopOn(array $modelResponses): void
    {
        $conversation = new AIConversation();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->messages = new AIConversationMessages();
        $conversation->compactionNodes = new AIConversationCompactionNodes();
        $conversation->runState = AIConversationRunState::RUNNING;
        $conversation->resumeAttempts = 0;
        $conversation->budgetBypass = false;
        $conversation->appendMessage(AIConversationMessage::newInstance(), AIConversationMessage::MESSAGE_TEXT, 'Save both pictures.', AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->modelCallsService->modelResponses = $modelResponses;
        $this->agentService->runLoop($conversation, null, false);
    }

    /** @return array<int, array{0: string|null, 1: string|null, 2: string}> */
    protected function findPersistedRowsOtherThanToolCalls(): array
    {
        $persistedRows = [];
        foreach ($this->messagesService->persistedRows as $persistedRow) {
            if ($persistedRow[0] !== AIConversationMessage::MESSAGE_TOOL_CALL) {
                $persistedRows[] = $persistedRow;
            }
        }
        return $persistedRows;
    }

    /** @return array<int, array{kind: string, subject: ?string, payload: array<string, mixed>}> */
    protected function findEchoEvents(): array
    {
        $echoEvents = [];
        foreach ($this->turnEventsService->recordedEvents as $recordedEvent) {
            if ($recordedEvent['kind'] === AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT) {
                $echoEvents[] = $recordedEvent;
            }
        }
        return $echoEvents;
    }
}
