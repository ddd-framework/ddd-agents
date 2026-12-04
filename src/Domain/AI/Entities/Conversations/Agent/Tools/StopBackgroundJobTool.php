<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The `stop_background_job` meta tool: the agent stops one background job of its root by number
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::stopJobByAgent()}). A
 * follow-up tool of the group `backgroundWork` (opened by the root's first job, it stays); never offered to a sub-agent.
 * No notification follows: the answer says it. The dispatch stops the job; the answers are built here.
 *
 * @phpstan-consistent-constructor
 */
class StopBackgroundJobTool extends ValueObject implements AgentMetaTool
{
    public const string NAME = 'stop_background_job';

    /** Neither a read nor a write of the space's data ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog}). */
    public const ?string DECLARED_EFFECT = null;

    public function __construct()
    {
        parent::__construct();
        unset($this->objectType);
    }

    public static function create(): static
    {
        return new static();
    }

    /**
     * The job number the call names (`job`): an integer or a numeric text, `#` allowed; null when it names none.
     *
     * @param array<string, mixed> $arguments
     */
    public static function readJobNumberFromArguments(array $arguments): ?int
    {
        $jobArgument = $arguments['job'] ?? null;
        if (is_int($jobArgument)) {
            return $jobArgument > 0 ? $jobArgument : null;
        }
        if (is_string($jobArgument) && preg_match('/^\s*#?(\d+)\s*$/', $jobArgument, $numberMatch) === 1) {
            return (int)$numberMatch[1] > 0 ? (int)$numberMatch[1] : null;
        }
        return null;
    }

    /** The answer to a call that names no job number. */
    public static function answerWithoutJobNumber(): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::failed('Not stopped: name the job by its number, e.g. {"job": 12} — ' . CheckDelegationsTool::NAME . ' lists them.');
    }

    /** The answer to a call from a sub-agent: the jobs belong to the main conversation. */
    public static function answerInASubAgent(): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::failed('Not stopped: a sub-agent cannot stop background jobs. Say in your result which job should be stopped.');
    }

    /** The answer when the root has no running job of that number (none, another conversation's, already reported). */
    public static function answerNoSuchJob(int $jobNumber): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::failed('No background job #' . $jobNumber . ' is running in this conversation — ' . CheckDelegationsTool::NAME . ' lists them.');
    }

    /** The answer to a call that stopped `$stoppedBackgroundJob`. */
    public static function answerStopped(AgentBackgroundJob $stoppedBackgroundJob, DateTime $now): AgentMetaToolCallAnswer
    {
        if (($stoppedBackgroundJob->reportKind ?? null) !== AgentBackgroundJob::REPORT_KIND_AGENT_STOP) {
            // it had ended before the stop (not stamped by it): nothing was stopped, its result is not dropped
            return AgentMetaToolCallAnswer::completed(
                'Background job ' . $stoppedBackgroundJob->buildName() . ' has already ended (' . strtolower((string)$stoppedBackgroundJob->state)
                . '); nothing was stopped. Its notification with the result follows.'
            );
        }
        return AgentMetaToolCallAnswer::completed(
            'Background job ' . $stoppedBackgroundJob->buildName() . ' stopped after ' . $stoppedBackgroundJob->getRunSeconds($now) . ' s. What it changed before stays.'
        );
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
                'description' => 'Stop one background job or wake-up of this conversation by its number (#N), when its '
                    . 'result is no longer needed. No notification follows. What it changed before stays. check_delegations '
                    . 'lists the jobs.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'job' => [
                            'type' => 'integer',
                            'description' => 'The number of the background job (#N) to stop.',
                        ],
                    ],
                    'required' => ['job'],
                ],
            ],
        ];
    }
}
