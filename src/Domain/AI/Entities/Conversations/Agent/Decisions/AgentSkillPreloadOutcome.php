<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What became of one turn's skill preload ({@see \DDD\Domain\AI\Services\Decisions\AgentPreloadOutcomeRecorderService}):
 * whether a tool of a preloaded skill was called, which skills were preloaded, which of their tools the turn called.
 *
 * @phpstan-consistent-constructor
 */
class AgentSkillPreloadOutcome extends ValueObject
{
    /** @var string USED or UNUSED ({@see \DDD\Domain\AI\Services\Decisions\AgentPreloadOutcomeRecorderService::OUTCOME_USED}) */
    public string $outcome = '';

    /** @var string[] The preloaded skills: the admitted ones of the last pass and the root a follow-up pass was unlocked by */
    public array $preloadedSkillNames = [];

    /** @var string[] The tools of the preloaded skills the turn called */
    public array $usedToolNames = [];

    /** @var int All tool calls of the turn */
    public int $calledToolCount = 0;

    /** @var int|null The pass of the decision */
    public ?int $pass = null;

    /**
     * The payload of the turn event (the event store keeps a plain map).
     *
     * @return array{outcome: string, preloadedSkillNames: string[], usedToolNames: string[], calledToolCount: int, pass: int|null}
     */
    public function toEventPayload(): array
    {
        return [
            'outcome' => $this->outcome,
            'preloadedSkillNames' => $this->preloadedSkillNames,
            'usedToolNames' => $this->usedToolNames,
            'calledToolCount' => $this->calledToolCount,
            'pass' => $this->pass,
        ];
    }
}
