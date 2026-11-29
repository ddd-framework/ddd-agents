<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A sub-agent a turn started, as the trace shows it: who it is, its task, its conversation, its runs and, at the DEBUG
 * level, the model, the cost and the tokens of its conversation. The steps of the sub-agent are the trace of its own
 * conversation ({@see $childConversationId}).
 */
class AgentTraceSubAgent extends ValueObject
{
    /** @var int Characters of the task text in the trace */
    public const int TASK_TEXT_MAX_CHARS = 2000;

    /** @var int|null The number of the sub-agent in its parent conversation; null on a row stored before records existed */
    public ?int $number = null;

    /** @var string The label the parent gave the sub-agent */
    public string $label = '';

    /** @var string|null The task the sub-agent was given */
    public ?string $taskText = null;

    /**
     * @var string|null The kind of the task, as stored
     *     ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationTask}): `agent` (a task in
     *     words for a sub-agent that calls the model), `toolRun` (one tool or one operation run as a background job
     *     without a model call; {@see $taskText} is then an English label), `awaitedRun` (a run that exists already)
     */
    public ?string $taskKind = null;

    /** @var string|null A `toolRun` task: the tool the sub-agent runs; null when it runs an operation the application names */
    public ?string $toolName = null;

    /** @var string|null A `toolRun` task: the operation the sub-agent runs (`executeTool` for a tool, else the name of the application's operation) */
    public ?string $operationName = null;

    /**
     * @var string|null A `toolRun` task: the stable id of the background job: `<operation>:<tool name>` for a tool
     *     (`executeTool:countRows`), the operation name for an operation the application names
     */
    public ?string $backgroundJobKey = null;

    /** @var string[] The skills the task named */
    public array $skillNames = [];

    /** @var int|null The conversation of the sub-agent */
    public ?int $childConversationId = null;

    /** @var int|null The message of the parent that started the sub-agent (the `delegate` call) */
    public ?int $delegateCallMessageId = null;

    /** @var string|null The tool whose result asked for the sub-agent, when a tool did and not the model */
    public ?string $requestedByToolName = null;

    /** @var bool Whether the sub-agent notifies its parent without resuming it (background work) */
    public bool $notifiesParentWithoutResuming = false;

    /** @var int The number of the newest run */
    public int $currentRunNumber = 1;

    /** @var string|null The status of the newest run */
    public ?string $status = null;

    /** @var AgentTraceSubAgentRuns The runs of the sub-agent, oldest first */
    public AgentTraceSubAgentRuns $runs;

    /**
     * @var string|null The verdict of the current run in words: what the sub-agent reported; for a run that answered
     *     with the serialized response of a tool, the text of that response ({@see AgentTraceSubAgentRun::$resultText})
     */
    public ?string $verdictText = null;

    /** @var string|null What the current run reported, readable ({@see AgentTraceSubAgentRun::$resultText}) */
    public ?string $resultText = null;

    /** @var bool|null Whether {@see $resultText} was cut */
    public ?bool $isResultTextCut = null;

    /** @var int|null How long the current run took, from its start to its end */
    public ?int $durationMs = null;

    /** @var string|null The run state of the sub-agent's conversation */
    public ?string $childRunState = null;

    /** @var string|null DEBUG: the models the sub-agent's conversation ran on */
    public ?string $childModelNames = null;

    /** @var string|null DEBUG: those models as the model catalog names them ("GPT-6 Luna"), comma-separated */
    public ?string $childModelLabels = null;

    /** @var float|null DEBUG: what the sub-agent's conversation cost in all its runs */
    public ?float $childCostInUSD = null;

    /** @var int|null DEBUG: input tokens of the sub-agent's conversation in all its runs */
    public ?int $childInputTokens = null;

    /** @var int|null DEBUG: output tokens of the sub-agent's conversation in all its runs */
    public ?int $childOutputTokens = null;

    /** @var int|null DEBUG: cached input tokens of the sub-agent's conversation in all its runs */
    public ?int $childCachedInputTokens = null;

    /** @var int|null DEBUG: messages of the sub-agent's conversation */
    public ?int $childMessageCount = null;

    /**
     * @var bool|null DEBUG: whether the tokens are the total of the sub-agent's conversation because its runs carry
     *     no stamp of their own (a continued sub-agent's total covers all its runs); false when every run is stamped
     */
    public ?bool $tokensAreChildConversationTotal = null;

    public function __construct()
    {
        parent::__construct();
        $this->runs = new AgentTraceSubAgentRuns();
    }

    /**
     * The stable id of a background job: `<operation>:<tool name>` when it runs a tool, else the operation. Pure.
     *
     * @param string|null $operationName
     * @param string|null $toolName
     * @return string|null null without an operation
     */
    public static function buildBackgroundJobKey(?string $operationName, ?string $toolName): ?string
    {
        if ($operationName === null || $operationName === '') {
            return null;
        }
        return $toolName !== null && $toolName !== '' ? $operationName . ':' . $toolName : $operationName;
    }
}
