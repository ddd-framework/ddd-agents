<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * What a provider says about a job it starts
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::startJob()}); everything else
 * of the row comes from the call's provenance. The core caps {@see $deadlineAt} at the start plus
 * `AI.backgroundJobs.maxRunSeconds`.
 *
 * @phpstan-consistent-constructor
 */
class AgentBackgroundJobStart extends ValueObject
{
    /** @var string The provider's key ({@see AgentBackgroundJob::$kind}) */
    public string $kind = '';

    /** @var string Where the provider finds its work ({@see AgentBackgroundJob::$reference}) */
    public string $reference = '';

    /** @var string What the owner and the model read ({@see AgentBackgroundJob::$label}) */
    public string $label = '';

    /** @var DateTime|null After it the job ends TIMED_OUT */
    public ?DateTime $deadlineAt = null;

    /** @var string Whether the end wakes the conversation ({@see AgentBackgroundJob::DELIVERIES}) */
    #[Choice(choices: AgentBackgroundJob::DELIVERIES)]
    public string $delivery = AgentBackgroundJob::DELIVERY_RESUME;

    /** @var DateTime|null The known end (a timer) */
    public ?DateTime $dueAt = null;

    /** @var string|null The workspace of the work; null: the one of the call's provenance */
    public ?string $workspaceKey = null;

    public static function create(
        string $kind,
        string $reference,
        string $label,
        DateTime $deadlineAt,
        string $delivery = AgentBackgroundJob::DELIVERY_RESUME,
        ?DateTime $dueAt = null,
        ?string $workspaceKey = null
    ): static {
        $agentBackgroundJobStart = new static();
        $agentBackgroundJobStart->kind = $kind;
        $agentBackgroundJobStart->reference = $reference;
        $agentBackgroundJobStart->label = $label;
        $agentBackgroundJobStart->deadlineAt = $deadlineAt;
        $agentBackgroundJobStart->delivery = $delivery;
        $agentBackgroundJobStart->dueAt = $dueAt;
        $agentBackgroundJobStart->workspaceKey = $workspaceKey;
        return $agentBackgroundJobStart;
    }
}
