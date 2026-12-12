<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\TurnEnd;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Conversations\Agent\AgentTurnDeliverablesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A file committed at the turn's end without a card of the turn gets one from the platform — after a normal end and
 * after a budget close alike; the model is told in time how many steps with tools are left, and in the next turn that
 * the previous reply ended at its step limit (for the model only).
 */
class TurnEndDeliverablesAndStepsLeftTest extends UnitTestCase
{
    public function testAFileWithoutACardOfTheTurnGetsOne(): void
    {
        $agentTurnDeliverablesService = new AgentTurnDeliverablesService();
        $widgetRows = $this->rows($this->cardRow(3, ['drive/700']), $this->cardRow(9, ['drive/801']));
        // the turn started at index 5: the card at 3 belongs to an earlier turn
        $shownReferences = $agentTurnDeliverablesService->findReferencesShownInCardsSince($widgetRows, 5);
        self::assertSame(['drive/801'], $shownReferences);

        $card = $agentTurnDeliverablesService->buildCardOfFilesNotShown('drive', ['drive/700', 'drive/801', 'drive/802'], $shownReferences, 'Animal flashcards');
        self::assertNotNull($card);
        self::assertSame(['drive/700', 'drive/802'], $card->references);
        self::assertSame('Animal flashcards', $card->title);
    }

    public function testAPictureShownInAGalleryOfTheTurnGetsNoCardAgain(): void
    {
        $galleryRow = new AIConversationMessage();
        $galleryRow->indexInConversation = 7;
        $galleryRow->message = "```widget\n" . json_encode(['type' => 'ImageGallery', 'files' => [['reference' => 'drive/811'], 'drive/812']]) . "\n```";
        $shownReferences = (new AgentTurnDeliverablesService())->findReferencesShownInCardsSince($this->rows($galleryRow), 5);
        self::assertSame(['drive/811', 'drive/812'], $shownReferences);
        self::assertNull((new AgentTurnDeliverablesService())->buildCardOfFilesNotShown('drive', ['drive/811', 'drive/812'], $shownReferences, null));
    }

    public function testManyFilesLeftAreCappedAndTheTitleNamesTheRest(): void
    {
        $fileReferences = array_map(static fn (int $nodeId): string => 'drive/' . $nodeId, range(1, 39));
        // the document was shown by showFiles in the turn; 38 working copies remain
        $card = (new AgentTurnDeliverablesService())->buildCardOfFilesNotShown('drive', $fileReferences, ['drive/1'], 'Results', 'en');
        self::assertNotNull($card);
        self::assertCount(AgentTurnDeliverablesService::MAX_FILES_IN_TURN_END_CARD, $card->references);
        self::assertSame('drive/2', $card->references[0]);
        self::assertSame('Results · 8 of 38 files of this reply — the others are in the drive', $card->title);
    }

    public function testEveryFileShownMeansNoCard(): void
    {
        self::assertNull((new AgentTurnDeliverablesService())->buildCardOfFilesNotShown('drive', ['drive/801'], ['drive/801'], null));
    }

    public function testTheBudgetCloseAndTheNormalEndAreTreatedAlike(): void
    {
        // the card's decision reads the turn's cards only, never how the turn ended
        foreach ([true, false] as $endedAtStepLimit) {
            $card = (new AgentTurnDeliverablesService())->buildCardOfFilesNotShown('drive', ['drive/900'], [], null);
            self::assertSame(['drive/900'], $card?->references, $endedAtStepLimit ? 'budget close' : 'normal end');
        }
    }

    public function testTheStepsLeftShowOnlyInTheLastTwoStepsWithTools(): void
    {
        $agentModelInput = new AgentModelInput();
        $agentModelInput->toolStepsLeftBeforeClosingStep = 5;
        self::assertNull($agentModelInput->stepsLeftTailHint());
        $agentModelInput->toolStepsLeftBeforeClosingStep = 2;
        self::assertStringStartsWith('[SIGNAL:steps-left] 2 steps with tools left', (string)$agentModelInput->stepsLeftTailHint());
        $agentModelInput->toolStepsLeftBeforeClosingStep = 0;
        self::assertNull($agentModelInput->stepsLeftTailHint(), 'the closing step has its own note');
    }

    public function testTheNextTurnKnowsThePreviousReplyEndedAtItsStepLimit(): void
    {
        /** @var AIConversation $conversation */
        $conversation = self::instantiateWithoutConstructor(AIConversation::class);
        $conversation->messages = $this->rows(
            $this->ownerRow(0),
            $this->signalRow(4, AIConversationMessage::SIGNAL_SOURCE_BUDGET_CLOSING),
            $this->ownerRow(6)
        );
        self::assertTrue($conversation->findWhetherThePreviousReplyEndedAtItsStepLimit());

        $conversation->messages = $this->rows($this->ownerRow(0), $this->signalRow(4, AIConversationMessage::SIGNAL_SOURCE_BUDGET_CLOSING));
        self::assertFalse($conversation->findWhetherThePreviousReplyEndedAtItsStepLimit(), 'the closing belongs to the current turn');

        $agentModelInput = new AgentModelInput();
        $agentModelInput->previousReplyEndedAtStepLimit = true;
        $hint = (string)$agentModelInput->previousReplyEndTailHint();
        self::assertStringContainsString('previous reply ended at its step limit', $hint);
        self::assertStringContainsString('Never tell the owner', $hint);
    }

    protected function rows(AIConversationMessage ...$messages): AIConversationMessages
    {
        $aIConversationMessages = new AIConversationMessages();
        foreach ($messages as $message) {
            $aIConversationMessages->add($message);
        }
        return $aIConversationMessages;
    }

    /** @param string[] $references */
    protected function cardRow(int $index, array $references): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $index;
        $message->message = "```widget\n" . json_encode(['type' => 'DriveFiles', 'store' => 'drive', 'references' => $references]) . "\n```";
        return $message;
    }

    protected function ownerRow(int $index): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = 'Make the cards.';
        return $message;
    }

    protected function signalRow(int $index, string $signalSource): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->role = AIConversationMessage::ROLE_SYSTEM;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->signalSource = $signalSource;
        $message->message = 'closing';
        return $message;
    }
}
