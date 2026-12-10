<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * The summary of one round (turn) of a conversation, the third level of the conversation view: the request (who, where), the outcome, duration, cost,
 * files, runs and requests, the attempt groups and the notable issues. Derived on every read from the rows the trace
 * loads anyway and the calls' outcomes; nothing new is stored. At RESULT only the request, the outcome, the answer's
 * start, duration and cost stay.
 *
 * @phpstan-consistent-constructor
 */
class AgentTurnSummary extends ValueObject
{
    public const string OUTCOME_ANSWERED = 'ANSWERED';
    public const string OUTCOME_STOPPED = 'STOPPED';
    public const string OUTCOME_CANCELLED = 'CANCELLED';
    public const string OUTCOME_FAILED = 'FAILED';
    public const string OUTCOME_AWAITING_APPROVAL = 'AWAITING_APPROVAL';
    public const string OUTCOME_RUNNING = 'RUNNING';

    /** @var string[] */
    public const array OUTCOMES = [
        self::OUTCOME_ANSWERED, self::OUTCOME_STOPPED, self::OUTCOME_CANCELLED, self::OUTCOME_FAILED, self::OUTCOME_AWAITING_APPROVAL, self::OUTCOME_RUNNING,
    ];

    /** The characters of the final answer the summary keeps */
    public const int ANSWER_EXCERPT_CHARS = 200;

    /** @var string|null Who started the round: one of the {@see AgentTurnTrace} INITIATOR_AUTHOR_* values */
    public ?string $originAuthorKind = null;

    /** @var string|null The author's name where a connection names it (a Slack member) */
    public ?string $originAuthorName = null;

    /** @var string|null Where the request came from: the channel of a connection (`#int-support`) */
    public ?string $originPlace = null;

    /** @var string|null The provider of that connection (`SLACK`) */
    public ?string $originProvider = null;

    /** @var string|null The request in its author's own words when it came from a chat channel (the message, without the wrapper the agent read it in) */
    public ?string $originText = null;

    /** @var string|null The request's message in the channel; null for a reader who is no member of the channel */
    public ?string $originLink = null;

    /** @var bool The channel has the message, the reader is no member: the link is kept back */
    public bool $isOriginLinkHidden = false;

    /** @var int|null The stored chat message of the request (its place in the chat connection's view) */
    public ?int $originThreadMessageId = null;

    /** @var AgentTraceChatReadAlong|null What the agent read along in the channel after the round, up to the next one */
    public ?AgentTraceChatReadAlong $readAlongAfter = null;

    #[Choice(choices: self::OUTCOMES)]
    public string $outcomeState = self::OUTCOME_ANSWERED;

    /** @var string|null The first characters of the final answer */
    public ?string $answerExcerpt = null;

    public ?int $durationMs = null;

    public ?float $costInUSD = null;

    /** @var int The files the round's calls stored or changed */
    public int $fileCount = 0;

    /** @var int The calls of background-job tools in the round, detached or not */
    public int $runCount = 0;

    /** @var int The model calls of the round ("Anfragen") */
    public int $requestCount = 0;

    /** @var int The tool calls of the round */
    public int $stepCount = 0;

    public ?AgentTraceAttemptGroups $attemptGroups = null;

    public ?AgentTraceNotableIssues $notableIssues = null;

    /** Drops what tells about the steps: what a reader of the answers only (RESULT) keeps */
    public function reduceToResult(): void
    {
        $this->fileCount = 0;
        $this->runCount = 0;
        $this->requestCount = 0;
        $this->stepCount = 0;
        $this->attemptGroups = null;
        $this->notableIssues = null;
    }
}
