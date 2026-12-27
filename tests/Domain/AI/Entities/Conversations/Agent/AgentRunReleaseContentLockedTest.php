<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRunRelease;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A private conversation whose content became locked during the turn is released as no failure: IDLE, owed again, the
 * attempt count unchanged, no turn end; and a private conversation never stores a full request snapshot.
 */
class AgentRunReleaseContentLockedTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService::forgetContentPrivacyChangesOfThisProcess();
        parent::tearDown();
    }

    public function testTheReleaseOfALockedConversationKeepsTheTurnOwedWithoutCountingAnAttempt(): void
    {
        $now = new DateTime('2026-12-27 10:00:00');
        $runRelease = AgentRunRelease::afterContentLocked($now);

        self::assertSame(AIConversationRunState::IDLE, $runRelease->runState);
        self::assertSame($now, $runRelease->agentTurnOwedAt, 'the owed-turn recovery pass drives it after the unlock');
        self::assertNull($runRelease->resumeAttempts, 'no attempt counted');
        self::assertFalse($runRelease->overCap);
        self::assertNull($runRelease->turnEndOutcome, 'no turn end, no failure');
        self::assertNull($runRelease->scheduleRunCompleted);
        self::assertFalse($runRelease->appendsStallGiveUpReply, 'no text reaches the chat');
        self::assertFalse($runRelease->reFiresAfterRelease);
        self::assertSame(AIConversationRealtimeSignalService::STATUS_IDLE, $runRelease->getRealtimeStatus(false));
    }

    public function testAPrivateConversationStoresNoFullRequestSnapshotWhateverItsSettingsSay(): void
    {
        $aiConversation = new AIConversation();
        $aiConversation->runSettings = RunSettings::newInstance();
        $aiConversation->runSettings->storeRequestSnapshot = true;
        self::assertTrue($aiConversation->storesFullRequestSnapshots(), 'an open conversation as before');

        $aiConversation->setContentPrivate(true);
        self::assertFalse($aiConversation->storesFullRequestSnapshots());
    }
}
