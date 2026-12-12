<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;

/**
 * The `wake_me` meta tool: the agent pauses inside its work and is woken in this conversation after `inSeconds` with
 * its `note` — a background job of the core's timer provider
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService}, reference
 * `wake:<toolCallId>`, label = the note). Offered to a root conversation from the start (after `wait_for_sub_agents`),
 * a scheduled run included (the run waits for its wake-ups before it reports; nobody writes into an unattended run, so the
 * limit of wake-ups since the owner's newest message counts from the run's seed and caps the run), never to a
 * sub-agent. The dispatch gathers the facts (open wake-ups, wake-ups since the owner last wrote) and starts the job;
 * the limits and every answer are decided here, pure.
 *
 * @phpstan-consistent-constructor
 */
class WakeMeTool extends ValueObject implements AgentMetaTool
{
    public const string NAME = 'wake_me';

    /** Neither a read nor a write of the space's data ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog}). */
    public const ?string DECLARED_EFFECT = null;

    /** @var int The longest pause when `AI.backgroundJobs.maxRunSeconds` is not set */
    public const int DEFAULT_IN_SECONDS_MAX = 3600;

    /** @var int How long after it is due a wake-up may ring before it times out (the job's deadline) */
    public const int DEADLINE_AFTER_DUE_SECONDS = 300;

    /** @var int Open wake-ups of one root when `AI.backgroundJobs.timer.maxOpenPerConversation` is not set */
    public const int DEFAULT_MAX_OPEN_PER_CONVERSATION = 3;

    /** @var int Wake-ups since the owner last wrote when `AI.backgroundJobs.timer.maxWakeUpsWithoutOwnerMessage` is not set */
    public const int DEFAULT_MAX_WAKE_UPS_WITHOUT_OWNER_MESSAGE = 10;

    /** The prefix of the job's reference; the tool call's id follows. */
    public const string REFERENCE_PREFIX = 'wake:';

    /** The start of every refusal. */
    public const string REFUSAL_PREFIX = 'Not set: ';

    /** The start of the refusal beside a running job of this turn: a second call with the same note is set ({@see findRefusalOfCall()}). */
    public const string REFUSAL_BESIDE_A_RUNNING_JOB_START = self::REFUSAL_PREFIX . 'background job ';

    /** The start of the refusal beside running sub-agents ({@see findRefusalBesideRunningSubAgents()}) */
    public const string REFUSAL_BESIDE_RUNNING_SUB_AGENTS_START = self::REFUSAL_PREFIX . 'sub-agent ';

    /**
     * The refusal of a wake-up while sub-agents of this conversation still run and their ends wake it by themselves:
     * after `delegate`, end the step — the results arrive on their own; a wake-up beside them only polls and fires
     * after the wave ended, opening turns nobody needs. Null when none runs, or when the same note was refused beside
     * them before (a wake-up the owner asked for, for something else, is set on the second call).
     *
     * @param string[] $runningSubAgentNames
     */
    public static function findRefusalBesideRunningSubAgents(array $runningSubAgentNames, bool $repeatsAWakeUpRefusedBesideRunningWork): ?AgentMetaToolCallAnswer
    {
        if ($runningSubAgentNames === [] || $repeatsAWakeUpRefusedBesideRunningWork) {
            return null;
        }
        return AgentMetaToolCallAnswer::failed(
            self::REFUSAL_BESIDE_RUNNING_SUB_AGENTS_START . implode(', ', $runningSubAgentNames) . ' still run; their ends wake you by themselves, with the results. '
            . 'After delegate, end the step: answer the owner in one sentence that the work runs, or end a turn a notification started with '
            . WaitForSubAgentsTool::NAME . '. Never poll. A wake-up the owner asked for, for something else: call ' . self::NAME
            . ' again with the same note, then it is set.'
        );
    }

    public function __construct()
    {
        parent::__construct();
        unset($this->objectType);
    }

    public static function create(): static
    {
        return new static();
    }

    /** The longest pause: `AI.backgroundJobs.maxRunSeconds`. */
    public static function getInSecondsMax(): int
    {
        $maxRunSeconds = Config::get('AI.backgroundJobs.maxRunSeconds');
        return is_int($maxRunSeconds) && $maxRunSeconds >= WakeMeArguments::IN_SECONDS_MIN ? $maxRunSeconds : self::DEFAULT_IN_SECONDS_MAX;
    }

    /** Open wake-ups of one root: `AI.backgroundJobs.timer.maxOpenPerConversation`. */
    public static function getMaxOpenPerConversation(): int
    {
        $maxOpenPerConversation = Config::get('AI.backgroundJobs.timer.maxOpenPerConversation');
        return is_int($maxOpenPerConversation) && $maxOpenPerConversation > 0 ? $maxOpenPerConversation : self::DEFAULT_MAX_OPEN_PER_CONVERSATION;
    }

