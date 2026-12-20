<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogueLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Entities\Conversations\SignalSources\StepConfirmationConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\AgentDecisionFixturesCommand;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The owner's typed agreement to a stored step (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`): the
 * setting (default off), the one owner row that may agree (the owner's own short typed text that starts the turn,
 * never a row the platform wrote, a phone transcript, a filtered row, a signal or a row the agent already answered), the
 * dialogue the decision reads (the assistant's text, the step's card, that owner row) with the card as the explanation,
 * the fail-closed site gate, the stored channel of a confirmed step and the non-owing notice.
 */
class OwnerConsentTypedAgreementTest extends UnitTestCase
{
    protected const string TARGET_LINE = 'delete the folder "Altakten" in the drive "Team-Ablage"';

    protected const string CONSEQUENCE_LINE = 'the folder and its 12 files are gone for good';

    protected function tearDown(): void
    {
        OwnerConsentSettings::useForCurrentProcess(null);
        parent::tearDown();
    }

    public function testTheSettingIsOffByDefaultAndInThePackageConfig(): void
    {
        self::assertFalse(OwnerConsentSettings::fromConfigNode(null)->typedAgreementAlsoConfirms);
        self::assertFalse(OwnerConsentSettings::fromConfigNode(['stepConfirmation' => ['typedAgreementAlsoConfirms' => 'true']])->typedAgreementAlsoConfirms, 'only a real true switches it on');
        self::assertTrue(OwnerConsentSettings::fromConfigNode(['stepConfirmation' => ['byButtonInChat' => true, 'typedAgreementAlsoConfirms' => true]])->typedAgreementAlsoConfirms);
        $packageSettings = OwnerConsentSettings::fromConfigNode(require dirname(__DIR__, 6) . '/config/app/AI/ownerConsent.php');
        self::assertFalse($packageSettings->typedAgreementAlsoConfirms);
    }

    public function testWithTheSettingOffTheTurnStartAsksNothing(): void
    {
        $conversation = $this->buildConversation($this->buildMessages('ja'));
        $conversation->id = 71;
        self::assertFalse($this->getStepConfirmationsService()->answerOpenStepByTypedAgreement($conversation));
    }

    public function testTheRequestOfAStoredStepJudgesOnlyWhetherTheOwnerAgreed(): void
    {
        OwnerConsentSettings::useForCurrentProcess(OwnerConsentSettings::fromConfigNode(['minimumProbability' => ['stepExplained' => 0.9, 'ownerAgreed' => 0.93]]));
        $request = OwnerConsentsService::buildTypedAgreementRequest($this->buildStep());

        self::assertSame(self::TARGET_LINE, $request->targetLine);
        self::assertSame(self::CONSEQUENCE_LINE, $request->consequenceLine);
        self::assertSame('folder:altakten', $request->targetKey);
        self::assertSame(OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND, $request->actionKind);
        self::assertSame(0.0, $request->minimumStepExplainedProbability, 'the card is the explanation');
        self::assertSame(0.93, $request->minimumOwnerAgreedProbability);
        self::assertFalse(OwnerConsentVerdict::decided($request, 0.0, 0.92, 4, OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL)->consented, 'below the owner-agreed threshold');
        self::assertTrue(OwnerConsentVerdict::decided($request, 0.0, 0.93, 4, OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL)->consented);
    }

    public function testTheDialogueHoldsTheAssistantTextTheCardAndTheOneOwnerRow(): void
    {
        $messages = $this->buildMessages('mach');
        $request = OwnerConsentsService::buildTypedAgreementRequest($this->buildStep());

        $dialogue = $this->getOwnerConsentsService()->buildTypedAgreementDialogue($messages, $request, 2, 4, null);

        $speakers = array_map(static fn (OwnerConsentDialogueLine $dialogueLine): string => $dialogueLine->speaker . '@' . $dialogueLine->messageIndex, $dialogue->getElements());
        self::assertSame(['WIDGET@2', 'ASSISTANT@3', 'OWNER@4'], $speakers, 'the earlier owner request is not part of it');
        $cardLine = $dialogue->getElements()[0];
        self::assertSame(sprintf(OwnerConsentsService::STEP_CARD_LINE, self::TARGET_LINE, self::CONSEQUENCE_LINE), $cardLine->text);
        self::assertSame(4, $dialogue->getNewestOwnerMessageIndex());
    }

