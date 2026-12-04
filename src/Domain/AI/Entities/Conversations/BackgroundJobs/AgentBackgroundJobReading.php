<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One reading of a background job by its provider
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface::readState()}): the work runs,
 * waits for the host (the provider answered the wait itself; the core checks again in the shortest step), or ended in
 * one of {@see AgentBackgroundJob::ENDED_STATES}. Built only through the three factories.
 *
 * @phpstan-consistent-constructor
 */
class AgentBackgroundJobReading extends ValueObject
{
    public const string STATUS_RUNNING = 'RUNNING';
    public const string STATUS_WAITING_FOR_HOST = 'WAITING_FOR_HOST';
    public const string STATUS_ENDED = 'ENDED';

    #[Choice(choices: [self::STATUS_RUNNING, self::STATUS_WAITING_FOR_HOST, self::STATUS_ENDED])]
    public string $status = self::STATUS_RUNNING;

    /** @var string|null The state the job ended in ({@see AgentBackgroundJob::ENDED_STATES}); null unless ENDED */
    public ?string $endState = null;

    /** @var string|null What the provider says about the work (kept as {@see AgentBackgroundJob::$liveNote}) */
    public ?string $note = null;

    /** @var DateTime|null The provider knows nothing changes before this moment (a timer's due time) */
    public ?DateTime $nextCheckNotBefore = null;

    /** The work runs. */
    public static function running(?string $note = null, ?DateTime $nextCheckNotBefore = null): static
    {
        $agentBackgroundJobReading = new static();
        $agentBackgroundJobReading->status = self::STATUS_RUNNING;
        $agentBackgroundJobReading->note = $note;
        $agentBackgroundJobReading->nextCheckNotBefore = $nextCheckNotBefore;
        return $agentBackgroundJobReading;
    }

    /** The work waits for the host; the provider answered the wait itself. */
    public static function waitingForHost(string $note): static
    {
        $agentBackgroundJobReading = new static();
        $agentBackgroundJobReading->status = self::STATUS_WAITING_FOR_HOST;
        $agentBackgroundJobReading->note = $note;
        return $agentBackgroundJobReading;
    }

    /**
     * The work ended.
     *
     * @param string $endState One of {@see AgentBackgroundJob::ENDED_STATES}
     */
    public static function ended(string $endState, ?string $note = null): static
    {
        $agentBackgroundJobReading = new static();
        $agentBackgroundJobReading->status = self::STATUS_ENDED;
        $agentBackgroundJobReading->endState = $endState;
        $agentBackgroundJobReading->note = $note;
        return $agentBackgroundJobReading;
    }

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }

    public function isWaitingForHost(): bool
    {
        return $this->status === self::STATUS_WAITING_FOR_HOST;
    }

    public function hasEnded(): bool
    {
        return $this->status === self::STATUS_ENDED;
    }
}
