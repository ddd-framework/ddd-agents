<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalBackgroundWorkEndRole;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSpeaker;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every core `SIGNAL_SOURCE_*` constant of the message names a case of the core signal-source enum: a value written
 * without a case answers every signal-source question with "unknown", and an application's membership test sees it on
 * one side only.
 */
class CoreSignalSourceConstantsAreRegisteredTest extends TestCase
{
    public function testEveryCoreSignalSourceConstantIsACaseOfTheCoreEnum(): void
    {
        $constantsWithoutCase = [];
        foreach ((new ReflectionClass(AIConversationMessage::class))->getReflectionConstants() as $reflectionConstant) {
            if (!str_starts_with($reflectionConstant->getName(), 'SIGNAL_SOURCE_')) {
                continue;
            }
            $storedValue = $reflectionConstant->getValue();
            if (!is_string($storedValue) || AIConversationSignalSource::tryFrom($storedValue) === null) {
                $constantsWithoutCase[] = $reflectionConstant->getName();
            }
        }
        $this->assertSame([], $constantsWithoutCase);
    }

    public function testAConnectionApprovalIsAPlatformStatementThatStartsNoTurn(): void
    {
        $connectionApproval = AIConversationSignalSource::CONNECTION_APPROVAL;
        $this->assertSame(ConversationSignalSpeaker::PLATFORM, $connectionApproval->getSpeaker());
        $this->assertFalse($connectionApproval->startsATurn());
        $this->assertFalse($connectionApproval->isPostedByTheClient());
        $this->assertFalse($connectionApproval->carriesAnOwnerStatement());
        $this->assertTrue($connectionApproval->owesWork());
    }

    public function testTheTwoBackgroundJobEndsArePlatformStatementsARunningTurnTakesOver(): void
    {
        foreach ([AIConversationSignalSource::BACKGROUND_JOB_ENDED, AIConversationSignalSource::BACKGROUND_JOB_ENDED_WITHOUT_RESUME] as $jobEnd) {
            $this->assertSame(ConversationSignalSpeaker::PLATFORM, $jobEnd->getSpeaker(), $jobEnd->value);
            $this->assertFalse($jobEnd->startsATurn(), $jobEnd->value);
            $this->assertTrue($jobEnd->isPickedUpByRunningTurn(), $jobEnd->value);
            $this->assertTrue($jobEnd->owesWork(), $jobEnd->value);
            $this->assertTrue($jobEnd->invalidatesEarlierReads(), $jobEnd->value);
            $this->assertFalse($jobEnd->isPostedByTheClient(), $jobEnd->value);
            $this->assertFalse($jobEnd->carriesAnOwnerStatement(), $jobEnd->value);
        }
    }

    public function testTheTwoReplaysOfABackgroundJobEndAreTheLoopsOwnRows(): void
    {
        foreach ([AIConversationSignalSource::BACKGROUND_JOB_ENDED_REPLAY, AIConversationSignalSource::BACKGROUND_JOB_ENDED_WITHOUT_RESUME_REPLAY] as $jobEndReplay) {
            $this->assertSame(ConversationSignalSpeaker::LOOP, $jobEndReplay->getSpeaker(), $jobEndReplay->value);
            $this->assertFalse($jobEndReplay->startsATurn(), $jobEndReplay->value);
            $this->assertFalse($jobEndReplay->isPickedUpByRunningTurn(), $jobEndReplay->value);
            $this->assertTrue($jobEndReplay->owesWork(), $jobEndReplay->value);
            $this->assertFalse($jobEndReplay->invalidatesEarlierReads(), $jobEndReplay->value);
            $this->assertContains($jobEndReplay->value, AIConversationMessage::MID_TURN_REPLAY_SIGNAL_SOURCES);
        }
    }

    public function testEachEndOfBackgroundWorkIsReplayedUnderItsOwnReplaySource(): void
    {
        $this->assertSame(
            [
                AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED => AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_REPLAY,
                AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME => AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME_REPLAY,
                AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED => AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_REPLAY,
                AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME => AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME_REPLAY,
                AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK => AIConversationMessage::SIGNAL_SOURCE_MID_TURN_SIGNAL_REPLAY,
            ],
            [
                AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED => AIConversationSignalSource::replaySourceFor(AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED),
                AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME => AIConversationSignalSource::replaySourceFor(AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME),
                AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED => AIConversationSignalSource::replaySourceFor(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED),
                AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME => AIConversationSignalSource::replaySourceFor(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME),
                AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK => AIConversationSignalSource::replaySourceFor(AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK),
            ]
        );
    }