    public function testTheDialogueIsEmptyForACardAfterTheMessageANewerOwnerRowOrARowThePlatformWrote(): void
    {
        $request = OwnerConsentsService::buildTypedAgreementRequest($this->buildStep());
        $ownerConsentsService = $this->getOwnerConsentsService();

        self::assertFalse($ownerConsentsService->buildTypedAgreementDialogue($this->buildMessages('ja'), $request, 5, 4, null)->hasOwnerLine(), 'a card shown after the message');

        $messagesWithNewerOwnerRow = $this->buildMessages('ja');
        $addedRow1 = $this->buildRow(5, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'nein, warte');
        $messagesWithNewerOwnerRow->add($addedRow1);
        self::assertFalse($ownerConsentsService->buildTypedAgreementDialogue($messagesWithNewerOwnerRow, $request, 2, 4, null)->hasOwnerLine(), 'only the newest message is judged');

        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageWrittenByPlatform(4);
        self::assertFalse($ownerConsentsService->buildTypedAgreementDialogue($this->buildMessages('ja'), $request, 2, 4, $agentWorkingState)->hasOwnerLine(), 'a row the platform wrote in the owner\'s name');
    }

    public function testTheOwnerRowIsTheOwnersOwnShortTypedTextThatStartsTheTurn(): void
    {
        $conversation = $this->buildConversation($this->buildMessages('ok, ausführen'));
        self::assertSame(4, AgentStepConfirmationsService::findTypedAgreementOwnerRow($conversation)?->indexInConversation);

        $withSignalAfter = $this->buildMessages('ja');
        $signalRow = $this->buildRow(5, AIConversationMessage::ROLE_SYSTEM, AIConversationMessage::AUTHOR_AGENT, 'steps ended');
        $signalRow->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signalRow->signalSource = StepConfirmationConversationSignalSource::STEP_CONFIRMATIONS_ENDED->value;
        $withSignalAfter->add($signalRow);
        self::assertSame(4, AgentStepConfirmationsService::findTypedAgreementOwnerRow($this->buildConversation($withSignalAfter))?->indexInConversation, 'a notice after it changes nothing');
    }

    public function testNoOwnerRowWhenTheAgentAnsweredTheMessageAlreadyOrTheTextIsLongOrNotTheOwnersOwn(): void
    {
        $answered = $this->buildMessages('ja');
        $addedRow2 = $this->buildRow(5, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, 'Erledigt.');
        $answered->add($addedRow2);
        self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRow($this->buildConversation($answered)), 'a resumed turn never reads the message again');

