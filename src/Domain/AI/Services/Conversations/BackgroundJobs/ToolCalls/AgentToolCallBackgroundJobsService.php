<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWriteGuard;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallContext;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCalls;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWindowState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolExecutionTimeout;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGateOutcome;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinition;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Entities\UsageLogs\AIBudgetBypassGrant;
use DDD\Domain\AI\Entities\UsageLogs\Enums\AIUsageInitiator;
use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundJobRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Libs\Execution\AgentToolExecutionAlarm;
use DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentToolCallBackgroundJobMessage;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJob;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCall;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCallModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCalls;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentCompletedToolCallFollowUpsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentChildTurnRunnerInterface;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Domain\AI\Services\Conversations\AgentToolResultScreeningService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Services\AccountsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Presentation\Mcp\Agents\AgentConsoleStream;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use Doctrine\DBAL\Connection;
use Psr\Log\LogLevel;
use RuntimeException;
use Throwable;

/**
 * The background job of a tool call (`tool.call`, {@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob}):
 *
 * - **in the turn** ({@see executeToolCallAsBackgroundJobIfAdmitted()}): the gates run in the turn
 *   ({@see AgentToolCallExecutionService::passGatesOfToolCall()}); a refusal stands in the call's row as always. Then the
 *   job ({@see AgentBackgroundJobsService::startJob()}), the row {@see AgentBackgroundToolCall} (`ATTACHED`) and the
 *   message {@see AgentToolCallBackgroundJobMessage}. The turn waits at most the detach window for the outcome: inside it
 *   the outcome goes into the call's own row and the job is stamped reported (`TOOL_RESULT`); after it one conditional
 *   UPDATE detaches (`DETACHED`) and the row is answered with the detached answer.
 * - **in the worker** ({@see runJobInWorker()}): the execution is claimed once, the body runs with the pass of the
 *   gates and the anchors of the call, without a run token, inside the conversation write guard; the complete outcome is
 *   stored once. A detached call ends its job ({@see AgentBackgroundJobsService::endJob()}): the notification.
 * - **after the notification** ({@see appendResultRowsOfReadJobEnds()}): the turn that read the notification appends the
 *   full result as a platform-written tool-call row of the same tool, exactly once, and runs the normal work after a
 *   call on it (structured fields, plan follow-ups, record changes) and the injection screening.
 *
 * The worker never writes a message row: only the turn writes the call's row and the result row.
 */
class AgentToolCallBackgroundJobsService extends EntitiesService
{
    use AITraceLogTrait;

    public const string DEFAULT_ENTITY_CLASS = AgentBackgroundToolCall::class;

    /** @var int The job's deadline lies this far after the tool's own limit (the worker's alarm ends the call first) */
    public const int DEADLINE_GRACE_AFTER_LIMIT_SECONDS = 60;

    /** @var int The turn reads the outcome this often inside the detach window */
    public const int WINDOW_POLL_MILLISECONDS = 250;

    /** @var int An outcome of an attached call older than this, whose job is unreported, was left lying by a dead turn */
    public const int OUTCOME_LEFT_LYING_AFTER_SECONDS = 60;

    /** @var int Result rows one read of the step head loads (a page; the step head reads pages until none is owed) */
    public const int RESULT_ROWS_PER_STEP_LIMIT = 8;

    /** @var int Pages one step head reads at most (a guard against a read that never empties) */
    public const int RESULT_ROW_PAGES_PER_STEP_LIMIT = 25;

    /** @var string The model's id of a result row: the job's id after it */
    public const string RESULT_ROW_TOOL_CALL_ID_PREFIX = 'bgjob-';

    /** @var string Appended to the detached answer ({@see AgentBackgroundJob::buildDetachedAnswerText()}) */
    public const string DETACHED_RESULT_FOLLOWS_SENTENCE = 'Its full result follows the notification as a tool result of this same tool.';

    /** @var string The answer to the same call while its job runs (`%d` = the job) */
    public const string DUPLICATE_CALL_ANSWER = 'Already running as background job #%d — its end arrives as a notification.';

    /** @var string The outcome of a call whose worker crashed in PHP (`%s` = the error), written by the shutdown function */
    public const string WORKER_CRASHED_TEXT = 'The worker that ran the call crashed (%s). What it changed before may persist; check before you retry.';

    /** @var string The audit text of a claimed call whose job ended at its deadline without an outcome */
    public const string OUTCOME_UNKNOWN_AT_DEADLINE_TEXT = 'Tool \'%s\' ran in a background job that ended at its deadline without an outcome (its worker stopped). What it changed may persist.';

    /** @var string The memory limit the shutdown function raises to before it stores the outcome of a crashed call */
    public const string SHUTDOWN_MEMORY_LIMIT = '1024M';

    /** @var string The answer of a call stopped inside the detach window (`%d` = the job) */
    public const string STOPPED_IN_WINDOW_ANSWER = 'Stopped before it finished (background job #%d). What it changed before may persist; check before you retry.';

    /** @var string|null The tool the worker's alarm guards now (the SIGALRM handler reads it) */
    protected ?string $toolNameUnderAlarm = null;

    /** @var int The limit of the guarded call */
    protected int $alarmSeconds = 0;

    /**
     * @var AgentBackgroundJob|null The job whose body runs now in this worker; the shutdown function stores the outcome
     * of a PHP fatal for it ({@see storeOutcomeOfCrashedBody()})
     */
    protected ?AgentBackgroundJob $jobUnderShutdownGuard = null;

    /** @var AgentBackgroundToolCall|null The row of the call whose body runs now in this worker (with {@see $jobUnderShutdownGuard}) */
    protected ?AgentBackgroundToolCall $toolCallUnderShutdownGuard = null;

    /** @var bool The shutdown function is registered in this process (once) */
    protected bool $isShutdownGuardRegistered = false;

    // ---- in the turn ----

    /**
     * The definition of the call's tool when it declares #[MCPToolRunsAsBackgroundJob]; null for every other call.
     */
    public function findToolDefinitionRunningAsBackgroundJob(ToolCall $toolCall, AIConversation $conversation): ?ToolDefinition
    {
        $toolName = (string)($toolCall->name ?? '');
        if ($toolName === '' || in_array($toolName, AIConversationMessage::META_TOOL_NAMES, true)) {
            return null;
        }
        $toolDefinition = $conversation->buildLoadedToolDefinitions()->getByName($toolName);
        return $toolDefinition !== null && $toolDefinition->runsAsBackgroundJob ? $toolDefinition : null;
    }

    /**
     * Runs the call as a background job when it may: its tool declares the attribute, the conversation is a stored root
     * driven by a worker (the admission of {@see AgentBackgroundJobsService::decideAdmission()}), no evaluation run, no
     * recorded-run comparison, and its anchors are stored rows. An admin-audience tool writes its one audit row in the
     * half that ends the call ({@see MCPToolExecutorService::passGatesOfToolCall()}). Null: the caller runs the call
     * in the turn as before.
     *
     * @return ToolResult|null The call's answer (a refusal of the gates, the duplicate answer, the outcome inside the
     *                         window or the detached answer); null when the call runs in the turn
     * @throws AgentRunClaimLostException
     * @throws Throwable the job's row could not be written (the job is stamped ended and reported first)
     */
    public function executeToolCallAsBackgroundJobIfAdmitted(ToolCall $toolCall, AIConversation $conversation, AIConversationMessage $callMessage): ?ToolResult
    {
        $toolDefinition = $this->findToolDefinitionRunningAsBackgroundJob($toolCall, $conversation);
        if ($toolDefinition === null || MCPToolExecutorService::$toolResultRecording !== null || $conversation->isEvalRun()
            || !isset($conversation->id) || !isset($callMessage->id) || ($toolCall->toolCallId ?? '') === '' || !isset($conversation->messages)
        ) {
            return null;
        }
        $toolName = (string)$toolCall->name;
        $loadedCapabilitiesMessage = $conversation->messages->getNewestMessageWithLoadedCapabilities();
        $sourceUserMessage = $conversation->getNewestUserMessage();
        if (!isset($loadedCapabilitiesMessage->id) || !isset($sourceUserMessage->id)) {
            return null;
        }
        $agentBackgroundJobAdmission = $this->jobsService()->decideAdmission(
            $this->buildAdmissionProvenance($toolCall, $conversation),
            AgentToolCallBackgroundJobProviderService::KIND,
            true
        );
        if (!$agentBackgroundJobAdmission->isAdmitted) {
            return null;
        }
        $runningJobId = $this->findUnreportedJobIdOfTheSameCall(
            (int)($conversation->rootConversationId ?? $conversation->id),
            $toolName,
            $this->buildArgumentsHash($toolCall, (int)($conversation->rootConversationId ?? $conversation->id))
        );
        if ($runningJobId !== null) {
            return $this->answerDuplicateCall($toolCall, $runningJobId);
        }
        $mCPToolGateOutcome = $this->executionService()->passGatesOfToolCall($toolCall, $conversation);
        if ($mCPToolGateOutcome->refusal !== null) {
            return $mCPToolGateOutcome->refusal;
        }
        $mCPToolGatePass = $mCPToolGateOutcome->gatePass;
        if ($mCPToolGatePass === null || $mCPToolGatePass->holdsUntrustedReadConsentReservation()) {
            // the owner's consent the gate reserved is concluded in this process: the call stays in the turn
            return $this->executeAfterGatesInTurnUnderTheTurnsAlarm($toolCall, $conversation, $mCPToolGateOutcome);
        }
        return $this->startJobAndWaitInTheWindow($toolCall, $conversation, $callMessage, $toolDefinition, $mCPToolGateOutcome, $sourceUserMessage, $loadedCapabilitiesMessage);
    }

