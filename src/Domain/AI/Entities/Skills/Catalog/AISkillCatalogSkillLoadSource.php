<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How one skill came into conversations in a period, by source: preloaded by the decision model (its first pass, or a
 * follow-up pass that picks a sub-skill under a preloaded root), or asked for by the chat model through the
 * skill-loading tool, and how often a turn that preloaded it then used it. Element of
 * {@see AISkillCatalogSkillLoadSources}.
 *
 * @phpstan-consistent-constructor
 */
class AISkillCatalogSkillLoadSource extends ValueObject
{
    /** @var string The skill name */
    public string $skillName = '';

    /** @var int Applied preloads of the decision model's first pass that admitted the skill */
    public int $preloadCount = 0;

    /** @var int Applied preloads of a follow-up pass (a sub-skill under a preloaded root) that admitted the skill */
    public int $subPassPreloadCount = 0;

    /** @var int Calls of the skill-loading tool that named the skill: the loads the chat model asked for itself */
    public int $modelLoadCount = 0;

    /** @var int Turns that preloaded the skill and called one of the tools of a preloaded skill */
    public int $preloadUsedCount = 0;

    /** @var int Turns that preloaded the skill and called none of the tools of a preloaded skill */
    public int $preloadUnusedCount = 0;

    /** Every load of the period: both preload passes and the chat model's own loads. */
    public function getTotalLoadCount(): int
    {
        return $this->preloadCount + $this->subPassPreloadCount + $this->modelLoadCount;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->skillName);
    }
}
