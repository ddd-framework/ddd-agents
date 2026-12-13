<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkerJobReceipt;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSet;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSetHelperRunner;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSetItem;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\DelegationResults;
use DDD\Domain\AI\Entities\UsageLogs\AIBudgetBypassGrant;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\MessageHandlers\AIConversationResumeMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Libs\RecordedRuns\RecordedRunClockAndIdSources;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Drives\AgentContactSheetService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use RuntimeException;
use Throwable;

/**
 * The set run: ONE worker message runs the model-less items of a set side by side, instead of one turn-worker message
 * per item. A set is the tool runs one call of the parent started that report their ends in one line each (the
 * pictures of `generateImageSet`, {@see AgentToolRunSet}); only items whose provider call can be started ahead
 * ({@see AgentImageGenerationService::canStartToolRunAhead()}) form a set.
 *
 * How it runs ({@see runToolRunSet()}):
 * 1. it claims every admitted item of the set ({@see AIConversationRunClaimsService::claimRun()}: the claim is the
 *    item's lease) and starts the item's provider call at once
 *    ({@see AgentImageGenerationService::startImageCallAheadOfToolRun()}); how many run at once is the tool-run pool of
 *    the tree (`AI.concurrency.maxConcurrentToolRuns`): only an admitted item can be claimed;
 * 2. it lets the calls progress on one connection pool and, as each call settles, drives that item's turn under the
 *    held claim ({@see AIConversationAgentService::resumeConversationUnderHeldClaim()}): the item's own bookkeeping as
 *    before — the record's end, its one line, the file through the agent file sink, the gallery, the summary and the
 *    one wake at the set's end; the turn takes the settled call instead of calling the provider;
 * 3. an item's end frees a slot of the pool, the admission admits the next queued item and, while this run works in
 *    the process, dispatches no message for it ({@see isToolRunSetRunInThisProcess()}): the run claims it at its next
 *    step;
 * 4. a failed provider call is tried once more after the pause the tool declares, without holding the other items
 *    (the item's turn never pauses for a retry in a set run: {@see isRetryOfToolRunSpentBySetRun()});
 * 5. once no item is left it drives the parent's turn in the same message when the set ended
 *    ({@see resumeParentAfterTheSetEnded()}), so the parent's wake never waits in the queue behind other work.
 *
 * Several runners: an item's turn after its call (the file through the sink, which waits for the drive's scan, the
 * record's end, the gallery) takes seconds, and one process drives the turns one after the other. The set run
 * therefore starts helper runners ({@see startHelperRunnersOfSet()}: console processes of
 * `app:agent:run-tool-run-set`, `AI.concurrency.maxConcurrentToolRunSetRunners` runners in all, default
 * {@see DEFAULT_MAX_RUNNERS_OF_SET}). Each runner — the set run included — runs the same loop
 * ({@see driveItemsOfSet()}) over its share of the items ({@see findMaxHeldItemsOfRunner()}): it claims them, starts
 * their calls and drives their turns, so an item's ONE provider call and ONE booking stay in the process that drives
 * its turn, and the claim keeps every item in exactly one runner. The set run waits for its helpers, adds their tiles
 * ({@see runToolRunSetAsHelperRunner()} writes them to a result file) and only then shows the sheet and resumes the
 * parent. Without child processes (no console script, another database scope, the setting 1) every turn runs in the
 * set run's worker as before.
 *
 * Crash safety: a worker that dies mid-set leaves its items RUNNING with a heartbeat that ages; the reaper's stale
 * claim pass resumes one of them, and that resume is a set run again: it claims every stale or admitted item of the
 * set. A set run that ends by a throw hands every item it still holds back (claim released, resume dispatched).
 * The owner's stop ends the items' runs: their claims are lost, their settled calls are completed for their cost and
 * their pictures dropped.
 *
 * Override points: {@see driveItemTurn()}, {@see resumeParentAfterTheSetEnded()}, {@see findClaimableItemIdsOfSet()}.
 */
class AgentToolRunSetsService extends Service
{
    use AITraceLogTrait;

    /** @var float Seconds the run lets the calls progress at most per step while no item is ready */
    public const float CALLS_WAIT_STEP_SECONDS = 2.0;

    /** @var int Seconds between two heartbeats of the held claims (below {@see AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS}) */
    public const int HEARTBEAT_EVERY_SECONDS = 60;

    /** @var int The pictures one contact sheet shows at most (a set has at most 36) */
    public const int CONTACT_SHEET_MAX_PICTURES = 36;

    /** @var string The tool the platform's contact-sheet row is written as: the model's own picture-viewing tool */
    public const string CONTACT_SHEET_TOOL_NAME = 'viewImages';

    /** @var string The setting of the runners of one set (the set run's worker and its helper processes) */
    public const string MAX_RUNNERS_OF_SET_SETTING = 'AI.concurrency.maxConcurrentToolRunSetRunners';

    /** @var int The runners of one set when the setting names none */
    public const int DEFAULT_MAX_RUNNERS_OF_SET = 4;

    /** @var string The console command a helper runner runs ({@see \DDD\Symfony\Commands\Agents\AgentRunToolRunSetCommand}) */
    public const string HELPER_RUNNER_COMMAND_NAME = 'app:agent:run-tool-run-set';

    /** @var int The longest a helper runner may run (the resume worker's own time limit); then it is stopped */
    public const int HELPER_RUNNER_TIMEOUT_SECONDS = 1800;

    /** @var float Seconds a runner that holds nothing waits before it looks for items again while helpers run */
    public const float HELPER_RUNNERS_POLL_SECONDS = 0.25;

    /** @var string The name prefix of a helper runner's result file (in the system's temporary directory) */
    public const string HELPER_RUNNER_RESULT_FILE_PREFIX = 'ddd-agents-set-runner-';

    /**
     * @var array<string, true> The sets a run works on in this process, by {@see AgentToolRunSet::buildKey()}: state of
     *      the process (the run removes its key when it ends), never serialized or returned
     */
    protected array $toolRunSetKeysRunInThisProcess = [];

    /**
     * @var array<int, true> The tool runs whose turn a set run drives, by conversation id: their one more try is the set
     *      run's; state of the process, never serialized or returned
     */
    protected array $retrySpentConversationIds = [];

    /**
     * @var array<string, array<int, string>> The contact-sheet tiles of the sets this process ran (JPEG base64 of each
     *      item's first picture, scaled to a tile), by {@see AgentToolRunSet::buildKey()} then item conversation id:
     *      process state, taken by {@see appendContactSheetOfEndedSets()}, never serialized or returned
     */
    protected array $contactSheetTilesBySetKey = [];

    /** @var array<string, array<int, string>> the item labels beside {@see $contactSheetTilesBySetKey}, same keys */
    protected array $contactSheetLabelsBySetKey = [];

    /** @var array<int, array<string, AgentToolRunSet>> the ended sets whose sheet waits for the parent's next turn, by parent id then set key */
    protected array $endedSetsWithContactSheetByParentId = [];