    /** Wake-ups set since the owner last wrote: `AI.backgroundJobs.timer.maxWakeUpsWithoutOwnerMessage`. */
    public static function getMaxWakeUpsWithoutOwnerMessage(): int
    {
        $maxWakeUps = Config::get('AI.backgroundJobs.timer.maxWakeUpsWithoutOwnerMessage');
        return is_int($maxWakeUps) && $maxWakeUps > 0 ? $maxWakeUps : self::DEFAULT_MAX_WAKE_UPS_WITHOUT_OWNER_MESSAGE;
    }

    /**
     * The refusal of a call that is not offered here: a sub-agent, or a host that switched the background-work tools
     * off. Null when the conversation may set a wake-up — a scheduled run may.
     */
    public static function findRefusalOfConversation(bool $isDelegation, bool $offersBackgroundWorkTools): ?AgentMetaToolCallAnswer
    {
        if ($isDelegation) {
            return AgentMetaToolCallAnswer::failed(self::REFUSAL_PREFIX . 'a sub-agent cannot set a wake-up. Finish your task within your run and return its result.');
        }
        if (!$offersBackgroundWorkTools) {
            return AgentMetaToolCallAnswer::failed(self::REFUSAL_PREFIX . 'wake-ups are not available in this conversation.');
        }
        return null;
    }

