<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\ClientTools;

use DDD\Domain\AI\Entities\ClientTools\AgentClientPresence;
use DDD\Domain\AI\Entities\ClientTools\AgentClientPresences;
use DDD\Domain\AI\Entities\ClientTools\AgentClientToolRequest;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Agent.UI: a client tool request is meant for the clients of one account (the account that started the turn, else the
 * conversation's owner for a request stored without one); the target account survives the shared cache; the clients
 * of a conversation are filtered by account.
 */
class AgentClientToolRequestTargetAccountTest extends UnitTestCase
{
    public function testARequestIsForItsTargetAccountAndKeepsItInTheCache(): void
    {
        $agentClientToolRequest = $this->buildRequest(targetAccountId: 8);

        self::assertTrue($agentClientToolRequest->isForAccount(8));
        self::assertFalse($agentClientToolRequest->isForAccount(7), 'not for the owner when another account started the turn');
        self::assertSame(8, AgentClientToolRequest::fromCacheEntry($agentClientToolRequest->toCacheEntry())?->targetAccountId);
    }

    public function testARequestStoredWithoutATargetAccountIsForTheOwner(): void
    {
        $cacheEntry = $this->buildRequest(targetAccountId: null)->toCacheEntry();
        unset($cacheEntry['targetAccountId']);
        $agentClientToolRequest = AgentClientToolRequest::fromCacheEntry($cacheEntry);

        self::assertNotNull($agentClientToolRequest);
        self::assertNull($agentClientToolRequest->targetAccountId);
        self::assertTrue($agentClientToolRequest->isForAccount(7));
        self::assertFalse($agentClientToolRequest->isForAccount(8));
    }

    public function testThePresencesAreFilteredByAccount(): void
    {
        $agentClientPresences = new AgentClientPresences();
        foreach (['owner-client-01' => 7, 'parent-client-01' => 8] as $clientId => $accountId) {
            $agentClientPresence = new AgentClientPresence();
            $agentClientPresence->conversationId = 70;
            $agentClientPresence->accountId = $accountId;
            $agentClientPresence->clientId = $clientId;
            $agentClientPresence->lastSeenAt = time();
            $agentClientPresences->add($agentClientPresence);
        }

        self::assertSame('parent-client-01', $agentClientPresences->filterByAccount(8)->pickTargetPresence()?->clientId);
        self::assertSame('owner-client-01', $agentClientPresences->filterByAccount(7)->pickTargetPresence()?->clientId);
        self::assertNull($agentClientPresences->filterByAccount(9)->pickTargetPresence());
    }

    protected function buildRequest(?int $targetAccountId): AgentClientToolRequest
    {
        $agentClientToolRequest = new AgentClientToolRequest();
        $agentClientToolRequest->id = AgentClientToolRequest::generateRequestId();
        $agentClientToolRequest->conversationId = 70;
        $agentClientToolRequest->accountId = 7;
        $agentClientToolRequest->requestType = AgentClientToolRequest::TYPE_READ_SCREEN;
        $agentClientToolRequest->targetClientId = 'owner-client-01';
        $agentClientToolRequest->targetAccountId = $targetAccountId;
        $agentClientToolRequest->expiresAt = (new DateTime())->modify('+30 seconds');
        return $agentClientToolRequest;
    }
}