    /**
     * @var array<string, int> The item turns driven for each set a run works on in this process (its own and its helper
     *      runners'), by {@see AgentToolRunSet::buildKey()}: process state, removed when the run ends
     */
    protected array $drivenItemCountBySetKey = [];

    /**
     * @var array<string, int> The unfinished items of each set when its run started helper runners, by
     *      {@see AgentToolRunSet::buildKey()}: the base of each runner's share; process state, removed when the run ends
     */
    protected array $unfinishedItemCountBySetKey = [];

    /**
     * The set a tool run belongs to; null when it is no item of a set this service runs (not a tool run, no one-line
     * record, a legacy record, a tool whose call cannot be started ahead). One read of the tool run's `delegate` row.
     */
    public function findToolRunSetOfChild(AIConversation $conversation): ?AgentToolRunSet
    {
        if (!$conversation->isToolRunDelegationChild() || ($conversation->delegatedFromMessageId ?? null) === null) {
            return null;
        }
        try {
            $delegateCallRow = $this->messagesService()->findStoredDelegateCallRow((int)$conversation->delegatedFromMessageId);
        } catch (Throwable) {
            return null;
        }
        return $this->findToolRunSetOfDelegateCallRow($delegateCallRow);
    }

    /** The set of a stored `delegate` row's sub-agent record ({@see findToolRunSetOfChild()}) */
    public function findToolRunSetOfDelegateCallRow(?AIConversationMessage $delegateCallRow): ?AgentToolRunSet
    {
        $delegateCallTask = $this->findToolRunTaskOfSetItem($delegateCallRow);
        if ($delegateCallTask === null) {
            return null;
        }
        $delegationSubAgentRecord = $delegateCallRow->delegationResults->subAgent;
        return new AgentToolRunSet((int)$delegateCallRow->aiConversationId, (string)$delegationSubAgentRecord->requestedByToolCallId, $delegateCallTask->toolName);
    }

    /** Whether a set run works on the set in this process */
    public function isToolRunSetRunInThisProcess(AgentToolRunSet $agentToolRunSet): bool
    {
        return isset($this->toolRunSetKeysRunInThisProcess[$agentToolRunSet->buildKey()]);
    }

    /**
     * Whether the one more try of a failed tool run is the set run's: true while a set run drives that tool run's turn
     * (the set run retried a failed provider call before, without pausing the other items)
     */
    public function isRetryOfToolRunSpentBySetRun(int $conversationId): bool
    {
        return isset($this->retrySpentConversationIds[$conversationId]);
    }

