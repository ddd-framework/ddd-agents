<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentReaderLivePhases;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLines;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The activity lines of one turn: sentences, ids and states; never a tool name, an argument or a result.
 * An element whose line is still null shows its state alone and gets its line with a later request. Beside the turn:
 * the background jobs of the conversation whose end is not reported yet (one line each in the chat, with a Stop).
 */
class AIConversationActivityGetResponseDto extends RestResponseDto
{
    /** @var int|null The message that started the narrated turn; the frontend pins it for its next requests. */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public ?int $turnMessageId = null;

    /** @var bool Whether the narrated turn is still running; false = these are the last lines of the turn. */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $turnRunning = false;

    /** @var AgentActivityLines The elements of the turn in row order, one per tool call the customer is told about. */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentActivityLines $elements;

    /**
     * @var AgentBackgroundJobs The background jobs of the conversation (of the root of its tree) whose end is not reported
     *      yet, oldest first, whatever the turn: a job runs on after the turn that started it answered. Without
     *      `reference`, `workspaceKey`, `outcome` and `toolCallId`. Empty for a conversation without any.
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentBackgroundJobs $runningBackgroundJobs;

    /**
     * @var AgentReaderLivePhases|null The inspection's live strip: the phase each running call of the turn
     *      reported, with budget, detach window and target; null outside the inspection or without one
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentReaderLivePhases $livePhases = null;

    /** @var DateTime|null When the turn started (inspection only) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?DateTime $turnStartedAt = null;

    /** @var int|null The tool calls of the turn so far (inspection only) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $stepCount = null;

    /** @var int|null The files of the turn the drive has not released for the reader yet (inspection only) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $pendingScanFileCount = null;

    /** @var int|null The top-level items of the task plan (inspection only) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $taskPlanItemCount = null;

    /** @var int|null The done top-level items of the task plan (inspection only) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $taskPlanDoneItemCount = null;

    /** @var string|null The title of the plan item in progress (inspection only) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $taskPlanCurrentItemTitle = null;
}
