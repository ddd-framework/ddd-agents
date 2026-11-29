<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The language of a standing directive the decision overruled: named only when the directive held a real language at
 * or above the floor and a younger source decided another one (the stamps of conversation 32053 on mgn).
 */
class AgentReplyLanguageOverruledDirectiveTest extends UnitTestCase
{
    public function testAWrittenOrAnchorDecisionOverAnotherDirectiveLanguageNamesIt(): void
    {
        foreach ([AgentReplyLanguageDecision::SOURCE_WRITTEN, AgentReplyLanguageDecision::SOURCE_ANCHOR, AgentReplyLanguageDecision::SOURCE_REQUEST] as $source) {
            self::assertSame('ro', $this->buildDecision($source, 'de', 'ro', 1.0)->findOverruledDirectiveLanguageCode(), $source);
        }
    }

    public function testNothingIsOverruledWhenTheDirectiveWonAbstainedWasUnsureOrAgrees(): void
    {
        self::assertNull($this->buildDecision(AgentReplyLanguageDecision::SOURCE_DIRECTIVE, 'ro', 'ro', 1.0)->findOverruledDirectiveLanguageCode());
        self::assertNull($this->buildDecision(AgentReplyLanguageDecision::SOURCE_WRITTEN, 'de', 'de', 1.0)->findOverruledDirectiveLanguageCode());
        self::assertNull($this->buildDecision(AgentReplyLanguageDecision::SOURCE_WRITTEN, 'de', 'ro', 0.5)->findOverruledDirectiveLanguageCode());
        self::assertNull($this->buildDecision(AgentReplyLanguageDecision::SOURCE_WRITTEN, 'de', null, 0.0)->findOverruledDirectiveLanguageCode());
        foreach ([AgentReplyLanguageDecision::ANSWER_NONE, AgentReplyLanguageDecision::ANSWER_CONFLICTING, AgentReplyLanguageDecision::ANSWER_OTHER, AgentReplyLanguageDecision::ANSWER_UNDECIDABLE] as $abstention) {
            self::assertNull($this->buildDecision(AgentReplyLanguageDecision::SOURCE_WRITTEN, 'de', $abstention, 1.0)->findOverruledDirectiveLanguageCode(), $abstention);
        }
    }

    protected function buildDecision(string $source, string $languageCode, ?string $directiveLanguageCode, float $directiveConfidence): AgentReplyLanguageDecision
    {
        $agentReplyLanguageDecision = new AgentReplyLanguageDecision();
        $agentReplyLanguageDecision->source = $source;
        $agentReplyLanguageDecision->languageCode = $languageCode;
        $agentReplyLanguageDecision->directiveLanguageCode = $directiveLanguageCode;
        $agentReplyLanguageDecision->directiveConfidence = $directiveConfidence;
        $agentReplyLanguageDecision->decidedBy = AgentReplyLanguageDecision::DECIDED_BY_DECISION_MODEL;
        return $agentReplyLanguageDecision;
    }
}
