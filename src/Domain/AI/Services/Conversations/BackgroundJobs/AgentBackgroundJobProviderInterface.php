<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The port of one kind of background job: a module that owns some work (a sandbox exec, a download, a tool call)
 * implements it and is registered by the tag (autoconfiguration, like
 * {@see \DDD\Domain\AI\Services\Conversations\Trace\AgentTraceStepEnricher}). The core keeps the job's row, observes it
 * through {@see readState()} (or waits for the provider's own {@see AgentBackgroundJobsService::endJob()}), collects
 * the outcome once, reports the end once and cancels the work on a stop. Two providers with one kind are a build error
 * at the first access ({@see AgentBackgroundJobProvidersService}); a job whose kind no provider knows ends LOST.
 */
#[AutoconfigureTag(AgentBackgroundJobProviderInterface::TAG)]
interface AgentBackgroundJobProviderInterface
{
    public const string TAG = 'ai.agent_background_job_provider';

    /** The key in {@see AgentBackgroundJob::$kind}. */
    public function getKind(): string;

    /** false: the provider reports the end itself through {@see AgentBackgroundJobsService::endJob()}; no check message. */
    public function isObservedByReading(): bool;

    /** One reading, without waiting and without starting any work again. */
    public function readState(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobReading;

    /** After the end, before the report: read the result and do the follow-up work (e.g. save files). Repeatable. */
    public function collectOutcome(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobOutcome;

    /** Stop the work. Called after the stamp is committed; work that is gone already is no error. */
    public function cancel(AgentBackgroundJob $agentBackgroundJob): void;

    /** One line for the status report (last output, progress); null = nothing to say. */
    public function describeLive(AgentBackgroundJob $agentBackgroundJob): ?string;
}
