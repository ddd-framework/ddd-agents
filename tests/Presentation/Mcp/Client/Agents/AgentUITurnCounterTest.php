<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Tests\Agents\Support\Agents\SharedCacheAgentUIMCPPackage;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryLockAndCounterCacheDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The per-turn counters of Agent.UI (opened screens, screen actions) are written with `increment()` and read with
 * `getCounter()`: one key space. A read through `get()` never saw the counter and always answered 0, so the caps per
 * owner message never held.
 */
class AgentUITurnCounterTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        SharedCacheAgentUIMCPPackage::$sharedCacheOfTheTest = null;
        parent::tearDown();
    }

    public function testTheReadSeesWhatTheIncrementCounted(): void
    {
        SharedCacheAgentUIMCPPackage::$sharedCacheOfTheTest = new InMemoryLockAndCounterCacheDouble();
        $agentToolCallProvenance = $this->buildProvenanceOfUserMessage(77);

        self::assertSame(0, SharedCacheAgentUIMCPPackage::readCounterOfUserTurn($agentToolCallProvenance, 'agentUI:test:'));
        SharedCacheAgentUIMCPPackage::incrementCounterOfUserTurn($agentToolCallProvenance, 'agentUI:test:');
        SharedCacheAgentUIMCPPackage::incrementCounterOfUserTurn($agentToolCallProvenance, 'agentUI:test:');

        self::assertSame(2, SharedCacheAgentUIMCPPackage::readCounterOfUserTurn($agentToolCallProvenance, 'agentUI:test:'));
        self::assertSame(0, SharedCacheAgentUIMCPPackage::readCounterOfUserTurn($this->buildProvenanceOfUserMessage(78), 'agentUI:test:'), 'per owner message');
    }

    public function testACacheWithoutCountersReadsZeroWithoutAnError(): void
    {
        $cacheWithoutCounters = new InMemoryLockAndCounterCacheDouble();
        $cacheWithoutCounters->throwsOnEveryLockAndCounter = true;
        SharedCacheAgentUIMCPPackage::$sharedCacheOfTheTest = $cacheWithoutCounters;
        $agentToolCallProvenance = $this->buildProvenanceOfUserMessage(77);

        SharedCacheAgentUIMCPPackage::incrementCounterOfUserTurn($agentToolCallProvenance, 'agentUI:test:');

        self::assertSame(0, SharedCacheAgentUIMCPPackage::readCounterOfUserTurn($agentToolCallProvenance, 'agentUI:test:'));
    }

    protected function buildProvenanceOfUserMessage(int $messageId): AgentToolCallProvenance
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->id = $messageId;
        return new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage);
    }
}