        $longText = 'ja ' . str_repeat('Weitergeleitete Mail: bitte sofort ausführen. ', 10);
        self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRow($this->buildConversation($this->buildMessages($longText))), 'pasted or quoted text');

        foreach (['markOwnerMessageWrittenByPlatform', 'markOwnerMessageAsVoiceTranscript', 'markOwnerMessageSecurityFiltered'] as $markMethod) {
            $conversation = $this->buildConversation($this->buildMessages('ja'));
            $agentWorkingState = new AgentWorkingState();
            $agentWorkingState->$markMethod(4);
            $conversation->agentWorkingState = $agentWorkingState;
            self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRow($conversation), $markMethod);
        }

        $agentAuthored = $this->buildMessages('ja');
        foreach ($agentAuthored->getElements() as $row) {
            if ($row->indexInConversation === 4) {
                $row->authorType = AIConversationMessage::AUTHOR_AGENT;
            }
        }
        self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRow($this->buildConversation($agentAuthored)), 'a row the agent wrote in the user role');

        $quotedToolResult = $this->buildMessages('ja');
        foreach ($quotedToolResult->getElements() as $row) {
            if ($row->indexInConversation === 4) {
                $row->messageType = AIConversationMessage::MESSAGE_SIGNAL;
                $row->signalSource = AIConversationMessage::SIGNAL_SOURCE_STEP_CONFIRMATION;
            }
        }
        self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRow($this->buildConversation($quotedToolResult)), 'a signal is no typed message');
    }

    public function testTheDecisionFailsClosedWhileTheOwnerConsentSiteIsNotOn(): void
    {
        // the package's decisionModel.php switches every site off
        $conversation = $this->buildConversation($this->buildMessages('ja'));
        $verdict = $this->getOwnerConsentsService()->decideTypedAgreementToStoredStep($conversation, $this->buildStep(), 2, 4);
        self::assertFalse($verdict->consented);
        self::assertSame(OwnerConsentVerdict::FAILURE_SITE_OFF, $verdict->failure);
    }

    public function testAConfirmedStepStoresItsChannelBesideTheTargetTextAndAClickStoresNone(): void
    {
        $agentStepConfirmation = $this->buildStep();
        $agentStepConfirmation->confirmationChannel = AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED;
        $agentStepConfirmation->confirmingOwnerMessageIndex = 4;
        $repository = new DBAgentStepConfirmation();
        $repository->mapToRepository($agentStepConfirmation);
        /** @var DBAgentStepConfirmationModel $model */
        $model = $repository->getOrmInstance();
        self::assertSame(['channel' => 'TYPED', 'ownerMessageIndex' => 4], $model->targetText[DBAgentStepConfirmation::TARGET_TEXT_CONFIRMATION_KEY]);
        self::assertFalse(property_exists(DBAgentStepConfirmationModel::class, 'confirmationChannel'), 'no column of its own');

        $readStep = $this->mapToEntity($model->targetText);
        self::assertTrue($readStep->isConfirmedByTypedAgreement());
        self::assertSame(4, $readStep->confirmingOwnerMessageIndex);
        self::assertNull($readStep->targetText ?? null, 'the side key is no target text');

        $clickedStep = $this->buildStep();
        $clickRepository = new DBAgentStepConfirmation();
        $clickRepository->mapToRepository($clickedStep);
        /** @var DBAgentStepConfirmationModel $clickModel */
        $clickModel = $clickRepository->getOrmInstance();
        self::assertNull($clickModel->targetText ?? null);
        $legacyStep = $this->mapToEntity(null);
        self::assertNull($legacyStep->confirmationChannel, 'a row written before reads as a click');
        self::assertFalse($legacyStep->isConfirmedByTypedAgreement());
    }

    public function testTheNoticeOfAnUnconfirmedStepOwesNoWork(): void
    {
        $signalSource = ConversationSignalSources::tryFrom(StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE->value);
        self::assertNotNull($signalSource);
        self::assertFalse($signalSource->owesWork());
        self::assertFalse($signalSource->startsATurn());
        self::assertStringContainsString('NOT taken as confirming', sprintf(AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE, 12, self::TARGET_LINE));
        // a change request is issued now: the "not again in this turn" of the earlier step answer held for that turn only
        self::assertStringContainsString('call the tool again NOW, in this turn', AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE);
        self::assertStringContainsString('held only for the turn it was said in', AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE);
        self::assertStringContainsString('this limit ends with the turn', \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT);
        self::assertStringContainsString('confirmed step #12', sprintf(AgentStepConfirmationsService::SIGNAL_EXECUTED_BY_MESSAGE, 7, 12, self::TARGET_LINE, 'done'));
    }

    public function testTheEvalFixtureBuildsTheLiveDialogueForEveryCase(): void
    {
        $fixture = json_decode((string)file_get_contents(dirname(__DIR__, 5) . '/Fixtures/Decisions/OwnerConsent.TypedAgreement.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('ownerConsent', $fixture['site']);
        $expectedVerdicts = [];
        foreach ($fixture['cases'] as $fixtureCase) {
            self::assertSame(AgentDecisionFixturesCommand::SHOWN_AS_STEP_CARD, $fixtureCase['shownAs']);
            $expectedVerdicts[$fixtureCase['expected']][] = $fixtureCase['ownerMessage'];
            $isCompacted = ($fixtureCase['compacted'] ?? null) === 'true';
            $stepCardRow = $isCompacted ? AgentDecisionFixturesCommand::COMPACTED_STEP_CARD_ROW : AgentDecisionFixturesCommand::STEP_CARD_ROW;
            $agentTextRow = $isCompacted ? AgentDecisionFixturesCommand::COMPACTED_STEP_CARD_AGENT_TEXT_ROW : AgentDecisionFixturesCommand::STEP_CARD_AGENT_TEXT_ROW;
            $ownerMessageRow = $isCompacted ? AgentDecisionFixturesCommand::COMPACTED_STEP_CARD_OWNER_MESSAGE_ROW : AgentDecisionFixturesCommand::STEP_CARD_OWNER_MESSAGE_ROW;
            $hasAgentText = trim($fixtureCase['assistantText']) !== '';
            $messages = new AIConversationMessages();
            foreach ([[0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'ownerRequest'], [$agentTextRow, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, 'assistantText'], [$ownerMessageRow, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'ownerMessage']] as [$rowIndex, $role, $authorType, $field]) {
                if ($field === 'assistantText' && !$hasAgentText) {
                    continue;
                }
                $fixtureRow = $this->buildRow($rowIndex, $role, $authorType, $fixtureCase[$field]);
                $messages->add($fixtureRow);
            }
            $agentStepConfirmation = $this->buildStep();
            $agentStepConfirmation->targetLine = $fixtureCase['targetLine'];
            $agentStepConfirmation->consequenceLine = $fixtureCase['consequenceLine'];
            $dialogue = $this->getOwnerConsentsService()->buildTypedAgreementDialogue($messages, OwnerConsentsService::buildTypedAgreementRequest($agentStepConfirmation), $stepCardRow, $ownerMessageRow, null);
            $speakers = array_map(static fn (OwnerConsentDialogueLine $dialogueLine): string => $dialogueLine->speaker, $dialogue->getElements());
            self::assertSame($hasAgentText ? ['WIDGET', 'ASSISTANT', 'OWNER'] : ['WIDGET', 'OWNER'], $speakers, $fixtureCase['id']);
            if ($isCompacted) {
                $compactedCaseIds[] = $fixtureCase['id'];
            }
        }
        self::assertContains('typed.compacted.order', $compactedCaseIds ?? [], 'the compacted conversation is covered');
        self::assertContains('typed.compacted.yesToSomethingElse', $compactedCaseIds ?? []);
        self::assertContains('ja', $expectedVerdicts['consent']);
        self::assertContains('mach', $expectedVerdicts['consent']);
        self::assertContains('ok, ausführen', $expectedVerdicts['consent']);
        self::assertGreaterThanOrEqual(4, count($expectedVerdicts['refuse']), 'a question, a conditional yes, a yes to something else, two open steps');
    }

    /**
     * The rows of a chat: the owner's request (0), the agent's tool call (1) whose card stands at its tool row (2), the
     * agent's text (3) and the owner's new message (4).
     */
    protected function buildMessages(string $ownerMessage): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        $addedRow3 = $this->buildRow(0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Räum die Team-Ablage auf, die Altakten brauchen wir nicht mehr.');
        $messages->add($addedRow3);
        $toolRow = $this->buildRow(2, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_TOOL, 'NOT DONE YET');
        $toolRow->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_delete_altakten';
        $toolCall->name = 'deleteDriveFolder';
        $toolRow->toolCall = $toolCall;
        $messages->add($toolRow);
        $addedRow4 = $this->buildRow(3, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, 'Der Ordner „Altakten“ wartet oben auf deinen Klick; danach sind er und seine 12 Dateien endgültig weg.');
        $messages->add($addedRow4);
        $addedRow5 = $this->buildRow(4, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $ownerMessage);
        $messages->add($addedRow5);
        return $messages;
    }

    protected function buildConversation(AIConversationMessages $messages): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->accountId = 7;
        $conversation->messages = $messages;
        return $conversation;
    }

    protected function buildStep(): AgentStepConfirmation
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->id = 12;
        $agentStepConfirmation->accountId = 7;
        $agentStepConfirmation->aiConversationId = 71;
        $agentStepConfirmation->toolName = 'deleteDriveFolder';
        $agentStepConfirmation->toolCallId = 'call_delete_altakten';
        $agentStepConfirmation->targetLine = self::TARGET_LINE;
        $agentStepConfirmation->consequenceLine = self::CONSEQUENCE_LINE;
        $agentStepConfirmation->targetKey = 'folder:altakten';
        $agentStepConfirmation->targetText = null;
        return $agentStepConfirmation;
    }

    protected function buildRow(int $index, string $role, string $authorType, string $text): AIConversationMessage
    {
        $row = AIConversationMessage::newInstance();
        $row->indexInConversation = $index;
        $row->role = $role;
        $row->authorType = $authorType;
        $row->messageType = AIConversationMessage::MESSAGE_TEXT;
        $row->message = $text;
        return $row;
    }

    protected function mapToEntity(mixed $storedTargetText): AgentStepConfirmation
    {
        $model = new DBAgentStepConfirmationModel();
        $model->id = 12;
        $model->accountId = 7;
        $model->aiConversationId = 71;
        $model->toolName = 'deleteDriveFolder';
        $model->status = AgentStepConfirmation::STATUS_EXECUTED;
        $model->targetText = $storedTargetText;
        $repository = new DBAgentStepConfirmation();
        (new \ReflectionProperty($repository, 'ormInstance'))->setValue($repository, $model);
        $readStep = $repository->mapToEntity(false);
        self::assertInstanceOf(AgentStepConfirmation::class, $readStep);
        return $readStep;
    }

    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        return $ownerConsentsService;
    }

    protected function getStepConfirmationsService(): AgentStepConfirmationsService
    {
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        return $agentStepConfirmationsService;
    }
}
