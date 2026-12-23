<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\ClientTools;

use DDD\Domain\AI\Entities\ClientTools\AgentClientPresence;
use DDD\Domain\AI\Entities\ClientTools\AgentUIState;
use DDD\Domain\AI\Services\ClientTools\AgentClientPresenceService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Realtime\SharedCacheWithCountersDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The initiator of a turn is bound to the turn, not to the newest send
 * ({@see AgentClientPresenceService::recordTurnInitiatorOfSend()},
 * {@see AgentClientPresenceService::bindTurnInitiatorOfStartingTurn()}): every send states the next turn's initiator,
 * with or without a client id; a turn start takes it once or, without a waiting send (a scheduled, background or system
 * turn), clears it so the owner's clients are the target; a send during a running turn binds only the next turn.
 * A client of another account that states the same client id gets an entry of its own and never replaces the owner's,
 * and its many clients never push the owner's out.
 */
class AgentTurnInitiatorTest extends UnitTestCase
{
    public const int CONVERSATION_ID = 80;

    public const int OWNER_ACCOUNT_ID = 5;

    public const int PARENT_ACCOUNT_ID = 6;

    public const string OWNER_CLIENT_ID = 'owner-client-0001';

    public const string PARENT_CLIENT_ID = 'parent-client-0001';

    protected SharedCacheWithCountersDouble $sharedCache;

    protected SharedCachePresenceServiceDouble $presenceService;

    protected function setUp(): void
    {
        $this->sharedCache = new SharedCacheWithCountersDouble();
        $this->presenceService = new SharedCachePresenceServiceDouble($this->sharedCache);
        // both persons have a fresh, visible client in the conversation
        $this->presenceService->recordClientStatement(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID, static::OWNER_CLIENT_ID, static::buildUIState('/owner'));
        $this->presenceService->recordClientStatement(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID, static::PARENT_CLIENT_ID, static::buildUIState('/parent'));
    }

