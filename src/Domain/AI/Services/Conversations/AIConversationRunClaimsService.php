<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationBatch;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AIConversationTurnOptions;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationAdmission;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationResumeCondition;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\AgentSubAgentLiveActivities;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\AgentSubAgentLiveActivity;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\AgentSubAgentLiveStep;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalBackgroundWorkEndRole;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Entities\Conversations\SignalSources\PhoneConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Exceptions\Conversations\MessageIndexLockUnavailableException;
use DDD\Domain\AI\Repo\DB\Conversations\Agent\DBAIConversationDelegationBatchModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonValueKind;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\Exception;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use Throwable;

/**
 * Who drives a conversation's run, written and read on the `runState` / `runToken` / `runHeartbeatAt` columns of the
 * conversation row: the run claim and its
 * release, the guarded run-state transitions (close, the retry re-arm of a root, the re-arm of a finished delegation
 * child), the liveness heartbeat, the per-process registry of the run tokens this process holds, the admission of
 * queued delegation children into the tree's capacity, and the reads of whether a delegation child's run has ended.
 *
 * Every write is one guarded UPDATE whose affected-rows count names the single winner; none holds a transaction
 * across a model call. The conversation rows themselves (finders, column persists, working-state slices, the reaper
 * sweeps) stay in {@see AIConversationsService}; the owner-consent records are {@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService}.
 *
 * Every statement runs on MariaDB and on PostgreSQL: identifiers and result aliases stand in backticks (the framework
 * turns them into the quoting of the engine), JSON reads and writes, the named lock and the date arithmetic come from
 * the SQL dialect of the connection ({@see EntityManagerFactory::getDialect()}), and every moment is a parameter from
 * the PHP clock. A count of affected rows names the winner only where the WHERE clause excludes the row that already
 * has the written values: MariaDB counts changed rows, PostgreSQL matched ones.
 * Obtained via `DDDService::instance()->getService(AIConversationRunClaimsService::class)`.
 */
class AIConversationRunClaimsService extends Service
{
    use AITraceLogTrait;

    // ── Async run-claim primitives. All are run-token-fenced atomic UPDATEs — never a DB
    //    transaction held across a model call. The claim is the exactly-once gate against the four duplicate-resume
    //    sources (concurrent sibling delegations, RabbitMQ redelivery, the reaper, recover-on-interaction). ──

    /** A turn whose heartbeat is older than this is treated as crashed/hung and is reclaimable (reaper + claim staleness clause). */
    public const int RUN_HUNG_AFTER_SECONDS = 300;

