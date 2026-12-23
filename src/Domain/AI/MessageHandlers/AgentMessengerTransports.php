<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers;

/**
 * The Messenger transports the agent's workers consume, and which message goes to which transport. The handlers bind
 * to these names (`#[AsMessageHandler(fromTransport: …)]`); an application defines one transport per name in its
 * `messenger.yaml` (DSN, retry), routes the messages of {@see self::ROUTING_BY_MESSAGE_CLASS} to them and runs one worker
 * pool per transport. The transport contract test of the package
 * (`tests/Contract/MessengerTransportsHaveWorkerBlocksContract.php`) checks an application's configuration against
 * this class.
 *
 * The framework registers no routing and no transport for the agent: this class is the list a host copies. The host
 * writes each transport of {@see self::ALL} and each line of {@see self::ROUTING_BY_MESSAGE_CLASS} into its
 * own messenger configuration; a message the host does not route runs synchronously in the dispatching process.
 *
 * Pools and limits (the reference sizing):
 * - {@see self::TURN}: one message = one agent turn, a long job (30 min CPU ceiling in the handler); the pool's stop
 *   grace must cover a whole turn;
 * - {@see self::COMPACTION}: compaction, the idle finalize, the display summary and the run report mail — the same
 *   weight class, one pool;
 * - {@see self::SCORECARD}: the quality assessment of a finished conversation;
 * - {@see self::MESSAGE_EMBEDDING}: the embedding of one message;
 * - {@see self::TOOL_RESULT_SCREENING}: the injection screen of an untrusted tool result (the turn never waits for it);
 * - {@see self::ACTIVITY_LINES}: the narration of what the agent does while it works;
 * - {@see self::BACKGROUND_JOBS}: the checks of background jobs, delayed messages in four fixed steps (2, 5, 10, 30 s:
 *   one delay queue each, `options: { delay: … }` of the host's broker transport); a check takes milliseconds, the
 *   end of a sandbox job (saving its files) up to about 90 s; `max_retries: 0` (the handler never throws);
 * - {@see self::TOOL_CALL_JOBS}: one tool call that runs as a background job per message (`tool.call`), as long as the
 *   tool's own limit (900 s for the package's file reads, 180 s for the web page extraction; an application's tool may
 *   declare more, capped by `AI.backgroundJobs.maxRunSeconds`, 3600 s as shipped); the pool's stop grace and
 *   `busySilentSeconds` must cover the longest limit. Exactly one retry (`max_retries: 1`, never 0): the handler never
 *   throws, so the one retry is a redelivery. Symfony rejects an AMQP redelivery before any handler
 *   (`RejectRedeliveredMessageException`); the retry brings it to the handler
 *   ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService::runJobInWorker()}),
 *   which finds the execution claimed and writes no substitute outcome: the call never runs twice, and a redelivery
 *   proves no dead worker (it also comes while a long call still runs). A detached call whose outcome a dead worker had
 *   stored is ended by it. A PHP fatal in the body reports itself through a shutdown function; a hard-killed process
 *   ends at the job's deadline. With `max_retries: 0` the redelivery is dropped before the handler;
 * - {@see self::EVAL_RUNS}: one eval run started in the admin per message ({@see Evals\AgentEvalSuiteRunMessage}), a
 *   very long job (the whole run: minutes to hours). ONE consumer process (one run per slot; the run itself starts up
 *   to `AI.evalSuite.adminStartMaxProcesses` case processes as children of the suite command, so size the host's
 *   memory for 1 worker + 1 suite command + that many case processes of `AgentEvalConsoleCommand::CHILD_PROCESS_MEMORY_LIMIT`
 *   each); `max_retries: 0` (a run never starts twice); a stop grace of at least 15 minutes (SIGTERM writes a stop
 *   request: the queue is dropped as NOT_RUN, running read cases end, running writes finish and restore — the longest
 *   write case decides). A worker restart mid-run (a deploy) ends the run STOPPED; a hard kill leaves it to the reaper
 *   (ABORTED / PROCESS_LOST).
 */
class AgentMessengerTransports
{
    /** @var string One agent turn per message ({@see AIConversationResumeMessage}) */
    public const string TURN = 'ai_conversation_turn';

    /** @var string Compaction, finalize, summary and report mail */
    public const string COMPACTION = 'ai_conversation_compaction';

    /** @var string The quality assessment of a conversation */
    public const string SCORECARD = 'ai_conversation_scorecard';

    /** @var string The embedding of one conversation message */
    public const string MESSAGE_EMBEDDING = 'ai_conversation_message_embedding';

    /** @var string The background injection screen of an untrusted tool result */
    public const string TOOL_RESULT_SCREENING = 'ai_tool_result_screening';

    /** @var string The activity narration of a running turn */
    public const string ACTIVITY_LINES = 'ai_activity_lines';

    /**
     * @var string The checks of background jobs ({@see BackgroundJobs\AgentBackgroundJobCheckMessage}), with the delay
     *      queues of its check steps ({@see BackgroundJobs\AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS})
     */
    public const string BACKGROUND_JOBS = 'ai_background_jobs';

    /** @var string One tool call that runs as a background job ({@see BackgroundJobs\AgentToolCallBackgroundJobMessage}) */
    public const string TOOL_CALL_JOBS = 'ai_tool_call_jobs';

    /** @var string One eval run started in the admin ({@see Evals\AgentEvalSuiteRunMessage}) */
    public const string EVAL_RUNS = 'ai_eval_runs';

    /** @var string[] Every transport of the agent */
    public const array ALL = [
        self::TURN,
        self::COMPACTION,
        self::SCORECARD,
        self::MESSAGE_EMBEDDING,
        self::TOOL_RESULT_SCREENING,
        self::ACTIVITY_LINES,
        self::BACKGROUND_JOBS,
        self::TOOL_CALL_JOBS,
        self::EVAL_RUNS,
    ];

    /** @var array<class-string, string> The routing an application's `messenger.yaml` carries: message class => transport */
    public const array ROUTING_BY_MESSAGE_CLASS = [
        AIConversationResumeMessage::class => self::TURN,
        AIConversationCompactionMessage::class => self::COMPACTION,
        AIConversationFinalizeMessage::class => self::COMPACTION,
        AIConversationSummarizeMessage::class => self::COMPACTION,
        AgentMemoryCurateMessage::class => self::COMPACTION,
        AIConversationReportEmailSendMessage::class => self::COMPACTION,
        AIConversationScorecardMessage::class => self::SCORECARD,
        AIConversationMessageEmbeddingMessage::class => self::MESSAGE_EMBEDDING,
        AgentToolResultScreeningMessage::class => self::TOOL_RESULT_SCREENING,
        AgentActivityLinesNarrateMessage::class => self::ACTIVITY_LINES,
        BackgroundJobs\AgentBackgroundJobCheckMessage::class => self::BACKGROUND_JOBS,
        BackgroundJobs\AgentToolCallBackgroundJobMessage::class => self::TOOL_CALL_JOBS,
        Evals\AgentEvalSuiteRunMessage::class => self::EVAL_RUNS,
    ];
}
