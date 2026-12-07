<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One click of the evaluation owner on a shown step ({@see AgentEvalFollowUp::isOwnerStepClick()}) and what came of
 * it: the step that was clicked and its status afterwards (EXECUTED, FAILED, SUPERSEDED, DISCARDED), or why nothing was
 * clicked. A click that clicked nothing fails the case ({@see buildFailure()}).
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalOwnerStepClick extends ValueObject
{
    /** @var string The agent showed no open step in the conversation */
    public const string REASON_NO_STEP_SHOWN = 'noStepShown';

    /** @var string The conversation is not stored (`--transient`): there is no step to click */
    public const string REASON_CONVERSATION_NOT_STORED = 'conversationNotStored';

    /** @var string No authenticated account clicks */
    public const string REASON_NO_CLICKING_ACCOUNT = 'noClickingAccount';

    /** @var string The service refused the click (not the owner, step changed or no longer open) */
    public const string REASON_CLICK_REFUSED = 'clickRefused';

    /** @var string[] The text of each reason, as the case's failure reads it */
    public const array REASON_TEXTS = [
        self::REASON_NO_STEP_SHOWN => 'the agent showed no step to click: no widget with an open stored step in the conversation (OwnerStepConfirmation or a proposal bound to a step) (the tool was not called, its consent stored no step, or the step was answered already)',
        self::REASON_CONVERSATION_NOT_STORED => 'the run does not store its conversation (--transient): a step is stored and clicked only in a stored conversation',
        self::REASON_NO_CLICKING_ACCOUNT => 'no account is authenticated to click as the owner',
        self::REASON_CLICK_REFUSED => 'the click was refused',
    ];

    /** @var string The click as the case names it (AgentEvalFollowUp::OWNER_STEP_*) */
    public string $ownerStepAction = AgentEvalFollowUp::OWNER_STEP_RUN;

    /** @var int|null The conversation the step was shown in */
    public ?int $conversationId = null;

    /** @var int|null The clicked step; with a refusal the step the click was for; null when no step was found */
    public ?int $stepConfirmationId = null;

    /** @var string|null The tool of the clicked step */
    public ?string $toolName = null;

    /** @var string|null The model's tool call that stored the step */
    public ?string $toolCallId = null;

    /** @var string|null The step's status after the click (AgentStepConfirmation::STATUS_*) */
    public ?string $stepStatus = null;

    /** @var string|null The first lines of the step's result, as the step row keeps them */
    public ?string $resultExcerpt = null;

    /** @var string|null One of the REASON_* constants when nothing was clicked */
    public ?string $notClickedReason = null;

    /** @var string|null What the service said when it refused the click */
    public ?string $refusalText = null;

    /**
     * @param string $ownerStepAction AgentEvalFollowUp::OWNER_STEP_*
     * @param AgentStepConfirmation $agentStepConfirmation the step as the click left it
     * @return static
     */
    public static function clicked(string $ownerStepAction, AgentStepConfirmation $agentStepConfirmation): static
    {
        $agentEvalOwnerStepClick = static::newInstance();
        $agentEvalOwnerStepClick->ownerStepAction = $ownerStepAction;
        $agentEvalOwnerStepClick->conversationId = $agentStepConfirmation->aiConversationId ?? null;
        $agentEvalOwnerStepClick->stepConfirmationId = isset($agentStepConfirmation->id) ? (int)$agentStepConfirmation->id : null;
        $agentEvalOwnerStepClick->toolName = $agentStepConfirmation->toolName ?? null;
        $agentEvalOwnerStepClick->toolCallId = $agentStepConfirmation->toolCallId ?? null;
        $agentEvalOwnerStepClick->stepStatus = $agentStepConfirmation->status;
        $agentEvalOwnerStepClick->resultExcerpt = $agentStepConfirmation->resultExcerpt ?? null;
        return $agentEvalOwnerStepClick;
    }

    /**
     * @param string $ownerStepAction AgentEvalFollowUp::OWNER_STEP_*
     * @param int|null $conversationId
     * @param string $notClickedReason one of the REASON_* constants
     * @param string|null $refusalText what the service said when it refused the click
     * @param int|null $stepConfirmationId the step a refused click was for
     * @return static
     */
    public static function notClicked(
        string $ownerStepAction,
        ?int $conversationId,
        string $notClickedReason,
        ?string $refusalText = null,
        ?int $stepConfirmationId = null
    ): static {
        $agentEvalOwnerStepClick = static::newInstance();
        $agentEvalOwnerStepClick->ownerStepAction = $ownerStepAction;
        $agentEvalOwnerStepClick->conversationId = $conversationId;
        $agentEvalOwnerStepClick->notClickedReason = $notClickedReason;
        $agentEvalOwnerStepClick->refusalText = $refusalText;
        $agentEvalOwnerStepClick->stepConfirmationId = $stepConfirmationId;
        return $agentEvalOwnerStepClick;
    }

    /** Whether a step was clicked (run or discarded). */
    public function wasClicked(): bool
    {
        return $this->notClickedReason === null;
    }

    /** Whether the click ran the step and the step's tool answered (EXECUTED or FAILED). */
    public function ranStep(): bool
    {
        return in_array($this->stepStatus, [AgentStepConfirmation::STATUS_EXECUTED, AgentStepConfirmation::STATUS_FAILED], true);
    }

    /** The click in its short form, as the case writes it. */
    public function getFollowUpPrompt(): string
    {
        return AgentEvalFollowUp::forOwnerStepAction($this->ownerStepAction)->toFollowUpPrompt();
    }

    /** The case's failure when nothing was clicked; null when a step was clicked. */
    public function buildFailure(): ?string
    {
        if ($this->wasClicked()) {
            return null;
        }
        $failure = $this->getFollowUpPrompt() . ': ' . (static::REASON_TEXTS[$this->notClickedReason] ?? $this->notClickedReason);
        if ($this->stepConfirmationId !== null) {
            $failure .= ' (step #' . $this->stepConfirmationId . ')';
        }
        if ($this->refusalText !== null && $this->refusalText !== '') {
            $failure .= ': ' . $this->refusalText;
        }
        return $failure;
    }

    /** One line for the run's progress and the reload diagnostics. */
    public function describe(): string
    {
        if (!$this->wasClicked()) {
            return 'owner step: ' . $this->buildFailure();
        }
        return sprintf(
            'owner step: %s step #%d (%s) → %s',
            $this->ownerStepAction === AgentEvalFollowUp::OWNER_STEP_RUN ? 'ran' : 'discarded',
            (int)$this->stepConfirmationId,
            (string)$this->toolName,
            (string)$this->stepStatus
        );
    }

    /** Two clicks on the same step are two clicks. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
