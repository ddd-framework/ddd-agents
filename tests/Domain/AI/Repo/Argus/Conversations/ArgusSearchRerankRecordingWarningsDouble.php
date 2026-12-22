<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Repo\Argus\Conversations\ArgusSearchRerank;
use DDD\Domain\Common\Entities\Money\MoneyAmount;

/**
 * The search rerank with its warning recorded instead of written to the log, and no pricing of the usage (no model
 * catalog in a unit test).
 */
class ArgusSearchRerankRecordingWarningsDouble extends ArgusSearchRerank
{
    /** @var string[] The warnings the rerank logged, in order */
    public array $loggedWarnings = [];

    protected function logUnusableRankingAnswer(string $unrankedReason): void
    {
        $this->loggedWarnings[] = $unrankedReason;
    }

    public function updateCostsForUsage(
        ?int $inputTokens,
        ?int $completionTokens,
        ?MoneyAmount $providerReportedCost = null,
        int $cachedInputTokens = 0,
        int $webSearchCallCount = 0,
        int $cacheWriteTokens = 0,
        ?float $cacheDiscount = null,
    ): void {
    }
}