    /**
     * Runs the set's items side by side until none is left to claim (see the class), then resumes the parent when the
     * set ended. With helper runners ({@see startHelperRunnersOfSet()}) the item turns run in several processes at
     * once; this run waits for them before the set's end, so the contact sheet holds every picture. A second run of
     * the same set in this process returns at once.
     */
    public function runToolRunSet(AgentToolRunSet $agentToolRunSet, ?AgentWorkerJobReceipt $agentWorkerJobReceipt = null): void
    {
        $toolRunSetKey = $agentToolRunSet->buildKey();
        if (isset($this->toolRunSetKeysRunInThisProcess[$toolRunSetKey])) {
            return;
        }
        $this->toolRunSetKeysRunInThisProcess[$toolRunSetKey] = true;
        $this->drivenItemCountBySetKey[$toolRunSetKey] = 0;
        /** @var AgentToolRunSetHelperRunner[] $helperRunners method-local */
        $helperRunners = [];
        $itemsLoopEnded = false;
        $setRunStartedAt = microtime(true);
        $this->aiTrace('toolRunSet.started', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'producingToolCallId' => $agentToolRunSet->producingToolCallId]);
        try {
            $helperRunners = $this->startHelperRunnersOfSet($agentToolRunSet);
            $this->driveItemsOfSet($agentToolRunSet, $agentWorkerJobReceipt, $helperRunners, null);
            $itemsLoopEnded = true;
        } finally {
            // a helper drives its items on its own: it is waited for (never killed with this run), its tiles taken
            $this->waitForHelperRunnersAndTakeTheirResults($agentToolRunSet, $helperRunners);
            unset($this->toolRunSetKeysRunInThisProcess[$toolRunSetKey]);
            if (!$itemsLoopEnded) {
                // a set run that broke off opens no turn of the parent: its tiles never wait in this process
                $this->dropContactSheetOfSet($agentToolRunSet);
            }
        }
        $drivenItemCount = $this->drivenItemCountBySetKey[$toolRunSetKey] ?? 0;
        unset($this->drivenItemCountBySetKey[$toolRunSetKey]);
        $this->aiTrace('toolRunSet.ended', [
            'parentConversationId' => $agentToolRunSet->parentConversationId,
            'producingToolCallId' => $agentToolRunSet->producingToolCallId,
            'drivenItems' => $drivenItemCount,
            'helperRunners' => count($helperRunners),
            'seconds' => round(microtime(true) - $setRunStartedAt, 1),
        ]);
        if ($drivenItemCount > 0) {
            $this->keepContactSheetForTheParentWhenTheSetEnded($agentToolRunSet);
            try {
                $this->resumeParentAfterTheSetEnded($agentToolRunSet);
            } finally {
                // the sheet is bound to the parent's turn the set's end opens right here: a sheet that turn did not
                // take (no turn opened, the parent ran elsewhere, the set did not end here) never opens a later turn
                $this->dropContactSheetOfSet($agentToolRunSet);
            }
        } else {
            $this->dropContactSheetOfSet($agentToolRunSet);
        }
    }

    /**
     * The work of a helper runner (the console command `app:agent:run-tool-run-set` a set run started,
     * {@see startHelperRunnersOfSet()}): claims items of the set, at most `$maxHeldItems` at once, starts their calls
     * and drives their turns exactly like the set run, until none is left to claim; never resumes the parent. Writes
     * how many turns it drove and the contact-sheet tiles of its pictures to `$resultFilePath` (also after a throw),
     * where the set run reads them. Returns how many item turns it drove.
     */
    public function runToolRunSetAsHelperRunner(AgentToolRunSet $agentToolRunSet, int $maxHeldItems, string $resultFilePath): int
    {
        $toolRunSetKey = $agentToolRunSet->buildKey();
        if (isset($this->toolRunSetKeysRunInThisProcess[$toolRunSetKey])) {
            return 0;
        }
        $this->toolRunSetKeysRunInThisProcess[$toolRunSetKey] = true;
        $this->drivenItemCountBySetKey[$toolRunSetKey] = 0;
        $this->aiTrace('toolRunSet.helperStarted', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'maxHeldItems' => $maxHeldItems]);
        try {
            $this->driveItemsOfSet($agentToolRunSet, null, [], max(1, $maxHeldItems));
        } finally {
            unset($this->toolRunSetKeysRunInThisProcess[$toolRunSetKey]);
            $drivenItemCount = $this->drivenItemCountBySetKey[$toolRunSetKey] ?? 0;
            unset($this->drivenItemCountBySetKey[$toolRunSetKey]);
            $this->writeHelperRunnerResult($agentToolRunSet, $drivenItemCount, $resultFilePath);
            $this->dropContactSheetOfSet($agentToolRunSet);
        }
        return $drivenItemCount;
    }

    /**
     * The loop of one runner of the set (the set run's or a helper's): claims claimable items up to the runner's share
     * ({@see findMaxHeldItemsOfRunner()}, or `$fixedMaxHeldItems` of a helper), starts their calls, drives the turn of
     * each item whose call settled, and ends once it holds nothing, nothing is left to claim and no helper of
     * `$helperRunners` runs (while helpers run it keeps looking for items one of them did not take). Counts the driven
     * turns in {@see $drivenItemCountBySetKey}; hands back what it still holds when it ends by a throw.
     *
     * @param AgentToolRunSetHelperRunner[] $helperRunners
     */
    protected function driveItemsOfSet(AgentToolRunSet $agentToolRunSet, ?AgentWorkerJobReceipt $agentWorkerJobReceipt, array $helperRunners, ?int $fixedMaxHeldItems): void
    {
        $toolRunSetKey = $agentToolRunSet->buildKey();
        /** @var array<int, AgentToolRunSetItem> $heldItems the items this runner holds, by conversation id (method-local) */
        $heldItems = [];
        $lastHeartbeatAt = microtime(true);
        try {
            while (true) {
                $runningHelperRunnerCount = $this->countRunningHelperRunners($helperRunners);
                $hasRunningHelperRunner = $runningHelperRunnerCount > 0;
                // while helpers run this runner takes its share; a helper that ended leaves its share to the others
                $maxHeldItems = $fixedMaxHeldItems ?? ($hasRunningHelperRunner ? $this->findMaxHeldItemsOfRunner($agentToolRunSet, $runningHelperRunnerCount + 1) : PHP_INT_MAX);
                if (count($heldItems) < $maxHeldItems) {
                    foreach ($this->claimClaimableItemsOfSet($agentToolRunSet, array_keys($heldItems), $maxHeldItems - count($heldItems)) as $claimedItem) {
                        $heldItems[$claimedItem->getConversationId()] = $claimedItem;
                    }
                }
                if ($heldItems === []) {
                    if (!$hasRunningHelperRunner) {
                        break;
                    }
                    $this->waitForHelperRunnersStep();
                    continue;
                }
                $now = microtime(true);
                foreach ($heldItems as $heldItem) {
                    if ($heldItem->isCallDueToStart($now)) {
                        $this->startCallOfItem($heldItem);
                    }
                }
                if ($now - $lastHeartbeatAt >= static::HEARTBEAT_EVERY_SECONDS) {
                    $this->heartbeatHeldItems($heldItems);
                    $lastHeartbeatAt = $now;
                }
                $readyItem = $this->findOldestReadyItem($heldItems);
                if ($readyItem === null) {
                    $this->waitForCallsOrTheNextStart($heldItems);
                    continue;
                }
                if ($this->scheduleOneMoreTryWhenTheCallFailed($readyItem)) {
                    continue;
                }
                unset($heldItems[$readyItem->getConversationId()]);
                $this->keepContactSheetTileOfItem($agentToolRunSet, $readyItem);
                $this->driveItemTurn($readyItem, $agentWorkerJobReceipt);
                $this->drivenItemCountBySetKey[$toolRunSetKey] = ($this->drivenItemCountBySetKey[$toolRunSetKey] ?? 0) + 1;
            }
        } finally {
            foreach ($heldItems as $heldItem) {
                $this->handBackItemNotDriven($heldItem);
            }
        }
    }

    /**
     * The runners of one set: the set run's worker and its helper processes that drive item turns at once
     * (`AI.concurrency.maxConcurrentToolRunSetRunners`, at least 1; 1 = every item turn in the set run's worker)
     */
    public function getMaxRunnersOfSet(): int
    {
        $configuredMaximum = Config::getSetting(static::MAX_RUNNERS_OF_SET_SETTING);
        return is_numeric($configuredMaximum) ? max(1, (int)$configuredMaximum) : static::DEFAULT_MAX_RUNNERS_OF_SET;
    }

    /**
     * The items one runner holds at most while `$runnerCount` runners work on the set: the tool-run pool
     * (`AI.concurrency.maxConcurrentToolRuns`), or the set's unfinished items when they are fewer, shared evenly
     */
    public function findMaxHeldItemsOfRunner(AgentToolRunSet $agentToolRunSet, int $runnerCount): int
    {
        $toolRunConcurrencyCap = $this->runClaimsService()->getToolRunConcurrencyCap();
        $unfinishedItemCount = $this->unfinishedItemCountBySetKey[$agentToolRunSet->buildKey()] ?? $toolRunConcurrencyCap;
        return max(1, (int)ceil(min($toolRunConcurrencyCap, max(1, $unfinishedItemCount)) / max(1, $runnerCount)));
    }

    /**
     * Starts the helper runners of a set: up to {@see getMaxRunnersOfSet()} − 1 console processes, never more than the
     * set has unfinished items besides one, each holding its share of the items ({@see findMaxHeldItemsOfRunner()}).
     * None when the setting says 1, child processes cannot start ({@see canStartHelperRunners()}) or the set has one
     * item left; a process that does not start is skipped (the set run takes its items).
     *
     * @return AgentToolRunSetHelperRunner[]
     */
    protected function startHelperRunnersOfSet(AgentToolRunSet $agentToolRunSet): array
    {
        $maxRunnersOfSet = $this->getMaxRunnersOfSet();
        if ($maxRunnersOfSet <= 1 || !$this->canStartHelperRunners()) {
            return [];
        }
        try {
            $unfinishedItemCount = $this->countUnfinishedItemsOfSet($agentToolRunSet);
        } catch (Throwable) {
            return [];
        }
        $helperRunnerCount = min($maxRunnersOfSet - 1, $unfinishedItemCount - 1);
        if ($helperRunnerCount <= 0) {
            return [];
        }
        $this->unfinishedItemCountBySetKey[$agentToolRunSet->buildKey()] = $unfinishedItemCount;
        $maxHeldItemsOfRunner = $this->findMaxHeldItemsOfRunner($agentToolRunSet, $helperRunnerCount + 1);
        $helperRunners = [];
        for ($helperNumber = 1; $helperNumber <= $helperRunnerCount; $helperNumber++) {
            try {
                $helperRunners[] = $this->startHelperRunner($agentToolRunSet, $maxHeldItemsOfRunner);
            } catch (Throwable $startFailure) {
                $this->aiTrace('toolRunSet.helperStartFailed', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'error' => mb_substr($startFailure->getMessage(), 0, 300)]);
                DDDService::instance()->getLogger()->warning('[AgentToolRunSets] a helper runner of a set did not start; the set run takes its items', ['reason' => mb_substr($startFailure->getMessage(), 0, 300)]);
            }
        }
        return $helperRunners;
    }

    /**
     * Whether helper runners can start: child processes are not switched off (the console script of
     * `config/app/AI/agentToolCallChildProcess.php` exists, the parallel tool calls use it too; a recorded-run comparison
     * switches it off) and the process works on the default database scope (a helper boots on the default scope)
     */
    public function canStartHelperRunners(): bool
    {
        $activeScope = EntityManagerFactory::getActiveScope();
        if ($activeScope !== null && $activeScope !== EntityManagerFactory::SCOPE_DEFAULT) {
            return false;
        }
        return !AgentToolCallForkJoinService::$forkingDisabled && $this->forkJoinService()->canStartChildProcesses();
    }

    /**
     * Starts one helper runner: `php -d memory_limit=1024M <console script> --no-debug app:agent:run-tool-run-set
     * <parent> <producing call> <tool> --max-held-items=<n> --result-file=<file> [--account=<id>]`, bounded by
     * {@see HELPER_RUNNER_TIMEOUT_SECONDS}
     *
     * @throws Throwable when the process cannot start
     */
    protected function startHelperRunner(AgentToolRunSet $agentToolRunSet, int $maxHeldItems): AgentToolRunSetHelperRunner
    {
        $resultFilePath = tempnam(sys_get_temp_dir(), static::HELPER_RUNNER_RESULT_FILE_PREFIX);
        if ($resultFilePath === false) {
            throw new RuntimeException('no temporary file for the result of a helper runner');
        }
        $arguments = [
            PHP_BINARY,
            '-d', 'memory_limit=1024M',
            (string)$this->forkJoinService()->findChildProcessConsoleScriptPath(),
            '--no-debug',
            static::HELPER_RUNNER_COMMAND_NAME,
            (string)$agentToolRunSet->parentConversationId,
            $agentToolRunSet->producingToolCallId,
            $agentToolRunSet->itemToolName !== '' ? $agentToolRunSet->itemToolName : AgentImageGenerationService::GENERATE_IMAGES_TOOL_NAME,
            '--max-held-items=' . $maxHeldItems,
            '--result-file=' . $resultFilePath,
        ];
        $authenticatedAccount = AuthService::instance()->getAccount();
        if ($authenticatedAccount !== null && isset($authenticatedAccount->id)) {
            $arguments[] = '--account=' . (int)$authenticatedAccount->id;
        }
        try {
            $process = $this->createHelperRunnerProcess($arguments, (string)$this->forkJoinService()->findProjectDirectory());
            $process->setTimeout((float)static::HELPER_RUNNER_TIMEOUT_SECONDS);
            $process->start();
        } catch (Throwable $startFailure) {
            @unlink($resultFilePath);
            throw $startFailure;
        }
        $this->aiTrace('toolRunSet.helperRunnerStarted', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'pid' => $process->getPid(), 'maxHeldItems' => $maxHeldItems]);
        return new AgentToolRunSetHelperRunner($process, $resultFilePath);
    }

    /**
     * The process of one helper runner (a test replaces it)
     *
     * @param string[] $arguments
     */
    protected function createHelperRunnerProcess(array $arguments, string $projectDirectory): Process
    {
        return new Process($arguments, $projectDirectory !== '' ? $projectDirectory : null);
    }

    /** @param AgentToolRunSetHelperRunner[] $helperRunners */
    protected function countRunningHelperRunners(array $helperRunners): int
    {
        $runningHelperRunnerCount = 0;
        foreach ($helperRunners as $helperRunner) {
            if ($helperRunner->isRunning()) {
                $runningHelperRunnerCount++;
            }
        }
        return $runningHelperRunnerCount;
    }

    /** The pause of a runner that holds nothing while helpers still run (it looks for items none of them took) */
    protected function waitForHelperRunnersStep(): void
    {
        usleep((int)(static::HELPER_RUNNERS_POLL_SECONDS * 1_000_000));
    }

    /**
     * Waits until every helper runner ended (a helper that outlives {@see HELPER_RUNNER_TIMEOUT_SECONDS} is stopped:
     * its items' claims age and the reaper resumes them), then takes each one's result: its driven turns count for the
     * set's end, its tiles join the set's contact sheet. Never throws; a helper that failed is logged.
     *
     * @param AgentToolRunSetHelperRunner[] $helperRunners
     */
    protected function waitForHelperRunnersAndTakeTheirResults(AgentToolRunSet $agentToolRunSet, array $helperRunners): void
    {
        $setKey = $agentToolRunSet->buildKey();
        foreach ($helperRunners as $helperRunner) {
            if ($helperRunner->isResultTaken) {
                continue;
            }
            try {
                try {
                    $helperRunner->process->wait();
                } catch (ProcessTimedOutException) {
                    $helperRunner->process->stop(5);
                }
                $helperRunner->isResultTaken = true;
                if ($helperRunner->process->getExitCode() !== 0) {
                    DDDService::instance()->getLogger()->warning('[AgentToolRunSets] a helper runner of a set ended with a failure', [
                        'parentConversationId' => $agentToolRunSet->parentConversationId,
                        'exitCode' => $helperRunner->process->getExitCode(),
                        'errorOutput' => mb_substr($helperRunner->process->getErrorOutput(), -1000),
                    ]);
                }
                $this->takeHelperRunnerResult($setKey, $helperRunner->resultFilePath);
            } catch (Throwable $helperFailure) {
                $this->aiTrace('toolRunSet.helperResultFailed', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'error' => mb_substr($helperFailure->getMessage(), 0, 300)]);
            } finally {
                @unlink($helperRunner->resultFilePath);
            }
        }
        unset($this->unfinishedItemCountBySetKey[$setKey]);
    }

    /** Adds a helper runner's result to the set's: its driven turns and its contact-sheet tiles with their labels */
    protected function takeHelperRunnerResult(string $setKey, string $resultFilePath): void
    {
        $resultJson = is_file($resultFilePath) ? file_get_contents($resultFilePath) : false;
        $helperResult = is_string($resultJson) && $resultJson !== '' ? json_decode($resultJson, true) : null;
        if (!is_array($helperResult)) {
            return;
        }
        $this->drivenItemCountBySetKey[$setKey] = ($this->drivenItemCountBySetKey[$setKey] ?? 0) + max(0, (int)($helperResult['drivenItemCount'] ?? 0));
        foreach ((array)($helperResult['tiles'] ?? []) as $itemConversationId => $tileBase64) {
            if (!is_string($tileBase64) || (int)$itemConversationId <= 0 || base64_decode($tileBase64, true) === false) {
                continue;
            }
            $this->contactSheetTilesBySetKey[$setKey][(int)$itemConversationId] = $tileBase64;
            $label = $helperResult['labels'][$itemConversationId] ?? '';
            $this->contactSheetLabelsBySetKey[$setKey][(int)$itemConversationId] = is_string($label) ? $label : '';
        }
    }

    /**
     * Writes a helper runner's result for the set run: the driven turns and the tiles kept in this process. Only a file
     * of the system's temporary directory named like {@see startHelperRunner()} names them is written.
     */
    protected function writeHelperRunnerResult(AgentToolRunSet $agentToolRunSet, int $drivenItemCount, string $resultFilePath): void
    {
        $temporaryDirectory = realpath(sys_get_temp_dir());
        $resultDirectory = realpath(dirname($resultFilePath));
        if ($temporaryDirectory === false || $resultDirectory !== $temporaryDirectory || !str_starts_with(basename($resultFilePath), static::HELPER_RUNNER_RESULT_FILE_PREFIX)) {
            $this->aiTrace('toolRunSet.helperResultPathRefused', ['parentConversationId' => $agentToolRunSet->parentConversationId]);
            return;
        }
        $setKey = $agentToolRunSet->buildKey();
        file_put_contents($resultFilePath, (string)json_encode([
            'drivenItemCount' => $drivenItemCount,
            'tiles' => (object)($this->contactSheetTilesBySetKey[$setKey] ?? []),
            'labels' => (object)($this->contactSheetLabelsBySetKey[$setKey] ?? []),
        ], JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /**
     * The tile of an item whose call delivered: its first picture scaled to a contact-sheet tile (the bytes are at hand
     * here; no drive read later). Nothing when the setting is off, the call failed or the picture cannot be decoded.
     */
    protected function keepContactSheetTileOfItem(AgentToolRunSet $agentToolRunSet, AgentToolRunSetItem $agentToolRunSetItem): void
    {
        $aiImageCallInFlight = $agentToolRunSetItem->agentImageCallAhead?->aiImageCallInFlight;
        if ($aiImageCallInFlight === null || !$aiImageCallInFlight->providerCall->isSettled() || $aiImageCallInFlight->providerCall->hasFailed()
            || !AgentImageGenerationSettings::fromConfig()->showsContactSheetAtSetEnd) {
            return;
        }
        try {
            $deliveredPictures = $aiImageCallInFlight->providerCall->getResult()->images->getElements();
            $firstPicture = $deliveredPictures !== [] ? reset($deliveredPictures) : null;
            if ($firstPicture === null || $firstPicture->bytes === '') {
                return;
            }
            $tile = RasterImageDecoder::readBlob($firstPicture->bytes);
            $tile->thumbnailImage(AgentContactSheetService::TILE_MAX_EDGE_PIXELS, AgentContactSheetService::TILE_MAX_EDGE_PIXELS, true);
            RasterImageDecoder::setOutputFormat($tile, 'jpeg');
            $tile->setImageCompressionQuality(AgentContactSheetService::SHEET_JPEG_QUALITY);
            $setKey = $agentToolRunSet->buildKey();
            $this->contactSheetTilesBySetKey[$setKey][$agentToolRunSetItem->getConversationId()] = base64_encode($tile->getImageBlob());
            $this->contactSheetLabelsBySetKey[$setKey][$agentToolRunSetItem->getConversationId()] = (string)($agentToolRunSetItem->toolArguments['fileName'] ?? '');
            $tile->clear();
        } catch (Throwable $tileFailure) {
            $this->aiTrace('toolRunSet.contactSheetTileFailed', ['conversationId' => $agentToolRunSetItem->getConversationId(), 'error' => mb_substr($tileFailure->getMessage(), 0, 300)]);
        }
    }

    /**
     * Once no item of the set is unfinished, its tiles wait for the parent's turn the set's end opens in this process
     * ({@see resumeParentAfterTheSetEnded()}, which takes them with {@see appendContactSheetOfEndedSets()}); whatever that
     * turn did not take is dropped right after it ({@see dropContactSheetOfSet()})
     */
    protected function keepContactSheetForTheParentWhenTheSetEnded(AgentToolRunSet $agentToolRunSet): void
    {
        $setKey = $agentToolRunSet->buildKey();
        if (($this->contactSheetTilesBySetKey[$setKey] ?? []) === []) {
            return;
        }
        try {
            if ($this->hasUnfinishedItemOfSet($agentToolRunSet)) {
                return;
            }
        } catch (Throwable) {
            return;
        }
        $this->endedSetsWithContactSheetByParentId[$agentToolRunSet->parentConversationId][$setKey] = $agentToolRunSet;
    }

    /**
     * The head of the parent's turn a set's end opens in this process (driven by {@see resumeParentAfterTheSetEnded()}
     * inside the set run; a sheet no such turn took is dropped, never shown by a later turn): ONE platform `viewImages` row per ended set with
     * the contact sheet of its pictures (tile k = the set's k-th picture that delivered, labels in the result text), so
     * the model checks the set without a call of its own. Written under the parent's run; the tiles are taken (a sheet
     * is shown once). Nothing for a set another process ran (its tiles are not here) or with the setting off. Returns
     * how many sheets were written.
     */
    public function appendContactSheetOfEndedSets(AgentRun $agentRun, AIConversation $parentConversation): int
    {
        $parentConversationId = (int)($parentConversation->id ?? 0);
        $endedSets = $this->endedSetsWithContactSheetByParentId[$parentConversationId] ?? [];
        unset($this->endedSetsWithContactSheetByParentId[$parentConversationId]);
        $writtenCount = 0;
        foreach ($endedSets as $setKey => $agentToolRunSet) {
            $tilesByConversationId = $this->contactSheetTilesBySetKey[$setKey] ?? [];
            $labelsByConversationId = $this->contactSheetLabelsBySetKey[$setKey] ?? [];
            unset($this->contactSheetTilesBySetKey[$setKey], $this->contactSheetLabelsBySetKey[$setKey]);
            if ($tilesByConversationId === []) {
                continue;
            }
            ksort($tilesByConversationId);
            try {
                $this->writeContactSheetRow($agentRun, $parentConversation, $agentToolRunSet, array_values($tilesByConversationId), $this->orderLabelsLikeTiles($labelsByConversationId, $tilesByConversationId));
                $writtenCount++;
            } catch (Throwable $sheetFailure) {
                // a lost claim or a sheet that cannot be drawn: the turn runs without it (the model can view the set)
                $this->aiTrace('toolRunSet.contactSheetFailed', ['parentConversationId' => $parentConversationId, 'error' => mb_substr($sheetFailure->getMessage(), 0, 300)]);
            }
        }
        return $writtenCount;
    }

    /**
     * The labels in the order of the tiles (by item conversation id)
     *
     * @param array<int, string> $labelsByConversationId
     * @param array<int, string> $tilesByConversationId already ordered
     * @return string[]
     */
    protected function orderLabelsLikeTiles(array $labelsByConversationId, array $tilesByConversationId): array
    {
        $orderedLabels = [];
        foreach (array_keys($tilesByConversationId) as $itemConversationId) {
            $orderedLabels[] = $labelsByConversationId[$itemConversationId] ?? '';
        }
        return $orderedLabels;
    }

    /**
     * One platform `viewImages` row (COMPLETED) carrying the sheet: the picture is stored like a tool's picture
     * ({@see AgentToolCallImageStoreService::storeInlineToolResultImages()}), so every later model call re-reads it
     *
     * @param string[] $tilesBase64 in item order
     * @param string[] $labels in item order
     */
    protected function writeContactSheetRow(AgentRun $agentRun, AIConversation $parentConversation, AgentToolRunSet $agentToolRunSet, array $tilesBase64, array $labels): void
    {
        /** @var AgentContactSheetService $agentContactSheetService */
        $agentContactSheetService = DDDService::instance()->getService(AgentContactSheetService::class);
        $contactSheet = $agentContactSheetService->composeContactSheet(array_slice($tilesBase64, 0, static::CONTACT_SHEET_MAX_PICTURES));
        $labelLines = [];
        foreach (array_slice(array_values($labels), 0, static::CONTACT_SHEET_MAX_PICTURES) as $position => $label) {
            $labelLines[] = ($position + 1) . ' ' . ($label !== '' ? $label : '—');
        }
        $toolResult = new ToolResult(sprintf(
            'Contact sheet of the set (%d pictures, tile k = picture k: %s). The platform showed it at the set\'s end: check it here, never view the set again.',
            count($labelLines),
            implode(' · ', $labelLines)
        ));
        $toolResult->images = [$contactSheet];
        /** @var AgentToolCallImageStoreService $agentToolCallImageStoreService */
        $agentToolCallImageStoreService = DDDService::instance()->getService(AgentToolCallImageStoreService::class);
        $agentToolCallImageStoreService->storeInlineToolResultImages($toolResult, $parentConversation);
        $aIConversationMessagesService = $this->messagesService();
        $sheetCallMessage = $aIConversationMessagesService->appendNewMessage(
            $parentConversation,
            AgentTransientMessageIds::startingAt($parentConversation->messages->getHighestMessageId()),
            AIConversationMessage::MESSAGE_TOOL_CALL,
            '',
            authorType: AIConversationMessage::AUTHOR_ASSISTANT
        );
        $sheetToolCall = new ToolCall();
        $sheetToolCall->toolCallId = 'call_sheet_' . RecordedRunClockAndIdSources::mintHexToken(8);
        $sheetToolCall->name = static::CONTACT_SHEET_TOOL_NAME;
        $sheetToolCall->arguments = ['set' => $agentToolRunSet->producingToolCallId];
        $sheetToolCall->stampEffect(MCPToolEffectCatalog::getEffectForToolName(static::CONTACT_SHEET_TOOL_NAME));
        $sheetToolCall->result = $toolResult->content;
        $sheetToolCall->applyResultImages($toolResult);
        $sheetToolCall->markCompleted();
        $sheetCallMessage->toolCall = $sheetToolCall;
        $aIConversationMessagesService->persistMessageUnderRun($agentRun, $sheetCallMessage);
        $this->aiTrace('toolRunSet.contactSheetShown', ['parentConversationId' => $parentConversation->id ?? null, 'pictures' => count($labelLines)]);
    }

    /**
     * Claims the set's items no run holds (admitted, or RUNNING with a stale heartbeat), oldest first, at most
     * `$maxClaimCount`; each claimed item's tool call is read from its record
     *
     * @param int[] $heldConversationIds
     * @return AgentToolRunSetItem[]
     */
    protected function claimClaimableItemsOfSet(AgentToolRunSet $agentToolRunSet, array $heldConversationIds, int $maxClaimCount = PHP_INT_MAX): array
    {
        $claimedItems = [];
        $aIConversationRunClaimsService = $this->runClaimsService();
        foreach ($this->findClaimableItemIdsOfSet($agentToolRunSet) as $itemConversationId) {
            if (count($claimedItems) >= $maxClaimCount) {
                break;
            }
            if (in_array($itemConversationId, $heldConversationIds, true)) {
                continue;
            }
            try {
                $itemConversation = $this->conversationsService()->find($itemConversationId, useEntityRegistrCache: false);
                if (!$itemConversation instanceof AIConversation || ($itemConversation->delegatedFromMessageId ?? null) === null) {
                    continue;
                }
                $toolRunTask = $this->findToolRunTaskOfSetItem($this->messagesService()->findStoredDelegateCallRow((int)$itemConversation->delegatedFromMessageId));
                if ($toolRunTask === null) {
                    continue;
                }
                $runToken = $aIConversationRunClaimsService->mintRunToken();
                if (!$aIConversationRunClaimsService->claimRun($itemConversation, $runToken)) {
                    continue;
                }
            } catch (Throwable $claimFailure) {
                $this->aiTrace('toolRunSet.claimFailed', ['conversationId' => $itemConversationId, 'error' => mb_substr($claimFailure->getMessage(), 0, 300)]);
                continue;
            }
            $claimedItems[] = new AgentToolRunSetItem($itemConversation, $runToken, $toolRunTask->toolName, $toolRunTask->toolArguments);
            $this->aiTrace('toolRunSet.itemClaimed', ['conversationId' => $itemConversationId]);
        }
        return $claimedItems;
    }

    /**
     * The ids of the set's items another run does not hold: tool runs whose `delegate` row the parent's producing call
     * started (the parent a root or a sub-agent), admitted (IDLE) or RUNNING with a heartbeat older than
     * {@see AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS}; oldest first. Raw, rights-agnostic (worker context).
     *
     * @return int[]
     */
    protected function findClaimableItemIdsOfSet(AgentToolRunSet $agentToolRunSet): array
    {
        $requestedByToolCallIdSql = EntityManagerFactory::getDialect()->jsonText(
            '`delegateCall`.`delegationResults`',
            JsonPath::fromKeys(DelegationResults::SUB_AGENT_KEY, 'requestedByToolCallId')
        );
        $itemIds = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `child`.`id` FROM `' . DBAIConversationModel::getTableName() . '` `child`'
            . ' INNER JOIN `' . DBAIConversationMessageModel::getTableName() . '` `delegateCall` ON `delegateCall`.`id` = `child`.`delegatedFromMessageId`'
            . ' WHERE `child`.`id` <> :parentConversationId'
            . ' AND `delegateCall`.`aiConversationId` = :parentConversationId'
            . " AND {$requestedByToolCallIdSql} = :producingToolCallId"
            . ' AND (`child`.`runState` = :idle OR (`child`.`runState` = :running AND (`child`.`runHeartbeatAt` IS NULL OR `child`.`runHeartbeatAt` < :hungBefore)))'
            . ' ORDER BY `child`.`id` ASC',
            [
                'parentConversationId' => $agentToolRunSet->parentConversationId,
                'producingToolCallId' => $agentToolRunSet->producingToolCallId,
                'idle' => AIConversationRunState::IDLE,
                'running' => AIConversationRunState::RUNNING,
                'hungBefore' => (new DateTime())->modify('-' . AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS . ' seconds')->format('Y-m-d H:i:s'),
            ]
        );
        return array_map('intval', $itemIds);
    }

    /** Whether an item of the set has a run that has not ended (QUEUED, admitted, RUNNING) */
    public function hasUnfinishedItemOfSet(AgentToolRunSet $agentToolRunSet): bool
    {
        return $this->countUnfinishedItemsOfSet($agentToolRunSet, 1) > 0;
    }

    /** How many items of the set have a run that has not ended (QUEUED, admitted, RUNNING), counted up to `$countUpTo` */
    public function countUnfinishedItemsOfSet(AgentToolRunSet $agentToolRunSet, int $countUpTo = 1000): int
    {
        $requestedByToolCallIdSql = EntityManagerFactory::getDialect()->jsonText(
            '`delegateCall`.`delegationResults`',
            JsonPath::fromKeys(DelegationResults::SUB_AGENT_KEY, 'requestedByToolCallId')
        );
        $unfinishedItemIds = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `child`.`id` FROM `' . DBAIConversationModel::getTableName() . '` `child`'
            . ' INNER JOIN `' . DBAIConversationMessageModel::getTableName() . '` `delegateCall` ON `delegateCall`.`id` = `child`.`delegatedFromMessageId`'
            . ' WHERE `child`.`id` <> :parentConversationId'
            . ' AND `delegateCall`.`aiConversationId` = :parentConversationId'
            . " AND {$requestedByToolCallIdSql} = :producingToolCallId"
            . ' AND `child`.`runState` IN (:unfinishedRunStates) LIMIT ' . max(1, $countUpTo),
            [
                'parentConversationId' => $agentToolRunSet->parentConversationId,
                'producingToolCallId' => $agentToolRunSet->producingToolCallId,
                'unfinishedRunStates' => [AIConversationRunState::QUEUED, AIConversationRunState::IDLE, AIConversationRunState::RUNNING],
            ],
            ['unfinishedRunStates' => \Doctrine\DBAL\ArrayParameterType::STRING]
        );
        return count($unfinishedItemIds);
    }

    /** The tool call of a set item's stored `delegate` row; null when the row is no item of a set this service runs */
    protected function findToolRunTaskOfSetItem(?AIConversationMessage $delegateCallRow): ?AgentDelegationToolRunTask
    {
        if ($delegateCallRow === null || ($delegateCallRow->aiConversationId ?? null) === null || !isset($delegateCallRow->delegationResults) || $delegateCallRow->delegationResults->isLegacyMap()) {
            return null;
        }
        $delegationSubAgentRecord = $delegateCallRow->delegationResults->subAgent ?? null;
        if (!$delegationSubAgentRecord instanceof DelegationSubAgentRecord || !$delegationSubAgentRecord->reportsRunEndInOneLine
            || !$delegationSubAgentRecord->task instanceof AgentDelegationToolRunTask || trim((string)$delegationSubAgentRecord->requestedByToolCallId) === '') {
            return null;
        }
        $toolRunTask = $delegationSubAgentRecord->task;
        return $this->imageGenerationService()->canStartToolRunAhead($toolRunTask->toolName, $toolRunTask->toolArguments) ? $toolRunTask : null;
    }

    /** Starts the item's provider call; the conversation's budget bypass holds for the call's gates */
    protected function startCallOfItem(AgentToolRunSetItem $agentToolRunSetItem): void
    {
        $aIUsageEnvelopesService = $this->envelopesService();
        $budgetBypassGrantRestore = ($agentToolRunSetItem->conversation->budgetBypass ?? false)
            ? $aIUsageEnvelopesService->grantBudgetBypassUntilRestored(AIBudgetBypassGrant::forReason(AIBudgetBypassGrant::REASON_CONVERSATION_BYPASS))
            : null;
        try {
            $agentToolRunSetItem->agentImageCallAhead = $this->imageGenerationService()->startImageCallAheadOfToolRun(
                $agentToolRunSetItem->conversation,
                $agentToolRunSetItem->toolName,
                $agentToolRunSetItem->toolArguments
            );
        } finally {
            $aIUsageEnvelopesService->restoreBudgetBypassGrant($budgetBypassGrantRestore);
        }
        $this->aiTrace('toolRunSet.callStarted', [
            'conversationId' => $agentToolRunSetItem->getConversationId(),
            'refused' => $agentToolRunSetItem->agentImageCallAhead?->startRefusal !== null,
        ]);
    }

    /**
     * The item whose turn can run, claimed first
     *
     * @param array<int, AgentToolRunSetItem> $heldItems
     */
    protected function findOldestReadyItem(array $heldItems): ?AgentToolRunSetItem
    {
        foreach ($heldItems as $heldItem) {
            if ($heldItem->isReadyForItsTurn()) {
                return $heldItem;
            }
        }
        return null;
    }

    /**
     * Lets the started calls progress for one step, or waits for the next start after a pause when no call runs
     *
     * @param array<int, AgentToolRunSetItem> $heldItems
     */
    protected function waitForCallsOrTheNextStart(array $heldItems): void
    {
        $now = microtime(true);
        $hasCallInFlight = false;
        $nextStartAt = null;
        foreach ($heldItems as $heldItem) {
            if ($heldItem->agentImageCallAhead !== null) {
                $hasCallInFlight = true;
            } elseif ($heldItem->startNotBefore > $now) {
                $nextStartAt = $nextStartAt === null ? $heldItem->startNotBefore : min($nextStartAt, $heldItem->startNotBefore);
            }
        }
        $waitSeconds = static::CALLS_WAIT_STEP_SECONDS;
        if ($nextStartAt !== null) {
            $waitSeconds = max(0.05, min($waitSeconds, $nextStartAt - $now));
        }
        if ($hasCallInFlight) {
            $this->imageGenerationService()->waitForImageCallsStartedAhead($waitSeconds);
            return;
        }
        $this->pauseSetRun($waitSeconds);
    }

    /** Waits while no call runs (the pause before a one more try); a test double skips it */
    protected function pauseSetRun(float $seconds): void
    {
        usleep((int)max(0.0, $seconds) * 1_000_000 + (int)(fmod(max(0.0, $seconds), 1.0) * 1_000_000));
    }

    /**
     * A call the provider failed is tried once more after the pause the tool declares, while the tool run's time limit
     * has room ({@see AIConversationDelegationToolRunService::findRetryPauseSecondsOfFailedToolRun()}); the other items
     * go on meanwhile. True when the one more try was scheduled (the failed call is forgotten: it charged nothing).
     */
    protected function scheduleOneMoreTryWhenTheCallFailed(AgentToolRunSetItem $agentToolRunSetItem): bool
    {
        if ($agentToolRunSetItem->isRetrySpent || $agentToolRunSetItem->agentImageCallAhead === null || !$agentToolRunSetItem->agentImageCallAhead->hasProviderFailure()) {
            return false;
        }
        $retryPauseSeconds = $this->toolRunService()->findRetryPauseSecondsOfFailedToolRun($agentToolRunSetItem->toolName, microtime(true) - $agentToolRunSetItem->claimedAt);
        if ($retryPauseSeconds === null) {
            return false;
        }
        $agentToolRunSetItem->isRetrySpent = true;
        $this->imageGenerationService()->takeImageCallStartedAhead($agentToolRunSetItem->getConversationId());
        $agentToolRunSetItem->agentImageCallAhead = null;
        $agentToolRunSetItem->startNotBefore = microtime(true) + $retryPauseSeconds;
        $this->aiTrace('toolRunSet.retryScheduled', ['conversationId' => $agentToolRunSetItem->getConversationId(), 'pauseSeconds' => $retryPauseSeconds]);
        return true;
    }

    /**
     * Drives the item's turn under the held claim: the turn takes the settled call, stores the files, writes the
     * record's end, the one line, the gallery and the wake as before. A call the turn did not take (the claim was lost)
     * is completed for its cost.
     */
    protected function driveItemTurn(AgentToolRunSetItem $agentToolRunSetItem, ?AgentWorkerJobReceipt $agentWorkerJobReceipt): void
    {
        $itemConversationId = $agentToolRunSetItem->getConversationId();
        $this->retrySpentConversationIds[$itemConversationId] = true;
        try {
            $this->agentService()->resumeConversationUnderHeldClaim($agentToolRunSetItem->conversation, $agentToolRunSetItem->runToken, $agentWorkerJobReceipt);
        } catch (Throwable $itemTurnFailure) {
            $this->aiTrace('toolRunSet.itemTurnFailed', ['conversationId' => $itemConversationId, 'error' => mb_substr($itemTurnFailure->getMessage(), 0, 300)]);
            DDDService::instance()->getLogger()->warning('[AgentToolRunSets] the turn of a set item failed', ['conversationId' => $itemConversationId, 'reason' => $itemTurnFailure->getMessage()]);
        } finally {
            unset($this->retrySpentConversationIds[$itemConversationId]);
            $this->imageGenerationService()->forgetImageCallStartedAhead($itemConversationId);
        }
    }

    /**
     * An item the run still held when it ended by a throw: its call is completed for its cost, its claim released and
     * its resume dispatched, so another worker runs it (a resume of a set item is a set run again)
     */
    protected function handBackItemNotDriven(AgentToolRunSetItem $agentToolRunSetItem): void
    {
        $itemConversationId = $agentToolRunSetItem->getConversationId();
        try {
            $this->imageGenerationService()->forgetImageCallStartedAhead($itemConversationId);
            if ($this->runClaimsService()->releaseRun($agentToolRunSetItem->conversation, $agentToolRunSetItem->runToken, AIConversationRunState::IDLE)) {
                (new AIConversationResumeMessage($itemConversationId))->dispatch();
            }
        } catch (Throwable $handBackFailure) {
            // the claim ages and the reaper's stale-claim pass resumes the item
            $this->aiTrace('toolRunSet.handBackFailed', ['conversationId' => $itemConversationId, 'error' => mb_substr($handBackFailure->getMessage(), 0, 300)]);
        }
    }

    /**
     * Refreshes the heartbeat of every held claim: an item whose call waits behind the turns of others must not read as
     * hung; an item whose claim is gone (the owner stopped the tree) keeps its call until it settles, then its turn
     * finds the claim lost and drives nothing
     *
     * @param array<int, AgentToolRunSetItem> $heldItems
     */
    protected function heartbeatHeldItems(array $heldItems): void
    {
        foreach ($heldItems as $heldItem) {
            try {
                $this->runClaimsService()->heartbeat($heldItem->conversation, $heldItem->runToken);
            } catch (AgentRunClaimLostException) {
                // the turn finds it lost
            } catch (Throwable $heartbeatFailure) {
                $this->aiTrace('toolRunSet.heartbeatFailed', ['conversationId' => $heldItem->getConversationId(), 'error' => mb_substr($heartbeatFailure->getMessage(), 0, 300)]);
            }
        }
    }

    /**
     * The parent's wake in the same message: when no item of the set is left unfinished, the parent's turn (which reads
     * the set's end) is driven here instead of waiting in the queue behind other work; the resume the set's end
     * dispatched then finds the turn taken or done. A parent another worker drives already is left alone (its claim).
     */
    protected function resumeParentAfterTheSetEnded(AgentToolRunSet $agentToolRunSet): void
    {
        try {
            if ($this->hasUnfinishedItemOfSet($agentToolRunSet)) {
                return;
            }
            $parentConversation = $this->conversationsService()->find($agentToolRunSet->parentConversationId, useEntityRegistrCache: false);
            if (!$parentConversation instanceof AIConversation || $this->runClaimsService()->hasLiveRunClaim($parentConversation)) {
                // the parent's turn still runs (it went on while the set ran) or is gone: the set's end reaches it as a
                // waiting signal; the contact sheet is shown only by a turn this process opens, so it is dropped
                $this->dropContactSheetOfSet($agentToolRunSet);
                return;
            }
            $this->aiTrace('toolRunSet.parentResumedInTheSameMessage', ['parentConversationId' => $agentToolRunSet->parentConversationId]);
            $this->agentService()->resumeConversationIfReady($parentConversation, async: false);
        } catch (Throwable $parentResumeFailure) {
            // the dispatched resume of the set's end still wakes the parent
            $this->aiTrace('toolRunSet.parentResumeFailed', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'error' => mb_substr($parentResumeFailure->getMessage(), 0, 300)]);
        }
    }

    /** The tiles of a set whose end no turn of this process opens: never shown later, never kept */
    protected function dropContactSheetOfSet(AgentToolRunSet $agentToolRunSet): void
    {
        $setKey = $agentToolRunSet->buildKey();
        unset($this->contactSheetTilesBySetKey[$setKey], $this->contactSheetLabelsBySetKey[$setKey], $this->endedSetsWithContactSheetByParentId[$agentToolRunSet->parentConversationId][$setKey]);
    }

    protected function agentService(): AIConversationAgentService
    {
        /** @var AIConversationAgentService $aIConversationAgentService */
        $aIConversationAgentService = DDDService::instance()->getService(AIConversationAgentService::class);
        return $aIConversationAgentService;
    }

    protected function conversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        return $aIConversationsService;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    protected function runClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }

    protected function toolRunService(): AIConversationDelegationToolRunService
    {
        /** @var AIConversationDelegationToolRunService $aIConversationDelegationToolRunService */
        $aIConversationDelegationToolRunService = DDDService::instance()->getService(AIConversationDelegationToolRunService::class);
        return $aIConversationDelegationToolRunService;
    }

    protected function imageGenerationService(): AgentImageGenerationService
    {
        /** @var AgentImageGenerationService $agentImageGenerationService */
        $agentImageGenerationService = DDDService::instance()->getService(AgentImageGenerationService::class);
        return $agentImageGenerationService;
    }

    protected function forkJoinService(): AgentToolCallForkJoinService
    {
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = DDDService::instance()->getService(AgentToolCallForkJoinService::class);
        return $agentToolCallForkJoinService;
    }

    protected function envelopesService(): AIUsageEnvelopesService
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        return $aIUsageEnvelopesService;
    }
}
