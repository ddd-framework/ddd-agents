<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;

/**
 * A space whose application states German as its interface language.
 */
class DisplaySummaryLanguageGermanAgentSpace extends AgentSpace
{
    public function findLanguageCode(): ?string
    {
        return 'de';
    }
}
