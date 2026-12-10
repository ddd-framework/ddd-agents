<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A module that brings tool packages for the evaluation harness only (bound to no skill, so the agent is never offered
 * them): the harness calls of a case — `drift`, `restore`, the state check — reach them beside every package of every
 * skill ({@see AgentEvalRunnerService::getHarnessPackageClasses()}). Registered by this tag (autoconfigured). A tool of
 * such a package refuses a call that is no harness call ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::$isEvalHarnessCall}).
 */
#[AutoconfigureTag(AgentEvalHarnessPackagesProvider::TAG)]
interface AgentEvalHarnessPackagesProvider
{
    public const string TAG = 'ai.agent_eval_harness_packages_provider';

    /**
     * The harness-only packages of the module (none when the module's feature is off).
     *
     * @return array<int, class-string>
     */
    public function findHarnessPackageClasses(): array;
}
