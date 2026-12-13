<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalSimCase;
use DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService;

/**
 * The judged run with the conversation's creation and stores replaced: {@see persistRunIdentityIfPersisted()} records
 * the run settings the row would be written with; no database, no fixtures. Calls the preparation of both flavors.
 */
class AgentEvalJudgedRunServiceRecordingRunIdentityDouble extends AgentEvalJudgedRunService
{
    /** @var array<int, string[]> The optimisation goals of the run settings at each store of the run identity */
    public array $storedOptimisationGoals = [];

    /** @var array<int, int|null> The account that set the goals, at each store */
    public array $storedGoalsSetByAccountIds = [];

    /** @var array<int, string|null> When the goals were set, at each store */
    public array $storedGoalsSetAts = [];

    public function prepareSimConversation(AgentEvalSimCase $agentEvalSimCase): AIConversation
    {
        $agentEvalScope = (new \ReflectionClass(AgentEvalScope::class))->newInstanceWithoutConstructor();
        return $this->prepareConversationOfSimCase($agentEvalScope, $agentEvalSimCase, AgentEvalRunOptions::forArms());
    }

    public function applyRunIdentityOfPlainCase(AIConversation $conversation, AgentEvalCase $agentEvalCase): void
    {
        $this->applyRunIdentityOfCase($conversation, $agentEvalCase, AgentEvalRunOptions::forArms());
        $this->persistRunIdentityIfPersisted($conversation);
    }

    protected function buildSimConversation(AgentEvalScope $agentEvalScope, AgentEvalRunOptions $agentEvalRunOptions): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 4711;
        return $conversation;
    }

    protected function persistConversationIfRequested(AIConversation $conversation, AgentEvalScope $agentEvalScope, AgentEvalRunOptions $agentEvalRunOptions): void
    {
    }

    protected function persistRunIdentityIfPersisted(AIConversation $conversation): void
    {
        $this->storedOptimisationGoals[] = isset($conversation->runSettings) ? $conversation->runSettings->optimisationGoals : [];
        $this->storedGoalsSetByAccountIds[] = isset($conversation->runSettings) ? $conversation->runSettings->optimisationGoalsSetByAccountId : null;
        $this->storedGoalsSetAts[] = isset($conversation->runSettings) ? $conversation->runSettings->optimisationGoalsSetAt : null;
    }

    protected function applyCaseFixtures(AIConversation $conversation, AgentEvalSimCase $agentEvalSimCase, AgentEvalScope $agentEvalScope): void
    {
    }

    /** @var array<string, mixed>|null The stored run settings {@see findStoredRunSettingsOfConversation()} answers */
    public ?array $storedRunSettings = null;

    protected function findStoredRunSettingsOfConversation(int $aiConversationId): ?array
    {
        return $this->storedRunSettings;
    }
}
