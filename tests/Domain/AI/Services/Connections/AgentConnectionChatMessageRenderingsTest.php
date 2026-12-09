<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatMessageRendering;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\ImageGalleryConversationWidget;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * How a chat conversation's messages render in the admin's transcript (`buildMessageRenderings`): the agent's post as
 * the conversation row it was posted from (by its stored index, else by its text) with the unposted widget rows of its
 * turn before it, an approval card as the step's block, a message without files or match left plain.
 */
class AgentConnectionChatMessageRenderingsTest extends UnitTestCase
{
    public function testAPostTakesItsRowAndTheUnpostedWidgetRowsOfItsTurn(): void
    {
        $service = new RenderingsChatConversationsServiceDouble();
        $gallery = new ImageGalleryConversationWidget();
        $service->rows = [
            2 => $this->buildRow(20, $gallery->buildWidgetBlock()),
            3 => $this->buildRow(30, 'Here are the pictures.'),
        ];
        $messages = new AgentConnectionThreadMessages();
        $message1 = $this->buildMessage(1, AgentConnectionThreadMessage::MARKER_MENTION, 'show me the pictures', 1, true);
        $messages->add($message1);
        $message2 = $this->buildMessage(2, AgentConnectionThreadMessage::MARKER_AGENT_POST, 'Here are the pictures.', 3);
        $messages->add($message2);

        $renderings = $service->buildMessageRenderings($this->buildConnection(), $this->buildThread(), $messages);

        self::assertCount(1, $renderings->getElements(), 'a person\'s message without files stays plain');
        $rendering = $renderings->getElements()[0];
        self::assertSame(2, $rendering->threadMessageId);
        self::assertSame(AgentConnectionChatMessageRendering::ROLE_ASSISTANT, $rendering->role);
        self::assertStringContainsString('ImageGallery', $rendering->text);
        self::assertStringEndsWith('Here are the pictures.', $rendering->text);
        self::assertSame(30, $rendering->aiConversationMessageId);
    }

    public function testAnOlderPostWithoutItsIndexIsJoinedByItsText(): void
    {
        $service = new RenderingsChatConversationsServiceDouble();
        $service->rows = [
            3 => $this->buildRow(30, 'First answer.'),
            5 => $this->buildRow(50, 'A long second answer that Slack cut.'),
        ];
        $messages = new AgentConnectionThreadMessages();
        $message3 = $this->buildMessage(7, AgentConnectionThreadMessage::MARKER_AGENT_POST, 'A long second […]');
        $messages->add($message3);

        $renderings = $service->buildMessageRenderings($this->buildConnection(), $this->buildThread(), $messages);

        self::assertSame(5, ($renderings->getElements()[0] ?? null)?->conversationMessageIndex);
        self::assertSame('A long second answer that Slack cut.', ($renderings->getElements()[0] ?? null)?->text);
    }

    public function testAnApprovalCardRendersAsTheBlockOfItsStep(): void
    {
        $service = new RenderingsChatConversationsServiceDouble();
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = 41;
        $agentStepConfirmation->contentHash = 'hash-41';
        $service->stepConfirmationsService->stepsByCard['card-1'] = $agentStepConfirmation;
        $messages = new AgentConnectionThreadMessages();
        $card = $this->buildMessage(9, AgentConnectionThreadMessage::MARKER_STEP_CARD, 'Approve: send the mail?');
        $card->externalMessageId = 'card-1';
        $messages->add($card);
        $unknownCard = $this->buildMessage(10, AgentConnectionThreadMessage::MARKER_STEP_CARD, 'Approve: something else?');
        $unknownCard->externalMessageId = 'card-2';
        $messages->add($unknownCard);

        $renderings = $service->buildMessageRenderings($this->buildConnection(), $this->buildThread(), $messages);

        self::assertCount(1, $renderings->getElements(), 'a card whose step is unknown stays plain');
        self::assertSame(41, ($renderings->getElements()[0] ?? null)?->stepConfirmationId);
        self::assertStringContainsString('OwnerStepConfirmation', (string)($renderings->getElements()[0] ?? null)?->text);
    }

    public function testAChatAnswerNamesTheStepItsAuthorAnsweredThen(): void
    {
        $service = new RenderingsChatConversationsServiceDouble();
        $firstStep = $this->buildAnsweredStep(41, 7, '2026-12-09 02:44:00');
        $secondStep = $this->buildAnsweredStep(42, 8, '2026-12-09 02:45:00');
        $service->stepConfirmationsService->stepsByCard['card-1'] = $firstStep;
        $service->stepConfirmationsService->stepsByCard['card-2'] = $secondStep;
        $messages = new AgentConnectionThreadMessages();
        $firstCard = $this->buildMessage(9, AgentConnectionThreadMessage::MARKER_STEP_CARD, 'Approve: send the mail?');
        $firstCard->externalMessageId = 'card-1';
        $messages->add($firstCard);
        $secondCard = $this->buildMessage(10, AgentConnectionThreadMessage::MARKER_STEP_CARD, 'Approve: file the sheet?');
        $secondCard->externalMessageId = 'card-2';
        $messages->add($secondCard);
        // the answers come in the other order than the cards: the stored answer decides, never the order of the rows
        $answerOfSecond = $this->buildAnswer(11, 8, '2026-12-09 02:44:58');
        $messages->add($answerOfSecond);
        $answerOfFirst = $this->buildAnswer(12, 7, '2026-12-09 02:44:01');
        $messages->add($answerOfFirst);
        $answerOfNobody = $this->buildAnswer(13, 9, '2026-12-09 02:46:00');
        $messages->add($answerOfNobody);

        $renderings = $service->buildMessageRenderings($this->buildConnection(), $this->buildThread(), $messages);

        $answersByMessage = [];
        foreach ($renderings->getElements() as $rendering) {
            if ($rendering->answersStepConfirmationId !== null) {
                $answersByMessage[$rendering->threadMessageId] = $rendering->answersStepConfirmationId;
            }
        }
        self::assertSame([11 => 42, 12 => 41], $answersByMessage, 'an answer nobody stored for a card step names none');
    }