    /** The parent sends from its client and its turn starts: its turn targets the parent's client */
    protected function runTurnOfParentSend(): void
    {
        $this->presenceService->recordClientStatement(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID, static::PARENT_CLIENT_ID, null, true);
        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID);
        self::assertSame(static::PARENT_ACCOUNT_ID, $this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID));
        self::assertSame(static::PARENT_CLIENT_ID, $this->findTargetClientId());
    }

    protected function findTargetClientId(): ?string
    {
        return $this->presenceService->findTargetPresence(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID)?->clientId;
    }

    public function testTheKeysAreTheDocumentedOnes(): void
    {
        self::assertSame('agent-client-turn-initiator-', AgentClientPresenceService::TURN_INITIATOR_KEY_PREFIX);
        self::assertSame('agent-client-next-turn-initiator-', AgentClientPresenceService::NEXT_TURN_INITIATOR_KEY_PREFIX);
        self::assertSame(5, AgentClientPresenceService::MAX_CLIENTS_PER_ACCOUNT_IN_CONVERSATION);
        self::assertSame(20, AgentClientPresenceService::MAX_CLIENTS_PER_CONVERSATION);
    }

    public function testASendOfTheOwnerWithoutAClientIdAfterAParentSendTargetsTheOwner(): void
    {
        $this->runTurnOfParentSend();

        // the owner sends through the API, the mobile app or voice: no client id
        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID);
        self::assertSame(static::PARENT_ACCOUNT_ID, $this->presenceService->findTurnInitiatorAccountId(static::CONVERSATION_ID), 'the running turn keeps its initiator until the next turn starts');
        self::assertSame(static::OWNER_ACCOUNT_ID, $this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID));

        self::assertSame(static::OWNER_CLIENT_ID, $this->findTargetClientId(), 'the owner\'s turn never targets the parent\'s browser');
    }

    public function testATurnWithoutASignedInSenderAfterAParentSendTargetsTheOwner(): void
    {
        $this->runTurnOfParentSend();

        // a scheduled, background or system turn starts: no send waits
        self::assertNull($this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID));

        self::assertNull($this->presenceService->findTurnInitiatorAccountId(static::CONVERSATION_ID));
        self::assertSame(static::OWNER_ACCOUNT_ID, $this->presenceService->findTargetAccountId(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID));
        self::assertSame(static::OWNER_CLIENT_ID, $this->findTargetClientId());
    }

    public function testASendOfAnotherWriterDuringTheTurnDoesNotRetargetTheRunningTurn(): void
    {
        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID);
        $this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID);
        self::assertSame(static::OWNER_CLIENT_ID, $this->findTargetClientId());

        // the parent sends from its client while the owner's turn runs
        $this->presenceService->recordClientStatement(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID, static::PARENT_CLIENT_ID, null, true);
        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID);

        self::assertSame(static::OWNER_ACCOUNT_ID, $this->presenceService->findTurnInitiatorAccountId(static::CONVERSATION_ID));
        self::assertSame(static::OWNER_CLIENT_ID, $this->findTargetClientId(), 'the running turn still targets the owner');
        // the parent's send starts the next turn
        self::assertSame(static::PARENT_ACCOUNT_ID, $this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID));
        self::assertSame(static::PARENT_CLIENT_ID, $this->findTargetClientId());
    }

    public function testATurnStartTakesAWaitingSendOnce(): void
    {
        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID);

        self::assertSame(static::PARENT_ACCOUNT_ID, $this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID));
        self::assertNull($this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID), 'the next start has no waiting send');
        self::assertArrayNotHasKey(AgentClientPresenceService::NEXT_TURN_INITIATOR_KEY_PREFIX . static::CONVERSATION_ID, $this->sharedCache->valuesByKey);
        self::assertArrayNotHasKey(AgentClientPresenceService::TURN_INITIATOR_KEY_PREFIX . static::CONVERSATION_ID, $this->sharedCache->valuesByKey);
    }

    public function testTheStartOfAConversationAlsoBindsTheTurnThatMayAlreadyRun(): void
    {
        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID, true);

        self::assertSame(static::PARENT_ACCOUNT_ID, $this->presenceService->findTurnInitiatorAccountId(static::CONVERSATION_ID));
        self::assertSame(900, $this->sharedCache->ttlSecondsByKey[AgentClientPresenceService::TURN_INITIATOR_KEY_PREFIX . static::CONVERSATION_ID]);
    }

    public function testNoSenderAndNoConversationStateNothing(): void
    {
        $initiatorKeyCountBefore = count($this->sharedCache->valuesByKey);
        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, 0);
        $this->presenceService->recordTurnInitiatorOfSend(0, static::OWNER_ACCOUNT_ID);

        self::assertCount($initiatorKeyCountBefore, $this->sharedCache->valuesByKey);
        self::assertNull($this->presenceService->bindTurnInitiatorOfStartingTurn(0));
    }

    public function testAFailingCacheNeverThrows(): void
    {
        $this->sharedCache->failsEveryCall = true;

        $this->presenceService->recordTurnInitiatorOfSend(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID);
        self::assertNull($this->presenceService->bindTurnInitiatorOfStartingTurn(static::CONVERSATION_ID));
        self::assertNull($this->presenceService->findTurnInitiatorAccountId(static::CONVERSATION_ID));
    }

    public function testAClientOfAnotherAccountThatStatesTheOwnersClientIdDoesNotReplaceTheOwnersEntry(): void
    {
        // the parent knows the owner's client id and states it with a hidden UI state
        $hiddenState = static::buildUIState('/taken');
        $hiddenState->visible = false;
        $this->presenceService->recordClientStatement(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID, static::OWNER_CLIENT_ID, $hiddenState, true);

        $presences = $this->presenceService->findPresencesOfConversation(static::CONVERSATION_ID);
        $ownerPresence = $presences->getByUniqueKey(AgentClientPresence::buildUniqueKeyOfClient(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID, static::OWNER_CLIENT_ID));
        self::assertSame(static::OWNER_ACCOUNT_ID, $ownerPresence?->accountId, 'the owner\'s entry stays the owner\'s');
        self::assertSame('/owner', $ownerPresence?->route);
        self::assertTrue($ownerPresence?->visible);
        self::assertSame(static::PARENT_ACCOUNT_ID, $presences->getByUniqueKey(AgentClientPresence::buildUniqueKeyOfClient(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID, static::OWNER_CLIENT_ID))?->accountId, 'an entry of its own');
        $ownerTarget = $this->presenceService->findTargetPresence(static::CONVERSATION_ID, static::OWNER_ACCOUNT_ID);
        self::assertSame(static::OWNER_ACCOUNT_ID, $ownerTarget?->accountId);
        self::assertTrue($ownerTarget?->visible, 'a request of the owner\'s turn still reaches the owner\'s visible client');
    }

    public function testManyClientsOfAnotherAccountNeverPushTheOwnersClientOut(): void
    {
        for ($clientNumber = 1; $clientNumber <= AgentClientPresenceService::MAX_CLIENTS_PER_CONVERSATION; $clientNumber++) {
            $this->presenceService->recordClientStatement(static::CONVERSATION_ID, static::PARENT_ACCOUNT_ID, sprintf('flood-client-%04d', $clientNumber), null);
        }

        $presences = $this->presenceService->findPresencesOfConversation(static::CONVERSATION_ID);
        self::assertCount(AgentClientPresenceService::MAX_CLIENTS_PER_ACCOUNT_IN_CONVERSATION, $presences->filterByAccount(static::PARENT_ACCOUNT_ID)->getElements());
        self::assertSame(static::OWNER_CLIENT_ID, $this->findTargetClientId());
    }

    protected static function buildUIState(string $routePath): AgentUIState
    {
        $agentUIState = new AgentUIState();
        $agentUIState->routePath = $routePath;
        $agentUIState->visible = true;
        return $agentUIState;
    }
}
