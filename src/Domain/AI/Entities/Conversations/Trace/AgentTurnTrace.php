<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One turn of a conversation as a trace: the message that started it, how it ended, its totals and its steps. A turn
 * starts where the loop started work: at an owner message, a work signal or a submitted form. An owner message that
 * arrived while a turn ran starts none: it is one of the {@see $queuedMessages} of that turn. Rows before the first
 * starting message form a turn without an initiator.
 *
 * The model, the effort, the tokens and the cost are built at the DEBUG level only.
 */
class AgentTurnTrace extends ValueObject
{
    /** @var string The owner of the conversation wrote the message that started the turn */
    public const string INITIATOR_AUTHOR_OWNER = 'OWNER';

    /** @var string A signal started the turn (a work order, a submitted form, a sub-agent's end) */
    public const string INITIATOR_AUTHOR_SIGNAL = 'SIGNAL';

    /** @var string The orchestrating conversation wrote the task (a sub-agent conversation) */
    public const string INITIATOR_AUTHOR_ORCHESTRATOR = 'ORCHESTRATOR';

    /** @var string The platform wrote the message in the owner's place (an admin's drive) */
    public const string INITIATOR_AUTHOR_PLATFORM = 'PLATFORM';

    /** @var int Characters of the initiator's text in the trace */
    public const int INITIATOR_TEXT_EXCERPT_CHARS = 280;

    /** @var int The number of the turn in its conversation, from 1, oldest first */
    public int $turnNumber = 0;

    /** @var int|null The id of the message that started the turn; null for rows before the first initiator */
    public ?int $initiatorMessageId = null;

    /** @var int|null The position of that message (`indexInConversation`) */
    public ?int $initiatorMessageIndex = null;

    /** @var string|null The start of the initiator's text, widget blocks left out */
    public ?string $initiatorTextExcerpt = null;

    /** @var string|null Who wrote the initiator: one of the INITIATOR_AUTHOR_* constants */
    public ?string $initiatorAuthor = null;

    /** @var string|null The signal source of an initiator that is a signal */
    public ?string $initiatorSignalSource = null;

    /**
     * @var AgentTraceMessage|null The message that started the turn with its text ({@see AgentTraceMessage}: the
     *     stored text, cut at {@see AgentTraceMessage::TEXT_MAX_CHARS} characters); null for rows before the first
     *     initiator. Built at both levels.
     */
    public ?AgentTraceMessage $initiatorMessage = null;

    /**
     * @var bool Whether the loop started this turn for an owner message that arrived while the turn before ran: that
     *     turn had ended, the platform's note about the message ({@see $startedBySignalMessageId}) is the first row of
     *     this one, and {@see $initiatorMessage} is that owner message ({@see AgentTraceMessage::$arrivedDuringTurnNumber})
     */
    public bool $isStartedForQueuedOwnerMessage = false;

    /** @var int|null The note of the platform that started a turn for a queued owner message ({@see $isStartedForQueuedOwnerMessage}) */
    public ?int $startedBySignalMessageId = null;

    /**
     * @var AgentTraceMessages The owner messages that arrived while this turn ran, in order (each with
     *     {@see AgentTraceMessage::$isQueuedDuringRun} and {@see AgentTraceMessage::$arrivedDuringTurnNumber}). Such a
     *     message started no turn of its own at that moment: the running turn took it up
     *     ({@see AgentTraceMessage::$handledInTurnNumber} is this turn), or the loop started the next turn for it after
     *     this one had ended (the next turn's number). Its place among the steps is its
     *     {@see AgentTraceMessage::$messageIndex}. Built at both levels.
     */
    public AgentTraceMessages $queuedMessages;

    /** @var DateTime|null When the turn started (the creation of its first row) */
    public ?DateTime $startedAt = null;

    /** @var DateTime|null When the newest row of the turn was written */
    public ?DateTime $endedAt = null;

    /** @var int|null The duration of the turn: the recorded one of its end, else from its first to its newest row */
    public ?int $durationMs = null;

    /**
     * @var string|null How the turn ended, from its newest `turnEnd` event (`answered`, `gaveUp`, `failed`,
     *     `cancelled`, `expired`, `stoppedByOwner`, `waitingForSubAgents`); null for a turn without such an event (a
     *     turn a signal started, a sub-agent's turn, a turn that still runs). A turn that holds the final row of an
     *     owner's stop reads `stoppedByOwner` also without an event ({@see $isStoppedByOwner}).
     */
    public ?string $outcome = null;

    /**
     * @var bool Whether the owner stopped the turn while it ran: the turn holds the final row of the stop (an
     *     assistant text the platform wrote, {@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER}),
     *     or its turn-end event carries the outcome of a stop
     */
    public bool $isStoppedByOwner = false;

    /** @var bool Whether this is the newest turn of a conversation that holds a live turn */
    public bool $isRunning = false;

    /** @var bool Whether the turn belongs to a branch an admin truncated */
    public bool $isTruncated = false;

    /** @var string|null DEBUG: the model of the turn's newest model call */
    public ?string $modelName = null;

    /** @var string|null DEBUG: the reasoning effort of the turn's newest model call */
    public ?string $reasoningEffort = null;

    /** @var int Model calls of the turn */
    public int $modelCallCount = 0;

    /** @var int Tool calls of the turn (skill loads and plan updates included) */
    public int $toolCallCount = 0;

    /** @var int Sub-agents the turn started */
    public int $subAgentCount = 0;

    /** @var int Shell commands the turn ran */
    public int $commandCount = 0;

    /** @var int Files the turn changed (distinct paths) */
    public int $fileCount = 0;

    /** @var int Lines the turn added to files */
    public int $linesAdded = 0;

    /** @var int Lines the turn removed from files */
    public int $linesRemoved = 0;

    /** @var int|null DEBUG: input tokens of the turn's model calls */
    public ?int $inputTokens = null;

    /** @var int|null DEBUG: output tokens of the turn's model calls */
    public ?int $outputTokens = null;

    /** @var int|null DEBUG: input tokens the provider served from its cache */
    public ?int $cachedInputTokens = null;

    /** @var float|null DEBUG: what the turn cost: its model calls plus what its tool calls booked while they ran */
    public ?float $costInUSD = null;

    /** @var int[] The ids of the assistant's text messages of the turn, in order (the answer and interim texts) */
    public array $answerMessageIds = [];

    /**
     * @var AgentTraceMessages The assistant's text messages of the turn with their texts, in order — one per id of
     *     {@see $answerMessageIds}: the answer, the interim texts a model call wrote next to its tool calls
     *     ({@see AgentTraceMessage::$isInterim}) and a text the platform wrote in the agent's name
     *     ({@see AgentTraceMessage::$signalSource}). Built at both levels.
     */
    public AgentTraceMessages $answerMessages;

    /** @var AgentTraceSteps The steps of the turn, in order */
    public AgentTraceSteps $steps;

    /**
     * @var AgentTurnSummary|null The round's summary: request, outcome, duration, cost, files, runs, attempt groups and
     *      notable issues ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentTurnSummaryService}); at RESULT only
     *      the request, the outcome, the answer's start, duration and cost
     */
    public ?AgentTurnSummary $summary = null;

    public function __construct()
    {
        parent::__construct();
        $this->queuedMessages = new AgentTraceMessages();
        $this->answerMessages = new AgentTraceMessages();
        $this->steps = new AgentTraceSteps();
    }
}