    public function testAnAnswerRowNamingItsStepIsAssignedByThatId(): void
    {
        $service = new RenderingsChatConversationsServiceDouble();
        $service->stepConfirmationsService->stepsByCard['card-1'] = $this->buildAnsweredStep(41, 7, '2026-12-09 02:44:00');
        $service->stepConfirmationsService->stepsByCard['card-2'] = $this->buildAnsweredStep(42, 7, '2026-12-09 02:44:02');
        $messages = new AgentConnectionThreadMessages();
        $firstCard = $this->buildMessage(9, AgentConnectionThreadMessage::MARKER_STEP_CARD, 'Approve: send the mail?');
        $firstCard->externalMessageId = 'card-1';
        $messages->add($firstCard);
        $secondCard = $this->buildMessage(10, AgentConnectionThreadMessage::MARKER_STEP_CARD, 'Approve: file the sheet?');
        $secondCard->externalMessageId = 'card-2';
        $messages->add($secondCard);
        // posted closest to step 42's answer, but the row names step 41: the id decides, the time is only the fallback
        $answer = $this->buildAnswer(11, 7, '2026-12-09 02:44:02');
        $answer->stepConfirmationId = 41;
        $messages->add($answer);

        $renderings = $service->buildMessageRenderings($this->buildConnection(), $this->buildThread(), $messages);

        $answerRendering = null;
        foreach ($renderings->getElements() as $rendering) {
            if ($rendering->threadMessageId === 11) {
                $answerRendering = $rendering;
            }
        }
        self::assertSame(41, $answerRendering?->answersStepConfirmationId);
    }

    protected function buildAnsweredStep(int $id, int $answeredByAccountId, string $answeredAt): AgentStepConfirmation
    {
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = $id;
        $agentStepConfirmation->contentHash = 'hash-' . $id;
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_EXECUTED;
        $agentStepConfirmation->answeredByAccountId = $answeredByAccountId;
        $agentStepConfirmation->answeredAt = new DateTime($answeredAt);
        return $agentStepConfirmation;
    }

    protected function buildAnswer(int $id, int $authorAccountId, string $postedAt): AgentConnectionThreadMessage
    {
        $answer = $this->buildMessage($id, AgentConnectionThreadMessage::MARKER_STEP_APPROVED, '[Run]');
        $answer->authorAccountId = $authorAccountId;
        $answer->decidedBy = AgentConnectionThreadMessage::DECIDED_BY_BUTTON;
        $answer->postedAt = new DateTime($postedAt);
        return $answer;
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 3;
        return $agentConnection;
    }

    protected function buildThread(): AgentConnectionThread
    {
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = 7;
        $agentConnectionThread->aiConversationId = 35303;
        return $agentConnectionThread;
    }

    protected function buildMessage(int $id, string $marker, string $text, ?int $conversationMessageIndex = null, bool $triggersTurn = false): AgentConnectionThreadMessage
    {
        $agentConnectionThreadMessage = AgentConnectionThreadMessage::newInstance();
        $agentConnectionThreadMessage->id = $id;
        $agentConnectionThreadMessage->marker = $marker;
        $agentConnectionThreadMessage->text = $text;
        $agentConnectionThreadMessage->conversationMessageIndex = $conversationMessageIndex;
        $agentConnectionThreadMessage->triggersTurn = $triggersTurn;
        return $agentConnectionThreadMessage;
    }

    protected function buildRow(int $id, string $text): AIConversationMessage
    {
        $aIConversationMessage = AIConversationMessage::newInstance();
        $aIConversationMessage->id = $id;
        $aIConversationMessage->message = $text;
        return $aIConversationMessage;
    }
}

/** The service with the conversation's assistant rows and the steps of the cards scripted; reads nothing. */
class RenderingsChatConversationsServiceDouble extends AgentConnectionChatConversationsService
{
    /** @var array<int, AIConversationMessage> */
    public array $rows = [];

    public RenderingsStepConfirmationsServiceDouble $stepConfirmationsService;

    public function __construct()
    {
        $this->stepConfirmationsService = new RenderingsStepConfirmationsServiceDouble();
    }

    protected function findAssistantTextRowsByIndex(int $aiConversationId): array
    {
        ksort($this->rows);
        return $this->rows;
    }

    protected function getStepConfirmationsService(): AgentStepConfirmationsService
    {
        return $this->stepConfirmationsService;
    }
}

/** The steps service answering the scripted step of a card. */
class RenderingsStepConfirmationsServiceDouble extends AgentStepConfirmationsService
{
    /** @var array<string, AgentStepConfirmation> */
    public array $stepsByCard = [];

    public function __construct()
    {
    }

    public function findStepOfChatCard(int $aiConversationId, int $agentConnectionId, string $cardMessageId): ?AgentStepConfirmation
    {
        return $this->stepsByCard[$cardMessageId] ?? null;
    }
}
