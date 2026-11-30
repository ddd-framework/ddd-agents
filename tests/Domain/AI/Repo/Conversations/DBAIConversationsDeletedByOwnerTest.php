<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\Agents\Support\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The owner's delete of a conversation is a soft delete (`deletedAt`): every owner-facing list and the search across
 * conversations leave a deleted conversation out, and the children of a deleted root with it (DQL only, no database);
 * a conversation with a run in flight is refused before anything is written.
 */
class DBAIConversationsDeletedByOwnerTest extends UnitTestCase
{
    public function testTheCustomerVisibleListsLeaveOutDeletedConversationsAndTheTreesOfDeletedRoots(): void
    {
        $queryBuilder = DBAIConversations::createQueryBuilder(true);
        $baseModelAlias = DBAIConversations::getBaseModelAlias();

        DBAIConversations::restrictToCustomerVisibleConversations($queryBuilder);

        $dql = $queryBuilder->getDQL();
        self::assertStringContainsString("$baseModelAlias.deletedAt IS NULL", $dql);
        self::assertStringContainsString("deletedRootOfVisibleConversation.id = $baseModelAlias.rootConversationId", $dql);
        self::assertStringContainsString('deletedRootOfVisibleConversation.deletedAt IS NOT NULL', $dql);
    }

    public function testTheSearchAcrossConversationsLeavesOutDeletedConversations(): void
    {
        $queryBuilder = DBAIConversations::createQueryBuilder(true);
        $baseModelAlias = DBAIConversations::getBaseModelAlias();

        DBAIConversations::restrictToConversationsTheSearchAcrossConversationsAnswersFrom($queryBuilder, $baseModelAlias);

        $dql = $queryBuilder->getDQL();
        self::assertStringContainsString("$baseModelAlias.deletedAt IS NULL", $dql);
        self::assertStringContainsString('deletedRootOfSearchedConversation.deletedAt IS NOT NULL', $dql);
    }

    public function testBothRulesOnOneQueryUseTheirOwnRootAlias(): void
    {
        $queryBuilder = DBAIConversations::createQueryBuilder(true);
        $baseModelAlias = DBAIConversations::getBaseModelAlias();

        DBAIConversations::restrictToCustomerVisibleConversations($queryBuilder);
        DBAIConversations::restrictToConversationsTheSearchAcrossConversationsAnswersFrom($queryBuilder, $baseModelAlias);

        $dql = $queryBuilder->getDQL();
        self::assertSame(1, substr_count($dql, 'FROM DDD\\Domain\\AI\\Repo\\DB\\Conversations\\DBAIConversationModel deletedRootOfVisibleConversation'));
        self::assertSame(1, substr_count($dql, 'FROM DDD\\Domain\\AI\\Repo\\DB\\Conversations\\DBAIConversationModel deletedRootOfSearchedConversation'));
    }

    public function testADeletedConversationKnowsIt(): void
    {
        $conversation = AIConversation::newInstance();
        self::assertFalse($conversation->isDeletedByOwner(), 'never stamped');

        $conversation->deletedAt = null;
        self::assertFalse($conversation->isDeletedByOwner());

        $conversation->deletedAt = new DateTime('2026-11-30 08:00:00');
        self::assertTrue($conversation->isDeletedByOwner());
    }

    #[DataProvider('runStatesInFlight')]
    public function testAConversationWithARunInFlightIsNotDeleted(string $runState): void
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 4711;
        $conversation->runState = $runState;
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();

        try {
            $aIConversationsService->deleteByOwner($conversation);
            self::fail('a running conversation must be refused');
        } catch (BadRequestException $badRequestException) {
            self::assertStringContainsString('stop it before deleting it', $badRequestException->getMessage());
        }
        self::assertFalse($conversation->isDeletedByOwner(), 'nothing stamped');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function runStatesInFlight(): array
    {
        $runStates = [];
        foreach (AIConversationRunState::NON_TERMINAL as $runState) {
            $runStates[$runState] = [$runState];
        }
        return $runStates;
    }

    public function testDeletingADeletedConversationAgainWritesNothing(): void
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 4711;
        $conversation->runState = AIConversationRunState::RUNNING;
        $conversation->deletedAt = new DateTime('2026-11-30 08:00:00');
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();

        $aIConversationsService->deleteByOwner($conversation);

        self::assertSame('2026-11-30 08:00:00', $conversation->deletedAt->format('Y-m-d H:i:s'), 'the first stamp stays; no refusal, no write');
    }
}
