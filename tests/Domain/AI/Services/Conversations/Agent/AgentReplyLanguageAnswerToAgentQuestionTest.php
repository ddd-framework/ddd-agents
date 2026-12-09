<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecord;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecisionQuestion;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AskOwnerTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentTurnStartDecision;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentReplyLanguageDecisionsService;
use DDD\Domain\AI\Services\Decisions\AgentDecisionCallsService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\AIConversationsServiceRecordingSliceWrites;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * Words without a language of their own that answer the agent's own question ("Kandidat 1." after an askOwner with
 * the options "Kandidat 1" … "Kandidat 4") keep the conversation's language (the anchor), also when the configured
 * language differs; without a question they still fall to the configured language.
 */
class AgentReplyLanguageAnswerToAgentQuestionTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceService(AIConversationsService::class, new AIConversationsServiceRecordingSliceWrites());
        StaticRegistry::$entityServices = [];
    }

    protected function onTearDown(): void
    {
        StaticRegistry::$entityServices = [];
    }

    public function testAnAnswerToTheAgentsQuestionKeepsTheConversationsLanguage(): void
    {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceAnsweringQuestion();
        $replyLanguageDecisionsService->answersAgentQuestion = true;
        $conversation = $this->applyKandidatEins($replyLanguageDecisionsService);

        $replyLanguageDecision = $conversation->agentWorkingState->replyLanguageDecision;
        self::assertSame('de', $replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_ANCHOR, $replyLanguageDecision->source);
        self::assertTrue($replyLanguageDecisionsService->recordedDecisionRecords[0]->outcome['answerToAgentQuestion']);
    }

    public function testWithoutAQuestionTheConfiguredLanguageStillDecides(): void
    {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceAnsweringQuestion();
        $conversation = $this->applyKandidatEins($replyLanguageDecisionsService);

        self::assertSame('en', $conversation->agentWorkingState->replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $conversation->agentWorkingState->replyLanguageDecision->source);
    }

    public function testAConversationWithoutAQuestionIsNoAnswer(): void
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 912952;
        $conversation->messages = AIConversationMessages::newInstance();

        self::assertFalse((new AgentReplyLanguageDecisionsServiceAnsweringQuestion())->isAnswerForTest($conversation));
    }

    public function testTheNewestOwnerMessageAfterAnAskOwnerCallIsAnAnswer(): void
    {
        $service = new AgentReplyLanguageDecisionsServiceAnsweringQuestion();
        $askedConversation = $this->conversationOfRows([
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'Zeig mir die Logo-Kandidaten, ich will selbst wählen.'),
            $this->askOwnerRow(),
            $this->textRow(AIConversationMessage::AUTHOR_ASSISTANT, 'Welchen Kandidaten soll ich speichern?'),
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'Kandidat 1.'),
        ]);
        self::assertTrue($service->isAnswerForTest($askedConversation));

        $laterConversation = $this->conversationOfRows([
            $this->askOwnerRow(),
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'Kandidat 1.'),
            $this->textRow(AIConversationMessage::AUTHOR_ASSISTANT, 'Gespeichert.'),
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'ok'),
        ]);
        self::assertFalse($service->isAnswerForTest($laterConversation), 'the question was answered by an earlier message');
    }

    public function testWordsTakenFromTheAgentsNewestTextAreAnAnswer(): void
    {
        $service = new AgentReplyLanguageDecisionsServiceAnsweringQuestion();
        self::assertTrue($service->isAnswerForTest($this->conversationOfRows([
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'Zeig mir die Logo-Kandidaten, ich will selbst wählen.'),
            $this->textRow(AIConversationMessage::AUTHOR_ASSISTANT, 'Die Logo-Kandidaten: 1. Home-Link, 2. Favicon.'),
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'Kandidat 1.'),
        ])), '"Kandidat" stands in "Logo-Kandidaten"');
        self::assertFalse($service->isAnswerForTest($this->conversationOfRows([
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'show me the rides of yesterday'),
            $this->textRow(AIConversationMessage::AUTHOR_ASSISTANT, 'Here are the rides of yesterday.'),
            $this->textRow(AIConversationMessage::AUTHOR_USER, 'ok'),
        ])), 'an acknowledgement takes no word of the agent');
    }

    /** @param AIConversationMessage[] $rows */
    protected function conversationOfRows(array $rows): AIConversation
    {
        $messages = new AIConversationMessages();
        foreach ($rows as $indexInConversation => $row) {
            $row->indexInConversation = $indexInConversation;
            $messages->add($row);
        }
        $conversation = AIConversation::newInstance();
        $conversation->id = 912953;
        $conversation->messages = $messages;
        return $conversation;
    }

    protected function askOwnerRow(): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = (new ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->message = '';
        /** @var ToolCall $toolCall */
        $toolCall = (new ReflectionClass(ToolCall::class))->newInstanceWithoutConstructor();
        $toolCall->name = AskOwnerTool::NAME;
        $toolCall->arguments = ['question' => 'Welchen Kandidaten soll ich speichern?'];
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $message->toolCall = $toolCall;
        return $message;
    }

    protected function textRow(string $authorType, string $text): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = (new ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = $authorType === AIConversationMessage::AUTHOR_USER ? AIConversationMessage::ROLE_USER : AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = $authorType;
        $message->message = $text;
        return $message;
    }

    protected function applyKandidatEins(AgentReplyLanguageDecisionsServiceAnsweringQuestion $replyLanguageDecisionsService): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 912951;
        $conversation->messages = AIConversationMessages::newInstance();
        $replyLanguageDecision = new AgentReplyLanguageDecision();
        $replyLanguageDecision->ownerMessageIndex = 19;
        $replyLanguageQuestion = new AgentReplyLanguageDecisionQuestion();
        $replyLanguageQuestion->ownerMessageIndex = 19;
        $replyLanguageQuestion->ownerWords = 'Kandidat 1.';
        $replyLanguageQuestion->configuredLanguageCode = 'en';
        $replyLanguageQuestion->supportedLanguageCodes = ['de', 'en'];
        $replyLanguageQuestion->anchorLanguageCode = 'de';
        $replyLanguageQuestion->anchorInstant = new DateTime('2026-10-01 09:00:00');
        $replyLanguageQuestion->replyLanguageDecision = $replyLanguageDecision;
        $argusDecision = new ArgusAgentTurnStartDecision();
        $argusDecision->ownerWordsThisTurn = 'Kandidat 1.';
        $argusDecision->supportedLanguageCodes = ['de', 'en'];
        $argusDecision->writtenLanguageCode = 'de';
        $argusDecision->writtenConfidence = 0.5;
        $argusDecision->requestedLanguageCode = 'none';
        $argusDecision->requestedConfidence = 1.0;
        $decisionModelSettings = new AgentDecisionModelSettings();
        $decisionModelSettings->mode = AgentDecisionModelSettings::MODE_ON;
        $decisionModelSettings->enabledSites = [strtolower(AgentDecisionModelSettings::SITE_REPLY_LANGUAGE)];
        $replyLanguageDecisionsService->applyDecision($conversation, $replyLanguageQuestion, $argusDecision, null, $decisionModelSettings, 500, null, null);
        return $conversation;
    }
}

