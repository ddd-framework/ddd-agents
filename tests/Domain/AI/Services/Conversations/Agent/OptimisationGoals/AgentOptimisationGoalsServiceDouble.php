<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OptimisationGoals;

use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoalSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;

/** The goals service on fixed settings and fixed picture prices, without container. */
class AgentOptimisationGoalsServiceDouble extends AgentOptimisationGoalsService
{
    public AgentOptimisationGoalSettings $agentOptimisationGoalSettings;

    /** @var float[] the price of a new picture by quality */
    public array $picturePricesByQuality = [];

    /** Whether the current account holds the right to set goals */
    public bool $holdsSetRight = false;

    public function __construct()
    {
        $this->agentOptimisationGoalSettings = AgentOptimisationGoalSettings::fromSettingValues(
            ['QUALITY'],
            ['COST' => 'low', 'SPEED' => 'medium', 'QUALITY' => 'high'],
            ['COST' => 2, 'SPEED' => 2],
            ['COST' => 'FAST', 'SPEED' => 'FAST']
        )->withSwitchValues(['COST' => false, 'SPEED' => true, 'QUALITY' => 'yes'], ['COST' => false]);
    }

    public function getGoalSettings(): AgentOptimisationGoalSettings
    {
        return $this->agentOptimisationGoalSettings;
    }

    public function mayCurrentAccountSetGoals(): bool
    {
        return $this->holdsSetRight;
    }

    /** @var array<int, string[]> the goals written, in order, as [conversation id, goals] */
    public array $persistedGoals = [];

    protected function persistOptimisationGoalsOfConversation(AIConversation $conversation): void
    {
        $this->persistedGoals[] = [(int)$conversation->id, $conversation->runSettings->optimisationGoals];
    }

    /** Whether an advisor model is configured here */
    public bool $advisorConfigured = false;

    protected function isAdvisorConfigured(): bool
    {
        return $this->advisorConfigured;
    }

    protected function findPicturePriceInUSD(string $quality): ?float
    {
        return $this->picturePricesByQuality[$quality] ?? null;
    }
}
