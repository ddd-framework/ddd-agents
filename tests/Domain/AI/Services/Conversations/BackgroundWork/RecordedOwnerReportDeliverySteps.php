<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

/**
 * The steps of an owner report delivery recorded instead of run (the claim, the persist of the report row, the mail
 * leg), shared by {@see OwnerReportDeliveryServiceRecordingTheMailPath} and the messages service it hands out.
 */
class RecordedOwnerReportDeliverySteps
{
    /** @var string[] The steps, in order */
    public array $steps = [];

    /**
     * Records one step.
     *
     * @param string $step
     * @return void
     */
    public function recordStep(string $step): void
    {
        $this->steps[] = $step;
    }
}
