<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalStateAfterRunCheck;
use DDD\Domain\AI\Services\Eval\AgentEvalRunnerService;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * The runner of a case without a database: the scope is an account of the test, record references stay as written
 * (or go through the runner's own resolution when {@see $resolvesRecordReferencesThroughTheRunner} is set), no residue is torn down, and the state check after the run records the check it was given and answers the failures
 * the test scripted.
 */
class AgentEvalRunnerServiceWithScriptedStateCheckDouble extends AgentEvalRunnerService
{
    /** @var string[] What the state check answers */
    public array $scriptedStateAfterRunFailures = [];

    /** @var AgentEvalStateAfterRunCheck[] The checks the runner was asked to run, in order */
    public array $evaluatedStateAfterRunChecks = [];

    /** @var bool Whether record references are resolved by the runner itself (through the hooks), else left as written */
    public bool $resolvesRecordReferencesThroughTheRunner = false;

    public function resolveEvalScopeWithFallbackAccount(AgentEvalCase $agentEvalCase, ?int $fallbackAgentSpaceId, ?int $fallbackAccountId): AgentEvalScope
    {
        $ownerAccount = new Account();
        $ownerAccount->id = 5;
        return AgentEvalScope::forAgentSpace(null, $ownerAccount);
    }

    public function resolveRecordReferencesOfCase(AgentEvalScope $agentEvalScope, AgentEvalCase $agentEvalCase): AgentEvalCase
    {
        if ($this->resolvesRecordReferencesThroughTheRunner) {
            return parent::resolveRecordReferencesOfCase($agentEvalScope, $agentEvalCase);
        }
        return $agentEvalCase;
    }

    public function evaluateStateAfterRun(
        AIConversation $conversation,
        AgentEvalScope $agentEvalScope,
        AgentEvalStateAfterRunCheck $agentEvalStateAfterRunCheck,
        array $packageClasses,
        AgentEvalRunOptions $agentEvalRunOptions
    ): array {
        $this->evaluatedStateAfterRunChecks[] = $agentEvalStateAfterRunCheck;
        return $this->scriptedStateAfterRunFailures;
    }

    public function getHarnessPackageClasses(): array
    {
        return [];
    }

    public function tearDownResidueOfRun(AgentEvalRunOptions $agentEvalRunOptions): array
    {
        return [];
    }
}