    /** Mint a per-run fencing token (written by {@see claimRun}, re-checked before every append + on release). */
    public function mintRunToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * The atomic run-claim: flip IDLE/stale → RUNNING with a fresh runToken in ONE conditional UPDATE. Returns
     * true for the SINGLE winner (affectedRows=1); all concurrent losers get 0 → clean no-op. The
     * `OR runHeartbeatAt < :hungBefore` clause is what lets the reaper steal a CRASHED RUNNING row (plain
     * `runState<>'RUNNING'` never could). Committed immediately — NOT held across the turn (the run-token guards it).
     */
    public function claimRun(AIConversation $conversation, string $runToken, int $hungAfterSeconds = self::RUN_HUNG_AFTER_SECONDS): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $now = new DateTime();
        $hungBefore = (new DateTime())->modify('-' . $hungAfterSeconds . ' seconds');
        $environmentWriteSql = EntityManagerFactory::getDialect()->jsonUpdate('`agentWorkingState`')
            ->set(JsonPath::fromKeys('environment'), ':environment', JsonValueKind::TEXT)
            ->toSql();
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            // agentTurnOwedAt = NULL: a WON claim means a worker drives NOW — the handover marker's
            // single clearing site; liveness responsibility moves to the heartbeat/reaper machinery.
            . ' SET `runState` = :running, `runToken` = :runToken, `runHeartbeatAt` = :now, `agentTurnOwedAt` = NULL,'
            // The environment that drives this turn, as a JSON slice of the working state — the reaper of another
            // environment (production shares the database with every dev workspace) leaves this conversation alone.
            . ' `agentWorkingState` = ' . $environmentWriteSql . ','
            // the same environment as the plain column the population and recovery predicates read
            . ' `environment` = :environment'
            . ' WHERE `id` = :id AND (`runState` <> :running OR `runHeartbeatAt` IS NULL OR `runHeartbeatAt` < :hungBefore)'
            // a DELEGATION child that already finished is never re-claimed — a duplicate or late
            // resume of a COMPLETED / FAILED / CANCELLED child used to win the claim, find no work and release the
            // child IDLE, where every "is anyone still working?" read counted it as executable forever. Roots keep
            // the plain predicate (a FAILED root is retried through rearmRunForRetry, which re-arms it first);
            // an explicit continuation of a finished child re-arms it through rearmTerminalDelegationChild() BEFORE
            // its dispatch, so the claim sees a non-terminal row. Atomic with the claim: a completion landing between
            // the handler's load and this statement is covered by the same predicate.
            // Extended: the SAME exclusion for ROOTS — a delegation-result resume queued for a parent
            // that closed before delivery must not re-claim and re-drive it; a FAILED root is retried through
            // rearmRunForRetry(), which re-arms it to IDLE first.
            . ' AND `runState` NOT IN (:terminalStates)'
            // a QUEUED delegation child waits for its admission — a direct resume (an owner input, a
            // continuation) never bypasses the capacity cap; its input stays persisted and the admitted turn reads it
            . ' AND `runState` <> :queued',
            [
                'running' => AIConversationRunState::RUNNING,
                'queued' => AIConversationRunState::QUEUED,
                'runToken' => $runToken,
                'now' => $now->format('Y-m-d H:i:s'),
                'id' => $conversation->id,
                'hungBefore' => $hungBefore->format('Y-m-d H:i:s'),
                'environment' => AIConversationsService::currentEnvironment(),
                'terminalStates' => AIConversationRunState::TERMINAL,
            ],
            ['terminalStates' => \Doctrine\DBAL\ArrayParameterType::STRING]
        );
        $won = $affectedRows === 1;
        if ($won) {
            self::$runTokensClaimedInThisProcess[(int)$conversation->id] = $runToken;
            $conversation->runState = AIConversationRunState::RUNNING;
            $conversation->runToken = $runToken;
            $conversation->runHeartbeatAt = $now;
            $conversation->agentTurnOwedAt = null;
        }
        return $won;
    }

    /**
     * @var string[] conversation id → the run token THIS process won with {@see claimRun()} and has not
     * released yet. A conversation another process drives carries that process's token on its loaded row — a write
     * fenced on it would act in the other worker's name — so the fenced slice writers take the token from here.
     *
     * A process static on purpose — the documented exception to the rule against process-wide state: it
     * records a fact of the PROCESS (which claims it holds), it fences writes the loop never sees (tools, a purpose
     * of the application, a tool subprocess that adopted its parent's token), and the worker job reset clears it
     * ({@see forgetRunTokensClaimedInThisProcess()}). It is the ONLY authority for the token: `AgentRun` reads it
     * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentRun::findRunTokenClaimedInThisProcess()}) and
     * never holds a copy. Passing the token as a parameter instead is a possible later change.
     */
    protected static array $runTokensClaimedInThisProcess = [];

    /**
     * The run token this process holds for the conversation, or null when this process does not drive it (a CLI or
     * eval run without a claim, the supervisor writing onto the conversation it supervises): the token a fenced write
     * of a worker-owned slice passes.
     */
    public function getRunTokenClaimedInThisProcess(AIConversation $conversation): ?string
    {
        return isset($conversation->id) ? (self::$runTokensClaimedInThisProcess[(int)$conversation->id] ?? null) : null;
    }

    /**
     * This process no longer drives the conversation — its claim was lost (a steal, a terminal write by another
     * process) or the turn ended without its own release: its later writes onto the conversation are an outsider's.
     */
    public function forgetRunTokenClaimedInThisProcess(AIConversation $conversation): void
    {
        if (isset($conversation->id)) {
            unset(self::$runTokensClaimedInThisProcess[(int)$conversation->id]);
        }
    }

    /**
     * A tool subprocess works under the claim of the turn worker that started it: it takes that
     * worker's token as its own, so its writes into the conversation are fenced on the PARENT's claim — once the
     * parent lost it, the subprocess appends nothing into the new owner's turn.
     */
    public function adoptRunTokenOfParentProcess(AIConversation $conversation, string $parentRunToken): void
    {
        if (isset($conversation->id) && $parentRunToken !== '') {
            self::$runTokensClaimedInThisProcess[(int)$conversation->id] = $parentRunToken;
        }
    }

    /** A new worker job starts without the previous job's claims (called by the message handlers' job reset). */
    public static function forgetRunTokensClaimedInThisProcess(): void
    {
        self::$runTokensClaimedInThisProcess = [];
    }

    /** The conversation's current runState by a raw read (no registry, no rights) — null when the row is gone. */
    public function findRunStateById(int $conversationId): ?string
    {
        $runState = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `runState` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
            ['id' => $conversationId]
        );
        return is_string($runState) ? $runState : null;
    }

    /** Still hold the claim? (run-token-guarded read, used before every append) */
    public function holdsRunClaim(AIConversation $conversation, string $runToken): bool
    {
        if (!isset($conversation->id) || $runToken === '') {
            return false;
        }
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . DBAIConversationModel::getTableName() . '`'
            . ' WHERE `id` = :id AND `runState` = :running AND `runToken` = :runToken',
            ['id' => $conversation->id, 'running' => AIConversationRunState::RUNNING, 'runToken' => $runToken]
        ) === 1;
    }

    /**
     * Whether ANY worker holds a live run claim on the conversation right now: RUNNING with a heartbeat younger than
     * {@see RUN_HUNG_AFTER_SECONDS} — exactly the rows {@see claimRun()} cannot take, so a resume dispatched now would
     * find the claim taken and do nothing. One raw read (no registry, no rights). The injection of a signal a running
     * turn takes over reads it to decide between "the running turn reads it at its next model call" and "resume".
     */
    public function hasLiveRunClaim(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $hungBefore = (new DateTime())->modify('-' . self::RUN_HUNG_AFTER_SECONDS . ' seconds');
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . DBAIConversationModel::getTableName() . '`'
            . ' WHERE `id` = :id AND `runState` = :running AND `runHeartbeatAt` IS NOT NULL AND `runHeartbeatAt` >= :hungBefore',
            ['id' => $conversation->id, 'running' => AIConversationRunState::RUNNING, 'hungBefore' => $hungBefore->format('Y-m-d H:i:s')]
        ) === 1;
    }

    /**
     * Touch the liveness heartbeat — ONLY while we still hold the claim (runToken match). Called around every
     * blocking external call (model / MCP tool / Argus) so a long, message-less call doesn't read as hung. Returns
     * false if the claim was lost (another worker took over) — the caller should then stop.
     */
    public function heartbeat(AIConversation $conversation, string $runToken): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $now = new DateTime();
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            . ' SET `runHeartbeatAt` = :now WHERE `id` = :id AND `runToken` = :runToken AND `runState` = :running',
            [
                'now' => $now->format('Y-m-d H:i:s'),
                'id' => $conversation->id,
                'runToken' => $runToken,
                'running' => AIConversationRunState::RUNNING,
            ]
        );
        // Whether we STILL hold the claim is a row-MATCH question (runState=RUNNING + our token), NOT a row-CHANGE one.
        // On MariaDB the UPDATE's affected-rows is 0 when the heartbeat value is UNCHANGED — and the very first step-boundary
        // heartbeat fires in the SAME second as claimRun (which just wrote that second-resolution timestamp), so an
        // affected-rows check would FALSELY read "claim lost" and abort the turn on step 0 (no append). Decide by match.
        $stillHoldsClaim = $this->holdsRunClaim($conversation, $runToken);
        if ($stillHoldsClaim) {
            $conversation->runHeartbeatAt = $now;
        }
        return $stillHoldsClaim;
    }

    /**
     * Keeps a RUNNING turn's crash clock alive from INSIDE a long tool call (a tool that polls an external job for
     * minutes has no step boundary, and {@see heartbeat()} is a step-boundary write): bumps `runHeartbeatAt` only while
     * the row is RUNNING, so it never revives a released or terminal run — the reaper's hung threshold
     * ({@see RUN_HUNG_AFTER_SECONDS}) then measures real silence, not a busy worker. Best-effort: a failed bump is
     * logged by the caller's tool error path, never thrown into the tool call.
     */
    public function touchRunningHeartbeat(int $conversationId): void
    {
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runHeartbeatAt` = :now WHERE `id` = :id AND `runState` = :running',
            ['now' => (new DateTime())->format('Y-m-d H:i:s'), 'id' => $conversationId, 'running' => AIConversationRunState::RUNNING]
        );
    }

    /**
     * Stamp runHeartbeatAt=now WITHOUT claiming (recover-on-read). recoverIfStuck dispatches an
     * ASYNC resume, so the real heartbeat refresh (via the worker's claimRun) lags queue latency — without bumping
     * here, rapid inspector refetches would each re-pass the stale-check and dispatch a BURST of duplicate resumes
     * before the first reclaims. Stamping now makes the next stale-check (FOLD_OWED_STALE_AFTER_SECONDS) fail
     * immediately → one recovery nudge per window, not a storm. Unconditional set (caller already gated on AWAITING +
     * stale), so it never extends a live RUNNING worker's crash clock.
     */
    public function markRecoveryDispatched(AIConversation $conversation): void
    {
        if (!isset($conversation->id)) {
            return;
        }
        $now = new DateTime();
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runHeartbeatAt` = :now WHERE `id` = :id',
            ['now' => $now->format('Y-m-d H:i:s'), 'id' => $conversation->id]
        );
        $conversation->runHeartbeatAt = $now;
    }

    /**
     * Release the claim to $newRunState (IDLE / AWAITING_DELEGATES / FAILED), clearing the runToken unless staying
     * RUNNING — guarded by the run-token so a stale worker that lost the claim cannot release a live one. Returns
     * whether we still held it.
     *
     * $agentTurnOwedAt: a release that leaves an INBOUND unanswered — the pre-drive throw —
     * re-stamps the handover marker the claim cleared, in the SAME row write as the state + attempt counter (no
     * stamp-after-release gap), so the owed-turn recovery pass owns the retry. A PHP-clock stamp, never SQL NOW():
     * every reader of the marker compares it against PHP timestamps and the DB session clock runs in another timezone.
     */
    public function releaseRun(
        AIConversation $conversation,
        string $runToken,
        string $newRunState,
        ?int $resumeAttempts = null,
        ?DateTime $agentTurnOwedAt = null,
    ): bool {
        if (!isset($conversation->id)) {
            return false;
        }
        $clearToken = $newRunState !== AIConversationRunState::RUNNING;
        $parameters = ['state' => $newRunState, 'id' => $conversation->id, 'runToken' => $runToken];
        $setClause = '`runState` = :state' . ($clearToken ? ', `runToken` = NULL' : '');
        if ($resumeAttempts !== null) {
            $setClause .= ', `resumeAttempts` = :resumeAttempts';
            $parameters['resumeAttempts'] = $resumeAttempts;
        }
        if ($agentTurnOwedAt !== null) {
            $setClause .= ', `agentTurnOwedAt` = :agentTurnOwedAt';
            $parameters['agentTurnOwedAt'] = $agentTurnOwedAt->format('Y-m-d H:i:s');
        }
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET ' . $setClause . ' WHERE `id` = :id AND `runToken` = :runToken',
            $parameters
        );
        if ($affectedRows === 1) {
            $conversation->runState = $newRunState;
            if ($clearToken) {
                $conversation->runToken = null;
                unset(self::$runTokensClaimedInThisProcess[(int)$conversation->id]);
            }
            if ($resumeAttempts !== null) {
                $conversation->resumeAttempts = $resumeAttempts;
            }
            if ($agentTurnOwedAt !== null) {
                $conversation->agentTurnOwedAt = $agentTurnOwedAt;
            }
            return true;
        }
        // The release lost the race (the claim was stolen or ended by another process): this process does not drive
        // the conversation any more either way — a later outsider write of the same job must not be refused.
        if ($clearToken && ($this->getRunTokenClaimedInThisProcess($conversation) === $runToken)) {
            unset(self::$runTokensClaimedInThisProcess[(int)$conversation->id]);
        }
        return false;
    }

    /**
     * Atomically move a conversation's `runState` from one value to another (delegation scheduler) — `affectedRows=1`
     * iff WE won the transition, so two schedulers promoting the same QUEUED child can't both dispatch it. Mirrors the
     * conditional-UPDATE discipline of {@see claimRun}.
     */
    public function transitionRunState(AIConversation $conversation, string $fromRunState, string $toRunState): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $won = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runState` = :to WHERE `id` = :id AND `runState` = :from',
            ['to' => $toRunState, 'id' => $conversation->id, 'from' => $fromRunState]
        ) === 1;
        if ($won) {
            $conversation->runState = $toRunState;
        }
        return $won;
    }

    /**
     * CLOSE the conversation: flip `runState` IDLE → COMPLETED with a guarded
     * UPDATE (`WHERE runState = 'IDLE'`), so an in-flight run-claim is never clobbered — a conversation that
     * is RUNNING again simply does not close (the next settled turn re-evaluates). A closed conversation
     * accepts no further customer messages ({@see \DDD\Domain\AI\Entities\Conversations\AIConversation::isClosed()});
     * the purposed-singleton query then treats the purpose as finished (a new start spawns a fresh conversation).
     */
    public function closeConversation(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            . ' SET `runState` = :completedState, `runToken` = NULL WHERE `id` = :id AND `runState` = :idleState',
            [
                'completedState' => AIConversationRunState::COMPLETED,
                'idleState' => AIConversationRunState::IDLE,
                'id' => $conversation->id,
            ]
        );
        if ($affectedRows === 1) {
            $conversation->runState = AIConversationRunState::COMPLETED;
            $conversation->runToken = null;
            return true;
        }
        return false;
    }

    /**
     * Whether the conversation's latest turn is still underway although its row reads IDLE: ONE
     * predicate for every reader that must tell "the agent is done" from "the agent rests between two steps of the same
     * turn" — the A2A task projection (WORKING while it holds), the lost-kickoff revival (fires only without it) and
     * {@see cancelLiveRun()} (an IDLE row is cancellable while it holds). Three reads, each one indexed statement:
     *  - the owed-turn marker `agentTurnOwedAt` (a failed turn under the retry cap, a yield→claim handover) — read from
     *    the row, not from the possibly stale entity;
     *  - unfinished work whose end wakes the conversation ({@see AgentWakingWorkService::hasUnfinishedWorkThatWakes()}: a
     *    sub-agent run that resumes it, an unreported background job of a root);
     *  - a resuming end of background work still waiting for the conversation's turn (the sources of role
     *    {@see ConversationSignalBackgroundWorkEndRole::RESUMES}) — the window after the last such work ended and before
     *    the resume claims the run.
     * Meaningful for an IDLE row only; the caller asks it only then.
     *
     * @throws Exception
     */
    public function isTurnStillUnderwayWhileIdle(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $agentTurnOwedAt = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `agentTurnOwedAt` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
            ['id' => (int)$conversation->id]
        );
        if ($agentTurnOwedAt !== false && $agentTurnOwedAt !== null) {
            return true;
        }
        if ($this->wakingWorkService()->hasUnfinishedWorkThatWakes($conversation)) {
            return true;
        }
        return $this->messagesService()->countSignalsWaitingForRunningTurnOfSources(
            $conversation,
            ConversationSignalSources::getValuesOfBackgroundWorkEndRole(ConversationSignalBackgroundWorkEndRole::RESUMES)
        ) > 0;
    }

    /**
     * Whether the turn initiated inside the message-index window `[$fromMessageIndex, $beforeMessageIndex)` ended FAILED:
     * the release records one turn-end event per run (attempt), keyed by the turn's initiator index
     * ({@see AIConversationTurnEvent::OUTCOME_FAILED} is written only when the run ends FAILED over the retry cap). The
     * NEWEST turn-end event of the window decides — a later retry that answered wins over an earlier failed run. An A2A
     * task's window runs from its own message up to, excluding, the next owner text, so a task whose run ended FAILED
     * keeps FAILED after a follow-up re-armed the conversation. Bounded by the turn-event retention (older events are
     * purged, the reader then falls back to its answer-based mapping). `$beforeMessageIndex` null = open end.
     *
     * @throws Exception
     */
    public function hasTurnEndedFailedBetweenMessageIndexes(AIConversation $conversation, int $fromMessageIndex, ?int $beforeMessageIndex): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $parameters = [
            'conversationId' => (int)$conversation->id,
            'turnEndKind' => AIConversationTurnEvent::KIND_TURN_END,
            'fromMessageIndex' => $fromMessageIndex,
        ];
        $beforeClause = '';
        if ($beforeMessageIndex !== null) {
            $beforeClause = ' AND `initiatorMessageIndex` < :beforeMessageIndex';
            $parameters['beforeMessageIndex'] = $beforeMessageIndex;
        }
        $newestTurnEndOutcome = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT ' . EntityManagerFactory::getDialect()->jsonFieldText('`payload`', 'outcome')
            . ' FROM `' . DBAIConversationTurnEventModel::getTableName() . '`'
            . ' WHERE `aiConversationId` = :conversationId AND `kind` = :turnEndKind AND `initiatorMessageIndex` >= :fromMessageIndex' . $beforeClause
            . ' ORDER BY `id` DESC LIMIT 1',
            $parameters
        );
        return $newestTurnEndOutcome === AIConversationTurnEvent::OUTCOME_FAILED;
    }

    /**
     * Cancel the conversation's live run — ONE guarded operation, the only run-state write of the A2A
     * cancel. Inside one transaction that holds the conversation row (`SELECT … FOR UPDATE`, so a claim, a release or a
     * resume of this row waits for the decision):
     *  - QUEUED / RUNNING / AWAITING_DELEGATES are cancelled unconditionally;
     *  - IDLE is cancelled only while the latest turn is not over — {@see isTurnStillUnderwayWhileIdle()} holds (a
     *    delegating task with an interim text, an owed retried turn) or the newest owner text has no assistant text after
     *    it (a lost kickoff) — re-checked here under the lock, so a completion that landed after the caller's read is
     *    never overwritten;
     *  - a terminal row (COMPLETED / FAILED / CANCELLED) and an answered IDLE row are left as they are: no write, no publish.
     * The write is `runState = CANCELLED, runToken = NULL, agentTurnOwedAt = NULL` (the {@see closeConversation()}
     * pattern): the worker that still runs the turn loses its claim at its next heartbeat, and its token-fenced release
     * ({@see releaseRun()}) becomes a no-op — a cancel landing after the last heartbeat and before the release is never
     * overwritten by IDLE. The unfinished sub-agent runs of the tree are cancelled in the same transaction (the
     * whole tree stops), and so are the unreported background jobs of the conversation
     * ({@see AgentBackgroundJobsService::stampJobsOfStoppedConversationEndedAndReported()}, report kind
     * {@see AgentBackgroundJob::REPORT_KIND_RUN_CANCEL}); the work of the jobs that were still running is cancelled
     * after the commit ({@see AgentBackgroundJobsService::cancelWorkOfJobsAfterCommit()}). CANCELLED is a closed state: no claim takes the row again ({@see claimRun()}), a run-end
     * notification never resumes it, a new owner message is refused. After the commit ONE change signal with the status
     * {@see AIConversationRealtimeSignalService::STATUS_CANCELLED} goes out (Firebase, and the A2A webhook projects
     * CANCELED). Returns whether THIS call cancelled the run.
     *
     * @throws Exception
     * @throws Throwable
     */
    public function cancelLiveRun(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $conversationTableName = DBAIConversationModel::getTableName();
        $cancelledSubAgentChildIds = [];
        $cancelledAt = new DateTime();
        $agentBackgroundJobsService = $this->backgroundJobsService();
        $backgroundJobsToCancel = AgentBackgroundJobs::newInstance();
        // READ COMMITTED like the sibling run-end transactions: every read after the row lock sees the latest commits
        $this->transactionsService()->beginReadCommittedTransaction($connection);
        try {
            $lockedRunState = $connection->fetchOne(
                "SELECT `runState` FROM `{$conversationTableName}` WHERE `id` = :id FOR UPDATE",
                ['id' => (int)$conversation->id]
            );
            if (!$this->isRunCancellableUnderRowLock($conversation, is_string($lockedRunState) ? $lockedRunState : null)) {
                $connection->commit();
                return false;
            }
            $connection->executeStatement(
                "UPDATE `{$conversationTableName}` SET `runState` = :cancelled, `runToken` = NULL, `agentTurnOwedAt` = NULL WHERE `id` = :id",
                ['cancelled' => AIConversationRunState::CANCELLED, 'id' => (int)$conversation->id]
            );
            $cancelledSubAgentChildIds = $this->cancelUnfinishedSubAgentRunsOfParent($conversation);
            // the unreported background jobs of the conversation end with it, in this transaction: a job end that
            // races the cancel loses its compare on `reportedAt` and writes nothing
            $backgroundJobsToCancel = $agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported(
                $conversation,
                $cancelledAt,
                AgentBackgroundJob::REPORT_KIND_RUN_CANCEL
            );
            $connection->commit();
        } catch (Throwable $cancelError) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            } else {
                $connection->close();
            }
            throw $cancelError;
        }
        $conversation->runState = AIConversationRunState::CANCELLED;
        $conversation->runToken = null;
        $conversation->agentTurnOwedAt = null;
        $this->forgetRunTokenClaimedInThisProcess($conversation);
        // the work behind the stamped jobs is cancelled only after the commit (a provider's call may take long or fail)
        $agentBackgroundJobsService->cancelWorkOfJobsAfterCommit($backgroundJobsToCancel);
        $this->aiTrace('run.cancelled', [
            'conversationId' => $conversation->id,
            'cancelledSubAgentChildIds' => $cancelledSubAgentChildIds,
            'cancelledBackgroundJobIds' => $this->buildBackgroundJobIds($backgroundJobsToCancel),
        ]);
        $this->realtimeSignalService()->publishChangeSignal($conversation, AIConversationRealtimeSignalService::STATUS_CANCELLED);
        return true;
    }

    /**
     * The text the conversation shows after the owner stopped a turn ({@see stopLiveTurn()}), in the agent's name —
     * the English source and the translation key ({@see AgentOwnerFacingTextTranslationService}). It is also what the
     * model reads about the stopped turn at its next call.
     */
    public const string STOPPED_BY_OWNER_REPLY = 'I stopped here at your request. A step that was already running may still have taken effect. Tell me if I should continue or do something else.';

    /**
     * The text of a stop that came before the turn did any step: no row of the stopped turn shows a model call or a
     * tool call ({@see hasTurnStepSinceNewestOwnerText()}) — a turn not yet claimed, an owed turn no worker had taken, a
     * first model call still under way. Neutral: nothing was done that the owner could have asked to stop, so
     * {@see STOPPED_BY_OWNER_REPLY} ("at your request", "a step may still have taken effect") would claim more than
     * happened. Translated like that text ({@see AgentOwnerFacingTextTranslationService}).
     */
    public const string STOPPED_BEFORE_ANY_STEP_REPLY = 'Stopped.';

    /** The result a tool call of a stopped turn takes when it had none yet ({@see stopLiveTurn()}) — read by the model only. */
    public const string STOPPED_TOOL_CALL_RESULT = '[stopped by the owner before this call returned a result: it may or may not have taken effect — check before you repeat it]';

    /**
     * Stop the conversation's live turn and leave the conversation OPEN — the owner's "stop" while the agent works: the
     * agent stops, the owner keeps the conversation and writes the next message. {@see cancelLiveRun()} is the other
     * end: it closes the conversation.
     *
     * One guarded operation under the conversation's message-index lock (taken first, the order every message writer
     * keeps) and inside one READ COMMITTED transaction that holds the conversation row (`SELECT … FOR UPDATE`, so a
     * claim, a release or a resume of this row waits for the decision). The guard is the one of {@see cancelLiveRun()}
     * ({@see isRunCancellableUnderRowLock()}), asked under the lock ({@see isTurnStoppableUnderRowLock()}):
     *  - QUEUED / RUNNING / AWAITING_DELEGATES are stopped;
     *  - IDLE is stopped only while its latest turn is not over (an owed or not yet claimed turn, a sub-agent or an
     *    unreported background job whose end would wake it, an end of such work waiting for its turn, an owner text without an answer — not one a phone
     *    call left behind, {@see isNewestOwnerTextLeftBehindByEndedCall()});
     *  - a terminal row, an answered IDLE row, an IDLE row without any message, a row that is gone and the conversation
     *    of a sub-agent are left as they are: no write, no publish, false. A sub-agent's run must end with a recorded
     *    run end for its parent — the conversation that started it is the one to stop.
     *
     * The writes, all in that transaction:
     *  - the row: `runState = IDLE, runToken = NULL, agentTurnOwedAt = NULL, resumeAttempts = 0, runHeartbeatAt = now`,
     *    and an open report obligation is closed (`reportDeliveredAt = now` where a report is owed and not delivered).
     *    The cleared token is what stops the worker; the cleared marker, the reset counter and the heartbeat (not older
     *    than the newest inbound message) keep the row out of {@see AIConversationsService::findConversationIdsOwingContinuations()}
     *    and both shapes of {@see AIConversationsService::findConversationIdsWithInboundLeftIdle()}; an IDLE row is never
     *    one of {@see AIConversationsService::findStuckConversationIds()}; the closed obligation keeps
     *    {@see AIConversationsService::findConversationIdsOwingReports()} from reporting a turn nobody finished;
     *  - the unfinished sub-agent runs of the tree are cancelled as the cancel does it
     *    ({@see cancelUnfinishedSubAgentRunsOfParent()}), and every group of sub-agents of this conversation that would
     *    still resume it counts as ended and read ({@see markSubAgentGroupsOfStoppedParentEndedAndRead()});
     *  - every unreported background job of the conversation is stamped ended (a running one CANCELLED) and reported
     *    with {@see AgentBackgroundJob::REPORT_KIND_TURN_STOP}
     *    ({@see AgentBackgroundJobsService::stampJobsOfStoppedConversationEndedAndReported()}); the work of the jobs that
     *    were still running is cancelled after the commit ({@see AgentBackgroundJobsService::cancelWorkOfJobsAfterCommit()});
     *  - the signals still waiting for the running turn (a click of the owner it never read, a run end of a sub-agent)
     *    are marked read where they stand, so none of them is handed to a later turn as new input
     *    ({@see AIConversationMessagesService::markSignalsWaitingForRunningTurnReadOfStoppedTurn()});
     *  - the tool calls left without an outcome end CANCELLED with a result that says so
     *    ({@see AIConversationMessagesService::cancelUnresolvedToolCalls()}), so the next model call reads a complete
     *    transcript;
     *  - the final row: one assistant text ({@see STOPPED_BY_OWNER_REPLY} in the language the turn answers in —
     *    {@see resolveLanguageCodeOfStoppedTurn()} —; the neutral {@see STOPPED_BEFORE_ANY_STEP_REPLY} when no row of
     *    the stopped turn shows a model call or a tool call, {@see hasTurnStepSinceNewestOwnerText()}), written by
     *    {@see AIConversationMessagesService::persistTurnStoppedByOwnerText()} with the marker
     *    {@see AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER}). With an assistant text at the tail no
     *    reader of "is a turn owed" finds work: the resume derive, {@see AIConversationsService::retryUnansweredTurn()},
     *    the resume diagnosis and this method's own guard — a second stop is a no-op.
     * After the commit the `turnEnd` event of the stopped turn is recorded with the outcome
     * {@see AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER} (best-effort, like every turn event), the run of a
     * schedule gets its bookkeeping ({@see AIConversationSchedulesService::recordRunStoppedByOwnerOfConversation()}: no
     * failure, no success, a one-time schedule closes; the run history shows the stop as the run's outcome) and ONE
     * change signal goes out with {@see AIConversationRealtimeSignalService::STATUS_IDLE} — the status a client reads
     * as "the turn ended". The next owner message starts a turn like any other: an IDLE row is claimable.
     *
     * A reader that maps the conversation onto a task of its own (a task projection for an external agent, which the
     * package does not ship) must not take the final row of a stop for an answer: the row is an assistant text, and
     * "the latest turn has an answer" holds for it ({@see hasAssistantTextAfterNewestOwnerText()}). Such a reader asks
     * {@see wasTurnStoppedByOwnerBetweenMessageIndexes()} for the task's message window first and reports a stopped
     * turn as cancelled.
     *
     * The race with the worker: the row lock decides. A worker that answered and released first leaves an answered
     * IDLE row — false, nothing written. A worker still inside the turn has lost its claim with this commit: its next
     * heartbeat fails, every row it writes for the turn ({@see AIConversationMessagesService::openClaimFencedWrite()}
     * compares the token under the row lock), its token-fenced turn events and working-state slices, the outcome of a
     * tool call it ran in a child process and its release ({@see releaseRun()}) are refused. What cannot be stopped is a
     * tool call that is already executing: the call runs to its end and what it does outside the conversation (a sent
     * message, a changed record) stays done; only its result no longer reaches the transcript.
     *
     * The loaded message set of `$conversation` is not changed (the final row is stored, not appended to it); the run
     * columns of the entity are.
     *
     * @param AIConversation $conversation The conversation whose live turn the owner stops
     * @return bool Whether THIS call stopped a turn
     * @throws MessageIndexLockUnavailableException the conversation's index lock stayed taken — nothing was written
     * @throws Exception
     * @throws Throwable
     */
    public function stopLiveTurn(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $conversationTableName = DBAIConversationModel::getTableName();
        $messagesService = $this->messagesService();
        $stoppedAt = new DateTime();
        $cancelledSubAgentChildIds = [];
        $endedToolCallCount = 0;
        $closesReportObligation = false;
        $stoppedTextMessage = null;
        $agentBackgroundJobsService = $this->backgroundJobsService();
        $stoppedBackgroundJobs = AgentBackgroundJobs::newInstance();
        // translated before any lock is held: the lookup may read the application's translations. A step of the turn
        // seen now is never undone, so only a turn without a step needs both texts: the decision is taken under the lock.
        $stoppedText = $this->buildStoppedByOwnerText($conversation);
        $stoppedBeforeAnyStepText = $this->hasTurnStepSinceNewestOwnerText($conversation)
            ? null
            : $this->buildStoppedByOwnerText($conversation, self::STOPPED_BEFORE_ANY_STEP_REPLY);
        $messageIndexLock = $messagesService->lockMessageIndex($conversation);
        try {
            // READ COMMITTED like the cancel; on an engine whose index lock lives in a transaction that one is open already
            $this->transactionsService()->beginReadCommittedTransactionOrNestInOpenTransaction($connection);
            try {
                $lockedRow = $connection->fetchAssociative(
                    "SELECT `runState`, `delegatedFromMessageId`, `reportOwedAt`, `reportDeliveredAt` FROM `{$conversationTableName}` WHERE `id` = :id FOR UPDATE",
                    ['id' => $conversation->id]
                );
                $lockedRunState = is_array($lockedRow) && is_string($lockedRow['runState'] ?? null) ? $lockedRow['runState'] : null;
                if (!is_array($lockedRow) || $lockedRow['delegatedFromMessageId'] !== null
                    || !$this->isTurnStoppableUnderRowLock($conversation, $lockedRunState)
                ) {
                    $connection->commit();
                    return false;
                }
                $closesReportObligation = $lockedRow['reportOwedAt'] !== null && $lockedRow['reportDeliveredAt'] === null;
                $connection->executeStatement(
                    "UPDATE `{$conversationTableName}` SET `runState` = :idle, `runToken` = NULL, `agentTurnOwedAt` = NULL,"
                    . ' `resumeAttempts` = 0, `runHeartbeatAt` = :stoppedAt'
                    . ($closesReportObligation ? ', `reportDeliveredAt` = :stoppedAt' : '')
                    . ' WHERE `id` = :id',
                    ['idle' => AIConversationRunState::IDLE, 'stoppedAt' => $stoppedAt->format('Y-m-d H:i:s'), 'id' => $conversation->id]
                );
                $cancelledSubAgentChildIds = $this->cancelUnfinishedSubAgentRunsOfParent($conversation);
                $this->markSubAgentGroupsOfStoppedParentEndedAndRead($conversation, $stoppedAt);
                // the unreported background jobs end with the stop, in this transaction (after the children, the order
                // of the job start's fence): a job end that races the stop loses its compare on `reportedAt`
                $stoppedBackgroundJobs = $agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported(
                    $conversation,
                    $stoppedAt,
                    AgentBackgroundJob::REPORT_KIND_TURN_STOP
                );
                $messagesService->markSignalsWaitingForRunningTurnReadOfStoppedTurn($conversation);
                $endedToolCallCount = $messagesService->cancelUnresolvedToolCalls($conversation, self::STOPPED_TOOL_CALL_RESULT);
                $hadTurnStep = $stoppedBeforeAnyStepText === null || $this->hasTurnStepSinceNewestOwnerText($conversation);
                $stoppedTextMessage = $messagesService->persistTurnStoppedByOwnerText(
                    $conversation,
                    $hadTurnStep ? $stoppedText : $stoppedBeforeAnyStepText
                );
                $connection->commit();
            } catch (Throwable $stopError) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                } else {
                    $connection->close();
                }
                throw $stopError;
            }
        } finally {
            $messagesService->unlockMessageIndex($messageIndexLock);
        }
        $conversation->runState = AIConversationRunState::IDLE;
        $conversation->runToken = null;
        $conversation->agentTurnOwedAt = null;
        $conversation->resumeAttempts = 0;
        $conversation->runHeartbeatAt = $stoppedAt;
        if ($closesReportObligation) {
            $conversation->reportDeliveredAt = $stoppedAt;
        }
        $this->forgetRunTokenClaimedInThisProcess($conversation);
        // the work behind the stamped jobs is cancelled only after the commit (a provider's call may take long or fail)
        $agentBackgroundJobsService->cancelWorkOfJobsAfterCommit($stoppedBackgroundJobs);
        $this->aiTrace('run.stoppedByOwner', [
            'conversationId' => $conversation->id,
            'runStateBefore' => $lockedRunState,
            'stoppedTextMessageId' => $stoppedTextMessage?->id ?? null,
            'stoppedBeforeAnyStep' => $stoppedTextMessage !== null && $stoppedTextMessage->message === $stoppedBeforeAnyStepText,
            'endedToolCalls' => $endedToolCallCount,
            'cancelledSubAgentChildIds' => $cancelledSubAgentChildIds,
            'cancelledBackgroundJobIds' => $this->buildBackgroundJobIds($stoppedBackgroundJobs),
        ]);
        $storedConversation = $this->findConversationWithoutLoadedMessages($conversation);
        $this->recordTurnEndOfStoppedTurn($storedConversation);
        // the run of a schedule has ended with the stop: its bookkeeping (best-effort, never breaks the stop)
        /** @var AIConversationSchedulesService $aIConversationSchedulesService */
        $aIConversationSchedulesService = DDDService::instance()->getService(AIConversationSchedulesService::class);
        $aIConversationSchedulesService->recordRunStoppedByOwnerOfConversation($storedConversation);
        $this->realtimeSignalService()->publishChangeSignal($storedConversation, AIConversationRealtimeSignalService::STATUS_IDLE);
        return true;
    }

    /**
     * The guard of {@see stopLiveTurn()}, asked while the conversation row is locked: what {@see cancelLiveRun()} would
     * cancel ({@see isRunCancellableUnderRowLock()}), except an IDLE conversation that holds no message yet — nothing
     * was asked of the agent there, so there is no turn to stop and no place for a final row.
     *
     * @throws Exception
     */
    protected function isTurnStoppableUnderRowLock(AIConversation $conversation, ?string $lockedRunState): bool
    {
        if (!$this->isRunCancellableUnderRowLock($conversation, $lockedRunState)) {
            return false;
        }
        return $lockedRunState !== AIConversationRunState::IDLE || $this->messagesService()->findNewestMessageIndex($conversation) !== null;
    }

    /**
     * {@see STOPPED_BY_OWNER_REPLY} (or the other stop text `$englishSourceText`, {@see STOPPED_BEFORE_ANY_STEP_REPLY})
     * in the language the stopped turn answers in ({@see resolveLanguageCodeOfStoppedTurn()}). The translation never
     * throws; a language that cannot be resolved (a space or an account that does not load) answers the current language.
     */
    protected function buildStoppedByOwnerText(AIConversation $conversation, string $englishSourceText = self::STOPPED_BY_OWNER_REPLY): string
    {
        $languageCode = null;
        try {
            $languageCode = $this->resolveLanguageCodeOfStoppedTurn($conversation);
        } catch (Throwable $languageError) {
            $this->aiTrace('run.stoppedByOwner.languageNotResolved', ['conversationId' => $conversation->id ?? null, 'error' => $languageError->getMessage()]);
        }
        /** @var AgentOwnerFacingTextTranslationService $agentOwnerFacingTextTranslationService */
        $agentOwnerFacingTextTranslationService = DDDService::instance()->getService(AgentOwnerFacingTextTranslationService::class);
        return $agentOwnerFacingTextTranslationService->translateOwnerFacingText($englishSourceText, $languageCode);
    }

    /**
     * The language the text of a stopped turn is written in — the language the turn itself would have answered in, as
     * every platform-written text of a turn reads it: the reply-language decision stamped for the turn that is stopped
     * (an applied decision whose owner message is the conversation's newest row of the owner), else the configured
     * chain ({@see AIConversation::resolveUserLanguageCode()}). The owner's newest row is read from the stored rows
     * ({@see findNewestOwnerAuthoredMessage()}; a newer owner row without words keeps the stamp, as
     * {@see AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords()} says), because the conversation of a stop request has no message set
     * loaded — the loaded-set form of the same rule is {@see AIConversation::resolveReplyLanguageCode()}.
     *
     * @param AIConversation $conversation The conversation whose turn is stopped
     * @return string
     * @throws Throwable when the configured chain cannot be resolved
     */
    protected function resolveLanguageCodeOfStoppedTurn(AIConversation $conversation): string
    {
        $replyLanguageDecision = $conversation->getAgentWorkingState()?->replyLanguageDecision;
        if ($replyLanguageDecision === null || !$replyLanguageDecision->isApplied() || $replyLanguageDecision->ownerMessageIndex === null) {
            return $conversation->resolveUserLanguageCode();
        }
        $newestOwnerMessage = $this->findNewestOwnerAuthoredMessage($conversation);
        if ($newestOwnerMessage !== null
            && ($replyLanguageDecision->ownerMessageIndex === $newestOwnerMessage->indexInConversation
                || AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords($replyLanguageDecision, $newestOwnerMessage))
        ) {
            return (string)$replyLanguageDecision->languageCode;
        }
        return $conversation->resolveUserLanguageCode();
    }

    /**
     * The newest stored row the owner authored (a text, a click), truncated rows left out — the row a reply-language
     * decision is stamped for ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages::getNewestUserAuthoredRow()}
     * over a loaded set): its index, type and text only, enough to tell whether it carries words. One indexed read;
     * null while the owner wrote nothing.
     *
     * @param AIConversation $conversation
     * @return AIConversationMessage|null
     * @throws Exception
     */
    protected function findNewestOwnerAuthoredMessage(AIConversation $conversation): ?AIConversationMessage
    {
        if (!isset($conversation->id)) {
            return null;
        }
        $newestOwnerAuthoredRow = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            'SELECT `indexInConversation`, `messageType`, `message` FROM `' . DBAIConversationMessageModel::getTableName() . '`'
            . ' WHERE `aiConversationId` = :conversationId AND `authorType` = :ownerAuthor AND `truncatedAt` IS NULL'
            . ' ORDER BY `indexInConversation` DESC LIMIT 1',
            ['conversationId' => $conversation->id, 'ownerAuthor' => AIConversationMessage::AUTHOR_USER]
        );
        if (!is_array($newestOwnerAuthoredRow) || !is_numeric($newestOwnerAuthoredRow['indexInConversation'] ?? null)) {
            return null;
        }
        $newestOwnerMessage = AIConversationMessage::newInstance();
        $newestOwnerMessage->indexInConversation = (int)$newestOwnerAuthoredRow['indexInConversation'];
        $newestOwnerMessage->messageType = is_string($newestOwnerAuthoredRow['messageType'] ?? null) ? $newestOwnerAuthoredRow['messageType'] : null;
        $newestOwnerMessage->message = is_string($newestOwnerAuthoredRow['message'] ?? null) ? $newestOwnerAuthoredRow['message'] : null;
        return $newestOwnerMessage;
    }

    /**
     * Whether the owner stopped a turn whose final row lies inside the message-index window
     * `[$fromMessageIndex, $beforeMessageIndex)`: {@see stopLiveTurn()} stores that row with the marker
     * {@see AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER} in the transaction that clears the claim, so
     * the fact is there for every reader the moment the claim is gone (the `turnEnd` event of the stop is written after
     * the commit, best-effort, and only for a turn an owner text started). One indexed read. Readers:
     *  - the worker that drove the stopped turn: it lost its claim to the stop, not to another worker
     *    ({@see AIConversationAgentService::resumeConversationIfReady()} ends without a release and without an error);
     *  - a task projection of an application: a task whose window (from its own message up to, excluding, the next
     *    owner text) holds such a row was stopped — its newest assistant text is the platform's stop text, not an
     *    answer of the model, so the task is reported as cancelled, never as completed with that text.
     * `$beforeMessageIndex` null = open end. A truncated row does not count.
     *
     * @param AIConversation $conversation
     * @param int $fromMessageIndex The first message index of the window
     * @param int|null $beforeMessageIndex The first message index after the window; null = open end
     * @return bool
     * @throws Exception
     */
    public function wasTurnStoppedByOwnerBetweenMessageIndexes(AIConversation $conversation, int $fromMessageIndex, ?int $beforeMessageIndex = null): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $parameters = [
            'conversationId' => $conversation->id,
            'fromMessageIndex' => $fromMessageIndex,
            'textType' => AIConversationMessage::MESSAGE_TEXT,
            'stoppedByOwner' => AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER,
        ];
        $beforeClause = '';
        if ($beforeMessageIndex !== null) {
            $beforeClause = ' AND `indexInConversation` < :beforeMessageIndex';
            $parameters['beforeMessageIndex'] = $beforeMessageIndex;
        }
        $stoppedTextMessageId = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `id` FROM `' . DBAIConversationMessageModel::getTableName() . '`'
            . ' WHERE `aiConversationId` = :conversationId AND `indexInConversation` >= :fromMessageIndex' . $beforeClause
            . ' AND `messageType` = :textType AND `signalSource` = :stoppedByOwner AND `truncatedAt` IS NULL'
            . ' LIMIT 1',
            $parameters
        );
        return $stoppedTextMessageId !== false && $stoppedTextMessageId !== null;
    }

    /**
     * Inside the transaction of {@see stopLiveTurn()}: every group of sub-agents this conversation started that would
     * still resume it — not ended yet, or ended and not read — counts as ended and read from now on (`settledAt` kept
     * where it is set, `foldedAt` stamped). The deadline row of a sub-agent run is closed with its run end already
     * ({@see endSubAgentRunCancelledWithItsParent()}); this covers the rows written before sub-agent records existed,
     * whose results nobody would read otherwise: without it the timeout of such a group or its unread results would
     * resume the stopped conversation. A BACKGROUND group never resumes its parent and keeps its note for the next turn.
     *
     * @throws Exception
     */
    protected function markSubAgentGroupsOfStoppedParentEndedAndRead(AIConversation $parentConversation, DateTime $stoppedAt): int
    {
        return (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationDelegationBatchModel::getTableName() . '`'
            . ' SET `settledAt` = COALESCE(`settledAt`, :stoppedAt), `foldedAt` = :stoppedAt'
            . ' WHERE `parentConversationId` = :parentConversationId AND `foldedAt` IS NULL AND `delegateWakeCondition` <> :background',
            [
                'stoppedAt' => $stoppedAt->format(DateTime::SIMPLE),
                'parentConversationId' => $parentConversation->id,
                'background' => AIConversationDelegationResumeCondition::BACKGROUND,
            ]
        );
    }

    /**
     * The conversation as the publications after {@see stopLiveTurn()} read it: without a loaded message set, so the
     * change signal names the newest STORED row (the final row of the stop) and not the newest row of a set loaded
     * before it. The caller's object when it carries no set; else the stored row, read again — and the caller's object
     * after all when that read answers nothing.
     */
    protected function findConversationWithoutLoadedMessages(AIConversation $conversation): AIConversation
    {
        if (!isset($conversation->messages)) {
            return $conversation;
        }
        try {
            /** @var AIConversationsService $aIConversationsService */
            $aIConversationsService = AIConversation::getService();
            $storedConversation = $aIConversationsService->find($conversation->id, false);
            if ($storedConversation instanceof AIConversation) {
                return $storedConversation;
            }
        } catch (Throwable $readError) {
            $this->aiTrace('run.stoppedByOwner.storedRowNotRead', ['conversationId' => $conversation->id ?? null, 'error' => $readError->getMessage()]);
        }
        return $conversation;
    }

    /**
     * The `turnEnd` event of a turn the owner stopped, recorded after the stop committed: outcome
     * {@see AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER}, without a run token (the stop cleared it; the worker's own
     * token-fenced `turnEnd` of the same turn is refused from then on). The event is built from the rows of the newest
     * turn, read for it and set on a copy of the conversation — the loaded set of the caller stays as it is. Only a turn
     * an owner text started has such an event ({@see AIConversationTurnEventsService::recordTurnEndEventOfRun()}).
     * Best-effort: a failure is traced and never undoes the stop.
     */
    protected function recordTurnEndOfStoppedTurn(AIConversation $conversation): void
    {
        try {
            $conversationOfStoppedTurn = clone $conversation;
            $conversationOfStoppedTurn->messages = $this->messagesService()->findTurnMessages($conversationOfStoppedTurn, null);
            /** @var AIConversationTurnEventsService $aIConversationTurnEventsService */
            $aIConversationTurnEventsService = DDDService::instance()->getService(AIConversationTurnEventsService::class);
            $aIConversationTurnEventsService->recordTurnEndEventOfRun(
                AgentRun::outsideARun(new AIConversationTurnOptions()),
                $conversationOfStoppedTurn,
                null,
                AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER
            );
        } catch (Throwable $turnEndError) {
            $this->aiTrace('run.stoppedByOwner.turnEndNotRecorded', ['conversationId' => $conversation->id ?? null, 'error' => $turnEndError->getMessage()]);
        }
    }

    /**
     * The guard of {@see cancelLiveRun()}, asked while the conversation row is locked: a live run state is cancellable,
     * an IDLE row only while its latest turn is not over, a terminal or unknown row never. An owner text without an
     * answer keeps an IDLE row's turn open — except one a phone call left behind
     * ({@see isNewestOwnerTextLeftBehindByEndedCall()}): a sentence the caller spoke is answered in the call, never by a
     * text turn after it, so nothing runs that a stop could end.
     *
     * @throws Exception
     */
    protected function isRunCancellableUnderRowLock(AIConversation $conversation, ?string $lockedRunState): bool
    {
        if (in_array($lockedRunState, AIConversationRunState::NON_TERMINAL, true)) {
            return true;
        }
        if ($lockedRunState !== AIConversationRunState::IDLE) {
            return false;
        }
        if ($this->isTurnStillUnderwayWhileIdle($conversation)) {
            return true;
        }
        return !$this->hasAssistantTextAfterNewestOwnerText($conversation) && !$this->isNewestOwnerTextLeftBehindByEndedCall($conversation);
    }

    /**
     * Whether a phone call ended after the conversation's newest owner text: a {@see PhoneConversationSignalSource::PHONE_CALL_ENDED}
     * marker stands above it. The voice session writes the caller's spoken sentences as owner texts
     * ({@see \DDD\Domain\AI\Services\Voice\AgentVoiceCallsService::persistTranscriptMessage()}) without recording
     * inbound activity: such a row starts no text turn, the voice model answers it in the call or hands it on by a
     * delegation, which is a turn of its own. A sentence still without an answer when the call ended is a record of the
     * call — the package has no step that answers it by text afterwards (the caller hung up on it, or the line broke).
     * A text the owner TYPED during the call recorded inbound activity and ran its own turn (live run state or the
     * owed-turn marker, both read before this). Clients read the same rule off the messages (the chat's activity
     * derive: an owner row with a call-ended marker above it is not a turn in flight).
     *
     * @throws Exception
     */
    public function isNewestOwnerTextLeftBehindByEndedCall(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $messageTableName = DBAIConversationMessageModel::getTableName();
        return EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            "SELECT `callEnded`.`id` FROM `{$messageTableName}` `callEnded`"
            . ' WHERE `callEnded`.`aiConversationId` = :conversationId AND `callEnded`.`messageType` = :signalType'
            . ' AND `callEnded`.`signalSource` = :callEndedSource AND `callEnded`.`truncatedAt` IS NULL'
            . ' AND `callEnded`.`indexInConversation` > ' . $this->buildNewestOwnerTextIndexSubquery('ownerText')
            . ' LIMIT 1',
            [
                'conversationId' => (int)$conversation->id,
                'signalType' => AIConversationMessage::MESSAGE_SIGNAL,
                'callEndedSource' => PhoneConversationSignalSource::PHONE_CALL_ENDED->value,
                'userRole' => AIConversationMessage::ROLE_USER,
                'textType' => AIConversationMessage::MESSAGE_TEXT,
                'userAuthor' => AIConversationMessage::AUTHOR_USER,
            ]
        ) !== false;
    }

    /**
     * Whether a row after the conversation's newest owner text shows a step of the agent: a model call (input tokens
     * booked on the row), a tool call, or any other assistant row except the final row of an earlier stop. False for a
     * turn that was asked and never worked on — what {@see stopLiveTurn()} answers with
     * {@see STOPPED_BEFORE_ANY_STEP_REPLY}. A model call still under way has written no row yet and counts as no step:
     * a model call alone changes nothing outside the conversation.
     *
     * @throws Exception
     */
    protected function hasTurnStepSinceNewestOwnerText(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $messageTableName = DBAIConversationMessageModel::getTableName();
        return EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            "SELECT `step`.`id` FROM `{$messageTableName}` `step`"
            . ' WHERE `step`.`aiConversationId` = :conversationId AND `step`.`truncatedAt` IS NULL'
            . ' AND `step`.`indexInConversation` > ' . $this->buildNewestOwnerTextIndexSubquery('ownerText')
            . ' AND (`step`.`inputTokens` > 0 OR `step`.`messageType` = :toolCallType'
            . ' OR (`step`.`role` = :assistantRole AND (`step`.`signalSource` IS NULL OR `step`.`signalSource` <> :stoppedSource)))'
            . ' LIMIT 1',
            [
                'conversationId' => (int)$conversation->id,
                'toolCallType' => AIConversationMessage::MESSAGE_TOOL_CALL,
                'assistantRole' => AIConversationMessage::ROLE_ASSISTANT,
                'stoppedSource' => AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER,
                'userRole' => AIConversationMessage::ROLE_USER,
                'textType' => AIConversationMessage::MESSAGE_TEXT,
                'userAuthor' => AIConversationMessage::AUTHOR_USER,
            ]
        ) !== false;
    }

    /**
     * The subquery of the newest owner text's message index (-1 while the owner wrote none) over the conversation of
     * the parameter `:conversationId`; it binds `:userRole`, `:textType` and `:userAuthor`.
     */
    protected function buildNewestOwnerTextIndexSubquery(string $alias): string
    {
        return "(SELECT COALESCE(MAX(`{$alias}`.`indexInConversation`), -1) FROM `" . DBAIConversationMessageModel::getTableName() . "` `{$alias}`"
            . " WHERE `{$alias}`.`aiConversationId` = :conversationId AND `{$alias}`.`role` = :userRole AND `{$alias}`.`messageType` = :textType"
            . " AND `{$alias}`.`authorType` = :userAuthor AND `{$alias}`.`truncatedAt` IS NULL)";
    }

    /**
     * Whether an assistant text with content follows the conversation's newest owner text — the raw form of "the latest
     * turn has an answer" (the A2A projection reads the same rows: an ASSISTANT-role TEXT row with a non-blank text).
     *
     * @throws Exception
     */
    protected function hasAssistantTextAfterNewestOwnerText(AIConversation $conversation): bool
    {
        $messageTableName = DBAIConversationMessageModel::getTableName();
        return EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            "SELECT `answer`.`id` FROM `{$messageTableName}` `answer`"
            . ' WHERE `answer`.`aiConversationId` = :conversationId AND `answer`.`role` = :assistantRole AND `answer`.`messageType` = :textType'
            . " AND `answer`.`truncatedAt` IS NULL AND TRIM(COALESCE(`answer`.`message`, '')) <> ''"
            . " AND `answer`.`indexInConversation` > (SELECT COALESCE(MAX(`ownerText`.`indexInConversation`), -1) FROM `{$messageTableName}` `ownerText`"
            . ' WHERE `ownerText`.`aiConversationId` = :conversationId AND `ownerText`.`role` = :userRole AND `ownerText`.`messageType` = :textType'
            . ' AND `ownerText`.`authorType` = :userAuthor AND `ownerText`.`truncatedAt` IS NULL)'
            . ' LIMIT 1',
            [
                'conversationId' => (int)$conversation->id,
                'assistantRole' => AIConversationMessage::ROLE_ASSISTANT,
                'userRole' => AIConversationMessage::ROLE_USER,
                'textType' => AIConversationMessage::MESSAGE_TEXT,
                'userAuthor' => AIConversationMessage::AUTHOR_USER,
            ]
        ) !== false;
    }

    /**
     * Cancel every unfinished sub-agent run of the conversation's tree (the whole tree stops), inside the caller's
     * transaction — the same three writes as the supersede of a not-started run
     * ({@see AIConversationDelegationBatchesService::cancelQueuedSubAgentRunsOfDeadlines()}), per child:
     *  - its `delegate` row is locked first (as every end of the run locks it, so the child's own end and the reaper's
     *    timeout serialize on it), the record's current run ends CANCELLED `cancelledByOwner` and is stamped reported —
     *    the parent is closed, so no notification is owed and the notification recovery never sends one;
     *  - its deadline row is stamped ended, so the reaper never times the run out into the closed parent;
     *  - the child row moves to CANCELLED with its token and admission stamp cleared, guarded on a run state that has not
     *    ended, so a child that ended meanwhile keeps its own end. A running child loses its claim at its next heartbeat.
     * The children are the ones {@see findUnfinishedSubAgentChildIdsOfParent()} names (the tree of a root — every
     * descendant carries the root's id). A legacy row (no sub-agent record on its `delegate` row) gets the child write
     * only. Returns the ids it cancelled.
     *
     * @return int[]
     * @throws Exception
     */
    protected function cancelUnfinishedSubAgentRunsOfParent(AIConversation $parentConversation): array
    {
        $unfinishedChildIds = $this->findUnfinishedSubAgentChildIdsOfParent($parentConversation);
        if ($unfinishedChildIds === []) {
            return [];
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $childRows = $connection->fetchAllAssociative(
            'SELECT `id`, `delegatedFromMessageId`, `delegationBatchId` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` IN (:childIds) ORDER BY `id` ASC',
            ['childIds' => $unfinishedChildIds],
            ['childIds' => \Doctrine\DBAL\ArrayParameterType::INTEGER]
        );
        $cancelledAt = new DateTime();
        foreach ($childRows as $childRow) {
            if ($childRow['delegatedFromMessageId'] !== null) {
                $this->endSubAgentRunCancelledWithItsParent((int)$childRow['delegatedFromMessageId'], $childRow['delegationBatchId'] !== null ? (int)$childRow['delegationBatchId'] : null, $cancelledAt);
            }
        }
        $connection->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            . ' SET `runState` = :cancelled, `runToken` = NULL, `agentTurnOwedAt` = NULL'
            . ' WHERE `id` IN (:childIds) AND `rootConversationId` = :parentConversationId AND `runState` IN (:unfinishedRunStates)',
            [
                'cancelled' => AIConversationRunState::CANCELLED,
                'childIds' => $unfinishedChildIds,
                'parentConversationId' => (int)$parentConversation->id,
                'unfinishedRunStates' => self::SUB_AGENT_UNFINISHED_RUN_STATES,
            ],
            [
                'childIds' => \Doctrine\DBAL\ArrayParameterType::INTEGER,
                'unfinishedRunStates' => \Doctrine\DBAL\ArrayParameterType::STRING,
            ]
        );
        return $unfinishedChildIds;
    }

    /**
     * The run end of one sub-agent cancelled with its parent, inside the caller's transaction: the `delegate` row locked,
     * the current run ended CANCELLED `cancelledByOwner` and stamped reported, the run's deadline row ended. A `delegate`
     * row without a sub-agent record (legacy) or whose run already ended writes nothing to the record; the deadline row
     * is ended only together with a written run end.
     *
     * @throws Exception
     */
    protected function endSubAgentRunCancelledWithItsParent(int $delegateCallMessageId, ?int $deadlineId, DateTime $cancelledAt): void
    {
        $delegateCallRow = $this->messagesService()->lockStoredDelegateCallRow($delegateCallMessageId);
        $subAgentRecord = isset($delegateCallRow->delegationResults) && !$delegateCallRow->delegationResults->isLegacyMap()
            ? ($delegateCallRow->delegationResults->subAgent ?? null)
            : null;
        if ($subAgentRecord === null) {
            return;
        }
        $runNumber = $subAgentRecord->currentRunNumber;
        $runEndWritten = $this->messagesService()->writeSubAgentRunEnded($delegateCallMessageId, DelegationSubAgentRun::ended(
            $runNumber,
            DelegationSubAgentRun::STATUS_CANCELLED,
            $cancelledAt,
            null,
            DelegationSubAgentRun::FAILURE_REASON_CANCELLED_BY_OWNER,
            'the task that started it was cancelled',
            null
        ));
        if (!$runEndWritten) {
            return;
        }
        $this->messagesService()->stampSubAgentRunReportedToParent($delegateCallMessageId, $runNumber, $cancelledAt);
        if ($deadlineId !== null) {
            $this->delegationBatchesService()->markSubAgentRunDeadlineEnded($deadlineId, $cancelledAt);
        }
    }

    protected function delegationBatchesService(): AIConversationDelegationBatchesService
    {
        /** @var AIConversationDelegationBatchesService $aIConversationDelegationBatchesService */
        $aIConversationDelegationBatchesService = DDDService::instance()->getService(AIConversationDelegationBatchesService::class);
        return $aIConversationDelegationBatchesService;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    protected function backgroundJobsService(): AgentBackgroundJobsService
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        return $agentBackgroundJobsService;
    }

    protected function wakingWorkService(): AgentWakingWorkService
    {
        /** @var AgentWakingWorkService $agentWakingWorkService */
        $agentWakingWorkService = DDDService::instance()->getService(AgentWakingWorkService::class);
        return $agentWakingWorkService;
    }

    /**
     * The ids of `$agentBackgroundJobs`, for a trace line.
     *
     * @return int[]
     */
    protected function buildBackgroundJobIds(AgentBackgroundJobs $agentBackgroundJobs): array
    {
        $backgroundJobIds = [];
        foreach ($agentBackgroundJobs->getElements() as $agentBackgroundJob) {
            if (isset($agentBackgroundJob->id)) {
                $backgroundJobIds[] = $agentBackgroundJob->id;
            }
        }
        return $backgroundJobIds;
    }

    protected function transactionsService(): AIConversationTransactionsService
    {
        /** @var AIConversationTransactionsService $aIConversationTransactionsService */
        $aIConversationTransactionsService = DDDService::instance()->getService(AIConversationTransactionsService::class);
        return $aIConversationTransactionsService;
    }

    protected function realtimeSignalService(): AIConversationRealtimeSignalService
    {
        /** @var AIConversationRealtimeSignalService $aIConversationRealtimeSignalService */
        $aIConversationRealtimeSignalService = DDDService::instance()->getService(AIConversationRealtimeSignalService::class);
        return $aIConversationRealtimeSignalService;
    }

    /**
     * Re-arm a ROOT run that owes an answer for ONE customer-requested retry (the FE "Retry"
     * action): a FAILED run (the retry cap exhausted, a crashed worker the reaper expired) flips to IDLE with the
     * attempt counter reset; an IDLE run whose turn errored under the cap (the loop released it for the automatic
     * retry the owed-turn pass drives only after its quiet window — the customer saw the FAILED signal and pressed
     * the button meanwhile) is re-armed WITHOUT touching the counter, so a structurally broken turn still escalates
     * to FAILED after the cap instead of being reset by every click. Both clear the run-token and STAMP the owed
     * marker (PHP clock) in ONE guarded UPDATE (`WHERE runState IN ('FAILED', 'IDLE')`), so a conversation a worker
     * meanwhile re-claimed (RUNNING) is never clobbered; a delegation child never matches — its re-arm is
     * {@see rearmTerminalDelegationChild()}. The stamp is the safety net: the caller dispatches ONE resume, and if
     * that dispatch is lost the owed-turn recovery pass still owns the row (a won claim clears the marker, so a
     * delivered dispatch never double-drives). Returns whether THIS call re-armed it; the persisted inbound message
     * is re-driven — the customer is never asked to send it again.
     *
     * @param AIConversation $conversation The root conversation whose FAILED or IDLE run to re-arm
     *
     * @return bool
     * @throws \Doctrine\DBAL\Exception
     */
    public function rearmRunForRetry(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $owedAt = new DateTime();
        $connection = EntityManagerFactory::getInstance()->getConnection();
        // ORDER MATTERS on MariaDB: it evaluates the SET list left to right against the row AS ALREADY UPDATED by the
        // assignments before it — the counter expression must read runState BEFORE the flip to IDLE, or it sees
        // IDLE for every row and never resets (the DB-backed test caught exactly that). PostgreSQL evaluates every
        // assignment against the stored row, so the same order is right there.
        $affectedRows = (int)$connection->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            . ' SET `resumeAttempts` = CASE WHEN `runState` = :failed THEN 0 ELSE `resumeAttempts` END,'
            . ' `runState` = :idle, `runToken` = NULL, `agentTurnOwedAt` = :owedAt'
            . ' WHERE `id` = :id AND `runState` IN (:failed, :idle) AND `delegatedFromMessageId` IS NULL',
            [
                'idle' => AIConversationRunState::IDLE,
                'failed' => AIConversationRunState::FAILED,
                'owedAt' => $owedAt->format('Y-m-d H:i:s'),
                'id' => $conversation->id,
            ]
        );
        // MariaDB reports CHANGED rows, not matched ones: a second click within the same second on an
        // already re-armed IDLE row matches and changes nothing (same state, same token, same second-resolution
        // stamp) — that row is still ours and still owed, never a refusal. Read the row back to tell "not matched"
        // (RUNNING, a child) from "matched, nothing to change"; the mirror below then reflects the ROW, not the
        // possibly stale entity the caller loaded.
        $persistedRunColumns = $connection->fetchAssociative(
            'SELECT `runState`, `resumeAttempts`, `agentTurnOwedAt` FROM `' . DBAIConversationModel::getTableName() . '`'
            . ' WHERE `id` = :id AND `delegatedFromMessageId` IS NULL',
            ['id' => $conversation->id]
        );
        $rowIsRearmed = is_array($persistedRunColumns)
            && $persistedRunColumns['runState'] === AIConversationRunState::IDLE
            && $persistedRunColumns['agentTurnOwedAt'] !== null;
        if ($affectedRows !== 1 && !$rowIsRearmed) {
            return false;
        }
        $conversation->runState = AIConversationRunState::IDLE;
        $conversation->runToken = null;
        $conversation->resumeAttempts = (int)$persistedRunColumns['resumeAttempts'];
        $conversation->agentTurnOwedAt = DateTime::fromString((string)$persistedRunColumns['agentTurnOwedAt']);
        return true;
    }

    /**
     * EXPLICIT continuation of a finished DELEGATION child: admin Continue / Edit and the async
     * CLI re-arm the child BEFORE dispatching, so the terminal-child exclusion in {@see claimRun()} sees a non-terminal
     * row. It is re-QUEUED and then admitted like every child ({@see admitQueuedDelegationChildren()}),
     * so a continuation never bypasses the capacity cap. ONE guarded statement that matches terminal rows only — a
     * live worker's token is never cleared (a RUNNING / QUEUED / AWAITING_DELEGATES row does not match), a root never
     * matches (its retry path is {@see rearmRunForRetry()}). With `$continuationRunDeadline` (the deadline
     * row of the sub-agent's next run) the same statement points the child's `delegationBatchId` at it. Returns whether
     * THIS call re-armed it.
     */
    public function rearmTerminalDelegationChild(AIConversation $conversation, ?AIConversationDelegationBatch $continuationRunDeadline = null): bool
    {
        if (!isset($conversation->id) || !$conversation->isDelegation()) {
            return false;
        }
        $rearmParameters = [
            'queued' => AIConversationRunState::QUEUED,
            'id' => $conversation->id,
            'terminalStates' => AIConversationRunState::TERMINAL,
        ];
        $deadlineAssignment = '';
        if (isset($continuationRunDeadline?->id)) {
            $deadlineAssignment = ', `delegationBatchId` = :continuationRunDeadlineId';
            $rearmParameters['continuationRunDeadlineId'] = (int)$continuationRunDeadline->id;
        }
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            . ' SET `runState` = :queued, `runToken` = NULL, `resumeAttempts` = 0, `agentTurnOwedAt` = NULL' . $deadlineAssignment
            . ' WHERE `id` = :id AND `delegatedFromMessageId` IS NOT NULL AND `runState` IN (:terminalStates)',
            $rearmParameters,
            ['terminalStates' => \Doctrine\DBAL\ArrayParameterType::STRING]
        );
        if ($affectedRows !== 1) {
            return false;
        }
        if (isset($continuationRunDeadline?->id)) {
            $conversation->delegationBatchId = (int)$continuationRunDeadline->id;
        }
        $conversation->runState = AIConversationRunState::QUEUED;
        $conversation->runToken = null;
        $conversation->resumeAttempts = 0;
        $conversation->agentTurnOwedAt = null;
        return true;
    }

    /**
     * Global cap on concurrently in-flight delegation WORKERS per delegation tree (root). A turn's fan-out
     * beyond this leaves the excess delegates QUEUED; the scheduler promotes them as siblings settle. Bounds parallel
     * LLM spend + worker pressure.
     */
    public const int DELEGATION_CONCURRENCY_CAP = 5;

    /** @var string The setting of the cap ({@see getDelegationConcurrencyCap()}) */
    public const string DELEGATION_CONCURRENCY_CAP_SETTING = 'AI.concurrency.maxConcurrentSubAgents';

    /**
     * The cap of sub-agents of one tree that run at once: the setting `AI.concurrency.maxConcurrentSubAgents`
     * (config/app/AI/concurrency.php), else {@see DELEGATION_CONCURRENCY_CAP}; at least 1.
     */
    public function getDelegationConcurrencyCap(): int
    {
        $configuredCap = Config::getSetting(self::DELEGATION_CONCURRENCY_CAP_SETTING);
        return is_numeric($configuredCap) ? max(1, (int)$configuredCap) : self::DELEGATION_CONCURRENCY_CAP;
    }

    /**
     * The model-less tool runs of one tree that run at once, beside the sub-agents with a model: a tool run makes no
     * model call (a picture call, a mechanical operation) and holds a worker only while its tool runs, so a picture set
     * is not held to the cap of the model sub-agents.
     */
    public const int TOOL_RUN_CONCURRENCY_CAP = 12;

    /** @var string The setting of the tool-run cap ({@see getToolRunConcurrencyCap()}) */
    public const string TOOL_RUN_CONCURRENCY_CAP_SETTING = 'AI.concurrency.maxConcurrentToolRuns';

    /**
     * The cap of the model-less tool runs of one tree that run at once (children of the purpose
     * {@see AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION}): the setting `AI.concurrency.maxConcurrentToolRuns`
     * (config/app/AI/concurrency.php), else {@see TOOL_RUN_CONCURRENCY_CAP}; at least 1. Counted apart from
     * {@see getDelegationConcurrencyCap()}.
     */
    public function getToolRunConcurrencyCap(): int
    {
        $configuredCap = Config::getSetting(self::TOOL_RUN_CONCURRENCY_CAP_SETTING);
        return is_numeric($configuredCap) ? max(1, (int)$configuredCap) : self::TOOL_RUN_CONCURRENCY_CAP;
    }

    /**
     * The SQL condition that keeps the children of one pool: `$toolRunPool` true = the tool runs (purpose
     * {@see AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION}), false = every other child, null = every child.
     * The condition names the parameter `:toolRunPurpose` (bound by {@see buildToolRunPoolParameters()}).
     */
    protected static function buildToolRunPoolCondition(string $childAlias, ?bool $toolRunPool): string
    {
        if ($toolRunPool === null) {
            return '';
        }
        return $toolRunPool
            ? " AND {$childAlias}`purposeName` = :toolRunPurpose"
            : " AND ({$childAlias}`purposeName` IS NULL OR {$childAlias}`purposeName` <> :toolRunPurpose)";
    }

    /** @return array<string, string> the parameter of {@see buildToolRunPoolCondition()}; empty for every child */
    protected static function buildToolRunPoolParameters(?bool $toolRunPool): array
    {
        return $toolRunPool === null ? [] : ['toolRunPurpose' => AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION];
    }

    /**
     * The delegation SLOTS occupied under a tree: a child that runs (RUNNING) or one admitted and not
     * yet claimed — IDLE with the admission stamp `agentTurnOwedAt` while its batch is unsettled (a child without a
     * batch counts while stamped). A parked (AWAITING_DELEGATES) or QUEUED child holds no slot; its own running
     * children count instead. Legacy IDLE children carry no stamp and never count. A root carries
     * `rootConversationId = NULL`; `id <> :root` keeps an un-repaired legacy root out. `$toolRunPool`: true = only the
     * model-less tool runs, false = only the other children, null = every child.
     */
    public function countOccupiedDelegationSlotsUnderRoot(int $rootConversationId, ?bool $toolRunPool = null): int
    {
        $conversationTableName = DBAIConversationModel::getTableName();
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM `{$conversationTableName}` `child`"
            . ' LEFT JOIN `' . DBAIConversationDelegationBatchModel::getTableName() . '` `batch` ON `batch`.`id` = `child`.`delegationBatchId`'
            . ' WHERE `child`.`rootConversationId` = :root AND `child`.`id` <> :root'
            . ' AND (`child`.`runState` = :running OR (`child`.`runState` = :idle AND `child`.`agentTurnOwedAt` IS NOT NULL AND `batch`.`settledAt` IS NULL))'
            . self::buildToolRunPoolCondition('`child`.', $toolRunPool),
            ['root' => $rootConversationId, 'running' => AIConversationRunState::RUNNING, 'idle' => AIConversationRunState::IDLE]
                + self::buildToolRunPoolParameters($toolRunPool)
        );
    }

    /**
     * Admit QUEUED delegation children of a tree into the free capacity — the ONE admission path of a
     * fresh spawn, a promotion after a sibling settled and a continuation. Returns the ids admitted now; the caller
     * dispatches them. {@see admitQueuedDelegationChildrenAndDescribeAdmission()} says what happened.
     *
     * @return int[]
     * @throws \Doctrine\DBAL\Exception
     * @throws Throwable
     */
    public function admitQueuedDelegationChildren(int $rootConversationId): array
    {
        return $this->admitQueuedDelegationChildrenAndDescribeAdmission($rootConversationId)->admittedChildIds;
    }

    /**
     * The admission of {@see admitQueuedDelegationChildren()}, described. ONE transaction at READ COMMITTED: behind a
     * pooler that splits reads from writes (ProxySQL in front of a Galera cluster) a transaction stays on the writer, so
     * the count and the queued rows are read where the spawn just wrote them, never on a replica that has not applied
     * that write yet. In it the tree's named lock (`delegation-capacity-<root>`, the transaction lock of the dialect on
     * the transaction's own connection) is taken — an attempt that answers at once without the lock (GET_LOCK NULL, or
     * 0 without waiting) is repeated within the wait ({@see DELEGATION_CAPACITY_LOCK_TIMEOUT_SECONDS}) —, the free
     * slots are counted and the oldest queued children moved `QUEUED → IDLE` stamping `agentTurnOwedAt` in the same
     * statement: the stamp IS the reservation (it counts as occupied until the child's claim clears it) and the
     * recovery hook (the owed-turn pass re-dispatches a lost dispatch). The lock is released after the commit, so no
     * other admission counts before the stamps are visible. A lock not obtained admits nothing; the count and the queued
     * rows are still read for the description (the spawn's answer, the turn event).
     *
     * @throws \Doctrine\DBAL\Exception
     * @throws Throwable
     */
    public function admitQueuedDelegationChildrenAndDescribeAdmission(int $rootConversationId): AgentDelegationAdmission
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $lockName = self::DELEGATION_CAPACITY_LOCK_PREFIX . $rootConversationId;
        $delegationConcurrencyCap = $this->getDelegationConcurrencyCap();
        $toolRunConcurrencyCap = $this->getToolRunConcurrencyCap();
        $agentDelegationAdmission = AgentDelegationAdmission::forTree($rootConversationId, $delegationConcurrencyCap, $toolRunConcurrencyCap);
        /** @var AIConversationTransactionsService $aIConversationTransactionsService */
        $aIConversationTransactionsService = DDDService::instance()->getService(AIConversationTransactionsService::class);
        $nestsInOpenTransaction = $connection->isTransactionActive();
        $aIConversationTransactionsService->beginReadCommittedTransactionOrNestInOpenTransaction($connection);
        $lockObtained = false;
        try {
            $this->acquireDelegationCapacityLockWithinTheWait($connection, $lockName, $agentDelegationAdmission);
            $lockObtained = $agentDelegationAdmission->isLockObtained();
            // two pools: the sub-agents with a model and the model-less tool runs, each counted against its own cap
            $agentDelegationAdmission->occupiedSlotCount = $this->countOccupiedDelegationSlotsUnderRoot($rootConversationId, false);
            $agentDelegationAdmission->occupiedToolRunSlotCount = $this->countOccupiedDelegationSlotsUnderRoot($rootConversationId, true);
            $freeSlots = max(0, $delegationConcurrencyCap - $agentDelegationAdmission->occupiedSlotCount);
            $freeToolRunSlots = max(0, $toolRunConcurrencyCap - $agentDelegationAdmission->occupiedToolRunSlotCount);
            // without the lock every queued row is read (the description), with it the oldest up to the free slots
            $queuedModelChildIds = $this->findQueuedDelegationChildIds($rootConversationId, $lockObtained ? $freeSlots : $delegationConcurrencyCap, false);
            $agentDelegationAdmission->toolRunChildIds = $this->findQueuedDelegationChildIds($rootConversationId, $lockObtained ? $freeToolRunSlots : $toolRunConcurrencyCap, true);
            $queuedChildIds = array_merge($queuedModelChildIds, $agentDelegationAdmission->toolRunChildIds);
            sort($queuedChildIds);
            $agentDelegationAdmission->queuedChildIds = $queuedChildIds;
            if ($lockObtained) {
                foreach ($agentDelegationAdmission->queuedChildIds as $queuedChildId) {
                    $admitted = (int)$connection->executeStatement(
                        'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runState` = :idle, `agentTurnOwedAt` = :admittedAt WHERE `id` = :id AND `runState` = :queued',
                        ['idle' => AIConversationRunState::IDLE, 'admittedAt' => (new DateTime())->format('Y-m-d H:i:s'), 'id' => $queuedChildId, 'queued' => AIConversationRunState::QUEUED]
                    ) === 1;
                    if ($admitted) {
                        $agentDelegationAdmission->admittedChildIds[] = $queuedChildId;
                        $this->extendDeadlineOfAdmittedChild($queuedChildId);
                    }
                }
            }
            $connection->commit();
        } catch (Throwable $admissionError) {
            try {
                $connection->rollBack();
            } catch (Throwable) {
                // the session is gone; the server ended the transaction
            }
            if ($lockObtained) {
                $this->releaseDelegationCapacityLock($connection, $lockName, $nestsInOpenTransaction);
            }
            throw $admissionError;
        }
        if ($lockObtained) {
            $this->releaseDelegationCapacityLock($connection, $lockName, $nestsInOpenTransaction);
        }
        $this->aiTrace('delegation.admission', $agentDelegationAdmission->buildTurnEventPayload());
        return $agentDelegationAdmission;
    }

    /**
     * Takes the tree's capacity lock in the open transaction within {@see DELEGATION_CAPACITY_LOCK_TIMEOUT_SECONDS} and
     * writes the outcome onto the admission: an attempt that waited the remaining wait without the lock is a timeout (another
     * admission holds it); an attempt that answered at once without it (GET_LOCK NULL on an error, 0 without waiting)
     * is repeated after {@see DELEGATION_CAPACITY_LOCK_RETRY_PAUSE_MICROSECONDS} until the wait has passed.
     *
     * @throws \Doctrine\DBAL\Exception
     */
    protected function acquireDelegationCapacityLockWithinTheWait(\Doctrine\DBAL\Connection $connection, string $lockName, AgentDelegationAdmission $agentDelegationAdmission): void
    {
        $waitEndsAtSeconds = $this->readMonotonicSeconds() + self::DELEGATION_CAPACITY_LOCK_TIMEOUT_SECONDS;
        $attempts = 0;
        do {
            $attempts++;
            $remainingSeconds = max(0, (int)ceil($waitEndsAtSeconds - $this->readMonotonicSeconds()));
            $attemptStartedAtSeconds = $this->readMonotonicSeconds();
            if ($this->acquireDelegationCapacityLockOnce($connection, $lockName, $remainingSeconds)) {
                $agentDelegationAdmission->lockAttempts = $attempts;
                $agentDelegationAdmission->lockOutcome = $attempts === 1 ? AgentDelegationAdmission::LOCK_OBTAINED : AgentDelegationAdmission::LOCK_OBTAINED_AFTER_RETRY;
                return;
            }
            $attemptWaitedSeconds = $this->readMonotonicSeconds() - $attemptStartedAtSeconds;
            if ($remainingSeconds > 0 && $attemptWaitedSeconds >= $remainingSeconds - self::DELEGATION_CAPACITY_LOCK_ANSWERED_AT_ONCE_SECONDS) {
                $agentDelegationAdmission->lockAttempts = $attempts;
                $agentDelegationAdmission->lockOutcome = AgentDelegationAdmission::LOCK_TIMED_OUT;
                return;
            }
            $this->pauseBeforeDelegationCapacityLockRetry();
        } while ($this->readMonotonicSeconds() < $waitEndsAtSeconds);
        $agentDelegationAdmission->lockAttempts = $attempts;
        $agentDelegationAdmission->lockOutcome = AgentDelegationAdmission::LOCK_REFUSED;
    }

    /**
     * One attempt at the tree's capacity lock in the open transaction (the method the tests override): MariaDB
     * `GET_LOCK` on the transaction's connection, PostgreSQL the transaction's advisory lock.
     *
     * @throws \Doctrine\DBAL\Exception
     */
    protected function acquireDelegationCapacityLockOnce(\Doctrine\DBAL\Connection $connection, string $lockName, int $timeoutSeconds): bool
    {
        return EntityManagerFactory::getDialect()->acquireTransactionLock($connection, $lockName, $timeoutSeconds);
    }

    /**
     * Releases the tree's capacity lock after the admission's commit; a failure is swallowed (the lock ends with the
     * session). On MariaDB outside another transaction the release runs in a transaction of its own: behind a pooler
     * that routes a lone SELECT to a replica, `RELEASE_LOCK` must reach the writer connection that holds the lock.
     * PostgreSQL released it with the transaction.
     */
    protected function releaseDelegationCapacityLock(\Doctrine\DBAL\Connection $connection, string $lockName, bool $nestedInOpenTransaction): void
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        try {
            if (!$sqlDialect->capabilities()->isMariaDb()) {
                $sqlDialect->releaseTransactionLock($connection, $lockName);
                return;
            }
            $opensOwnTransaction = !$nestedInOpenTransaction && !$connection->isTransactionActive();
            if ($opensOwnTransaction) {
                $connection->beginTransaction();
            }
            $sqlDialect->releaseTransactionLock($connection, $lockName);
            if ($opensOwnTransaction) {
                $connection->commit();
            }
        } catch (Throwable) {
            // the lock ends with the session
        }
    }

    /** The clock of the lock wait, in seconds (the method the tests override). */
    protected function readMonotonicSeconds(): float
    {
        return hrtime(true) / 1e9;
    }

    /** The pause before the next lock attempt after one that answered at once (the method the tests override). */
    protected function pauseBeforeDelegationCapacityLockRetry(): void
    {
        usleep(self::DELEGATION_CAPACITY_LOCK_RETRY_PAUSE_MICROSECONDS);
    }

    /**
     * The admitted child's deadline row gets a full window from now: a child
     * admitted near the end of its queued-wait extension is IDLE (not yet claimed) — the reaper extends a QUEUED or a
     * live RUNNING member only, so without this it could time the run out before it ever ran. Only pushes the deadline
     * forward (never shortens it), only while the row has not ended. One guarded statement over the deadline row the
     * child names (a single-table UPDATE: an UPDATE over a join has no form both engines share).
     *
     * @throws \Doctrine\DBAL\Exception
     */
    protected function extendDeadlineOfAdmittedChild(int $admittedChildId): void
    {
        $now = (new DateTime())->format(DateTime::SIMPLE);
        $fullWindowFromNowSql = EntityManagerFactory::getDialect()->dateAdd(':now', '`timeoutSeconds`', 'SECOND');
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationDelegationBatchModel::getTableName() . '`'
            . ' SET `deadlineAt` = GREATEST(COALESCE(`deadlineAt`, :now), ' . $fullWindowFromNowSql . ')'
            . ' WHERE `id` = (SELECT `delegationBatchId` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :childId)'
            . ' AND `settledAt` IS NULL',
            ['now' => $now, 'childId' => $admittedChildId]
        );
    }

    /** The named lock that serialises the admissions of one delegation tree. */
    public const string DELEGATION_CAPACITY_LOCK_PREFIX = 'delegation-capacity-';

    /** How long an admission waits for its tree's capacity lock. */
    public const int DELEGATION_CAPACITY_LOCK_TIMEOUT_SECONDS = 5;

    /** The pause before the next lock attempt after one that answered at once without the lock. */
    public const int DELEGATION_CAPACITY_LOCK_RETRY_PAUSE_MICROSECONDS = 100_000;

    /** A lock attempt that ended this much earlier than its wait answered at once (it did not wait for the lock). */
    public const float DELEGATION_CAPACITY_LOCK_ANSWERED_AT_ONCE_SECONDS = 0.5;

    /**
     * The ids of QUEUED delegation children under a tree (delegation scheduler), oldest first, capped at $limit — the
     * promotion candidates when a slot frees. FIFO by id so the earliest-queued delegate runs next.
     *
     * @return int[]
     */
    protected function findQueuedDelegationChildIds(int $rootConversationId, int $limit, ?bool $toolRunPool = null): array
    {
        if ($limit < 1) {
            return [];
        }
        $ids = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `id` FROM `' . DBAIConversationModel::getTableName() . '`'
            . ' WHERE `rootConversationId` = :root AND `id` <> :root AND `runState` = :queued'
            . self::buildToolRunPoolCondition('', $toolRunPool)
            . ' ORDER BY `id` ASC LIMIT ' . $limit,
            ['root' => $rootConversationId, 'queued' => AIConversationRunState::QUEUED] + self::buildToolRunPoolParameters($toolRunPool)
        );
        return array_map('intval', $ids);
    }

    /** The delegate call a delegation child was spawned by, one raw read by id — null for a root or a gone row. */
    public function findDelegatedFromMessageIdById(int $conversationId): ?int
    {
        $delegatedFromMessageId = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `delegatedFromMessageId` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
            ['id' => $conversationId]
        );
        return $delegatedFromMessageId !== false && $delegatedFromMessageId !== null ? (int)$delegatedFromMessageId : null;
    }

    /**
     * An awaited conversation becomes the child of a sub-agent: the three anchor columns — the `delegate`
     * row, the run's deadline row, the tree's root — written in ONE guarded statement, only while the conversation has
     * not ended and belongs to no other `delegate` row. The conversation may be in the middle of a turn in another worker:
     * nothing else of it is touched, and that worker adopts the anchor at its turn end
     * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationResultsService::adoptDelegationAnchorJoinedMidTurn()}).
     * Returns whether it was stamped.
     *
     * @throws Exception
     */
    public function stampAwaitedConversationAsSubAgentChild(int $awaitedConversationId, int $delegateCallMessageId, int $deadlineId, int $rootConversationId): bool
    {
        return (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            . ' SET `delegatedFromMessageId` = :delegateCallMessageId, `delegationBatchId` = :deadlineId, `rootConversationId` = :rootConversationId'
            . ' WHERE `id` = :awaitedConversationId AND `id` <> :rootConversationId AND `delegatedFromMessageId` IS NULL AND `runState` NOT IN (:terminalRunStates)',
            [
                'delegateCallMessageId' => $delegateCallMessageId,
                'deadlineId' => $deadlineId,
                'rootConversationId' => $rootConversationId,
                'awaitedConversationId' => $awaitedConversationId,
                'terminalRunStates' => AIConversationRunState::TERMINAL,
            ],
            ['terminalRunStates' => \Doctrine\DBAL\ArrayParameterType::STRING]
        ) === 1;
    }

    /** @var string[] the run states of a delegation child whose run has not ended */
    public const array SUB_AGENT_UNFINISHED_RUN_STATES = [
        AIConversationRunState::QUEUED,
        AIConversationRunState::IDLE,
        AIConversationRunState::RUNNING,
        AIConversationRunState::AWAITING_DELEGATES,
    ];

    /** How many of a running sub-agent's newest steps {@see findSubAgentLiveActivities()} reads (the drill-down shows them). */
    public const int SUB_AGENT_LIVE_STEPS_LIMIT = 5;

    /**
     * Whether a sub-agent of this conversation has a run that has not ended — one indexed read of the
     * child rows, never of the parent's loaded window. See {@see findUnfinishedSubAgentChildIdsOfParent()} for the rule.
     *
     * @throws Exception
     */
    public function hasUnfinishedSubAgentRunOfParent(AIConversation $parentConversation): bool
    {
        return $this->findUnfinishedSubAgentChildIdsOfParentUpTo($parentConversation, 1) !== [];
    }

    /**
     * Whether a sub-agent of this conversation has an unfinished run whose end RESUMES the conversation — {@see hasUnfinishedSubAgentRunOfParent()} without the runs that notify without resuming (the record's
     * `notifiesParentWithoutResuming`, a legacy BACKGROUND batch member): the short wait at the head of a
     * notification-started turn and the offer of `wait_for_sub_agents` ask it, so neither ever waits for a notification
     * that will not resume the parent. One indexed read of the child rows.
     *
     * @throws Exception
     */
    public function hasUnfinishedSubAgentRunThatResumesParent(AIConversation $parentConversation): bool
    {
        if (!isset($parentConversation->id)) {
            return false;
        }
        $sqlDialect = EntityManagerFactory::getDialect();
        $delegateCallStatusSql = $sqlDialect->jsonFieldText('`delegateCall`.`toolCall`', 'status');
        $notifiesParentWithoutResumingSql = $sqlDialect->jsonText(
            '`delegateCall`.`delegationResults`',
            JsonPath::fromKeys('subAgent', 'notifiesParentWithoutResuming')
        );
        return EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `child`.`id` FROM `' . DBAIConversationModel::getTableName() . '` `child`'
            . ' LEFT JOIN `' . DBAIConversationMessageModel::getTableName() . '` `delegateCall` ON `delegateCall`.`id` = `child`.`delegatedFromMessageId`'
            . ' LEFT JOIN `' . DBAIConversationDelegationBatchModel::getTableName() . '` `deadline` ON `deadline`.`id` = `child`.`delegationBatchId`'
            . ' WHERE `child`.`rootConversationId` = :parentConversationId AND `child`.`id` <> :parentConversationId'
            . ' AND `child`.`delegatedFromMessageId` IS NOT NULL AND `child`.`runState` IN (:unfinishedRunStates)'
            . ' AND NOT (`child`.`runState` = :idle AND `child`.`delegationBatchId` IS NULL'
            . " AND COALESCE({$delegateCallStatusSql}, '') IN (:endedCallStatuses))"
            . " AND COALESCE({$notifiesParentWithoutResumingSql}, 'false') <> 'true'"
            . " AND COALESCE(`deadline`.`delegateWakeCondition`, '') <> :background"
            . ' LIMIT 1',
            [
                'parentConversationId' => (int)$parentConversation->id,
                'unfinishedRunStates' => self::SUB_AGENT_UNFINISHED_RUN_STATES,
                'idle' => AIConversationRunState::IDLE,
                'endedCallStatuses' => [AIConversationMessage::STATUS_COMPLETED, AIConversationMessage::STATUS_FAILED],
                'background' => AIConversationDelegationResumeCondition::BACKGROUND,
            ],
            [
                'unfinishedRunStates' => \Doctrine\DBAL\ArrayParameterType::STRING,
                'endedCallStatuses' => \Doctrine\DBAL\ArrayParameterType::STRING,
            ]
        ) !== false;
    }

    /**
     * {@see hasUnfinishedSubAgentRunThatResumesParent()} for the agent loop (moved from it):
     * the one read behind the offer of `wait_for_sub_agents` and the short wait at the head of a notification-started
     * turn. Fail-soft (false): without the read the turn answers instead of waiting.
     */
    public function hasUnfinishedSubAgentRunThatResumesParentWithoutThrowing(AIConversation $parentConversation): bool
    {
        if (!isset($parentConversation->id)) {
            return false;
        }
        try {
            return $this->hasUnfinishedSubAgentRunThatResumesParent($parentConversation);
        } catch (Throwable $unfinishedRunReadError) {
            $this->aiTrace('turn.subAgents.unfinishedReadFailed', ['conversationId' => $parentConversation->id, 'error' => $unfinishedRunReadError->getMessage()]);
            return false;
        }
    }

    /**
     * The delegation children of this conversation whose run has not ended, oldest first: children
     * of its tree (`rootConversationId`; one level — the parent IS the root) spawned by a `delegate` row and in a run
     * state that has not ended ({@see SUB_AGENT_UNFINISHED_RUN_STATES}). Legacy rule: a child the
     * sync path ran inline stayed IDLE without a deadline row although its `delegate` call is COMPLETED / FAILED — it has
     * ended. Covers legacy children too: they are child rows as well. Raw, rights-agnostic (worker context).
     *
     * @return int[]
     * @throws Exception
     */
    public function findUnfinishedSubAgentChildIdsOfParent(AIConversation $parentConversation): array
    {
        return $this->findUnfinishedSubAgentChildIdsOfParentUpTo($parentConversation, null);
    }

    /**
     * {@see findUnfinishedSubAgentChildIdsOfParent()} with an optional row limit (null = all).
     *
     * @return int[]
     * @throws Exception
     */
    protected function findUnfinishedSubAgentChildIdsOfParentUpTo(AIConversation $parentConversation, ?int $limit): array
    {
        if (!isset($parentConversation->id)) {
            return [];
        }
        $delegateCallStatusSql = EntityManagerFactory::getDialect()->jsonFieldText('`delegateCall`.`toolCall`', 'status');
        $childIds = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `child`.`id` FROM `' . DBAIConversationModel::getTableName() . '` `child`'
            . ' LEFT JOIN `' . DBAIConversationMessageModel::getTableName() . '` `delegateCall` ON `delegateCall`.`id` = `child`.`delegatedFromMessageId`'
            . ' WHERE `child`.`rootConversationId` = :parentConversationId AND `child`.`id` <> :parentConversationId'
            . ' AND `child`.`delegatedFromMessageId` IS NOT NULL AND `child`.`runState` IN (:unfinishedRunStates)'
            . ' AND NOT (`child`.`runState` = :idle AND `child`.`delegationBatchId` IS NULL'
            . " AND COALESCE({$delegateCallStatusSql}, '') IN (:endedCallStatuses))"
            . ' ORDER BY `child`.`id` ASC' . ($limit === null ? '' : ' LIMIT ' . max(1, $limit)),
            [
                'parentConversationId' => (int)$parentConversation->id,
                'unfinishedRunStates' => self::SUB_AGENT_UNFINISHED_RUN_STATES,
                'idle' => AIConversationRunState::IDLE,
                'endedCallStatuses' => [AIConversationMessage::STATUS_COMPLETED, AIConversationMessage::STATUS_FAILED],
            ],
            [
                'unfinishedRunStates' => \Doctrine\DBAL\ArrayParameterType::STRING,
                'endedCallStatuses' => \Doctrine\DBAL\ArrayParameterType::STRING,
            ]
        );
        return array_map('intval', $childIds);
    }

    /**
     * What the sub-agents with an unfinished run do right now, read live and never stored — two
     * statements over the children of `$delegationSubAgentRecords` whose current run has not ended: their run state and
     * heartbeat; the number of tool-call steps since their current run started (queued) and their newest
     * {@see SUB_AGENT_LIVE_STEPS_LIMIT} steps. A record without a child or with an ended run is left out.
     *
     * @throws Exception
     */
    public function findSubAgentLiveActivities(DelegationSubAgentRecords $delegationSubAgentRecords): AgentSubAgentLiveActivities
    {
        $agentSubAgentLiveActivities = new AgentSubAgentLiveActivities();
        $currentRunStartByChildId = [];
        foreach ($delegationSubAgentRecords->getUnfinished()->getElements() as $unfinishedRecord) {
            if ($unfinishedRecord->childConversationId === null) {
                continue;
            }
            $currentRun = $unfinishedRecord->getCurrentRun();
            $currentRunStartByChildId[$unfinishedRecord->childConversationId] = $currentRun?->queuedAt ?? $currentRun?->startedAt;
        }
        if ($currentRunStartByChildId === []) {
            return $agentSubAgentLiveActivities;
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $childRows = $connection->fetchAllAssociative(
            'SELECT `id`, `runState`, `runHeartbeatAt` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` IN (:childIds) ORDER BY `id` ASC',
            ['childIds' => array_keys($currentRunStartByChildId)],
            ['childIds' => \Doctrine\DBAL\ArrayParameterType::INTEGER]
        );
        $stepConditions = [];
        $stepParameters = [
            'toolCallType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'stepsLimit' => self::SUB_AGENT_LIVE_STEPS_LIMIT,
        ];
        $childNumber = 0;
        foreach ($currentRunStartByChildId as $childId => $currentRunStart) {
            $stepConditions[] = '(`m`.`aiConversationId` = :child' . $childNumber
                . ($currentRunStart === null ? '' : ' AND `m`.`created` >= :since' . $childNumber) . ')';
            $stepParameters['child' . $childNumber] = $childId;
            if ($currentRunStart !== null) {
                $stepParameters['since' . $childNumber] = $currentRunStart->format(DateTime::SIMPLE);
            }
            $childNumber++;
        }
        $toolCallStatusSql = EntityManagerFactory::getDialect()->jsonFieldText('`m`.`toolCall`', 'status');
        $stepRows = $connection->fetchAllAssociative(
            'SELECT `aiConversationId`, `toolName`, `toolCallStatus`, `created`, `stepCount` FROM ('
            . "SELECT `m`.`aiConversationId`, `m`.`virtualToolName` AS `toolName`, {$toolCallStatusSql} AS `toolCallStatus`, `m`.`created`,"
            . ' ROW_NUMBER() OVER (PARTITION BY `m`.`aiConversationId` ORDER BY `m`.`id` DESC) AS `stepRank`,'
            . ' COUNT(*) OVER (PARTITION BY `m`.`aiConversationId`) AS `stepCount`'
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `m`'
            . ' WHERE `m`.`messageType` = :toolCallType AND `m`.`truncatedAt` IS NULL AND (' . implode(' OR ', $stepConditions) . ')'
            . ') `steps` WHERE `stepRank` <= :stepsLimit ORDER BY `aiConversationId` ASC, `stepRank` ASC',
            $stepParameters,
            ['stepsLimit' => \Doctrine\DBAL\ParameterType::INTEGER]
        );
        $newestStepsByChildId = [];
        $stepCountByChildId = [];
        foreach ($stepRows as $stepRow) {
            $childId = (int)$stepRow['aiConversationId'];
            $stepCountByChildId[$childId] = (int)$stepRow['stepCount'];
            $newestStepsByChildId[$childId][] = AgentSubAgentLiveStep::forToolCall(
                (string)($stepRow['toolName'] ?? ''),
                (string)($stepRow['toolCallStatus'] ?? ''),
                is_string($stepRow['created'] ?? null) ? DateTime::fromString($stepRow['created']) : null
            );
        }
        foreach ($childRows as $childRow) {
            $childId = (int)$childRow['id'];
            $agentSubAgentLiveActivity = AgentSubAgentLiveActivity::forChild(
                $childId,
                (string)$childRow['runState'],
                is_string($childRow['runHeartbeatAt'] ?? null) ? DateTime::fromString($childRow['runHeartbeatAt']) : null,
                $stepCountByChildId[$childId] ?? 0,
                $newestStepsByChildId[$childId] ?? []
            );
            $agentSubAgentLiveActivities->add($agentSubAgentLiveActivity);
        }
        return $agentSubAgentLiveActivities;
    }
}