/** The decisions with a fixed answer to "does the owner answer the agent's question" */
class AgentReplyLanguageDecisionsServiceAnsweringQuestion extends AgentReplyLanguageDecisionsService
{
    public ?bool $answersAgentQuestion = null;

    /** @var AgentDecisionRecord[] */
    public array $recordedDecisionRecords = [];

    protected function decisionCallsService(): AgentDecisionCallsService
    {
        $decisionCallsService = new AnswerToQuestionDecisionCallsRecorder();
        $decisionCallsService->replyLanguageDecisionsService = $this;
        return $decisionCallsService;
    }

    protected function isAnswerToAgentQuestion(AIConversation $conversation): bool
    {
        return $this->answersAgentQuestion ?? parent::isAnswerToAgentQuestion($conversation);
    }

    public function isAnswerForTest(AIConversation $conversation): bool
    {
        return parent::isAnswerToAgentQuestion($conversation);
    }
}

/** A decision log that hands every record to the service under test instead of writing it */
class AnswerToQuestionDecisionCallsRecorder extends AgentDecisionCallsService
{
    public AgentReplyLanguageDecisionsServiceAnsweringQuestion $replyLanguageDecisionsService;

    public function recordDecision(AIConversation $conversation, AgentDecisionRecord $agentDecisionRecord): void
    {
        $this->replyLanguageDecisionsService->recordedDecisionRecords[] = $agentDecisionRecord;
    }
}