    /**
     * The refusal of the call's arguments and limits, in this order: the range of `inSeconds`, the note, the open
     * wake-ups of the root ({@see getMaxOpenPerConversation()}), the wake-ups set since the owner last wrote
     * ({@see getMaxWakeUpsWithoutOwnerMessage()}; that refusal is followed by a step without tools: the turn answers
     * the owner). Null when the wake-up may be set. Nothing is started on a refusal.
     *
     * A wake-up while a background job started since the owner last wrote still runs is refused too (after the note,
     * before the open wake-ups): its end wakes the conversation by itself, a wake-up beside it only polls (without this
     * refusal models set wake-ups "to wait for the result" right after a command moved to the background, against the
     * description and the tool answer).
     *
     * @param AgentBackgroundJobs $openWakeUps the root's unreported wake-ups
     * @param int $wakeUpsSinceOwnerWrote the root's wake-ups set after the owner's newest message
     * @param AgentBackgroundJobs|null $wakingJobsStartedSinceOwnerWrote the root's unreported jobs that are no wake-up,
     *        wake the conversation and were started after the owner's newest message
     */
    public static function findRefusalOfCall(
        WakeMeArguments $wakeMeArguments,
        AgentBackgroundJobs $openWakeUps,
        int $wakeUpsSinceOwnerWrote,
        ?AgentBackgroundJobs $wakingJobsStartedSinceOwnerWrote = null,
        bool $repeatsAWakeUpRefusedBesideARunningJob = false
    ): ?AgentMetaToolCallAnswer {
        $inSecondsMax = self::getInSecondsMax();
        if ($wakeMeArguments->inSeconds === null || $wakeMeArguments->inSeconds < WakeMeArguments::IN_SECONDS_MIN || $wakeMeArguments->inSeconds > $inSecondsMax) {
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_PREFIX . 'inSeconds must be between ' . WakeMeArguments::IN_SECONDS_MIN . ' and ' . $inSecondsMax
                . '. For a later point in time create a scheduled task.'
            );
        }
        if ($wakeMeArguments->note === '') {
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_PREFIX . 'note must say in 1 to ' . WakeMeArguments::NOTE_MAX_LENGTH . ' characters what you will do when you are woken.'
            );
        }
        // A wake-up beside a running job of this turn is refused once: the model that waits for the job learns that its
        // end wakes it by itself; a wake-up the owner asked for, for something else, is set when it is called again with
        // the same note (a refusal without that way out refused an owner's "run this, and look at the import in
        // 3 minutes" on every call)
        if ($wakingJobsStartedSinceOwnerWrote !== null && $wakingJobsStartedSinceOwnerWrote->count() > 0 && !$repeatsAWakeUpRefusedBesideARunningJob) {
            $runningJobNames = [];
            foreach ($wakingJobsStartedSinceOwnerWrote->getElements() as $wakingJob) {
                $runningJobNames[] = $wakingJob->buildName();
            }
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_BESIDE_A_RUNNING_JOB_START . implode(', ', $runningJobNames) . ' still runs and its end wakes you by itself, with the result. '
                . 'Do not wait for it: answer the owner now, saying in one sentence that it still runs (on a turn a notification started, end it with '
                . WaitForSubAgentsTool::NAME . '). A wake-up the owner asked for, for something else than that job: call ' . self::NAME
                . ' again with the same note, then it is set.'
            );
        }
        $maxOpenPerConversation = self::getMaxOpenPerConversation();
        if ($openWakeUps->count() >= $maxOpenPerConversation) {
            $openWakeUpNumbers = [];
            foreach ($openWakeUps->getElements() as $openWakeUp) {
                $openWakeUpNumbers[] = '#' . ($openWakeUp->id ?? '?');
            }
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_PREFIX . $openWakeUps->count() . ' wake-ups are already open (' . implode(', ', $openWakeUpNumbers) . '). '
                . 'Wait for one or stop one with ' . StopBackgroundJobTool::NAME . '.'
            );
        }
        $maxWakeUpsWithoutOwnerMessage = self::getMaxWakeUpsWithoutOwnerMessage();
        if ($wakeUpsSinceOwnerWrote >= $maxWakeUpsWithoutOwnerMessage) {
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_PREFIX . 'you were woken ' . $wakeUpsSinceOwnerWrote . ' times since the owner last wrote. '
                . 'Tell the owner where things stand and what you are waiting for.'
            )->withToolLessAnswerStep();
        }
        return null;
    }

    /**
     * How many of `$backgroundJobs` are wake-ups set after the message `$newestOwnerMessageId` (the owner's newest): a
     * timer job whose tool-call row came after it — row ids grow with every write, so "after" needs no clock. Every
     * wake-up counts when the owner never wrote (null).
     */
    public static function countWakeUpsSetAfterMessage(AgentBackgroundJobs $backgroundJobs, ?int $newestOwnerMessageId): int
    {
        $wakeUpsSetAfterMessage = 0;
        foreach ($backgroundJobs->getElements() as $backgroundJob) {
            if (($backgroundJob->kind ?? null) !== AgentTimerBackgroundJobProviderService::KIND) {
                continue;
            }
            $toolCallMessageId = $backgroundJob->toolCallMessageId ?? null;
            if ($newestOwnerMessageId === null || ($toolCallMessageId !== null && $toolCallMessageId > $newestOwnerMessageId)) {
                $wakeUpsSetAfterMessage++;
            }
        }
        return $wakeUpsSetAfterMessage;
    }

    /**
     * What the core starts for an admitted call: a timer job (kind `timer`, reference `wake:<toolCallId>`, label = the
     * note) due in `inSeconds`, with its deadline {@see DEADLINE_AFTER_DUE_SECONDS} after that.
     */
    public static function buildJobStart(WakeMeArguments $wakeMeArguments, string $toolCallId, DateTime $now): AgentBackgroundJobStart
    {
        $dueAt = DateTime::fromTimestamp($now->getTimestamp() + (int)$wakeMeArguments->inSeconds);
        $deadlineAt = DateTime::fromTimestamp($dueAt->getTimestamp() + self::DEADLINE_AFTER_DUE_SECONDS);
        return AgentBackgroundJobStart::create(
            AgentTimerBackgroundJobProviderService::KIND,
            self::REFERENCE_PREFIX . $toolCallId,
            $wakeMeArguments->note,
            $deadlineAt,
            AgentBackgroundJob::DELIVERY_RESUME,
            $dueAt
        );
    }

    /** The answer to a call whose wake-up was set. */
    public static function answerSet(AgentBackgroundJob $agentBackgroundJob, int $inSeconds): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::completed(
            'Wake-up #' . ($agentBackgroundJob->id ?? '?') . ' set: you are woken in ' . $inSeconds . ' s with your note. '
            . 'Until then this conversation stays free: answer the owner now or, on a turn a notification started, end it with '
            . WaitForSubAgentsTool::NAME . '.'
        );
    }

    /** The answer to a call the core refused to start (its admission's text). */
    public static function answerRefusedByTheCore(string $refusalText): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::failed(self::REFUSAL_PREFIX . $refusalText);
    }

    /** Nothing for the loop to do after this tool's call. */
    public static function afterStep(ToolCall $toolCall): ?AgentAfterStepRequest
    {
        return null;
    }

    /** No work request: the dispatch answers the call. */
    public static function workRequest(ToolCall $toolCall): ?AgentToolCallWorkRequest
    {
        return null;
    }

    public function getToolName(): string
    {
        return self::NAME;
    }

    /** @return array<string, mixed> the OpenAI function-tool wire entry */
    public function toOpenAiToolSchema(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => self::NAME,
                'description' => 'Pause inside the work you are doing: you are woken in this conversation after inSeconds with '
                    . 'your note. Use it to look again at something that takes time outside your tools (a deployment, an '
                    . 'import). Relative only. Not an appointment: work for a later point in time or a recurring check is a '
                    . 'scheduled task, and waiting for a person is no pause. A background job\'s end wakes you by itself: '
                    . 'never set a wake-up to poll one.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'inSeconds' => [
                            'type' => 'integer',
                            'description' => 'Seconds until you are woken, ' . WakeMeArguments::IN_SECONDS_MIN . ' to ' . self::getInSecondsMax() . '.',
                        ],
                        'note' => [
                            'type' => 'string',
                            'description' => 'What you want to do when you are woken, 1 to ' . WakeMeArguments::NOTE_MAX_LENGTH . ' characters.',
                        ],
                    ],
                    'required' => ['inSeconds', 'note'],
                ],
            ],
        ];
    }
}
