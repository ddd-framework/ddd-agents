<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The result of one background job, collected once after its end
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface::collectOutcome()}) and kept
 * on the job ({@see AgentBackgroundJob::$outcome}, JSON column). The provider cuts {@see $text} to
 * {@see self::TEXT_MAX_LENGTH} keeping its start and its end; the whole result stays where {@see $fullResultLocation}
 * says.
 *
 * @property AgentBackgroundJob $parent
 * @method AgentBackgroundJob getParent()
 * @phpstan-consistent-constructor
 */
class AgentBackgroundJobOutcome extends ValueObject
{
    /** @var int The longest text the outcome carries */
    public const int TEXT_MAX_LENGTH = 8000;

    /** @var string|null What the model and the owner read about the result */
    public ?string $text;

    /** @var string|null Where the whole result lies (a file of the workspace, a stored object); null when the text is all */
    public ?string $fullResultLocation;

    /** @var int|null The exit code of a command; null for work without one */
    public ?int $exitCode;

    /** @var float|null How long the work ran, as the provider measured it */
    public ?float $runSeconds;

    /**
     * @param string $text The result text (the provider cut it already)
     * @param string|null $fullResultLocation Where the whole result lies
     * @param int|null $exitCode The exit code of a command
     * @param float|null $runSeconds How long the work ran
     */
    public static function create(string $text, ?string $fullResultLocation = null, ?int $exitCode = null, ?float $runSeconds = null): static
    {
        $agentBackgroundJobOutcome = new static();
        $agentBackgroundJobOutcome->text = $text;
        $agentBackgroundJobOutcome->fullResultLocation = $fullResultLocation;
        $agentBackgroundJobOutcome->exitCode = $exitCode;
        $agentBackgroundJobOutcome->runSeconds = $runSeconds;
        return $agentBackgroundJobOutcome;
    }
}
