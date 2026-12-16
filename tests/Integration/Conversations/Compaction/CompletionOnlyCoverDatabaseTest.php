<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Compaction;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionCoverMarker;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\CompactionSettings;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationCompactionService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Compaction\FixedSummaryCompactionServiceDouble;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The finalize completion pass of an idle conversation below the compaction threshold serves the closing analytics
 * only, on both engines: its nodes stay for the search, the conversation resumed reads its raw rows. Above the
 * threshold (or once the threshold round compacts) the cover replaces the rows as before.
 *
 * The conversation: rows 0–9, owner rows on even indexes and agent answers on odd ones (every owner message answered),
 * finalized; the owner's row 10 resumes it. The summarizer is a fixed-gist double, the display summary is not refreshed.
 */
class CompletionOnlyCoverDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 420;

    protected const int LAST_ROW_INDEX_BEFORE_RESUME = 9;

    protected const int RESUMING_OWNER_ROW_INDEX = 10;

    /** A threshold the long rows pass (10 rows of about 150 estimated tokens). */
    protected const int LOW_TRIGGER_TOKENS = 500;

    protected FixedSummaryCompactionServiceDouble $compactionService;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->compactionService = new FixedSummaryCompactionServiceDouble();
        $this->replaceService(AIConversationCompactionService::class, $this->compactionService);
        $this->replaceService(AIConversationsService::class, new ConversationsServiceWithoutSummaryCall());
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testAShortConversationResumedAfterTheFinalizeReadsItsRawRowsAndKeepsTheNodesForTheSearch(): void
    {
        $this->insertRowsBeforeTheResume('short');
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), $this->compactionService->getFinalizeMinMessages());

        $storedNodeCount = $this->countStoredNodes();
        self::assertGreaterThan(0, $storedNodeCount, 'the completion tree is stored');
        self::assertSame(self::LAST_ROW_INDEX_BEFORE_RESUME, $this->findFullCoverEdge(), 'it covers the whole conversation');
        $storedMarker = $this->loadConversation()->getCompactionCoverMarker();
        self::assertTrue($storedMarker?->isCompletionOnly());
        self::assertSame(-1, $storedMarker->regularCoveredUpToIndex);
        self::assertSame(self::LAST_ROW_INDEX_BEFORE_RESUME, $storedMarker->coveredUpToIndex);

        $this->insertOwnerRow(self::RESUMING_OWNER_ROW_INDEX, 'Und wie war die Rechnungsnummer noch einmal?');
        $resumedConversation = $this->loadConversation();
        $contextRows = $this->loadContextTail($resumedConversation);

        self::assertSame(range(0, self::RESUMING_OWNER_ROW_INDEX), $this->collectIndexes($contextRows), 'every row reaches the model raw');
        self::assertNull($resumedConversation->getCompactionCoveredUpToIndex(), 'no cover in the context');
        self::assertSame($storedNodeCount, $this->countStoredNodes(), 'the nodes stay for the search');
        self::assertTrue($this->loadConversation()->getCompactionCoverMarker()?->isCompletionOnly(), 'still completion-only');
    }

    public function testAConversationAboveTheThresholdReadsTheCoverAsBeforeAndTheCoverBecomesRegular(): void
    {
        $this->insertRowsBeforeTheResume('long');
        $this->setTriggerTokens(self::LOW_TRIGGER_TOKENS);
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), $this->compactionService->getFinalizeMinMessages());
        self::assertTrue($this->loadConversation()->getCompactionCoverMarker()?->isCompletionOnly());

        $this->insertOwnerRow(self::RESUMING_OWNER_ROW_INDEX, 'Weiter.');
        $resumedConversation = $this->loadConversation();
        $contextRows = $this->loadContextTail($resumedConversation);

        self::assertSame([self::RESUMING_OWNER_ROW_INDEX], $this->collectIndexes($contextRows), 'only the rows past the cover');
        self::assertSame(self::LAST_ROW_INDEX_BEFORE_RESUME, $resumedConversation->getCompactionCoveredUpToIndex());
        $storedMarker = $this->loadConversation()->getCompactionCoverMarker();
        self::assertSame(AIConversationCompactionCoverMarker::KIND_REGULAR, $storedMarker?->kind, 'promoted: the decision never flips back');
        self::assertSame(self::LAST_ROW_INDEX_BEFORE_RESUME, $storedMarker->regularCoveredUpToIndex);
    }

    public function testTheRegularPartOfTheCoverStaysAndOnlyTheRowsAboveItAreRaw(): void
    {
        $this->insertRowsBeforeTheResume('short');
        $this->storeNode(0, 0, 3, 'the threshold round covered rows 0-3');
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), $this->compactionService->getFinalizeMinMessages());
        $storedMarker = $this->loadConversation()->getCompactionCoverMarker();
        self::assertTrue($storedMarker?->isCompletionOnly());
        self::assertSame(3, $storedMarker->regularCoveredUpToIndex);

        $this->insertOwnerRow(self::RESUMING_OWNER_ROW_INDEX, 'Noch eine Frage.');
        $resumedConversation = $this->loadConversation();
        $contextRows = $this->loadContextTail($resumedConversation);

        self::assertSame(range(4, self::RESUMING_OWNER_ROW_INDEX), $this->collectIndexes($contextRows));
        self::assertSame(3, $resumedConversation->getCompactionCoveredUpToIndex(), 'the regular cover');
        self::assertSame('the threshold round covered rows 0-3', $resumedConversation->buildCompactionCover()->getCoverNodes()[0]->summaryText);
    }

    public function testTheThresholdRoundPromotesACompletionOnlyCover(): void
    {
        $this->insertRowsBeforeTheResume('short');
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), $this->compactionService->getFinalizeMinMessages());
        self::assertTrue($this->loadConversation()->getCompactionCoverMarker()?->isCompletionOnly());

        $this->compactionService->compactConversation($this->loadConversation());

        $storedMarker = $this->loadConversation()->getCompactionCoverMarker();
        self::assertSame(AIConversationCompactionCoverMarker::KIND_REGULAR, $storedMarker?->kind);
        $resumedConversation = $this->loadConversation();
        $this->loadContextTail($resumedConversation);
        self::assertSame(self::LAST_ROW_INDEX_BEFORE_RESUME, $resumedConversation->getCompactionCoveredUpToIndex(), 'the cover replaces the rows again');
    }

    public function testTheSettingChangesTheFinalizeMinimum(): void
    {
        self::assertSame(AIConversationCompactionService::DEFAULT_FINALIZE_MIN_MESSAGES, $this->compactionService->getFinalizeMinMessages(), 'the package default');
        Config::overrideSettingForTest(AIConversationCompactionService::SETTING_FINALIZE_MIN_MESSAGES, 0);
        self::assertSame(1, $this->compactionService->getFinalizeMinMessages(), 'at least 1');
        Config::overrideSettingForTest(AIConversationCompactionService::SETTING_FINALIZE_MIN_MESSAGES, 20);
        self::assertSame(20, $this->compactionService->getFinalizeMinMessages());

        $this->insertRowsBeforeTheResume('short');
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), $this->compactionService->getFinalizeMinMessages());

        self::assertSame(0, $this->countStoredNodes(), '10 rows are below the minimum of 20: no tree');
        $storedMarker = $this->loadConversation()->getCompactionCoverMarker();
        self::assertSame(AIConversationCompactionCoverMarker::KIND_REGULAR, $storedMarker?->kind, 'marked, so it never reads as a finalize before the marker');
        self::assertSame(-1, $storedMarker->regularCoveredUpToIndex);
    }

    public function testAConversationFinalizedBeforeTheMarkerIsCompletionOnlyWhileItFits(): void
    {
        $this->insertRowsBeforeTheResume('short');
        $this->storeNode(0, 0, self::LAST_ROW_INDEX_BEFORE_RESUME, 'a completion leaf of an earlier release');
        $this->markFinalizeCompactedWithoutMarker();
        $this->insertOwnerRow(self::RESUMING_OWNER_ROW_INDEX, 'Hallo wieder.');

        $resumedConversation = $this->loadConversation();
        self::assertNull($resumedConversation->getCompactionCoverMarker());
        self::assertSame(-1, $resumedConversation->getCompletionOnlyCoverRegularEdgeIndex());
        $contextRows = $this->loadContextTail($resumedConversation);

        self::assertSame(range(0, self::RESUMING_OWNER_ROW_INDEX), $this->collectIndexes($contextRows), 'below the threshold: raw rows');
        self::assertNull($resumedConversation->getCompactionCoveredUpToIndex());
    }

    public function testAConversationFinalizedBeforeTheMarkerKeepsItsCoverAboveTheThreshold(): void
    {
        $this->insertRowsBeforeTheResume('long');
        $this->storeNode(0, 0, self::LAST_ROW_INDEX_BEFORE_RESUME, 'a completion leaf of an earlier release');
        $this->markFinalizeCompactedWithoutMarker();
        $this->setTriggerTokens(self::LOW_TRIGGER_TOKENS);
        $this->insertOwnerRow(self::RESUMING_OWNER_ROW_INDEX, 'Hallo wieder.');

        $resumedConversation = $this->loadConversation();
        $contextRows = $this->loadContextTail($resumedConversation);

        self::assertSame([self::RESUMING_OWNER_ROW_INDEX], $this->collectIndexes($contextRows));
        self::assertSame(AIConversationCompactionCoverMarker::KIND_REGULAR, $this->loadConversation()->getCompactionCoverMarker()?->kind, 'marked regular from now on');
    }

    protected function insertRowsBeforeTheResume(string $length): void
    {
        for ($index = 0; $index <= self::LAST_ROW_INDEX_BEFORE_RESUME; $index++) {
            $text = $length === 'long'
                ? str_repeat('Rechnung 4711 über 1.250,00 EUR, Kunde 88-2, Lieferung bestätigt. ', 9)
                : ($index % 2 === 0 ? 'Frage ' . $index : 'Antwort ' . $index);
            if ($index % 2 === 0) {
                $this->insertOwnerRow($index, $text);
                continue;
            }
            $this->insertMessageRow($index, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, $text);
        }
    }

    protected function insertOwnerRow(int $index, string $text): void
    {
        $this->insertMessageRow($index, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $text);
    }

    protected function insertMessageRow(int $index, string $role, string $authorType, string $text): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => 5000 + $index,
            'aiConversationId' => self::CONVERSATION_ID,
            'indexInConversation' => $index,
            'role' => $role,
            'authorType' => $authorType,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'message' => $text,
            'costInUSD' => 0.0,
        ]);
    }

    protected function storeNode(int $level, int $fromIndex, int $toIndex, string $summaryText): void
    {
        $compactionNode = AIConversationCompactionNode::newInstance();
        $compactionNode->aiConversationId = self::CONVERSATION_ID;
        $compactionNode->level = $level;
        $compactionNode->coveredFromMessageIndex = $fromIndex;
        $compactionNode->coveredToMessageIndex = $toIndex;
        $compactionNode->summaryText = $summaryText;
        $compactionNode->fromRawMessages = $level === 0;
        $compactionNode->update(0);
        DoctrineEntityRegistry::clear();
    }

    protected function setTriggerTokens(int $triggerTokens): void
    {
        $conversation = $this->loadConversation();
        $compactionSettings = new CompactionSettings();
        $compactionSettings->triggerTokens = $triggerTokens;
        $conversation->compactionSettings = $compactionSettings;
        $conversation->updatePartialIgnoringRights('compactionSettings');
        DoctrineEntityRegistry::clear();
    }

    protected function markFinalizeCompactedWithoutMarker(): void
    {
        $sqlDialect = $this->getSqlDialect();
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote(DBAIConversationModel::getTableName()) . ' SET ' . $sqlDialect->quote('finalizeCompactedAt') . ' = ? WHERE '
            . $sqlDialect->quote('id') . ' = ?',
            [date('Y-m-d H:i:s'), self::CONVERSATION_ID]
        );
        DoctrineEntityRegistry::clear();
    }

    /** The conversation as a fresh process reads it (no registry, no loaded tree). */
    protected function loadConversation(): AIConversation
    {
        DoctrineEntityRegistry::clear();
        EntityManagerFactory::clearAllInstanceCaches();
        $conversation = AIConversation::getService()->find(self::CONVERSATION_ID, false);
        self::assertInstanceOf(AIConversation::class, $conversation);
        return $conversation;
    }

    /** The load of every live turn path: the model-facing cover nodes, then the rows above their edge. */
    protected function loadContextTail(AIConversation $conversation): AIConversationMessages
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $contextRows = $aIConversationMessagesService->findContextTailMessages($conversation);
        $conversation->messages = $contextRows;
        return $contextRows;
    }

    /** @return int[] */
    protected function collectIndexes(AIConversationMessages $messages): array
    {
        $indexes = array_map(static fn (AIConversationMessage $message): int => (int)$message->indexInConversation, $messages->getElements());
        sort($indexes);
        return $indexes;
    }

    protected function countStoredNodes(): int
    {
        return count(AIConversationCompactionNodes::getService()->findAllNodesForConversation($this->loadConversation())?->getElements() ?? []);
    }

    protected function findFullCoverEdge(): ?int
    {
        return AIConversationCompactionNodes::getService()->findCoverNodesForConversation($this->loadConversation())->getCoveredUpToIndex();
    }
}