    public function testExactlyTheEightEndsOfBackgroundWorkHaveARole(): void
    {
        $rolesBySource = [];
        foreach (AIConversationSignalSource::cases() as $signalSource) {
            $role = $signalSource->getBackgroundWorkEndRole();
            if ($role !== null) {
                $rolesBySource[$signalSource->value] = $role;
            }
        }
        $this->assertSame([
            'SUB_AGENT_RUN_ENDED' => ConversationSignalBackgroundWorkEndRole::RESUMES,
            'SUB_AGENT_RUN_ENDED_WITHOUT_RESUME' => ConversationSignalBackgroundWorkEndRole::WITHOUT_RESUME,
            'SUB_AGENT_RUN_ENDED_REPLAY' => ConversationSignalBackgroundWorkEndRole::RESUMES_REPLAY,
            'SUB_AGENT_RUN_ENDED_WITHOUT_RESUME_REPLAY' => ConversationSignalBackgroundWorkEndRole::WITHOUT_RESUME_REPLAY,
            'BACKGROUND_JOB_ENDED' => ConversationSignalBackgroundWorkEndRole::RESUMES,
            'BACKGROUND_JOB_ENDED_WITHOUT_RESUME' => ConversationSignalBackgroundWorkEndRole::WITHOUT_RESUME,
            'BACKGROUND_JOB_ENDED_REPLAY' => ConversationSignalBackgroundWorkEndRole::RESUMES_REPLAY,
            'BACKGROUND_JOB_ENDED_WITHOUT_RESUME_REPLAY' => ConversationSignalBackgroundWorkEndRole::WITHOUT_RESUME_REPLAY,
        ], $rolesBySource);
    }

    public function testTheRegistryAnswersTheRoleAndItsSqlList(): void
    {
        $this->assertSame(
            ['SUB_AGENT_RUN_ENDED', 'BACKGROUND_JOB_ENDED'],
            array_values(array_intersect(
                ConversationSignalSources::getValuesOfBackgroundWorkEndRole(ConversationSignalBackgroundWorkEndRole::RESUMES),
                ['SUB_AGENT_RUN_ENDED', 'BACKGROUND_JOB_ENDED']
            ))
        );
        $this->assertSame(
            ['SUB_AGENT_RUN_ENDED_WITHOUT_RESUME', 'BACKGROUND_JOB_ENDED_WITHOUT_RESUME'],
            ConversationSignalSources::getValuesOfBackgroundWorkEndRole(ConversationSignalBackgroundWorkEndRole::WITHOUT_RESUME)
        );
        $this->assertSame(ConversationSignalBackgroundWorkEndRole::RESUMES_REPLAY, ConversationSignalSources::findBackgroundWorkEndRole('BACKGROUND_JOB_ENDED_REPLAY'));
        $this->assertNull(ConversationSignalSources::findBackgroundWorkEndRole(AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK));
        $this->assertNull(ConversationSignalSources::findBackgroundWorkEndRole('NO_SUCH_SOURCE'));
        $this->assertNull(ConversationSignalSources::findBackgroundWorkEndRole(null));
    }

    public function testTheMessageAsksTheRoleOfItsSourceOnlyOnASignalRow(): void
    {
        $jobEnd = new AIConversationMessage();
        $jobEnd->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $jobEnd->signalSource = AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED;
        $jobEnd->status = AIConversationMessage::STATUS_PENDING;
        $this->assertSame(ConversationSignalBackgroundWorkEndRole::RESUMES, $jobEnd->getBackgroundWorkEndRole());
        $this->assertTrue($jobEnd->isBackgroundWorkEndWaitingForAModelCall());
        $this->assertFalse($jobEnd->isBackgroundWorkEndThatWaitsForTheNextTurn());
        $jobEnd->status = AIConversationMessage::STATUS_COMPLETED;
        $this->assertFalse($jobEnd->isBackgroundWorkEndWaitingForAModelCall(), 'read by a model call');

        $jobEndWithoutResume = new AIConversationMessage();
        $jobEndWithoutResume->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $jobEndWithoutResume->signalSource = AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME;
        $this->assertTrue($jobEndWithoutResume->isBackgroundWorkEndThatWaitsForTheNextTurn());
        $this->assertFalse($jobEndWithoutResume->isBackgroundWorkEndWaitingForAModelCall());

        $toolCallNamedLikeASource = new AIConversationMessage();
        $toolCallNamedLikeASource->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $toolCallNamedLikeASource->signalSource = AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED;
        $this->assertNull($toolCallNamedLikeASource->getBackgroundWorkEndRole(), 'only a SIGNAL row has a source role');
    }

    public function testBothBackgroundJobEndsAreReplayedRowByRow(): void
    {
        $this->assertContains(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, AIConversationMessages::SIGNAL_SOURCES_REPLAYED_ROW_BY_ROW);
        $this->assertContains(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME, AIConversationMessages::SIGNAL_SOURCES_REPLAYED_ROW_BY_ROW);

        $firstEnd = new AIConversationMessage();
        $firstEnd->indexInConversation = 4;
        $firstEnd->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $firstEnd->signalSource = AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED;
        $firstEnd->message = 'Background job #12 «npm run build» SUCCEEDED (ran 4 min 12 s).';
        $secondEnd = clone $firstEnd;
        $secondEnd->indexInConversation = 5;
        $secondEnd->message = 'Background job #13 «import» FAILED (ran 95 s).';

        $this->assertSame(
            [AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED => $firstEnd->message . "\n\n" . $secondEnd->message],
            AIConversationMessages::buildReplayTextPerSignalSource([$secondEnd, $firstEnd])
        );
    }
}