    /**
     * The job, its row and its message, then the detach window. A start the job service refuses after the gates passed
     * (the root's job limit was reached meanwhile) and a message that cannot be dispatched run the body in the turn
     * with the same pass.
     *
     * @throws AgentRunClaimLostException
     * @throws Throwable
     */
    protected function startJobAndWaitInTheWindow(
        ToolCall $toolCall,
        AIConversation $conversation,
        AIConversationMessage $callMessage,
        ToolDefinition $toolDefinition,
        MCPToolGateOutcome $mCPToolGateOutcome,
        AIConversationMessage $sourceUserMessage,
        AIConversationMessage $loadedCapabilitiesMessage
    ): ToolResult {
        $mCPToolGatePass = $mCPToolGateOutcome->gatePass;
        $agentToolCallProvenance = $mCPToolGateOutcome->getProvenance();
        if ($mCPToolGatePass === null || $agentToolCallProvenance === null) {
            throw new \LogicException('A background tool call starts only from a pass of its gates.');
        }
        $toolName = (string)$toolCall->name;
        $limitSeconds = $this->findLimitSeconds($toolDefinition);
        $startedAtMicroseconds = microtime(true);
        try {
            $agentBackgroundJob = $this->jobsService()->startJob($agentToolCallProvenance, AgentBackgroundJobStart::create(
                AgentToolCallBackgroundJobProviderService::KIND,
                (string)$callMessage->id,
                $toolName,
                $this->createMomentAfter($this->createNow(), $limitSeconds + self::DEADLINE_GRACE_AFTER_LIMIT_SECONDS)
            ));
        } catch (AgentBackgroundJobRefusedException $agentBackgroundJobRefused) {
            $this->aiTrace('backgroundToolCall.startRefused', ['toolName' => $toolName, 'reason' => $agentBackgroundJobRefused->agentBackgroundJobAdmission->refusalReason]);
            return $this->executeAfterGatesInTurnUnderTheTurnsAlarm($toolCall, $conversation, $mCPToolGateOutcome);
        } catch (Throwable $startFailure) {
            $this->toolExecutor()->releaseGatePassOfCallThatDidNotRun($mCPToolGatePass, $toolName, $agentToolCallProvenance);
            throw $startFailure;
        }
        try {
            $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob, $toolCall, $callMessage, $mCPToolGatePass, $sourceUserMessage, $loadedCapabilitiesMessage);
        } catch (Throwable $insertFailure) {
            $this->endJobAsReportedByTheTurn($agentBackgroundJob, AgentBackgroundJob::STATE_FAILED);
            $this->toolExecutor()->releaseGatePassOfCallThatDidNotRun($mCPToolGatePass, $toolName, $agentToolCallProvenance);
            throw $insertFailure;
        }
        try {
            $this->dispatchJobMessage($agentBackgroundJob);
        } catch (Throwable $dispatchFailure) {
            // a failed dispatch does not prove the message is lost (the broker may have taken it): the turn takes the
            // call over only while no worker has claimed it, in one conditional statement that also bars any later claim;
            // a worker that claimed first runs it, and the turn waits for it in the window as usual
            if ($this->takeOverUnclaimedCall($agentBackgroundToolCall, $this->createNow())) {
                $this->logFailure($dispatchFailure, 'the message of a background tool call was not dispatched; the call runs in the turn', $agentBackgroundJob);
                $this->endJobAsReportedByTheTurn($agentBackgroundJob, AgentBackgroundJob::STATE_FAILED);
                return $this->executeAfterGatesInTurnUnderTheTurnsAlarm($toolCall, $conversation, $mCPToolGateOutcome);
            }
            $this->logFailure($dispatchFailure, 'the dispatch of a background tool call failed, but a worker claimed it; the turn waits for it', $agentBackgroundJob);
        }
        $toolCall->backgroundJobId = (int)$agentBackgroundJob->id;
        // the window of the step, less what the calls of the same step ran before this one
        $windowSeconds = AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(
            max(1, $this->jobsService()->getDetachWindowSeconds()),
            $conversation->messages ?? null,
            $toolCall,
            $toolCall->toolCallId ?? null
        );
        return $this->waitInTheDetachWindow($toolCall, $agentBackgroundJob, $agentBackgroundToolCall, $limitSeconds, $startedAtMicroseconds, $windowSeconds);
    }

    /**
     * The detach window: the outcome read every {@see WINDOW_POLL_MILLISECONDS}; a stop ends the wait at once. After the
     * window the detaching UPDATE decides; when it finds the outcome stored, the turn takes it after all.
     *
     * @throws Throwable
     */
    protected function waitInTheDetachWindow(
        ToolCall $toolCall,
        AgentBackgroundJob $agentBackgroundJob,
        AgentBackgroundToolCall $agentBackgroundToolCall,
        int $limitSeconds,
        float $startedAtMicroseconds,
        ?int $windowSeconds = null
    ): ToolResult {
        $windowEndsAtMicroseconds = $startedAtMicroseconds + ($windowSeconds ?? $this->jobsService()->getDetachWindowSeconds());
        while (true) {
            $windowState = $this->readWindowState($agentBackgroundToolCall);
            if ($windowState === null || $windowState->hasEnded()) {
                return $this->adoptOutcomeInTheTurn($toolCall, $agentBackgroundJob, $agentBackgroundToolCall);
            }
            if ($windowState->isCancelled()) {
                return $this->answerStoppedInTheWindow($toolCall, $agentBackgroundJob, $startedAtMicroseconds);
            }
            if (microtime(true) >= $windowEndsAtMicroseconds) {
                break;
            }
            $this->pauseMilliseconds(self::WINDOW_POLL_MILLISECONDS);
        }
        if (!$this->updateDetached($agentBackgroundToolCall, $this->createNow())) {
            // the outcome was stored right before the window closed
            return $this->adoptOutcomeInTheTurn($toolCall, $agentBackgroundJob, $agentBackgroundToolCall);
        }
        $this->aiTrace('backgroundToolCall.detached', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'toolName' => $toolCall->name ?? null]);
        $detachedAnswer = $agentBackgroundJob->buildDetachedAnswerText($limitSeconds) . ' ' . self::DETACHED_RESULT_FOLLOWS_SENTENCE;
        $toolCall->markCompleted();
        $toolCall->isDetachedToBackgroundJob = true;
        $toolCall->returnedUntrustedContent = false;
        $toolCall->durationSeconds = round(microtime(true) - $startedAtMicroseconds, 3);
        $detachedToolResult = new ToolResult($detachedAnswer, false);
        $detachedToolResult->returnedUntrustedContent = false;
        return $detachedToolResult;
    }

    /**
     * The outcome inside the window: taken into the call's own row (the whole outcome, {@see ToolCall::adoptOutcomeOf()}),
     * the job stamped ended and reported in one statement (`TOOL_RESULT`); the turn goes on as after any call.
     *
     * @throws Throwable
     */
    protected function adoptOutcomeInTheTurn(ToolCall $toolCall, AgentBackgroundJob $agentBackgroundJob, AgentBackgroundToolCall $agentBackgroundToolCall): ToolResult
    {
        $storedToolCall = $this->findToolCallOfJobWithoutCache((int)$agentBackgroundJob->id);
        $outcomeToolCall = $storedToolCall?->outcomeToolCall ?? null;
        if (!$outcomeToolCall instanceof ToolCall) {
            // the row is gone (the conversation was deleted meanwhile): the call ends without its outcome
            $toolCall->markFailed();
            return new ToolResult(sprintf(self::STOPPED_IN_WINDOW_ANSWER, (int)$agentBackgroundJob->id), true);
        }
        $toolCall->adoptOutcomeOf($outcomeToolCall);
        $toolCall->backgroundJobId = (int)$agentBackgroundJob->id;
        $this->endJobAsReportedByTheTurn($agentBackgroundJob, $outcomeToolCall->isError() ? AgentBackgroundJob::STATE_FAILED : AgentBackgroundJob::STATE_SUCCEEDED);
        $this->aiTrace('backgroundToolCall.adoptedInWindow', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'toolName' => $toolCall->name ?? null, 'status' => $toolCall->status]);
        $toolResult = new ToolResult((string)($outcomeToolCall->result ?? ''), $outcomeToolCall->isError());
        $toolResult->platformNoteForModel = $outcomeToolCall->platformNoteForModel;
        $toolResult->returnedUntrustedContent = $outcomeToolCall->returnedUntrustedContent;
        $toolResult->bindableResult = $outcomeToolCall->bindableResult;
        $toolResult->dictatedWidgetType = $outcomeToolCall->dictatedWidgetType;
        return $toolResult;
    }

    /**
     * The body in the turn after the gates (the consent stays in this process, the start was refused, the turn took the
     * call over after a failed dispatch) under the same time limit as every call of the turn: the tool's own
     * #[MCPToolExecutionTimeout] or {@see MCPToolExecutionTimeout::DEFAULT_SECONDS}, as a SIGALRM where pcntl exists. The
     * timeout propagates to the dispatch, which answers the call FAILED.
     *
     * @throws Throwable
     */
    protected function executeAfterGatesInTurnUnderTheTurnsAlarm(ToolCall $toolCall, AIConversation $conversation, MCPToolGateOutcome $mCPToolGateOutcome): ToolResult
    {
        $executionService = $this->executionService();
        if (!AgentToolExecutionAlarm::isSupported()) {
            return $executionService->executeToolCallAfterGatesInTurn($toolCall, $conversation, $mCPToolGateOutcome);
        }
        $agentToolExecutionAlarm = new AgentToolExecutionAlarm();
        $agentToolExecutionAlarm->arm((string)($toolCall->name ?? '?'), $this->findTurnTimeoutSeconds((string)($toolCall->name ?? '?'), $conversation));
        try {
            $toolResult = $executionService->executeToolCallAfterGatesInTurn($toolCall, $conversation, $mCPToolGateOutcome);
        } finally {
            $agentToolExecutionAlarm->disarm();
        }
        return $this->buildResultOfCallThatReachedItsLimit($agentToolExecutionAlarm, $toolResult);
    }

    /**
     * The result of a call whose limit was reached while its body still returned (it swallowed the abort): the timeout
     * failure with what the body reported, never a result that hides the abort.
     *
     * @throws AgentToolExecutionTimeoutException
     */
    protected function buildResultOfCallThatReachedItsLimit(AgentToolExecutionAlarm $agentToolExecutionAlarm, ToolResult $toolResult): ToolResult
    {
        if (!$agentToolExecutionAlarm->hasFired() || $toolResult->isError) {
            return $toolResult;
        }
        throw AgentToolExecutionTimeoutException::afterTheBodyWentOn($agentToolExecutionAlarm->getToolName(), $agentToolExecutionAlarm->getTimeoutSeconds(), (string)$toolResult->content);
    }

    /** The time limit of a call in the turn: the tool's #[MCPToolExecutionTimeout], else the default. */
    protected function findTurnTimeoutSeconds(string $toolName, AIConversation $conversation): int
    {
        try {
            $declaredSeconds = $conversation->buildLoadedToolDefinitions()->getByName($toolName)?->executionTimeoutSeconds;
        } catch (Throwable) {
            $declaredSeconds = null;
        }
        return $declaredSeconds !== null && $declaredSeconds > 0 ? $declaredSeconds : MCPToolExecutionTimeout::DEFAULT_SECONDS;
    }

    /** A stop (the owner's, the turn's, the agent's) reached the job inside the window: the call ends as stopped. */
    protected function answerStoppedInTheWindow(ToolCall $toolCall, AgentBackgroundJob $agentBackgroundJob, float $startedAtMicroseconds): ToolResult
    {
        $toolCall->markFailed();
        $toolCall->backgroundJobId = (int)$agentBackgroundJob->id;
        $toolCall->durationSeconds = round(microtime(true) - $startedAtMicroseconds, 3);
        return new ToolResult(sprintf(self::STOPPED_IN_WINDOW_ANSWER, (int)$agentBackgroundJob->id), true);
    }

    /** The same tool with the same arguments while its job runs: no second job, the answer names the running one. */
    protected function answerDuplicateCall(ToolCall $toolCall, int $runningJobId): ToolResult
    {
        $toolCall->markCompleted();
        $toolCall->backgroundJobId = $runningJobId;
        // platform text about the running job: no work of its own, no foreign content
        $toolCall->isDetachedToBackgroundJob = true;
        $toolCall->returnedUntrustedContent = false;
        $duplicateToolResult = new ToolResult(sprintf(self::DUPLICATE_CALL_ANSWER, $runningJobId), false);
        $duplicateToolResult->returnedUntrustedContent = false;
        return $duplicateToolResult;
    }

    // ---- a running call hands its rest to a job ----

    /** @var string The answer of a call that handed its rest to a background job (`%s` = the job's detached text) */
    public const string CONTINUED_IN_BACKGROUND_ANSWER = '%s ' . self::DETACHED_RESULT_FOLLOWS_SENTENCE;

    /**
     * Hands the rest of a running call to a background job (`tool.call`): for a tool whose body decides in the turn
     * what must be decided there (the owner's consent, the plan) and finds that the work itself is long (copying many
     * files). The job runs the SAME tool in a worker with `$continuationArguments` as its gated arguments and the pass
     * marked as a continuation ({@see MCPToolGatePass::$isContinuationOfTurnCall}, read by the body as
     * {@see AgentToolCallProvenance::$isBackgroundContinuationOfTurnCall}: nothing the turn decided is asked again); its
     * limit is `$limitSeconds` (at most `AI.backgroundJobs.maxRunSeconds`), not the tool's turn ceiling. The call is
     * detached at once: its end is a notification, the full result a result row of the same tool, as for any detached
     * call. The turn's call row is stamped detached through the provenance
     * ({@see AgentToolCallProvenance::$continuedAsBackgroundJobId}).
     *
     * Null — the caller does the work in the turn as before — when the call is no stored agent call of a root that the
     * admission admits as a detach (an evaluation, the console, a sub-agent, a parallel child, a call that already runs
     * as a job or as a stored step's click, a recorded-run comparison), or when the job could not be started.
     *
     * @param array<array-key, mixed> $continuationArguments the tool's own argument shape: what the worker's body reads
     * @throws AgentRunClaimLostException
     */
    public function continueCallAsBackgroundJob(
        AgentToolCallProvenance $agentToolCallProvenance,
        string $toolPackageClass,
        array $continuationArguments,
        int $limitSeconds
    ): ?AgentBackgroundJob {
        $conversation = $agentToolCallProvenance->conversation ?? null;
        $callMessage = $agentToolCallProvenance->toolCallOriginMessage;
        $sourceUserMessage = $agentToolCallProvenance->sourceUserMessage;
        if (!$conversation instanceof AIConversation || !isset($conversation->id) || $conversation->isEvalRun()
            || MCPToolExecutorService::$toolResultRecording !== null || $agentToolCallProvenance->isInParallelToolCallChild
            || $agentToolCallProvenance->isBackgroundContinuationOfTurnCall || $agentToolCallProvenance->stepConfirmationId !== null
            || AgentBackgroundToolCallWriteGuard::isOpen() || $this->jobUnderShutdownGuard !== null
            || !$callMessage instanceof AIConversationMessage || !isset($callMessage->id) || !($callMessage->toolCall ?? null) instanceof ToolCall
            || !$sourceUserMessage instanceof AIConversationMessage || !isset($sourceUserMessage->id) || !isset($conversation->messages)
        ) {
            return null;
        }
        $loadedCapabilitiesMessage = $conversation->messages->getNewestMessageWithLoadedCapabilities();
        if (!isset($loadedCapabilitiesMessage->id)) {
            return null;
        }
        $agentBackgroundJobAdmission = $this->jobsService()->decideAdmission($agentToolCallProvenance, AgentToolCallBackgroundJobProviderService::KIND, true);
        if (!$agentBackgroundJobAdmission->isAdmitted) {
            $this->aiTrace('backgroundToolCall.continuationRefused', ['toolName' => $agentToolCallProvenance->toolName, 'reason' => $agentBackgroundJobAdmission->refusalReason]);
            return null;
        }
        /** @var ToolCall $toolCall */
        $toolCall = $callMessage->toolCall;
        $toolName = (string)($toolCall->name ?? $agentToolCallProvenance->toolName ?? '');
        $limitSeconds = max(1, min($limitSeconds, $this->jobsService()->getMaxRunSeconds()));
        try {
            $agentBackgroundJob = $this->jobsService()->startJob($agentToolCallProvenance, AgentBackgroundJobStart::create(
                AgentToolCallBackgroundJobProviderService::KIND,
                (string)$callMessage->id,
                $toolName,
                $this->createMomentAfter($this->createNow(), $limitSeconds + self::DEADLINE_GRACE_AFTER_LIMIT_SECONDS)
            ));
        } catch (AgentBackgroundJobRefusedException $agentBackgroundJobRefused) {
            $this->aiTrace('backgroundToolCall.continuationRefused', ['toolName' => $toolName, 'reason' => $agentBackgroundJobRefused->agentBackgroundJobAdmission->refusalReason]);
            return null;
        }
        $mCPToolGatePass = MCPToolGatePass::forContinuationOfTurnCall($toolPackageClass, $continuationArguments, $limitSeconds);
        try {
            $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob, $toolCall, $callMessage, $mCPToolGatePass, $sourceUserMessage, $loadedCapabilitiesMessage);
        } catch (Throwable $insertFailure) {
            $this->endJobAsReportedByTheTurn($agentBackgroundJob, AgentBackgroundJob::STATE_FAILED);
            $this->logFailure($insertFailure, 'the continuation of a call could not be stored; the call goes on in the turn', $agentBackgroundJob);
            return null;
        }
        // detached before any worker can store an outcome: the end is always the notification, never the turn's adoption
        $this->updateDetached($agentBackgroundToolCall, $this->createNow());
        try {
            $this->dispatchJobMessage($agentBackgroundJob);
        } catch (Throwable $dispatchFailure) {
            if ($this->takeOverUnclaimedCall($agentBackgroundToolCall, $this->createNow())) {
                $this->logFailure($dispatchFailure, 'the message of a continued call was not dispatched; the call goes on in the turn', $agentBackgroundJob);
                $this->endJobAsReportedByTheTurn($agentBackgroundJob, AgentBackgroundJob::STATE_FAILED);
                return null;
            }
            $this->logFailure($dispatchFailure, 'the dispatch of a continued call failed, but a worker claimed it', $agentBackgroundJob);
        }
        $agentToolCallProvenance->continuedAsBackgroundJobId = (int)$agentBackgroundJob->id;
        $this->aiTrace('backgroundToolCall.continued', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'toolName' => $toolName]);
        return $agentBackgroundJob;
    }

    /** The answer a call gives after it handed its rest to `$agentBackgroundJob` ({@see continueCallAsBackgroundJob()}) */
    public static function buildContinuedInBackgroundAnswer(AgentBackgroundJob $agentBackgroundJob, int $limitSeconds): string
    {
        return sprintf(self::CONTINUED_IN_BACKGROUND_ANSWER, $agentBackgroundJob->buildDetachedAnswerText($limitSeconds));
    }

    /**
     * Records where the body that runs now in this worker stands (`12 of 45 files …`) as the live note of its job: the
     * owner reads it on the job's line in the chat, the agent in `check_delegations`. A no-op outside a job's body and
     * after the job ended; never throws (a progress note must not fail the work).
     */
    public function recordProgressOfRunningBody(string $progressNote): void
    {
        $agentBackgroundJob = $this->jobUnderShutdownGuard;
        if ($agentBackgroundJob === null || !isset($agentBackgroundJob->id)) {
            return;
        }
        try {
            $this->jobsService()->recordProgressOfRunningJob($agentBackgroundJob, $progressNote);
        } catch (Throwable $progressFailure) {
            DDDService::instance()->getLogger()->warning('[BackgroundToolCall] progress not recorded', ['agentBackgroundJobId' => $agentBackgroundJob->id, 'reason' => $progressFailure->getMessage()]);
        }
    }

    /**
     * Whether the job of the body that runs now in this worker was stopped (the owner, the agent, the turn's stop, a
     * run cancel): a body that works in steps asks between them and ends early. False outside a job's body.
     */
    public function isRunningBodyStopped(): bool
    {
        $agentBackgroundToolCall = $this->toolCallUnderShutdownGuard;
        if ($agentBackgroundToolCall === null || !isset($agentBackgroundToolCall->id)) {
            return false;
        }
        try {
            return $this->readWindowState($agentBackgroundToolCall)?->isCancelled() ?? false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The provenance of the call of a RUNNING background job for a process that works on its behalf (a slice process
     * of a background copy): the call's row and conversation read with the rights lifted, the conversation's account
     * authenticated, the provenance the body of the call gets, marked as the continuation its pass says. Null when the
     * job ended, was stopped or its data is gone (the process then does nothing).
     *
     * @throws Throwable
     */
    public function buildProvenanceOfJobCall(int $agentBackgroundJobId): ?AgentToolCallProvenance
    {
        $agentBackgroundJob = $this->jobsService()->findJobWithoutCache($agentBackgroundJobId);
        $agentBackgroundToolCall = $this->findToolCallOfJobWithoutCache($agentBackgroundJobId);
        if (!$agentBackgroundJob instanceof AgentBackgroundJob || !$agentBackgroundJob->isRunning()
            || !$agentBackgroundToolCall instanceof AgentBackgroundToolCall || $agentBackgroundToolCall->isCancelled()
        ) {
            return null;
        }
        $agentBackgroundToolCallContext = $this->loadCallMessageAndConversation($agentBackgroundToolCall);
        $callMessage = $agentBackgroundToolCallContext->callMessage;
        $conversation = $agentBackgroundToolCallContext->conversation;
        $toolCall = $callMessage->toolCall;
        if (!($toolCall->getParent() instanceof AIConversationMessage)) {
            $toolCall->setParent($callMessage);
        }
        $sourceUserMessage = $this->findMessageOfConversation($conversation, (int)($agentBackgroundToolCall->sourceUserMessageId ?? 0));
        $agentToolCallProvenance = $this->executionService()->buildProvenanceOfStoredToolCall($toolCall, $conversation, $sourceUserMessage);
        $mCPToolGatePass = $agentBackgroundToolCall->gatePass ?? null;
        if ($mCPToolGatePass instanceof MCPToolGatePass) {
            $agentToolCallProvenance->toolPackageClass = $mCPToolGatePass->toolPackageClass;
            $agentToolCallProvenance->isBackgroundContinuationOfTurnCall = $mCPToolGatePass->isContinuationOfTurnCall;
        }
        return $agentToolCallProvenance;
    }

    /** The job whose body runs now in this worker; null outside one */
    public function findJobOfRunningBody(): ?AgentBackgroundJob
    {
        return $this->jobUnderShutdownGuard;
    }

    // ---- in the worker ----

    /**
     * The worker's run of one job ({@see \DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentToolCallBackgroundJobHandler}):
     * claims the execution once (a stopped job, or one a dead worker claimed before, does not run again), runs the body
     * and stores the outcome once. An attached call is left to the turn; a detached call ends its job (the notification).
     *
     * @throws Throwable
     */
    public function runJobInWorker(int $agentBackgroundJobId): void
    {
        $jobsService = $this->jobsService();
        $agentBackgroundJob = $jobsService->findJobWithoutCache($agentBackgroundJobId);
        if (!$agentBackgroundJob instanceof AgentBackgroundJob || !$agentBackgroundJob->isRunning()) {
            return;
        }
        $agentBackgroundToolCall = $this->findToolCallOfJobWithoutCache($agentBackgroundJobId);
        if (!$agentBackgroundToolCall instanceof AgentBackgroundToolCall) {
            $jobsService->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_LOST, AgentBackgroundJobOutcome::create('The data of the call is gone; it did not run.'));
            return;
        }
        $claimedAt = $this->createNow();
        if (!$this->claimExecution($agentBackgroundToolCall, $claimedAt)) {
            $agentBackgroundToolCall = $this->findToolCallOfJobWithoutCache($agentBackgroundJobId);
            if ($agentBackgroundToolCall instanceof AgentBackgroundToolCall && $agentBackgroundToolCall->hasOutcome()
                && $this->readDeliveryMode($agentBackgroundToolCall) === AgentBackgroundToolCall::DELIVERY_DETACHED
            ) {
                // the worker that stored the outcome of a detached call died before it ended the job: the end is written
                // now (a job another end reached first stays as it is)
                $this->endJobOfDetachedCall($agentBackgroundJob, $agentBackgroundToolCall, $agentBackgroundToolCall->outcomeToolCall);
            }
            // a redelivery while the call runs (or after its worker died) writes no substitute outcome: the worker that
            // claimed it, its shutdown function (a PHP fatal) or the job's deadline (a hard kill) end it; a call the stop
            // or the turn took over before any claim had its pass handed back by that cancel
            return;
        }
        // the deadline counts from the claim: a message that waited for a free worker does not eat the call's limit
        $this->moveDeadlineOfJobToTheClaim($agentBackgroundJob, $claimedAt);
        $this->jobUnderShutdownGuard = $agentBackgroundJob;
        $this->toolCallUnderShutdownGuard = $agentBackgroundToolCall;
        $this->registerShutdownGuardOnce();
        try {
            $outcomeToolCall = $this->executeCallOfRow($agentBackgroundToolCall);
        } finally {
            $this->jobUnderShutdownGuard = null;
            $this->toolCallUnderShutdownGuard = null;
        }
        $this->finishWithOutcome($agentBackgroundJob, $agentBackgroundToolCall, $outcomeToolCall);
    }

    /** Registers {@see storeOutcomeOfCrashedBody()} once per process; it acts only while a body runs. */
    protected function registerShutdownGuardOnce(): void
    {
        if ($this->isShutdownGuardRegistered) {
            return;
        }
        $this->isShutdownGuardRegistered = true;
        register_shutdown_function([$this, 'storeOutcomeOfCrashedBody']);
    }

    /**
     * The shutdown function: after a PHP fatal inside a body (memory, time limit, an engine error) the call's FAILED
     * outcome is stored through the same path as every outcome ({@see finishWithOutcome()}: once, then the end of a
     * detached job), so the job ends at once instead of at its deadline. The memory limit is raised first (a fatal of
     * the memory limit leaves none). A hard kill of the process runs no shutdown function: there the deadline ends it.
     */
    public function storeOutcomeOfCrashedBody(): void
    {
        $agentBackgroundJob = $this->jobUnderShutdownGuard;
        $agentBackgroundToolCall = $this->toolCallUnderShutdownGuard;
        $this->jobUnderShutdownGuard = null;
        $this->toolCallUnderShutdownGuard = null;
        if ($agentBackgroundJob === null || $agentBackgroundToolCall === null) {
            return;
        }
        $lastError = $this->readLastError();
        if ($lastError === null || !in_array($lastError['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR, E_PARSE], true)) {
            return;
        }
        DDDService::instance()->raiseMemoryLimitToAtLeast(self::SHUTDOWN_MEMORY_LIMIT);
        // the body died inside the executor: its `finally` never closed the write guard, and the notification is a
        // write of the conversation (with the guard still open the outcome was stored and the notification refused)
        AgentBackgroundToolCallWriteGuard::close();
        try {
            $errorText = trim(strtok((string)$lastError['message'], "\n") ?: 'a PHP fatal error');
            $crashText = sprintf(self::WORKER_CRASHED_TEXT, mb_substr($errorText, 0, 200));
            $outcomeToolCall = $this->buildToolCallOfRow($agentBackgroundToolCall);
            $outcomeToolCall->markFailed();
            $outcomeToolCall->result = 'Tool error: ' . $crashText;
            $outcomeToolCall->backgroundJobId = (int)$agentBackgroundToolCall->agentBackgroundJobId;
            $gatePass = $this->findGatePassOfCallForRelease($agentBackgroundToolCall);
            if ($gatePass instanceof MCPToolGatePass) {
                // the body's own audit row was never written
                $this->toolExecutor()->recordAuditOfBackgroundCallWithUnknownOutcome($gatePass, (string)($agentBackgroundToolCall->toolName ?? ''), $crashText);
            }
            $this->finishWithOutcome($agentBackgroundJob, $agentBackgroundToolCall, $outcomeToolCall);
        } catch (Throwable $shutdownFailure) {
            $this->logFailure($shutdownFailure, 'the outcome of a crashed background tool call could not be stored', $agentBackgroundJob);
        }
    }

    /**
     * The last PHP error: the raw shape of {@see error_get_last()}, unchanged (a PHP built-in, kept as the array it
     * returns; a seam for tests).
     *
     * @return array{type: int, message: string, file: string, line: int}|null
     */
    protected function readLastError(): ?array
    {
        return error_get_last();
    }

    /**
     * The job's deadline moved to the claim plus the span it was started with (the tool's limit and the grace), where
     * the job still runs and the new deadline is later.
     *
     * @throws Throwable
     */
    protected function moveDeadlineOfJobToTheClaim(AgentBackgroundJob $agentBackgroundJob, DateTime $claimedAt): void
    {
        $startedAt = $agentBackgroundJob->startedAt ?? null;
        $deadlineAt = $agentBackgroundJob->deadlineAt ?? null;
        if ($startedAt === null || $deadlineAt === null) {
            return;
        }
        $movedDeadlineAt = $this->createMomentAfter($claimedAt, max(0, $deadlineAt->getTimestamp() - $startedAt->getTimestamp()));
        if ($movedDeadlineAt->getTimestamp() <= $deadlineAt->getTimestamp()) {
            return;
        }
        $this->getConnection()->executeStatement(
            'UPDATE `' . $this->getJobTableName() . '` SET `deadlineAt` = :movedDeadlineAt, `updated` = :claimedAt WHERE `id` = :id AND `state` = :running AND `deadlineAt` < :movedDeadlineAt',
            ['movedDeadlineAt' => $this->formatMoment($movedDeadlineAt), 'claimedAt' => $this->formatMoment($claimedAt), 'id' => (int)$agentBackgroundJob->id, 'running' => AgentBackgroundJob::STATE_RUNNING]
        );
        DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentBackgroundJob::class, (int)$agentBackgroundJob->id);
        $agentBackgroundJob->deadlineAt = $movedDeadlineAt;
    }

    /**
     * Stores the outcome once; a detached call then ends its job with the short outcome (the notification), an attached
     * call is taken by the turn.
     *
     * @throws Throwable
     */
    protected function finishWithOutcome(AgentBackgroundJob $agentBackgroundJob, AgentBackgroundToolCall $agentBackgroundToolCall, ToolCall $outcomeToolCall): void
    {
        if (!$this->storeOutcome($agentBackgroundToolCall, $outcomeToolCall, $this->createNow())) {
            return;
        }
        $this->aiTrace('backgroundToolCall.outcomeStored', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'status' => $outcomeToolCall->status]);
        if ($this->readDeliveryMode($agentBackgroundToolCall) !== AgentBackgroundToolCall::DELIVERY_DETACHED) {
            return;
        }
        $this->endJobOfDetachedCall($agentBackgroundJob, $agentBackgroundToolCall, $outcomeToolCall);
    }

    /** @throws Throwable */
    protected function endJobOfDetachedCall(AgentBackgroundJob $agentBackgroundJob, AgentBackgroundToolCall $agentBackgroundToolCall, ToolCall $outcomeToolCall): bool
    {
        $agentBackgroundToolCall->outcomeToolCall = $outcomeToolCall;
        $agentBackgroundToolCall->endedAt = $agentBackgroundToolCall->endedAt ?? $this->createNow();
        return $this->jobsService()->endJob(
            $agentBackgroundJob,
            $outcomeToolCall->isError() ? AgentBackgroundJob::STATE_FAILED : AgentBackgroundJob::STATE_SUCCEEDED,
            $this->buildJobOutcome($agentBackgroundJob, $agentBackgroundToolCall)
        );
    }

    /**
     * The body in the worker: the call's row and its conversation loaded with the rights lifted, the bounded context
     * tail and the space relations, the conversation's account; the anchors of the call; then the body under the tool's
     * limit inside a usage envelope of its own with the conversation's budget lift. Never throws: a failure is the
     * call's FAILED outcome.
     */
    protected function executeCallOfRow(AgentBackgroundToolCall $agentBackgroundToolCall): ToolCall
    {
        $toolCall = null;
        try {
            $agentBackgroundToolCallContext = $this->loadCallMessageAndConversation($agentBackgroundToolCall);
            $callMessage = $agentBackgroundToolCallContext->callMessage;
            $conversation = $agentBackgroundToolCallContext->conversation;
            $toolCall = $callMessage->toolCall;
            if (!($toolCall->getParent() instanceof AIConversationMessage)) {
                $toolCall->setParent($callMessage);
            }
            $sourceUserMessage = $this->findMessageOfConversation($conversation, (int)($agentBackgroundToolCall->sourceUserMessageId ?? 0));
            $loadedCapabilitiesMessage = $this->findMessageOfConversation($conversation, (int)($agentBackgroundToolCall->loadedCapabilitiesMessageId ?? 0));
            $mCPToolGatePass = $agentBackgroundToolCall->gatePass ?? null;
            if ($sourceUserMessage === null || $loadedCapabilitiesMessage === null || !$mCPToolGatePass instanceof MCPToolGatePass) {
                throw new RuntimeException('the anchors of the call are gone');
            }
            $toolResult = $this->executeInsideEnvelopeUnderAlarm($toolCall, $conversation, $mCPToolGatePass, $sourceUserMessage, $loadedCapabilitiesMessage);
            $toolCall->result = $toolResult->content;
            $toolCall->platformNoteForModel = $toolResult->platformNoteForModel;
        } catch (Throwable $executionFailure) {
            $toolCall ??= $this->buildToolCallOfRow($agentBackgroundToolCall);
            $toolCall->markFailed();
            $toolCall->result = 'Tool error: ' . $executionFailure->getMessage();
            $this->logFailure($executionFailure, 'the background tool call failed', null, ['agentBackgroundJobId' => $agentBackgroundToolCall->agentBackgroundJobId ?? null]);
        }
        $toolCall->backgroundJobId = (int)$agentBackgroundToolCall->agentBackgroundJobId;
        return $toolCall;
    }

    /**
     * The row of the call and its conversation (context tail, space relations), read with the rights lifted; the
     * conversation's account becomes the authenticated account.
     *
     * @param AgentBackgroundToolCall $agentBackgroundToolCall
     * @return AgentBackgroundToolCallContext
     * @throws Throwable
     */
    protected function loadCallMessageAndConversation(AgentBackgroundToolCall $agentBackgroundToolCall): AgentBackgroundToolCallContext
    {
        $messagesService = $this->messagesService();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $callMessage = $messagesService->find((int)$agentBackgroundToolCall->toolCallMessageId, useEntityRegistrCache: false);
            if (!$callMessage instanceof AIConversationMessage || !isset($callMessage->toolCall) || !isset($callMessage->aiConversationId)) {
                throw new RuntimeException('the call\'s row is gone');
            }
            $conversation = $this->conversationsService()->find((int)$callMessage->aiConversationId, useEntityRegistrCache: false);
            if (!$conversation instanceof AIConversation) {
                throw new RuntimeException('the call\'s conversation is gone');
            }
            $conversation->messages = $messagesService->findContextTailMessages($conversation);
            $this->agentSpacesService()->attachAgentSpaceRelations($conversation, false);
            $account = $this->findAccountOfConversation($conversation);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if ($account instanceof Account) {
            AuthService::instance()->setAccount($account);
        }
        return AgentBackgroundToolCallContext::create($callMessage, $conversation);
    }

    /** The row of the conversation by id: from the loaded tail, else read (rights lifted); null when it is gone. */
    protected function findMessageOfConversation(AIConversation $conversation, int $messageId): ?AIConversationMessage
    {
        if ($messageId <= 0) {
            return null;
        }
        $loadedMessage = $conversation->messages?->getMessageById($messageId);
        if ($loadedMessage instanceof AIConversationMessage) {
            return $loadedMessage;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $storedMessage = $this->messagesService()->find($messageId, useEntityRegistrCache: false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $storedMessage instanceof AIConversationMessage && (int)($storedMessage->aiConversationId ?? 0) === (int)$conversation->id
            ? $storedMessage
            : null;
    }

    /**
     * The usage envelope of the call (the conversation's budget lift granted on it, as the same call gets inline) and the
     * tool's own limit as the alarm.
     *
     * @throws Throwable
     */
    protected function executeInsideEnvelopeUnderAlarm(
        ToolCall $toolCall,
        AIConversation $conversation,
        MCPToolGatePass $mCPToolGatePass,
        AIConversationMessage $sourceUserMessage,
        AIConversationMessage $loadedCapabilitiesMessage
    ): ToolResult {
        $aIUsageEnvelopesService = $this->usageEnvelopesService();
        $usageEnvelopeContext = $aIUsageEnvelopesService->openEnvelope(
            $conversation->accountId ?? (isset(AuthService::instance()->getAccount()->id) ? (int)AuthService::instance()->getAccount()->id : null),
            AgentAIUsageScope::ENVELOPE_MCP_TOOL_CALL,
            AIUsageInitiator::ACCOUNT
        );
        try {
            if ($conversation->budgetBypass ?? false) {
                $aIUsageEnvelopesService->grantBudgetBypassForCurrentEnvelope(AIBudgetBypassGrant::forReason(AIBudgetBypassGrant::REASON_CONVERSATION_BYPASS));
            }
            $toolDefinition = ToolDefinitions::forPackages($conversation->findLoadedAISkills($loadedCapabilitiesMessage)->getPackages())
                ->getByName((string)($toolCall->name ?? ''));
            // a continued call runs under the limit its turn gave it, never the tool's turn ceiling
            $limitSeconds = $mCPToolGatePass->isContinuationOfTurnCall && $mCPToolGatePass->continuationLimitSeconds !== null
                ? $mCPToolGatePass->continuationLimitSeconds
                : $this->findLimitSeconds($toolDefinition);
            return $this->executeUnderAlarm($toolCall, $conversation, $mCPToolGatePass, $sourceUserMessage, $loadedCapabilitiesMessage, $limitSeconds);
        } finally {
            $aIUsageEnvelopesService->closeEnvelope($usageEnvelopeContext);
        }
    }

    /**
     * The tool's limit as a SIGALRM (the timeout is the call's FAILED outcome); without pcntl the call runs unbounded and
     * the job's deadline is the backstop.
     *
     * @throws Throwable
     */
    protected function executeUnderAlarm(
        ToolCall $toolCall,
        AIConversation $conversation,
        MCPToolGatePass $mCPToolGatePass,
        AIConversationMessage $sourceUserMessage,
        AIConversationMessage $loadedCapabilitiesMessage,
        int $limitSeconds
    ): ToolResult {
        $executionService = $this->executionService();
        if (!AgentToolExecutionAlarm::isSupported()) {
            return $executionService->executeToolCallWithGatePass($toolCall, $conversation, $mCPToolGatePass, $sourceUserMessage, $loadedCapabilitiesMessage);
        }
        $agentToolExecutionAlarm = new AgentToolExecutionAlarm();
        $agentToolExecutionAlarm->arm((string)($toolCall->name ?? '?'), $limitSeconds);
        try {
            $toolResult = $executionService->executeToolCallWithGatePass($toolCall, $conversation, $mCPToolGatePass, $sourceUserMessage, $loadedCapabilitiesMessage);
        } finally {
            $agentToolExecutionAlarm->disarm();
        }
        return $this->buildResultOfCallThatReachedItsLimit($agentToolExecutionAlarm, $toolResult);
    }

    /**
     * The SIGALRM handler of {@see executeUnderAlarm()}: ends the running call with the timeout.
     *
     * @throws AgentToolExecutionTimeoutException while a call is guarded
     */
    public function abortExecutionOnAlarm(): void
    {
        if ($this->toolNameUnderAlarm === null) {
            return;
        }
        throw new AgentToolExecutionTimeoutException($this->toolNameUnderAlarm, $this->alarmSeconds);
    }

    /** The call of the row as a FAILED outcome (its name and arguments from the turn's row when it can be read). */
    protected function buildToolCallOfRow(AgentBackgroundToolCall $agentBackgroundToolCall): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->name = (string)($agentBackgroundToolCall->toolName ?? '');
        return $toolCall;
    }

    /**
     * The short outcome of the job (its notification): the run time and where the full result follows, or the failure
     * with what may persist. Never "nothing was saved", except the result says `applied: false`.
     */
    public function buildJobOutcome(AgentBackgroundJob $agentBackgroundJob, AgentBackgroundToolCall $agentBackgroundToolCall): AgentBackgroundJobOutcome
    {
        $toolName = (string)($agentBackgroundToolCall->toolName ?? $agentBackgroundJob->toolName ?? '?');
        $runSeconds = $agentBackgroundToolCall->getRunSeconds($this->createNow());
        $outcomeToolCall = $agentBackgroundToolCall->outcomeToolCall ?? null;
        if ($outcomeToolCall instanceof ToolCall && !$outcomeToolCall->isError()) {
            return AgentBackgroundJobOutcome::create(
                // the run time stands in the head and the fact line of the notification already ("ran 4 min 55 s",
                // "295 s"): a third time in the text was noise
                '`' . $toolName . '` finished. Its full result follows as a tool result.',
                null,
                null,
                (float)$runSeconds
            );
        }
        if ($outcomeToolCall instanceof ToolCall) {
            $failureText = trim($outcomeToolCall->getResultTextHead(300));
            $structuredContent = $outcomeToolCall->getResultStructuredContent();
            // a failure that names its consequence itself (the worker that stopped) gets only the advice: "may persist"
            // twice in one notification read as two failures
            $consequence = match (true) {
                is_array($structuredContent) && ($structuredContent['applied'] ?? null) === false => 'Nothing was saved.',
                // the crash of the worker says it all itself
                str_contains($failureText, 'check before you retry') => '',
                str_contains($failureText, 'may persist') => 'Check before you retry.',
                default => 'What it changed before the failure may persist; check before you retry.',
            };
            return AgentBackgroundJobOutcome::create(
                rtrim('FAILED: ' . ($failureText !== '' ? rtrim($failureText, '.') : 'the call failed') . '. ' . $consequence),
                null,
                null,
                (float)$runSeconds
            );
        }
        return AgentBackgroundJobOutcome::create(match ($agentBackgroundJob->state ?? null) {
            AgentBackgroundJob::STATE_TIMED_OUT => '`' . $toolName . '` was stopped at its deadline after ' . $agentBackgroundJob->getRunSeconds($this->createNow()) . ' s. What it changed before may persist; check before you retry.',
            AgentBackgroundJob::STATE_CANCELLED => '`' . $toolName . '` was stopped. What it changed before may persist; check before you retry.',
            default => '`' . $toolName . '` ended without a result. What it changed before may persist; check before you retry.',
        });
    }

    // ---- after the notification ----

    /**
     * The full results of detached calls whose notification this turn read: for every row of the root that is
     * detached, has its outcome, has no result row yet and whose job was reported by notification, one platform-written
     * tool-call row of the same tool (`toolCallId` `bgjob-<job>`, the whole outcome, {@see ToolCall::$isBackgroundJobResult}),
     * stamped exactly once in one fenced write under the run. Then the work after a call
     * ({@see AgentCompletedToolCallFollowUpsService::runAfterStepWorkOfToolCall()}) on that row, its persist, and the
     * injection screening of its result. A root with a notification still waiting for the hand-over appends nothing
     * now: its result row follows the notification at the next step head.
     *
     * @return int The result rows appended
     * @throws AgentRunClaimLostException
     * @throws Throwable
     */
    public function appendResultRowsOfReadJobEnds(
        AgentRun $agentRun,
        AgentChildTurnRunnerInterface $agentChildTurnRunner,
        AIConversation $conversation,
        AgentTransientMessageIds $transientMessageIds,
        ?string $modelNameOverride,
        ?AgentConsoleStream $consoleStream,
        bool $emitRealtimeSignal,
        bool $asyncDelegations
    ): int {
        if (!isset($conversation->id) || !isset($conversation->messages) || $conversation->isDelegation() || !$conversation->hasBackgroundJobHistory()) {
            return 0;
        }
        $agentBackgroundToolCalls = $this->findToolCallsWithResultOwedAfterNotification((int)$conversation->id);
        if ($agentBackgroundToolCalls->isEmpty()) {
            return 0;
        }
        // a notification reported before the read above is handed over already or still waiting: the result never
        // stands before its notification
        if ($this->messagesService()->hasSignalWaitingForRunningTurn($conversation)) {
            return 0;
        }
        $appendedCount = 0;
        // every result owed after a notification already read goes in before the next model call; the page of
        // RESULT_ROWS_PER_STEP_LIMIT is only the read size (a ninth result left for later could be missing from an
        // answer that ends the turn)
        $pageCount = 0;
        while (!$agentBackgroundToolCalls->isEmpty() && $pageCount < self::RESULT_ROW_PAGES_PER_STEP_LIMIT) {
            $pageCount++;
            $appendedCount += $this->appendResultRowsOfPage(
                $agentBackgroundToolCalls, $agentRun, $agentChildTurnRunner, $conversation, $transientMessageIds, $modelNameOverride, $consoleStream, $emitRealtimeSignal, $asyncDelegations
            );
            $agentBackgroundToolCalls = $agentBackgroundToolCalls->count() < self::RESULT_ROWS_PER_STEP_LIMIT
                ? AgentBackgroundToolCalls::newInstance()
                : $this->findToolCallsWithResultOwedAfterNotification((int)$conversation->id);
        }
        return $appendedCount;
    }

    /**
     * The result rows of one page, each with its work after a call, its persist and its screening.
     *
     * @param AgentBackgroundToolCalls $agentBackgroundToolCalls
     * @return int The result rows appended
     * @throws AgentRunClaimLostException
     * @throws Throwable
     */
    protected function appendResultRowsOfPage(
        AgentBackgroundToolCalls $agentBackgroundToolCalls,
        AgentRun $agentRun,
        AgentChildTurnRunnerInterface $agentChildTurnRunner,
        AIConversation $conversation,
        AgentTransientMessageIds $transientMessageIds,
        ?string $modelNameOverride,
        ?AgentConsoleStream $consoleStream,
        bool $emitRealtimeSignal,
        bool $asyncDelegations
    ): int {
        $appendedCount = 0;
        foreach ($agentBackgroundToolCalls as $agentBackgroundToolCall) {
            $resultMessage = $this->appendResultRow($agentRun, $conversation, $agentBackgroundToolCall, $transientMessageIds, $consoleStream, $emitRealtimeSignal);
            if ($resultMessage === null) {
                continue;
            }
            $appendedCount++;
            $resultToolCall = $resultMessage->toolCall;
            $toolEmittedRowCountBeforeFollowUps = $conversation->messages->countToolEmittedRows();
            $this->completedToolCallFollowUpsService()->runAfterStepWorkOfToolCall(
                $agentRun,
                $agentChildTurnRunner,
                $conversation,
                $resultToolCall,
                $resultMessage,
                $toolEmittedRowCountBeforeFollowUps,
                $transientMessageIds,
                $modelNameOverride,
                $consoleStream,
                $emitRealtimeSignal,
                $asyncDelegations
            );
            $this->messagesService()->persistMessageUnderRun($agentRun, $resultMessage, $consoleStream, $emitRealtimeSignal);
            $this->screeningService()->startScreeningOfUntrustedToolResults($conversation, [$resultMessage]);
        }
        return $appendedCount;
    }

    /**
     * One result row: the stamp (`resultAppendedAt IS NULL`) and the row in one fenced write under the run; null when
     * another turn stamped first.
     *
     * @throws AgentRunClaimLostException
     * @throws Throwable
     */
    protected function appendResultRow(
        AgentRun $agentRun,
        AIConversation $conversation,
        AgentBackgroundToolCall $agentBackgroundToolCall,
        AgentTransientMessageIds $transientMessageIds,
        ?AgentConsoleStream $consoleStream,
        bool $emitRealtimeSignal
    ): ?AIConversationMessage {
        $outcomeToolCall = $agentBackgroundToolCall->outcomeToolCall ?? null;
        if (!$outcomeToolCall instanceof ToolCall) {
            return null;
        }
        $messagesService = $this->messagesService();
        $resultMessage = null;
        $writeScope = $messagesService->openClaimFencedWrite($conversation, $this->runClaimsService()->getRunTokenClaimedInThisProcess($conversation));
        try {
            $appendedAt = $this->createNow();
            if ($this->updateResultAppended($agentBackgroundToolCall, $appendedAt)) {
                $resultMessage = $messagesService->appendNewMessage(
                    $conversation,
                    $transientMessageIds,
                    AIConversationMessage::MESSAGE_TOOL_CALL,
                    '',
                    authorType: AIConversationMessage::AUTHOR_ASSISTANT
                );
                $this->attachResultToolCall($resultMessage, $this->buildResultToolCall($agentBackgroundToolCall, $outcomeToolCall));
                $messagesService->persistMessageUnderRun($agentRun, $resultMessage, $consoleStream, $emitRealtimeSignal);
                $this->updateResultMessageId($agentBackgroundToolCall, (int)$resultMessage->id);
            }
        } catch (Throwable $appendFailure) {
            $messagesService->rollBackClaimFencedWrite($writeScope, $appendFailure);
        }
        $messagesService->commitClaimFencedWrite($writeScope);
        if ($resultMessage !== null) {
            $this->aiTrace('backgroundToolCall.resultAppended', [
                'agentBackgroundJobId' => $agentBackgroundToolCall->agentBackgroundJobId ?? null,
                'conversationId' => $conversation->id ?? null,
                'messageId' => $resultMessage->id ?? null,
            ]);
        }
        return $resultMessage;
    }

    /**
     * Attaches the result row's call with the status of its outcome: {@see AIConversationMessage::attachPendingToolCall()}
     * sets PENDING, and a PENDING result row was never screened ({@see \DDD\Domain\AI\Services\Conversations\AgentToolResultScreeningService} reads COMPLETED
     * rows only) and showed as running in the trace.
     */
    public function attachResultToolCall(AIConversationMessage $resultMessage, ToolCall $resultToolCall): void
    {
        $outcomeStatus = $resultToolCall->status ?? null;
        $resultMessage->attachPendingToolCall($resultToolCall);
        $resultToolCall->status = $outcomeStatus ?? AIConversationMessage::STATUS_COMPLETED;
    }

    /** @var string The answer the reaper writes into the call row of a turn that died inside the window (`%d` = the job) */
    public const string TURN_DIED_IN_WINDOW_ANSWER = 'The turn that waited for this call stopped; the call ran on as background job #%d. '
        . self::DETACHED_RESULT_FOLLOWS_SENTENCE;

    /**
     * The call row of a turn that died inside the window stays PENDING: no turn writes its answer, the activity showed it
     * as queued and the turn as running for good, and the model read a call without an answer before the notification
     * The reaper answers it as a detach would, before it ends the job.
     */
    protected function settleCallRowLeftPending(AgentBackgroundToolCall $agentBackgroundToolCall): void
    {
        $messagesService = $this->messagesService();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $callMessage = $messagesService->find((int)($agentBackgroundToolCall->toolCallMessageId ?? 0), useEntityRegistrCache: false);
            $callToolCall = $callMessage instanceof AIConversationMessage ? ($callMessage->toolCall ?? null) : null;
            if (!$callToolCall instanceof ToolCall || !self::isCallRowLeftPending($callToolCall)) {
                return;
            }
            self::answerCallRowLeftPending($callToolCall, (int)$agentBackgroundToolCall->agentBackgroundJobId);
            $messagesService->persistToolCall($callMessage);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** Whether the call row was never answered (its turn died before the detach or the adoption wrote it). */
    public static function isCallRowLeftPending(ToolCall $callToolCall): bool
    {
        return in_array($callToolCall->status ?? null, [null, AIConversationMessage::STATUS_PENDING], true);
    }

    /** The detach answer of a call whose turn died inside the window: completed, platform text, the job named. */
    public static function answerCallRowLeftPending(ToolCall $callToolCall, int $agentBackgroundJobId): void
    {
        $callToolCall->result = sprintf(self::TURN_DIED_IN_WINDOW_ANSWER, $agentBackgroundJobId);
        $callToolCall->markCompleted();
        $callToolCall->isDetachedToBackgroundJob = true;
        $callToolCall->returnedUntrustedContent = false;
        $callToolCall->backgroundJobId = $agentBackgroundJobId;
        $callToolCall->executionLease = null;
    }

    /** The result row's call: the same tool and arguments, the model's id `bgjob-<job>`, the whole outcome. */
    public function buildResultToolCall(AgentBackgroundToolCall $agentBackgroundToolCall, ToolCall $outcomeToolCall): ToolCall
    {
        $resultToolCall = new ToolCall();
        $resultToolCall->toolCallId = self::RESULT_ROW_TOOL_CALL_ID_PREFIX . (int)$agentBackgroundToolCall->agentBackgroundJobId;
        $resultToolCall->name = $outcomeToolCall->name ?? $agentBackgroundToolCall->toolName;
        $resultToolCall->arguments = $outcomeToolCall->arguments;
        $resultToolCall->deliveredThroughCallTool = $outcomeToolCall->deliveredThroughCallTool;
        $resultToolCall->effect = $outcomeToolCall->effect;
        $resultToolCall->adoptOutcomeOf($outcomeToolCall);
        $resultToolCall->executionLease = null;
        $resultToolCall->backgroundJobId = (int)$agentBackgroundToolCall->agentBackgroundJobId;
        $resultToolCall->isBackgroundJobResult = true;
        return $resultToolCall;
    }

    // ---- reaper ----

    /**
     * The reaper's addition: the outcome of an attached call that no turn took (the turn died inside the window) —
     * older than {@see OUTCOME_LEFT_LYING_AFTER_SECONDS}, its job unreported — is detached and its job ended (the
     * notification, the result row after it).
     *
     * @return int The jobs ended
     * @throws Throwable
     */
    public function detachOutcomesLeftLying(): int
    {
        $endedCount = 0;
        $endedBefore = DateTime::fromTimestamp($this->createNow()->getTimestamp() - self::OUTCOME_LEFT_LYING_AFTER_SECONDS);
        foreach ($this->findAttachedOutcomesLeftLying($endedBefore, AgentBackgroundJobsService::REAPER_PASS_ROW_LIMIT) as $agentBackgroundToolCall) {
            try {
                if (!$this->updateDetachedWithOutcome($agentBackgroundToolCall, $this->createNow())) {
                    continue;
                }
                $agentBackgroundJob = $this->jobsService()->findJobWithoutCache((int)$agentBackgroundToolCall->agentBackgroundJobId);
                $outcomeToolCall = $agentBackgroundToolCall->outcomeToolCall ?? null;
                if (!$agentBackgroundJob instanceof AgentBackgroundJob || !$outcomeToolCall instanceof ToolCall) {
                    continue;
                }
                $this->settleCallRowLeftPending($agentBackgroundToolCall);
                $endedCount += $this->endJobOfDetachedCall($agentBackgroundJob, $agentBackgroundToolCall, $outcomeToolCall) ? 1 : 0;
            } catch (Throwable $reapFailure) {
                $this->logFailure($reapFailure, 'an outcome left lying was not reported', null, ['agentBackgroundJobId' => $agentBackgroundToolCall->agentBackgroundJobId ?? null]);
            }
        }
        // an outcome the turn adopted inside the window (its job stamped TOOL_RESULT) whose call row the turn never
        // persisted because it died right after the adoption: the row gets the outcome as the turn would have written it
        foreach ($this->findAdoptedOutcomesWithCallRowLeftPending($endedBefore, AgentBackgroundJobsService::REAPER_PASS_ROW_LIMIT) as $agentBackgroundToolCall) {
            try {
                $endedCount += $this->answerCallRowLeftPendingWithItsOutcome($agentBackgroundToolCall) ? 1 : 0;
            } catch (Throwable $reapFailure) {
                $this->logFailure($reapFailure, 'an adopted outcome was not written into its call row', null, ['agentBackgroundJobId' => $agentBackgroundToolCall->agentBackgroundJobId ?? null]);
            }
        }
        // a detached call whose worker stored the outcome and died before it ended the job
        foreach ($this->findDetachedOutcomesOfRunningJobs($endedBefore, AgentBackgroundJobsService::REAPER_PASS_ROW_LIMIT) as $agentBackgroundToolCall) {
            try {
                $agentBackgroundJob = $this->jobsService()->findJobWithoutCache((int)$agentBackgroundToolCall->agentBackgroundJobId);
                $outcomeToolCall = $agentBackgroundToolCall->outcomeToolCall ?? null;
                if (!$agentBackgroundJob instanceof AgentBackgroundJob || !$agentBackgroundJob->isRunning() || !$outcomeToolCall instanceof ToolCall) {
                    continue;
                }
                $endedCount += $this->endJobOfDetachedCall($agentBackgroundJob, $agentBackgroundToolCall, $outcomeToolCall) ? 1 : 0;
            } catch (Throwable $reapFailure) {
                $this->logFailure($reapFailure, 'the job of a detached outcome was not ended', null, ['agentBackgroundJobId' => $agentBackgroundToolCall->agentBackgroundJobId ?? null]);
            }
        }
        return $endedCount;
    }

    // ---- reads ----

    /** The row of a job read past the registry cache (rights lifted); null when it is gone. */
    public function findToolCallOfJobWithoutCache(int $agentBackgroundJobId): ?AgentBackgroundToolCall
    {
        $queryBuilder = DBAgentBackgroundToolCalls::createQueryBuilder();
        $baseModelAlias = DBAgentBackgroundToolCalls::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.agentBackgroundJobId = :agentBackgroundJobId")
            ->setParameter('agentBackgroundJobId', $agentBackgroundJobId)
            ->setMaxResults(1);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundToolCall = $this->getEntityRepoClassInstance()->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentBackgroundToolCall instanceof AgentBackgroundToolCall ? $agentBackgroundToolCall : null;
    }

    /**
     * The job of the same call (tool and arguments) of the root that is still unreported; null when none runs.
     *
     * @throws Throwable
     */
    public function findUnreportedJobIdOfTheSameCall(int $rootConversationId, string $toolName, string $argumentsHash): ?int
    {
        $agentBackgroundJobId = $this->getConnection()->fetchOne(
            'SELECT `toolCall`.`agentBackgroundJobId` FROM `' . $this->getTableName() . '` `toolCall`'
            . ' INNER JOIN `' . $this->getJobTableName() . '` `job` ON `job`.`id` = `toolCall`.`agentBackgroundJobId`'
            . ' WHERE `toolCall`.`rootConversationId` = :rootConversationId AND `toolCall`.`toolName` = :toolName'
            . ' AND `toolCall`.`argumentsHash` = :argumentsHash AND `job`.`reportedAt` IS NULL'
            . ' ORDER BY `toolCall`.`id` DESC',
            ['rootConversationId' => $rootConversationId, 'toolName' => $toolName, 'argumentsHash' => $argumentsHash]
        );
        return $agentBackgroundJobId !== false && $agentBackgroundJobId !== null ? (int)$agentBackgroundJobId : null;
    }

    /**
     * The rows of the root whose result is owed after their notification (detached, outcome stored, no result row,
     * job reported by notification), oldest first.
     *
     * @param int $rootConversationId
     * @return AgentBackgroundToolCalls
     * @throws Throwable
     */
    public function findToolCallsWithResultOwedAfterNotification(int $rootConversationId): AgentBackgroundToolCalls
    {
        $agentBackgroundToolCallIds = $this->getConnection()->fetchFirstColumn(
            'SELECT `toolCall`.`id` FROM `' . $this->getTableName() . '` `toolCall`'
            . ' INNER JOIN `' . $this->getJobTableName() . '` `job` ON `job`.`id` = `toolCall`.`agentBackgroundJobId`'
            . ' WHERE `toolCall`.`rootConversationId` = :rootConversationId AND `toolCall`.`resultAppendedAt` IS NULL'
            . ' AND `toolCall`.`deliveryMode` = :detached AND `toolCall`.`endedAt` IS NOT NULL'
            . ' AND `job`.`reportKind` = :notification'
            . ' ORDER BY `toolCall`.`id` ASC LIMIT ' . self::RESULT_ROWS_PER_STEP_LIMIT,
            [
                'rootConversationId' => $rootConversationId,
                'detached' => AgentBackgroundToolCall::DELIVERY_DETACHED,
                'notification' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION,
            ]
        );
        return $this->findToolCallsByIds($agentBackgroundToolCallIds);
    }

    /**
     * Attached rows with an outcome ended before `$endedBefore` whose job is unreported (a turn died inside the window).
     *
     * @param DateTime $endedBefore
     * @param int $limit
     * @return AgentBackgroundToolCalls
     * @throws Throwable
     */
    protected function findAttachedOutcomesLeftLying(DateTime $endedBefore, int $limit): AgentBackgroundToolCalls
    {
        $agentBackgroundToolCallIds = $this->getConnection()->fetchFirstColumn(
            'SELECT `toolCall`.`id` FROM `' . $this->getTableName() . '` `toolCall`'
            . ' INNER JOIN `' . $this->getJobTableName() . '` `job` ON `job`.`id` = `toolCall`.`agentBackgroundJobId`'
            . ' WHERE `toolCall`.`deliveryMode` = :attached AND `toolCall`.`endedAt` IS NOT NULL AND `toolCall`.`endedAt` < :endedBefore'
            . ' AND `job`.`reportedAt` IS NULL'
            . ' ORDER BY `toolCall`.`id` ASC LIMIT ' . $limit,
            ['attached' => AgentBackgroundToolCall::DELIVERY_ATTACHED, 'endedBefore' => $this->formatMoment($endedBefore)]
        );
        return $this->findToolCallsByIds($agentBackgroundToolCallIds);
    }

    /**
     * The call row of an outcome the turn adopted (job reported `TOOL_RESULT`) still PENDING: answered with the whole
     * outcome ({@see ToolCall::adoptOutcomeOf()}), as the dead turn would have persisted it. An answered row is left alone.
     *
     * @throws Throwable
     */
    protected function answerCallRowLeftPendingWithItsOutcome(AgentBackgroundToolCall $agentBackgroundToolCall): bool
    {
        $outcomeToolCall = $agentBackgroundToolCall->outcomeToolCall ?? null;
        if (!$outcomeToolCall instanceof ToolCall) {
            return false;
        }
        $messagesService = $this->messagesService();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $callMessage = $messagesService->find((int)($agentBackgroundToolCall->toolCallMessageId ?? 0), useEntityRegistrCache: false);
            $callToolCall = $callMessage instanceof AIConversationMessage ? ($callMessage->toolCall ?? null) : null;
            if (!$callToolCall instanceof ToolCall || !self::isCallRowLeftPending($callToolCall)) {
                return false;
            }
            $callToolCall->adoptOutcomeOf($outcomeToolCall);
            $callToolCall->backgroundJobId = (int)$agentBackgroundToolCall->agentBackgroundJobId;
            $callToolCall->executionLease = null;
            $messagesService->persistToolCall($callMessage);
            return true;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Attached rows with an outcome the turn adopted (job reported `TOOL_RESULT`) whose call row is still PENDING, ended
     * between a day and `$endedBefore` ago.
     *
     * @param DateTime $endedBefore
     * @param int $limit
     * @return AgentBackgroundToolCalls
     * @throws Throwable
     */
    protected function findAdoptedOutcomesWithCallRowLeftPending(DateTime $endedBefore, int $limit): AgentBackgroundToolCalls
    {
        $messageTableName = DBAIConversationMessageModel::getTableName();
        $callStatusSql = EntityManagerFactory::getDialect()->jsonFieldText('`callMessage`.`toolCall`', 'status');
        $agentBackgroundToolCallIds = $this->getConnection()->fetchFirstColumn(
            'SELECT `toolCall`.`id` FROM `' . $this->getTableName() . '` `toolCall`'
            . ' INNER JOIN `' . $this->getJobTableName() . '` `job` ON `job`.`id` = `toolCall`.`agentBackgroundJobId`'
            . " INNER JOIN `{$messageTableName}` `callMessage` ON `callMessage`.`id` = `toolCall`.`toolCallMessageId`"
            . ' WHERE `toolCall`.`deliveryMode` = :attached AND `toolCall`.`endedAt` IS NOT NULL'
            . ' AND `toolCall`.`endedAt` < :endedBefore AND `toolCall`.`endedAt` > :endedAfter'
            . ' AND `job`.`reportKind` = :toolResult'
            . " AND COALESCE({$callStatusSql}, :pending) = :pending"
            . ' ORDER BY `toolCall`.`id` ASC LIMIT ' . $limit,
            [
                'attached' => AgentBackgroundToolCall::DELIVERY_ATTACHED,
                'endedBefore' => $this->formatMoment($endedBefore),
                'endedAfter' => $this->formatMoment(DateTime::fromTimestamp($endedBefore->getTimestamp() - 86400)),
                'toolResult' => AgentBackgroundJob::REPORT_KIND_TOOL_RESULT,
                'pending' => AIConversationMessage::STATUS_PENDING,
            ]
        );
        return $this->findToolCallsByIds($agentBackgroundToolCallIds);
    }

    /**
     * Detached rows with their outcome stored before `$endedBefore` whose job still runs.
     *
     * @param DateTime $endedBefore
     * @param int $limit
     * @return AgentBackgroundToolCalls
     * @throws Throwable
     */
    protected function findDetachedOutcomesOfRunningJobs(DateTime $endedBefore, int $limit): AgentBackgroundToolCalls
    {
        $agentBackgroundToolCallIds = $this->getConnection()->fetchFirstColumn(
            'SELECT `toolCall`.`id` FROM `' . $this->getTableName() . '` `toolCall`'
            . ' INNER JOIN `' . $this->getJobTableName() . '` `job` ON `job`.`id` = `toolCall`.`agentBackgroundJobId`'
            . ' WHERE `toolCall`.`deliveryMode` = :detached AND `toolCall`.`endedAt` IS NOT NULL AND `toolCall`.`endedAt` < :endedBefore'
            . ' AND `job`.`state` = :running'
            . ' ORDER BY `toolCall`.`id` ASC LIMIT ' . $limit,
            ['detached' => AgentBackgroundToolCall::DELIVERY_DETACHED, 'endedBefore' => $this->formatMoment($endedBefore), 'running' => AgentBackgroundJob::STATE_RUNNING]
        );
        return $this->findToolCallsByIds($agentBackgroundToolCallIds);
    }

    /**
     * The rows of the given ids (rights lifted, past the registry cache), oldest first.
     *
     * @param int[]|string[] $agentBackgroundToolCallIds
     * @return AgentBackgroundToolCalls
     * @throws Throwable
     */
    protected function findToolCallsByIds(array $agentBackgroundToolCallIds): AgentBackgroundToolCalls
    {
        if ($agentBackgroundToolCallIds === []) {
            return AgentBackgroundToolCalls::newInstance();
        }
        $queryBuilder = DBAgentBackgroundToolCalls::createQueryBuilder();
        $baseModelAlias = DBAgentBackgroundToolCalls::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.id IN (:ids)")
            ->setParameter('ids', array_map('intval', $agentBackgroundToolCallIds))
            ->orderBy("{$baseModelAlias}.id", 'ASC');
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundToolCalls = $this->getEntitySetRepoClassInstance()->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentBackgroundToolCalls instanceof AgentBackgroundToolCalls ? $agentBackgroundToolCalls : AgentBackgroundToolCalls::newInstance();
    }

    /**
     * What the turn reads inside the window: the outcome's end stamp and the stop stamp; null when the row is gone.
     *
     * @param AgentBackgroundToolCall $agentBackgroundToolCall
     * @return AgentBackgroundToolCallWindowState|null
     * @throws Throwable
     */
    protected function readWindowState(AgentBackgroundToolCall $agentBackgroundToolCall): ?AgentBackgroundToolCallWindowState
    {
        $row = $this->getConnection()->fetchAssociative(
            'SELECT `endedAt`, `cancelledAt` FROM `' . $this->getTableName() . '` WHERE `id` = :id',
            ['id' => (int)$agentBackgroundToolCall->id]
        );
        if ($row === false) {
            return null;
        }
        $endedAt = $row['endedAt'] ?? null;
        $cancelledAt = $row['cancelledAt'] ?? null;
        return AgentBackgroundToolCallWindowState::fromStoredStamps(
            $endedAt !== null ? (string)$endedAt : null,
            $cancelledAt !== null ? (string)$cancelledAt : null
        );
    }

    /** @throws Throwable */
    protected function readDeliveryMode(AgentBackgroundToolCall $agentBackgroundToolCall): ?string
    {
        $deliveryMode = $this->getConnection()->fetchOne(
            'SELECT `deliveryMode` FROM `' . $this->getTableName() . '` WHERE `id` = :id',
            ['id' => (int)$agentBackgroundToolCall->id]
        );
        return $deliveryMode !== false && $deliveryMode !== null ? (string)$deliveryMode : null;
    }

    // ---- the conditional statements ----

    /**
     * The row of the call, written with the rights lifted (`ATTACHED`).
     *
     * @throws Throwable
     */
    protected function insertToolCallRow(
        AgentBackgroundJob $agentBackgroundJob,
        ToolCall $toolCall,
        AIConversationMessage $callMessage,
        MCPToolGatePass $mCPToolGatePass,
        AIConversationMessage $sourceUserMessage,
        AIConversationMessage $loadedCapabilitiesMessage
    ): AgentBackgroundToolCall {
        $agentBackgroundToolCall = AgentBackgroundToolCall::newInstance();
        $agentBackgroundToolCall->agentBackgroundJobId = (int)$agentBackgroundJob->id;
        $agentBackgroundToolCall->rootConversationId = (int)$agentBackgroundJob->rootConversationId;
        $agentBackgroundToolCall->accountId = (int)$agentBackgroundJob->accountId;
        $agentBackgroundToolCall->toolCallMessageId = (int)$callMessage->id;
        $agentBackgroundToolCall->toolName = mb_substr((string)$toolCall->name, 0, 128);
        $agentBackgroundToolCall->argumentsHash = $this->buildArgumentsHash($toolCall, (int)$agentBackgroundJob->rootConversationId);
        $agentBackgroundToolCall->sourceUserMessageId = (int)$sourceUserMessage->id;
        $agentBackgroundToolCall->loadedCapabilitiesMessageId = (int)$loadedCapabilitiesMessage->id;
        $agentBackgroundToolCall->gatePass = $mCPToolGatePass;
        $agentBackgroundToolCall->deliveryMode = AgentBackgroundToolCall::DELIVERY_ATTACHED;
        $agentBackgroundToolCall->executionStartedAt = null;
        $agentBackgroundToolCall->detachedAt = null;
        $agentBackgroundToolCall->endedAt = null;
        $agentBackgroundToolCall->cancelledAt = null;
        $agentBackgroundToolCall->outcomeToolCall = null;
        $agentBackgroundToolCall->resultAppendedAt = null;
        $agentBackgroundToolCall->resultMessageId = null;
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundToolCall->insert();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentBackgroundToolCall;
    }

    /**
     * The worker claims the execution: once, and never after a stop.
     *
     * @throws Throwable
     */
    public function claimExecution(AgentBackgroundToolCall $agentBackgroundToolCall, DateTime $now): bool
    {
        $claimed = (int)$this->getConnection()->executeStatement(
            // the job's state in the same statement: a stop or a deadline that ended the job before its cancel reached
            // this row leaves nothing to claim
            'UPDATE `' . $this->getTableName() . '` SET `executionStartedAt` = :now'
            . ' WHERE `id` = :id AND `executionStartedAt` IS NULL AND `cancelledAt` IS NULL'
            . ' AND EXISTS (SELECT 1 FROM `' . $this->getJobTableName() . '` WHERE `' . $this->getJobTableName() . '`.`id` = :agentBackgroundJobId'
            . ' AND `' . $this->getJobTableName() . '`.`state` = :running)',
            [
                'now' => $this->formatMoment($now),
                'id' => (int)$agentBackgroundToolCall->id,
                'agentBackgroundJobId' => (int)$agentBackgroundToolCall->agentBackgroundJobId,
                'running' => AgentBackgroundJob::STATE_RUNNING,
            ]
        ) === 1;
        $this->forgetToolCallInRegistry($agentBackgroundToolCall);
        if ($claimed) {
            $agentBackgroundToolCall->executionStartedAt = $now;
        }
        return $claimed;
    }

    /**
     * The worker stores the outcome: once, and only while the job runs — an outcome after the job ended (a stop, the
     * deadline) is dropped, so no result row is owed for a job whose end was reported without it.
     *
     * @throws Throwable
     */
    public function storeOutcome(AgentBackgroundToolCall $agentBackgroundToolCall, ToolCall $outcomeToolCall, DateTime $now): bool
    {
        $outcomeToolCallJson = json_encode($outcomeToolCall->mapToRepository(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $rootConversationId = $agentBackgroundToolCall->rootConversationId ?? null;
        if ($rootConversationId !== null) {
            // a private conversation's outcome is stored encoded (tool and skill names, states stay plain); a locked
            // one throws: nothing is stored and the outcome stays owed
            /** @var AIConversationContentCodecService $aIConversationContentCodecService */
            $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
            $outcomeToolCallJson = $aIConversationContentCodecService->encodeJsonDocument(
                (int)$rootConversationId,
                $outcomeToolCallJson,
                AIConversationContentFields::BACKGROUND_TOOL_CALL_OUTCOME_TOOL_CALL
            );
        }
        $stored = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `outcomeToolCall` = :outcomeToolCall, `endedAt` = :now'
            . ' WHERE `id` = :id AND `outcomeToolCall` IS NULL'
            . ' AND EXISTS (SELECT 1 FROM `' . $this->getJobTableName() . '` WHERE `' . $this->getJobTableName() . '`.`id` = :agentBackgroundJobId'
            . ' AND `' . $this->getJobTableName() . '`.`state` = :running)',
            [
                'outcomeToolCall' => $outcomeToolCallJson,
                'now' => $this->formatMoment($now),
                'id' => (int)$agentBackgroundToolCall->id,
                'agentBackgroundJobId' => (int)$agentBackgroundToolCall->agentBackgroundJobId,
                'running' => AgentBackgroundJob::STATE_RUNNING,
            ]
        ) === 1;
        $this->forgetToolCallInRegistry($agentBackgroundToolCall);
        if ($stored) {
            $agentBackgroundToolCall->outcomeToolCall = $outcomeToolCall;
            $agentBackgroundToolCall->endedAt = $now;
        }
        return $stored;
    }

    /**
     * The turn detaches: only while attached and without an outcome — 0 rows means the outcome is there.
     *
     * @throws Throwable
     */
    public function updateDetached(AgentBackgroundToolCall $agentBackgroundToolCall, DateTime $now): bool
    {
        $detached = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `deliveryMode` = :detached, `detachedAt` = :now'
            . ' WHERE `id` = :id AND `deliveryMode` = :attached AND `outcomeToolCall` IS NULL',
            [
                'detached' => AgentBackgroundToolCall::DELIVERY_DETACHED,
                'attached' => AgentBackgroundToolCall::DELIVERY_ATTACHED,
                'now' => $this->formatMoment($now),
                'id' => (int)$agentBackgroundToolCall->id,
            ]
        ) === 1;
        $this->forgetToolCallInRegistry($agentBackgroundToolCall);
        if ($detached) {
            $agentBackgroundToolCall->deliveryMode = AgentBackgroundToolCall::DELIVERY_DETACHED;
            $agentBackgroundToolCall->detachedAt = $now;
        }
        return $detached;
    }

    /**
     * The reaper detaches an outcome left lying: only while attached, with the outcome stored.
     *
     * @throws Throwable
     */
    protected function updateDetachedWithOutcome(AgentBackgroundToolCall $agentBackgroundToolCall, DateTime $now): bool
    {
        $detached = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `deliveryMode` = :detached, `detachedAt` = :now'
            . ' WHERE `id` = :id AND `deliveryMode` = :attached AND `outcomeToolCall` IS NOT NULL',
            [
                'detached' => AgentBackgroundToolCall::DELIVERY_DETACHED,
                'attached' => AgentBackgroundToolCall::DELIVERY_ATTACHED,
                'now' => $this->formatMoment($now),
                'id' => (int)$agentBackgroundToolCall->id,
            ]
        ) === 1;
        $this->forgetToolCallInRegistry($agentBackgroundToolCall);
        if ($detached) {
            $agentBackgroundToolCall->deliveryMode = AgentBackgroundToolCall::DELIVERY_DETACHED;
            $agentBackgroundToolCall->detachedAt = $now;
        }
        return $detached;
    }

    /**
     * The exactly-once stamp of the result row.
     *
     * @throws Throwable
     */
    public function updateResultAppended(AgentBackgroundToolCall $agentBackgroundToolCall, DateTime $now): bool
    {
        $stamped = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `resultAppendedAt` = :now WHERE `id` = :id AND `resultAppendedAt` IS NULL',
            ['now' => $this->formatMoment($now), 'id' => (int)$agentBackgroundToolCall->id]
        ) === 1;
        $this->forgetToolCallInRegistry($agentBackgroundToolCall);
        if ($stamped) {
            $agentBackgroundToolCall->resultAppendedAt = $now;
        }
        return $stamped;
    }

    /** @throws Throwable */
    protected function updateResultMessageId(AgentBackgroundToolCall $agentBackgroundToolCall, int $resultMessageId): void
    {
        $this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `resultMessageId` = :resultMessageId WHERE `id` = :id',
            ['resultMessageId' => $resultMessageId, 'id' => (int)$agentBackgroundToolCall->id]
        );
        $agentBackgroundToolCall->resultMessageId = $resultMessageId;
        $this->forgetToolCallInRegistry($agentBackgroundToolCall);
    }

    /**
     * The stop of the job's work ({@see AgentToolCallBackgroundJobProviderService::cancel()}): a worker that has not
     * claimed yet runs nothing; a running call runs to its end or its limit and its outcome is dropped (the job ended).
     * The cancel that makes the transition (`cancelledAt` was NULL, exactly once) closes the pass of the gates: a call no
     * worker claimed gets its pass handed back (the mandate's first use, a reserved consent) and its one audit row "never
     * ran"; a claimed call without an outcome whose job ended at its deadline gets its one audit row "outcome unknown"
     * (its worker died; a living one would have stored the outcome at its limit). Idempotent.
     *
     * @throws Throwable
     */
    public function cancelToolCallOfJob(int $agentBackgroundJobId, DateTime $now): bool
    {
        if (!$this->updateCancelledAt($agentBackgroundJobId, $now)) {
            return false;
        }
        $agentBackgroundToolCall = $this->findToolCallOfJobWithoutCache($agentBackgroundJobId);
        $gatePass = $agentBackgroundToolCall instanceof AgentBackgroundToolCall ? $this->findGatePassOfCallForRelease($agentBackgroundToolCall) : null;
        if (!$agentBackgroundToolCall instanceof AgentBackgroundToolCall || !$gatePass instanceof MCPToolGatePass || $agentBackgroundToolCall->hasOutcome()) {
            return true;
        }
        $toolName = (string)($agentBackgroundToolCall->toolName ?? '');
        try {
            if (($agentBackgroundToolCall->executionStartedAt ?? null) === null) {
                $this->toolExecutor()->releaseGatePassOfCallThatDidNotRun($gatePass, $toolName);
            } elseif ($this->jobsService()->findJobWithoutCache($agentBackgroundJobId)?->state === AgentBackgroundJob::STATE_TIMED_OUT) {
                $this->toolExecutor()->recordAuditOfBackgroundCallWithUnknownOutcome($gatePass, $toolName, sprintf(self::OUTCOME_UNKNOWN_AT_DEADLINE_TEXT, $toolName));
            }
            if (($agentBackgroundToolCall->deliveryMode ?? null) === AgentBackgroundToolCall::DELIVERY_ATTACHED
                && $this->jobsService()->findJobWithoutCache($agentBackgroundJobId)?->state === AgentBackgroundJob::STATE_TIMED_OUT
            ) {
                // still attached at the deadline: its turn died inside the window long ago (the deadline lies past the
                // tool's limit), and its call row would stay PENDING; it is answered as a detach would, the notification
                // with the end follows
                $this->settleCallRowLeftPending($agentBackgroundToolCall);
            }
        } catch (Throwable $closeFailure) {
            $this->logFailure($closeFailure, 'the pass of a stopped background tool call could not be closed', null, ['agentBackgroundJobId' => $agentBackgroundJobId]);
        }
        return true;
    }

    /**
     * `cancelledAt` where it is NULL; true when this statement made the transition.
     *
     * @throws Throwable
     */
    protected function updateCancelledAt(int $agentBackgroundJobId, DateTime $now): bool
    {
        return (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `cancelledAt` = :now WHERE `agentBackgroundJobId` = :agentBackgroundJobId AND `cancelledAt` IS NULL',
            ['now' => $this->formatMoment($now), 'agentBackgroundJobId' => $agentBackgroundJobId]
        ) === 1;
    }

    /**
     * The turn takes over a call no worker claimed (its message may be lost): `cancelledAt` where neither a claim nor a
     * cancel is stamped, in one statement — no worker claims it afterwards. The pass stays the turn's (the body runs in
     * the turn with it).
     *
     * @throws Throwable
     */
    protected function takeOverUnclaimedCall(AgentBackgroundToolCall $agentBackgroundToolCall, DateTime $now): bool
    {
        $takenOver = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `cancelledAt` = :now WHERE `id` = :id AND `executionStartedAt` IS NULL AND `cancelledAt` IS NULL',
            ['now' => $this->formatMoment($now), 'id' => (int)$agentBackgroundToolCall->id]
        ) === 1;
        $this->forgetToolCallInRegistry($agentBackgroundToolCall);
        if ($takenOver) {
            $agentBackgroundToolCall->cancelledAt = $now;
        }
        return $takenOver;
    }

    /**
     * The job of a call the turn answered itself (the outcome inside the window, a failed start): ended and reported
     * (`TOOL_RESULT`, `liveStatus = NULL`, `updated`) in ONE statement, where it still runs — no notification, the lost-report pass never sees it ended
     * and unreported.
     *
     * @return bool false: a stop or the deadline ended the job first
     * @throws Throwable
     */
    public function endJobAsReportedByTheTurn(AgentBackgroundJob $agentBackgroundJob, string $endState): bool
    {
        $now = $this->createNow();
        $ended = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getJobTableName() . '` SET `state` = :endState, `endedAt` = :now, `nextCheckAt` = NULL,'
            . ' `liveStatus` = NULL, `updated` = :now, `reportedAt` = :now, `reportKind` = :reportKind WHERE `id` = :id AND `state` = :running',
            [
                'endState' => $endState,
                'now' => $this->formatMoment($now),
                'reportKind' => AgentBackgroundJob::REPORT_KIND_TOOL_RESULT,
                'id' => (int)$agentBackgroundJob->id,
                'running' => AgentBackgroundJob::STATE_RUNNING,
            ]
        ) === 1;
        if (isset($agentBackgroundJob->id)) {
            DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentBackgroundJob::class, (int)$agentBackgroundJob->id);
        }
        if ($ended) {
            $agentBackgroundJob->state = $endState;
            $agentBackgroundJob->endedAt = $now;
            $agentBackgroundJob->nextCheckAt = null;
            $agentBackgroundJob->reportedAt = $now;
            $agentBackgroundJob->reportKind = AgentBackgroundJob::REPORT_KIND_TOOL_RESULT;
            $agentBackgroundJob->clearLiveStatusWhenEnded();
            $this->aiTrace('backgroundJob.reported', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'reportKind' => AgentBackgroundJob::REPORT_KIND_TOOL_RESULT]);
        }
        return $ended;
    }

    // ---- helpers ----

    /**
     * The pass of the gates of a call, also of a locked private conversation: its row then reads without the pass, and
     * the stored document gives the parts the release needs (package, mandate binding, reservations), never its text —
     * the gated arguments are left out and every encoded value is empty. Null when the row holds no pass.
     *
     * @throws Throwable
     */
    protected function findGatePassOfCallForRelease(AgentBackgroundToolCall $agentBackgroundToolCall): ?MCPToolGatePass
    {
        $gatePass = $agentBackgroundToolCall->gatePass ?? null;
        if ($gatePass instanceof MCPToolGatePass || !isset($agentBackgroundToolCall->id)) {
            return $gatePass instanceof MCPToolGatePass ? $gatePass : null;
        }
        // only a locked private conversation reads without its pass; any other row without one has none
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        $rootConversationId = (int)($agentBackgroundToolCall->rootConversationId ?? 0);
        if ($rootConversationId <= 0
            || !$aIConversationContentCodecService->isConversationContentPrivate($rootConversationId)
            || $aIConversationContentCodecService->isConversationContentUnlocked($rootConversationId)
        ) {
            return null;
        }
        $storedGatePassJson = $this->getConnection()->fetchOne(
            'SELECT `gatePass` FROM `' . $this->getTableName() . '` WHERE `id` = :id',
            ['id' => (int)$agentBackgroundToolCall->id]
        );
        $storedGatePass = is_string($storedGatePassJson) ? json_decode($storedGatePassJson) : null;
        if (!$storedGatePass instanceof \stdClass) {
            return null;
        }
        $storedGatePass->gatedArguments = new \stdClass();
        $storedGatePass = $this->emptyEncodedValuesOfStoredDocument($storedGatePass);
        $releasableGatePass = MCPToolGatePass::newInstance();
        $releasableGatePass->setPropertiesFromObject($storedGatePass, false);
        $releasableGatePass->gatedArguments = [];
        return $releasableGatePass;
    }

    /** A stored JSON value with every encoded text ({@see AIConversationContentCodecService::isEncodedText()}) emptied */
    protected function emptyEncodedValuesOfStoredDocument(mixed $storedValue): mixed
    {
        if (is_string($storedValue)) {
            return AIConversationContentCodecService::isEncodedText($storedValue) ? '' : $storedValue;
        }
        if (is_array($storedValue)) {
            return array_map([$this, 'emptyEncodedValuesOfStoredDocument'], $storedValue);
        }
        if ($storedValue instanceof \stdClass) {
            foreach (get_object_vars($storedValue) as $propertyName => $propertyValue) {
                $storedValue->$propertyName = $this->emptyEncodedValuesOfStoredDocument($propertyValue);
            }
        }
        return $storedValue;
    }

    /** md5 of the arguments as the model wrote them; in a private conversation a keyed hash of them (32 characters). */
    public function buildArgumentsHash(ToolCall $toolCall, ?int $rootConversationId = null): string
    {
        $argumentsJson = $toolCall->argumentsAsJson();
        $plainArgumentsHash = md5($argumentsJson);
        if ($rootConversationId === null || $rootConversationId <= 0) {
            return $plainArgumentsHash;
        }
        // a private conversation keys the hash (the arguments cannot be confirmed by guessing), cut to the column's 32
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return substr($aIConversationContentCodecService->calculateContentKeyHash($rootConversationId, $argumentsJson, $plainArgumentsHash), 0, 32);
    }

    /**
     * The limit of the call as a background job: #[MCPToolRunsAsBackgroundJob] `limitSeconds` when declared (the job
     * path only; in the turn #[MCPToolExecutionTimeout] stays the limit), else the tool's own limit
     * (#[MCPToolExecutionTimeout], with the mandate tools' addition), else the default; at most
     * `AI.backgroundJobs.maxRunSeconds`.
     */
    public function findLimitSeconds(?ToolDefinition $toolDefinition): int
    {
        $jobSeconds = $toolDefinition?->backgroundJobLimitSeconds;
        $declaredSeconds = $jobSeconds !== null && $jobSeconds > 0 ? $jobSeconds : $toolDefinition?->executionTimeoutSeconds;
        $limitSeconds = $declaredSeconds !== null && $declaredSeconds > 0 ? $declaredSeconds : MCPToolExecutionTimeout::DEFAULT_SECONDS;
        return min($limitSeconds, max(1, $this->jobsService()->getMaxRunSeconds()));
    }

    /** The provenance the admission reads: the conversation, its root and its schedule. */
    protected function buildAdmissionProvenance(ToolCall $toolCall, AIConversation $conversation): AgentToolCallProvenance
    {
        $agentSpace = $conversation->agentSpace ?? null;
        return new AgentToolCallProvenance(
            conversationId: (int)$conversation->id,
            agentSpace: $agentSpace instanceof AgentSpace ? $agentSpace : null,
            rootConversationId: (int)($conversation->rootConversationId ?? $conversation->id),
            scheduleId: $conversation->scheduleId ?? null,
            toolName: $toolCall->name ?? null,
            conversation: $conversation
        );
    }

    /** The message of the job; a host that does not route it runs it at once in this process. */
    protected function dispatchJobMessage(AgentBackgroundJob $agentBackgroundJob): void
    {
        (new AgentToolCallBackgroundJobMessage((int)$agentBackgroundJob->id, (int)($agentBackgroundJob->startedByConversationId ?? $agentBackgroundJob->rootConversationId)))->dispatch();
    }

    /** The account the call runs as: the conversation's, read through the accounts service. */
    protected function findAccountOfConversation(AIConversation $conversation): ?Account
    {
        $accountId = $conversation->accountId ?? null;
        if ($accountId === null) {
            return null;
        }
        /** @var AccountsService $accountsService */
        $accountsService = DDDService::instance()->getService(AccountsService::class);
        $account = $accountsService->find($accountId);
        return $account instanceof Account ? $account : null;
    }

    /** One pause of the window; a test double skips it. */
    protected function pauseMilliseconds(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }

    public function createNow(): DateTime
    {
        return $this->jobsService()->createNow();
    }

    protected function createMomentAfter(DateTime $moment, int $seconds): DateTime
    {
        return DateTime::fromTimestamp($moment->getTimestamp() + $seconds);
    }

    public function formatMoment(DateTime $moment): string
    {
        return $this->jobsService()->formatMoment($moment);
    }

    /** @param array<string, mixed> $additionalContext */
    protected function logFailure(Throwable $failure, string $what, ?AgentBackgroundJob $agentBackgroundJob, array $additionalContext = []): void
    {
        $context = $additionalContext + [
            'agentBackgroundJobId' => $agentBackgroundJob?->id ?? null,
            'rootConversationId' => $agentBackgroundJob?->rootConversationId ?? null,
        ];
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        $issuesLogService->logThrowable(
            new RuntimeException('Background tool calls: ' . $what . ' — ' . $failure->getMessage(), 0, $failure),
            LogLevel::WARNING,
            $context,
            false,
            IssuesLogService::LOG_MESSAGE_SECTION_MESSENGER
        );
        $this->aiTrace('backgroundToolCall.failure', $context + ['what' => $what, 'error' => $failure->getMessage()]);
    }

    protected function forgetToolCallInRegistry(AgentBackgroundToolCall $agentBackgroundToolCall): void
    {
        if (isset($agentBackgroundToolCall->id)) {
            DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentBackgroundToolCall::class, (int)$agentBackgroundToolCall->id);
        }
    }

    protected function getConnection(): Connection
    {
        return EntityManagerFactory::getInstance()->getConnection();
    }

    protected function getTableName(): string
    {
        return (string)DBAgentBackgroundToolCallModel::getTableName();
    }

    protected function getJobTableName(): string
    {
        return (string)DBAgentBackgroundJobModel::getTableName();
    }

    // ---- collaborators, resolved inline (a test double replaces them) ----

    protected function jobsService(): AgentBackgroundJobsService
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        return $agentBackgroundJobsService;
    }

    protected function executionService(): AgentToolCallExecutionService
    {
        /** @var AgentToolCallExecutionService $agentToolCallExecutionService */
        $agentToolCallExecutionService = DDDService::instance()->getService(AgentToolCallExecutionService::class);
        return $agentToolCallExecutionService;
    }

    protected function toolExecutor(): MCPToolExecutorService
    {
        /** @var MCPToolExecutorService $mCPToolExecutorService */
        $mCPToolExecutorService = DDDService::instance()->getService(MCPToolExecutorService::class);
        return $mCPToolExecutorService;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    protected function conversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        return $aIConversationsService;
    }

    protected function runClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }

    protected function agentSpacesService(): AgentSpacesService
    {
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        return $agentSpacesService;
    }

    protected function usageEnvelopesService(): AIUsageEnvelopesService
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        return $aIUsageEnvelopesService;
    }

    protected function completedToolCallFollowUpsService(): AgentCompletedToolCallFollowUpsService
    {
        /** @var AgentCompletedToolCallFollowUpsService $agentCompletedToolCallFollowUpsService */
        $agentCompletedToolCallFollowUpsService = DDDService::instance()->getService(AgentCompletedToolCallFollowUpsService::class);
        return $agentCompletedToolCallFollowUpsService;
    }

    protected function screeningService(): AgentToolResultScreeningService
    {
        /** @var AgentToolResultScreeningService $agentToolResultScreeningService */
        $agentToolResultScreeningService = DDDService::instance()->getService(AgentToolResultScreeningService::class);
        return $agentToolResultScreeningService;
    }
}
