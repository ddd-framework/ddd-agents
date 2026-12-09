<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatFile;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPostFile;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPostFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLink;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAdapterSettings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepApprovalSettings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepChatCard;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\UnauthorizedException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\RecordingDroppedInboundDispatchService;
use DDD\Tests\Agents\Support\Connections\SlackStepCardRecordingSlackAdapter;
use DDD\Tests\Agents\Support\Connections\SlackStepCardSignedDeliveryAdapter;
use DDD\Tests\Agents\Support\Connections\SlackStepCardRecordingStepConfirmationsService;
use DDD\Tests\Agents\Support\Connections\SlackStepCardTestCardsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The approval card of a stored step in the Slack thread of its conversation: the card names what happens and carries
 * a random token (never an id); a click and the owner's plain-text yes or no answer the SAME stored step through the
 * owner's port; a foreign, expired, closed or unknown click answers only the clicking person and changes nothing; a
 * text answer counts only for the owner's own conversation of the thread, exactly one open step with a card here, and
 * a whole message that is one of the configured words.
 */
class AgentConnectionSlackStepCardTest extends IntegrationTestCase
{
    protected const int OWNER_ACCOUNT_ID = 42;
    protected const int OTHER_ACCOUNT_ID = 77;
    protected const int CONVERSATION_ID = 900;
    protected const int OTHER_CONVERSATION_ID = 901;
    protected const int THREAD_ID = 501;
    protected const string CHANNEL_ID = 'C0CHANNEL';
    protected const string THREAD_TS = '1765000000.000001';
    protected const string OWNER_SLACK_USER = 'U0OWNER';
    protected const string OTHER_SLACK_USER = 'U0OTHER';

    protected SlackStepCardRecordingSlackAdapter $slackAdapter;
    protected SlackStepCardRecordingStepConfirmationsService $stepConfirmationsService;
    protected SlackStepCardTestCardsService $cardsService;

    protected function setUp(): void
    {
        $this->replaceService(AgentConnectionsService::class, new InMemoryAgentConnectionsService());
        $this->slackAdapter = new SlackStepCardRecordingSlackAdapter();
        $this->stepConfirmationsService = new SlackStepCardRecordingStepConfirmationsService();
        $this->cardsService = new SlackStepCardTestCardsService($this->slackAdapter, $this->stepConfirmationsService, AgentConnectionStepApprovalSettings::newInstance());
        $this->cardsService->threadsById[self::THREAD_ID] = $this->buildThread(self::THREAD_ID, self::OWNER_ACCOUNT_ID, self::CONVERSATION_ID);
    }

    // --- the card ---

    public function testTheCardNamesChannelThreadTextAndFilesAndItsButtonsCarryOnlyTheToken(): void
    {
        $agentStepConfirmation = $this->buildPostStep(593, ['channelId' => 'C0TARGET', 'threadId' => '1765000000.000009', 'text' => "Hier der Bericht <@U0ALL> & *mehr*\nZeile zwei", 'files' => ['drive/Berichte/Q4.pdf', 'images/901']]);
        $this->cardsService->addStep($agentStepConfirmation);

        $postedCards = $this->cardsService->postCardsOfOpenSteps($this->buildConversation(), $this->buildConnection(), $this->cardsService->threadsById[self::THREAD_ID], $this->slackAdapter);

        self::assertSame(1, $postedCards);
        $chatCard = $agentStepConfirmation->chatCard;
        self::assertInstanceOf(AgentStepChatCard::class, $chatCard);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $chatCard->token, 'a random token of 32 hex characters');
        self::assertSame(SlackStepCardRecordingSlackAdapter::CARD_TS, $chatCard->messageId);
        self::assertSame(AgentConnectionStepApprovalSettings::ACTION_POST, $chatCard->action);
        $postParameters = $this->slackAdapter->findParametersOfMethod('chat.postMessage')[0];
        self::assertSame(self::CHANNEL_ID, $postParameters['channel']);
        self::assertSame(self::THREAD_TS, $postParameters['thread_ts'], 'the card goes into the conversation\'s thread');
        $cardText = $postParameters['blocks'][0]['text']['text'];
        self::assertStringContainsString('*Post this?*', $cardText);
        self::assertStringContainsString('<#C0TARGET>', $cardText, 'the target channel as Slack shows it');
        self::assertStringContainsString('in the thread', $cardText);
        self::assertStringContainsString('>Hier der Bericht &lt;@U0ALL&gt; &amp; *mehr*', $cardText, 'the quoted text cannot mention anybody');
        self::assertStringContainsString('>Zeile zwei', $cardText);
        self::assertStringContainsString('`Q4.pdf`, `901`', $cardText);
        $buttonValues = array_column($postParameters['blocks'][1]['elements'], 'value');
        self::assertSame(['approval:' . $chatCard->token . ':APPROVE', 'approval:' . $chatCard->token . ':REJECT'], $buttonValues);
        foreach ($buttonValues as $buttonValue) {
            self::assertStringNotContainsString('593', $buttonValue, 'the button never carries the step id');
        }
        self::assertSame(['Post', 'Cancel'], array_column(array_column($postParameters['blocks'][1]['elements'], 'text'), 'text'));
        self::assertSame(AgentConnectionThreadMessage::MARKER_STEP_CARD, $this->cardsService->cardMessagesByMessageId[SlackStepCardRecordingSlackAdapter::CARD_TS]->marker);

        self::assertSame(0, $this->cardsService->postCardsOfOpenSteps($this->buildConversation(), $this->buildConnection(), $this->cardsService->threadsById[self::THREAD_ID], $this->slackAdapter), 'one card per step');
    }

    public function testTheCardNamesTheFilesAsTheToolResolvedThem(): void
    {
        $agentStepConfirmation = $this->buildPostStep(595, ['channelId' => 'C0TARGET', 'text' => 'Das Logo', 'files' => ['drive/23222']]);
        $chatPost = new AgentConnectionChatPost();
        $chatPost->channelId = 'C0TARGET';
        $chatPost->files = new AgentConnectionChatPostFiles();
        $chatPostFile = new AgentConnectionChatPostFile();
        $chatPostFile->reference = 'drive/23222';
        $chatPostFile->name = 'Huber-Group-Logo.png';
        $chatPostFile->sizeBytes = 2048;
        $chatPost->files->add($chatPostFile);
        $agentStepConfirmation->preview = AgentStepPreview::of(AgentStepPreview::KIND_CHAT_POST, $chatPost->buildStepPreviewData('#support'));
        self::assertSame(['Huber-Group-Logo.png'], AgentConnectionChatStepCardsService::findFileNamesOfStep($agentStepConfirmation, $agentStepConfirmation->getToolArguments()));
        $agentStepConfirmation->preview = null;
        self::assertSame(['23222'], AgentConnectionChatStepCardsService::findFileNamesOfStep($agentStepConfirmation, $agentStepConfirmation->getToolArguments()), 'a step stored before the preview names its references');
    }

    public function testTheButtonValueParsesBackToTheTokenAndTheOption(): void
    {
        $chatCard = new AgentStepChatCard();
        $chatCard->token = str_repeat('ab', 16);
        $chatCard->action = AgentConnectionStepApprovalSettings::ACTION_APPROVE;
        $chatButtons = AgentConnectionChatStepCardsService::buildCardButtons($chatCard, AgentConnectionStepApprovalSettings::newInstance());
        $inbounds = SlackAgentConnectionAdapter::parsePayload([
            'type' => 'block_actions', 'trigger_id' => 'T1', 'team' => ['id' => 'TEAM'], 'user' => ['id' => self::OWNER_SLACK_USER],
            'channel' => ['id' => self::CHANNEL_ID], 'container' => ['message_ts' => SlackStepCardRecordingSlackAdapter::CARD_TS],
            'message' => ['ts' => SlackStepCardRecordingSlackAdapter::CARD_TS, 'thread_ts' => self::THREAD_TS],
            'actions' => [['value' => $chatButtons->getElements()[1]->actionValue, 'action_ts' => '1']],
        ]);
        $inbound = $inbounds->getElements()[0];
        self::assertSame(AgentConnectionInbound::KIND_BUTTON, $inbound->kind);
        self::assertSame($chatCard->token, $inbound->approvalToken);
        self::assertSame(AgentConnectionChatStepCardsService::OPTION_CANCEL, $inbound->optionKey);
        self::assertSame('Approve', $chatButtons->getElements()[0]->label, 'a step that is no post reads "approve"');
    }

    public function testAnotherStepShowsItsLinesAndAListNamesEachStep(): void
    {
        $firstStep = $this->buildStep(10, 'renameFile', [], 'Rename Q4.pdf to Q4-final.pdf', 'The file keeps its place.');
        $secondStep = $this->buildStep(11, 'renameFile', [], 'Rename <b>.pdf', '');
        $bundleSteps = AgentStepConfirmations::newInstance();
        $bundleSteps->add($firstStep);
        $bundleSteps->add($secondStep);
        $cardText = AgentConnectionChatStepCardsService::buildCardMrkdwn($bundleSteps, AgentConnectionStepApprovalSettings::ACTION_APPROVE, AgentConnectionStepApprovalSettings::newInstance(), true);
        self::assertStringContainsString("*Approve this step?*\n2 steps\n1. Rename Q4.pdf to Q4-final.pdf\nThe file keeps its place.\n2. Rename &lt;b&gt;.pdf", $cardText);
        self::assertStringContainsString('_You can also answer yes or no here._', $cardText);
    }

    public function testTheHostWordingReplacesTheDefaults(): void
    {
        $adapterSettings = AgentConnectionAdapterSettings::fromConfiguration(['stepApproval' => [
            'postTitle' => 'Soll ich das posten?', 'postButton' => 'Posten', 'cancelButton' => 'Abbrechen',
            'approvedLine' => 'Freigegeben von %1$s (%2$s).', 'viaText' => 'Text', 'yesWords' => ['jawoll'], 'textAnswersEnabled' => false,
        ]]);
        $stepApprovalSettings = $adapterSettings->getStepApprovalSettings();
        self::assertSame('Soll ich das posten?', $stepApprovalSettings->getTitleOfAction(AgentConnectionStepApprovalSettings::ACTION_POST));
        self::assertSame('Abbrechen', $stepApprovalSettings->cancelButton);
        self::assertSame('Remove this?', $stepApprovalSettings->removeTitle, 'an unset text keeps the default');
        self::assertFalse($stepApprovalSettings->textAnswersEnabled);
        self::assertSame(AgentConnectionStepApprovalSettings::ANSWER_YES, $stepApprovalSettings->matchAnswer('Jawoll!'));
        self::assertNull($stepApprovalSettings->matchAnswer('yes'), 'the configured list replaces the default list');
        self::assertSame('Freigegeben von &lt;b&gt; (Text).', AgentConnectionChatStepCardsService::buildOutcomeMrkdwn(AgentStepConfirmation::STATUS_EXECUTED, '<b>', AgentConnectionThreadMessage::DECIDED_BY_TEXT, $stepApprovalSettings));
        self::assertSame('Freigegeben von <@U0OWNER> (Text).', AgentConnectionChatStepCardsService::buildOutcomeMrkdwn(AgentStepConfirmation::STATUS_EXECUTED, '<@U0OWNER>', AgentConnectionThreadMessage::DECIDED_BY_TEXT, $stepApprovalSettings));
    }

    public function testTheCardIsStoredBesideTheTargetLineKeyAndNeverReadWithoutAToken(): void
    {
        $chatCard = new AgentStepChatCard();
        $chatCard->agentConnectionId = 28;
        $chatCard->channelId = self::CHANNEL_ID;
        $chatCard->messageId = SlackStepCardRecordingSlackAdapter::CARD_TS;
        $chatCard->token = str_repeat('0f', 16);
        $storedTargetText = ['key' => 'some.text.key', DBAgentStepConfirmation::TARGET_TEXT_CHAT_CARD_KEY => $chatCard->toStoredValue()];
        self::assertSame(['key' => 'some.text.key'], DBAgentStepConfirmation::removePreviewFromStoredTargetText($storedTargetText), 'the card is no part of the target line');
        self::assertSame($chatCard->token, AgentStepChatCard::fromStoredValue($chatCard->toStoredValue())?->token);
        self::assertNull(AgentStepChatCard::fromStoredValue(['token' => '593', 'messageId' => 'x']), 'a value without a real token is no card');
        self::assertContains('chatCard', DBAgentStepConfirmation::SIDE_PROPERTY_NAMES);
    }

    // --- the click ---

    public function testTheOwnersClickRunsTheSameStoredStepAndTheCardShowsTheOutcome(): void
    {
        $agentStepConfirmation = $this->postCardOfStep(593);

        $outcome = $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($agentStepConfirmation->chatCard->token, 'APPROVE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID);

        self::assertStringContainsString('step #593 EXECUTED by button', (string)$outcome);
        self::assertSame([['action' => 'execute', 'aiConversationId' => self::CONVERSATION_ID, 'stepConfirmationId' => 593, 'contentHash' => 'hash-593', 'accountId' => self::OWNER_ACCOUNT_ID, 'resumes' => true, 'bundleHash' => null]], $this->stepConfirmationsService->answers);
        self::assertSame([self::CONVERSATION_ID], $this->cardsService->answerOwedConversationIds, 'the thread owes the resumed turn\'s answer');
        $updateParameters = $this->slackAdapter->findParametersOfMethod('chat.update')[0];
        self::assertSame('1765000000.000593', $updateParameters['ts'], 'the card itself is updated');
        self::assertCount(2, $updateParameters['blocks'], 'the buttons are gone');
        self::assertSame('context', $updateParameters['blocks'][1]['type']);
        self::assertSame('Approved by <@U0OWNER> (button).', $updateParameters['blocks'][1]['elements'][0]['text']);
        self::assertSame([], $this->slackAdapter->findParametersOfMethod('chat.postEphemeral'));
        self::assertSame(AgentConnectionThreadMessage::DECIDED_BY_BUTTON, $this->cardsService->answerMessages[0]->decidedBy);
        self::assertSame(AgentConnectionThreadMessage::MARKER_STEP_APPROVED, $this->cardsService->answerMessages[0]->marker);
    }

    public function testTheOwnersDirectMessageCardKeepsTheOneStepAboveItsOutcome(): void
    {
        $agentStepConfirmation = $this->buildStep(594, 'sendMail', ['connection' => 'Mein Postfach', 'to' => ['tester@example.com'], 'subject' => 'Rechte-Test', 'bodyText' => 'Hallo'], 'Send a mail', 'It reaches tester@example.com.');
        $chatCard = new AgentStepChatCard();
        $chatCard->agentConnectionId = 28;
        $chatCard->isDirectMessage = true;
        $chatCard->channelId = 'DTESTOWNER';
        $chatCard->threadId = null;
        $chatCard->messageId = '1765000000.000594';
        $chatCard->token = str_repeat('a', 32);
        $chatCard->action = AgentConnectionStepApprovalSettings::ACTION_APPROVE;
        $agentStepConfirmation->chatCard = $chatCard;
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_EXECUTED;
        $this->cardsService->addStep($agentStepConfirmation);

        $this->cardsService->updateCardToOutcome($this->buildConnection(), $agentStepConfirmation, '<@UTESTOWNER>', 'button');

        $updateParameters = $this->slackAdapter->findParametersOfMethod('chat.update')[0];
        self::assertSame('DTESTOWNER', $updateParameters['channel']);
        self::assertSame('Send this one mail?', $updateParameters['text'], 'the owner\'s card keeps its own title, not the generic one');
        $cardText = $updateParameters['blocks'][0]['text']['text'];
        self::assertStringContainsString('*To:* tester@example.com', $cardText);
        self::assertStringContainsString('*Subject:* Rechte-Test', $cardText);
        self::assertStringContainsString('>Hallo', $cardText);
        self::assertSame('context', $updateParameters['blocks'][1]['type'], 'the outcome replaces the buttons');
    }

    public function testCancelDiscardsTheStep(): void
    {
        $agentStepConfirmation = $this->postCardOfStep(594);
        $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($agentStepConfirmation->chatCard->token, 'REJECT', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID);
        self::assertSame('discard', $this->stepConfirmationsService->answers[0]['action']);
        self::assertSame('Cancelled by <@U0OWNER> (button).', $this->slackAdapter->findParametersOfMethod('chat.update')[0]['blocks'][1]['elements'][0]['text']);
        self::assertSame(AgentConnectionThreadMessage::MARKER_STEP_CANCELLED, $this->cardsService->answerMessages[0]->marker);
    }

    public function testAForeignExpiredOrClosedClickAnswersOnlyTheClickerAndChangesNothing(): void
    {
        $agentStepConfirmation = $this->postCardOfStep(593);
        $token = $agentStepConfirmation->chatCard->token;

        $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($token, 'APPROVE', self::OTHER_SLACK_USER), self::OTHER_ACCOUNT_ID);
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('-1 minute');
        $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($token, 'APPROVE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID);
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+1 hour');
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_EXECUTED;
        $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($token, 'APPROVE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID);

        $ephemeralLines = $this->slackAdapter->findParametersOfMethod('chat.postEphemeral');
        self::assertSame([self::OTHER_SLACK_USER, self::OWNER_SLACK_USER, self::OWNER_SLACK_USER], array_column($ephemeralLines, 'user'), 'only the clicking person sees the answer');
        self::assertSame('Only the person this conversation belongs to can answer this approval.', $ephemeralLines[0]['text']);
        self::assertSame('This approval has expired. Nothing was done.', $ephemeralLines[1]['text']);
        self::assertSame('This approval is already closed (EXECUTED). Nothing changed.', $ephemeralLines[2]['text']);
        self::assertSame([], $this->stepConfirmationsService->answers, 'the step was never answered');
        self::assertSame([], $this->slackAdapter->findParametersOfMethod('chat.update'), 'the card stays as it is');
        self::assertSame([], $this->cardsService->answerOwedConversationIds);
    }

    public function testAWrongTokenOrAnotherMessageFindsNoStep(): void
    {
        $agentStepConfirmation = $this->postCardOfStep(593);
        self::assertNull($this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick(str_repeat('ee', 16), 'APPROVE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID));
        $clickOnAnotherMessage = $this->buildClick($agentStepConfirmation->chatCard->token, 'APPROVE', self::OWNER_SLACK_USER);
        $clickOnAnotherMessage->messageId = '1765000000.999999';
        self::assertNull($this->cardsService->answerCardButton($this->buildConnection(), $clickOnAnotherMessage, self::OWNER_ACCOUNT_ID), 'the token counts only on its own card');
        self::assertSame([], $this->stepConfirmationsService->answers);
    }

    // --- the text answer ---

    public function testTheOwnersPlainYesInTheThreadRunsTheOneOpenStep(): void
    {
        $this->postCardOfStep(593);
        $outcome = $this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('Yes please!', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads());
        self::assertStringContainsString('step #593 EXECUTED by text', (string)$outcome);
        self::assertSame('execute', $this->stepConfirmationsService->answers[0]['action']);
        self::assertTrue($this->stepConfirmationsService->answers[0]['resumes'], 'the outcome resumes the waiting turn like the admin click');
        self::assertSame(AgentConnectionThreadMessage::DECIDED_BY_TEXT, $this->cardsService->answerMessages[0]->decidedBy);
        self::assertFalse($this->cardsService->answerMessages[0]->triggersTurn, 'the answer starts no turn of its own');
        self::assertSame('Approved by <@U0OWNER> (text).', $this->slackAdapter->findParametersOfMethod('chat.update')[0]['blocks'][1]['elements'][0]['text']);
    }

    public function testAYesPostedThroughAnAppWithTheOwnersUserTokenNeverApproves(): void
    {
        $this->postCardOfStep(593);
        $throughAppWithBotId = $this->buildMessage('yes', self::OWNER_SLACK_USER);
        $throughAppWithBotId->hasBotId = true;
        $throughAppWithBotId->authorAppId = 'A0OTHERAPP';
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $throughAppWithBotId, self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()), 'an automation with the owner\'s token is no click');
        $throughAppWithAppIdOnly = $this->buildMessage('yes', self::OWNER_SLACK_USER);
        $throughAppWithAppIdOnly->authorAppId = 'A0OTHERAPP';
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $throughAppWithAppIdOnly, self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()));
        self::assertSame([], $this->stepConfirmationsService->answers, 'the step stays open for the button');
        self::assertStringContainsString('EXECUTED by text', (string)$this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()), 'the owner\'s own yes still answers');
    }

    public function testThePlainNoCancels(): void
    {
        $this->postCardOfStep(593);
        $this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('Stop.', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads());
        self::assertSame('discard', $this->stepConfirmationsService->answers[0]['action']);
    }

    public function testOnlyAWholeConfiguredWordCounts(): void
    {
        $stepApprovalSettings = AgentConnectionStepApprovalSettings::newInstance();
        foreach (['yes' => 'YES', 'Yes!' => 'YES', 'YES  please.' => 'YES', 'ok' => 'YES', 'go ahead' => 'YES', 'no' => 'NO', 'Cancel' => 'NO', "don't post" => 'NO'] as $text => $answer) {
            self::assertSame($answer, $stepApprovalSettings->matchAnswer($text), $text);
        }
        foreach (['yes, but tomorrow', 'ok?', 'is that ok', 'yes and also delete the rest', '', 'yess', 'no yes', '*yes*', 'yes :+1:', "yes\u{200B}", "y\u{0435}s", 'ja', 'nein'] as $text) {
            self::assertNull($stepApprovalSettings->matchAnswer($text), $text);
        }
        $hostSettings = AgentConnectionStepApprovalSettings::fromConfiguration(['yesWords' => ['ja', 'ja, posten'], 'noWords' => ['nein']]);
        self::assertSame('YES', $hostSettings->matchAnswer('JA,posten.'), 'a host adds the words of its language');
        self::assertSame('NO', $hostSettings->matchAnswer('Nein!'));

        $this->postCardOfStep(593);
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes, but post it in #general', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()));
        self::assertSame([], $this->stepConfirmationsService->answers, 'a sentence is a normal message, never an answer');
    }

    public function testAYesOfAnotherPersonOrOutsideTheOwnersConversationIsANormalMessage(): void
    {
        $this->postCardOfStep(593);
        $runningThreads = $this->buildRunningThreads();
        $otherPersonsThread = $this->buildThread(502, self::OTHER_ACCOUNT_ID, self::OTHER_CONVERSATION_ID);
        $runningThreads->add($otherPersonsThread);

        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OTHER_SLACK_USER), self::OTHER_ACCOUNT_ID, $runningThreads), 'their own conversation has no open step');
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, AgentConnectionThreads::newInstance()), 'not in the thread of the owner\'s conversation');
        $endedThreads = $this->buildRunningThreads();
        $endedThreads->getElements()[0]->endedAt = new DateTime();
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $endedThreads), 'an ended conversation reads nothing');
        $messageWithFile = $this->buildMessage('yes', self::OWNER_SLACK_USER);
        $messageWithFile->files = new AgentConnectionChatFiles();
        $chatFile = new AgentConnectionChatFile();
        $messageWithFile->files->add($chatFile);
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $messageWithFile, self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()), 'a message with a file is content');
        $messageInAnotherChannel = $this->buildMessage('yes', self::OWNER_SLACK_USER);
        $messageInAnotherChannel->channelId = 'C0ELSEWHERE';
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $messageInAnotherChannel, self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()), 'the card is not in that channel');
        self::assertSame([], $this->stepConfirmationsService->answers);
        self::assertSame([], $this->slackAdapter->findParametersOfMethod('chat.postEphemeral'));
    }

    public function testAStepWithoutACardIsNeverAnsweredByText(): void
    {
        $this->cardsService->addStep($this->buildPostStep(593, ['channelId' => 'C0TARGET', 'text' => 'Hallo']));
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()), 'the owner never saw a card here');
        self::assertSame([], $this->stepConfirmationsService->answers);
    }

    public function testSeveralOpenStepsAskForTheButtons(): void
    {
        $this->postCardOfStep(593);
        $this->postCardOfStep(594);
        $outcome = $this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads());
        self::assertStringContainsString('2 open steps', (string)$outcome);
        self::assertSame([], $this->stepConfirmationsService->answers);
        $ephemeralLine = $this->slackAdapter->findParametersOfMethod('chat.postEphemeral')[0];
        self::assertSame(self::OWNER_SLACK_USER, $ephemeralLine['user']);
        self::assertSame('Several steps wait for your approval here. Please use the buttons on their cards.', $ephemeralLine['text']);
    }

    public function testTextAnswersCanBeSwitchedOff(): void
    {
        $this->cardsService->stepApprovalSettings = AgentConnectionStepApprovalSettings::fromConfiguration(['textAnswersEnabled' => false]);
        $this->postCardOfStep(593);
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()));
    }

    // --- delivery, replay, edits, escaping ---

    public function testAClickIsReadOnlyFromADeliverySignedWithTheSigningSecretInsideTheWindow(): void
    {
        putenv(SlackStepCardSignedDeliveryAdapter::SIGNING_SECRET_ENVIRONMENT_VARIABLE . '=step-card-signing-secret');
        try {
            $slackAdapter = new SlackStepCardSignedDeliveryAdapter();
            $rawBody = 'payload=' . rawurlencode((string)json_encode([
                'type' => 'block_actions', 'trigger_id' => 'T1', 'team' => ['id' => 'TEAM'], 'user' => ['id' => self::OWNER_SLACK_USER],
                'channel' => ['id' => self::CHANNEL_ID], 'container' => ['message_ts' => SlackStepCardRecordingSlackAdapter::CARD_TS],
                'actions' => [['value' => 'approval:' . str_repeat('ab', 16) . ':APPROVE', 'action_ts' => '1']],
            ]));
            $receivedAt = new DateTime();
            $timestamp = (string)$receivedAt->getTimestamp();
            $headers = ['content-type' => 'application/x-www-form-urlencoded', 'x-slack-request-timestamp' => $timestamp];
            $validSignature = 'v0=' . hash_hmac('sha256', 'v0:' . $timestamp . ':' . $rawBody, 'step-card-signing-secret');

            $inbounds = $slackAdapter->verifyAndParseDelivery($headers + ['x-slack-signature' => $validSignature], $rawBody, $receivedAt);
            self::assertSame(AgentConnectionInbound::KIND_BUTTON, $inbounds->getElements()[0]->kind, 'a signed click is read');

            $refusedDeliveries = [
                'a forged signature' => [$headers + ['x-slack-signature' => 'v0=' . hash_hmac('sha256', 'v0:' . $timestamp . ':' . $rawBody, 'another-secret')], $rawBody, $receivedAt],
                'no signature' => [$headers, $rawBody, $receivedAt],
                'a changed body' => [$headers + ['x-slack-signature' => $validSignature], str_replace('APPROVE', 'REJECT', $rawBody), $receivedAt],
                'a replayed old delivery' => [$headers + ['x-slack-signature' => $validSignature], $rawBody, (clone $receivedAt)->modify('+10 minutes')],
            ];
            foreach ($refusedDeliveries as $case => [$deliveryHeaders, $deliveryBody, $deliveryReceivedAt]) {
                try {
                    $slackAdapter->verifyAndParseDelivery($deliveryHeaders, $deliveryBody, $deliveryReceivedAt);
                    self::fail($case . ' must be refused before the payload is read');
                } catch (UnauthorizedException) {
                    self::addToAssertionCount(1);
                }
            }
        } finally {
            putenv(SlackStepCardSignedDeliveryAdapter::SIGNING_SECRET_ENVIRONMENT_VARIABLE);
        }
    }

    public function testAClickFromAnotherWorkspaceReachesNoConnection(): void
    {
        $dispatchService = new RecordingDroppedInboundDispatchService();
        $dispatchService->systemConnection = AgentConnection::newInstance();
        $dispatchService->systemConnection->externalAccountId = 'T0OWN';

        $dispatchService->dispatchInbounds(AgentConnection::PROVIDER_SLACK, SlackAgentConnectionAdapter::parsePayload([
            'type' => 'block_actions', 'trigger_id' => 'T1', 'team' => ['id' => 'T0FOREIGN'], 'user' => ['id' => self::OWNER_SLACK_USER],
            'channel' => ['id' => self::CHANNEL_ID], 'container' => ['message_ts' => SlackStepCardRecordingSlackAdapter::CARD_TS],
            'actions' => [['value' => 'approval:' . str_repeat('ab', 16) . ':APPROVE', 'action_ts' => '1']],
        ]));

        self::assertSame(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, $dispatchService->getDroppedInboundsOfLastDispatch()->first()?->reason, 'the workspace must be the connection\'s own');
    }

    public function testASecondClickOrAYesAfterTheClickRunsNothingAgain(): void
    {
        $agentStepConfirmation = $this->postCardOfStep(593);
        $token = $agentStepConfirmation->chatCard->token;

        $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($token, 'APPROVE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID);
        $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($token, 'APPROVE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID);
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()), 'no open step is left for the text');

        self::assertCount(1, $this->stepConfirmationsService->answers, 'exactly one run');
        self::assertSame('This approval is already closed (EXECUTED). Nothing changed.', $this->slackAdapter->findParametersOfMethod('chat.postEphemeral')[0]['text']);
        self::assertCount(1, $this->slackAdapter->findParametersOfMethod('chat.update'), 'the card is updated once');
    }

    public function testAClickThatLosesTheRaceToTheOtherAnswerIsRefusedToTheClickerOnly(): void
    {
        $agentStepConfirmation = $this->postCardOfStep(593);
        // the port already holds the step as answered (the text yes won the conditional update)
        $answeredMeanwhile = clone $agentStepConfirmation;
        $answeredMeanwhile->status = AgentStepConfirmation::STATUS_RUNNING;
        $this->stepConfirmationsService->stepsById[593] = $answeredMeanwhile;

        $outcome = $this->cardsService->answerCardButton($this->buildConnection(), $this->buildClick($agentStepConfirmation->chatCard->token, 'APPROVE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID);

        self::assertStringContainsString('answer refused', (string)$outcome);
        self::assertSame([], $this->stepConfirmationsService->answers);
        self::assertSame(self::OWNER_SLACK_USER, $this->slackAdapter->findParametersOfMethod('chat.postEphemeral')[0]['user']);
        self::assertSame([], $this->slackAdapter->findParametersOfMethod('chat.update'), 'the card is left to the answer that won');
    }

    public function testAnEditedMessageAndTheBotsOwnMessageAreNeverAnAnswer(): void
    {
        $basePayload = ['type' => 'event_callback', 'event_id' => 'Ev9', 'team_id' => 'T0OWN', 'authorizations' => [['is_bot' => true, 'user_id' => 'U0BOT']]];
        $editedYes = SlackAgentConnectionAdapter::parsePayload($basePayload + ['event' => [
            'type' => 'message', 'subtype' => 'message_changed', 'channel_type' => 'channel', 'channel' => self::CHANNEL_ID, 'ts' => '1765000200.000001',
            'message' => ['type' => 'message', 'user' => self::OWNER_SLACK_USER, 'text' => 'yes', 'ts' => '1765000100.000001', 'thread_ts' => self::THREAD_TS],
            'user' => self::OWNER_SLACK_USER, 'text' => 'yes',
        ]]);
        self::assertSame(AgentConnectionInbound::KIND_IGNORED, $editedYes->getElements()[0]->kind, 'a yes edited in later is never read');
        foreach ([['bot_id' => 'B0BOT', 'user' => 'U0BOT'], ['user' => 'U0BOT']] as $botAuthor) {
            $botYes = SlackAgentConnectionAdapter::parsePayload($basePayload + ['event' => [
                'type' => 'message', 'channel_type' => 'channel', 'channel' => self::CHANNEL_ID, 'ts' => '1765000100.000002', 'thread_ts' => self::THREAD_TS, 'text' => 'yes',
            ] + $botAuthor]);
            self::assertSame(AgentConnectionInbound::KIND_IGNORED, $botYes->getElements()[0]->kind, 'the bot never approves its own card');
        }
    }

    public function testAYesWrittenBeforeTheCardOrInAnotherThreadIsANormalMessage(): void
    {
        $this->postCardOfStep(593);
        $earlierYes = $this->buildMessage('yes', self::OWNER_SLACK_USER);
        $earlierYes->messageId = '1765000000.000100';
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $earlierYes, self::OWNER_ACCOUNT_ID, $this->buildRunningThreads()), 'it answered something else');

        $runningThreadsElsewhere = $this->buildRunningThreads();
        $runningThreadsElsewhere->getElements()[0]->externalThreadId = '1765000050.000001';
        self::assertNull($this->cardsService->answerStepByText($this->buildConnection(), $this->buildMessage('yes', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID, $runningThreadsElsewhere), 'the card is in another thread');
        self::assertSame([], $this->stepConfirmationsService->answers);

        self::assertTrue(AgentConnectionChatStepCardsService::isPostedAfter('1765000000.000101', '1765000000.000100'));
        self::assertTrue(AgentConnectionChatStepCardsService::isPostedAfter('1765000001.1', '1765000000.999999'));
        self::assertFalse(AgentConnectionChatStepCardsService::isPostedAfter('1765000000.000100', '1765000000.000100'));
        self::assertFalse(AgentConnectionChatStepCardsService::isPostedAfter('card', '1765000000.000100'), 'anything else fails closed');
    }

    public function testNamesAndTextOfTheStepCannotFormMentionsLinksOrHiddenCharactersOnTheCard(): void
    {
        $agentStepConfirmation = $this->buildPostStep(596, ['channelId' => '<!channel>', 'text' => "<!here> see <https://evil.example|the invoice> <@U0ALL>", 'files' => ["drive/Invoice\u{202E}fdp.exe"]]);
        $chatPost = new AgentConnectionChatPost();
        $chatPost->channelId = 'C0TARGET';
        $chatPost->files = new AgentConnectionChatPostFiles();
        $chatPostFile = new AgentConnectionChatPostFile();
        $chatPostFile->reference = 'drive/1';
        $chatPostFile->name = "<!channel> `<https://evil.example|cv>`.pdf";
        $chatPostFile->sizeBytes = 1;
        $chatPost->files->add($chatPostFile);
        $agentStepConfirmation->preview = AgentStepPreview::of(AgentStepPreview::KIND_CHAT_POST, $chatPost->buildStepPreviewData('#general'));
        $bundleSteps = AgentStepConfirmations::newInstance();
        $bundleSteps->add($agentStepConfirmation);

        $cardText = AgentConnectionChatStepCardsService::buildCardMrkdwn($bundleSteps, AgentConnectionStepApprovalSettings::ACTION_POST, AgentConnectionStepApprovalSettings::newInstance(), true);

        foreach (['<!', '<@', '<http', '<#'] as $markup) {
            self::assertStringNotContainsString($markup, $cardText, $markup . ' would be Slack markup');
        }
        self::assertStringContainsString('&lt;!channel&gt;', $cardText, 'a channel value that is no channel id is text');
        self::assertStringContainsString("`&lt;!channel&gt; '&lt;https://evil.example|cv&gt;'.pdf`", $cardText, 'a file name cannot leave its code span');

        $agentStepConfirmation->preview = null;
        $cardText = AgentConnectionChatStepCardsService::buildCardMrkdwn($bundleSteps, AgentConnectionStepApprovalSettings::ACTION_POST, AgentConnectionStepApprovalSettings::newInstance(), true);
        self::assertStringContainsString('`Invoice&lt;U+202E&gt;fdp.exe`', $cardText, 'a text-direction character is shown, never applied');
        self::assertStringNotContainsString("\u{202E}", $cardText);
    }

    public function testAnOutcomeNamesTheLinkedChatUserOrTheOwnerNeverAnAccountNumber(): void
    {
        /** @var InMemoryAgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        self::assertSame('the owner', $this->cardsService->buildPersonLabelOfAccountForTest($this->buildConnection(), self::OWNER_ACCOUNT_ID));
        $agentConnectionAccountLink = AgentConnectionAccountLink::newInstance();
        $agentConnectionAccountLink->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnectionAccountLink->externalUserId = self::OWNER_SLACK_USER;
        $agentConnectionsService->accountLinks->add($agentConnectionAccountLink);
        self::assertSame('<@U0OWNER>', $this->cardsService->buildPersonLabelOfAccountForTest($this->buildConnection(), self::OWNER_ACCOUNT_ID));
        self::assertSame('Approved by the owner (in the admin).', AgentConnectionChatStepCardsService::buildOutcomeMrkdwn(AgentStepConfirmation::STATUS_EXECUTED, 'the owner', AgentConnectionChatStepCardsService::VIA_ADMIN, AgentConnectionStepApprovalSettings::newInstance()));
    }

    public function testThePackageDefaultWordsAreEnglish(): void
    {
        $stepApprovalSettings = AgentConnectionStepApprovalSettings::newInstance();
        foreach (['ja', 'nein', 'passt', 'los', 'abbrechen'] as $hostWord) {
            self::assertNull($stepApprovalSettings->matchAnswer($hostWord), $hostWord . ' belongs to a host\'s configuration');
        }
    }

    // --- helpers ---

    protected function postCardOfStep(int $stepConfirmationId): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->buildPostStep($stepConfirmationId, ['channelId' => 'C0TARGET', 'text' => 'Hallo Team']);
        $this->cardsService->addStep($agentStepConfirmation);
        $this->cardsService->postCardsOfOpenSteps($this->buildConversation(), $this->buildConnection(), $this->cardsService->threadsById[self::THREAD_ID], $this->slackAdapter);
        // every card of the scripted adapter has the same ts: keep each step's card findable by its own message id
        $agentStepConfirmation->chatCard->messageId = '1765000000.000' . $stepConfirmationId;
        $cardMessage = $this->cardsService->cardMessagesByMessageId[SlackStepCardRecordingSlackAdapter::CARD_TS];
        unset($this->cardsService->cardMessagesByMessageId[SlackStepCardRecordingSlackAdapter::CARD_TS]);
        $cardMessage->externalMessageId = '1765000000.000' . $stepConfirmationId;
        $this->cardsService->cardMessagesByMessageId['1765000000.000' . $stepConfirmationId] = $cardMessage;
        $this->slackAdapter->recordedCalls = [];
        return $agentStepConfirmation;
    }

    /** @param array<string, mixed> $toolArguments */
    protected function buildPostStep(int $stepConfirmationId, array $toolArguments): AgentStepConfirmation
    {
        return $this->buildStep($stepConfirmationId, 'postChatMessage', $toolArguments, 'Post into #general', 'It reaches #general.');
    }

    /** @param array<string, mixed> $toolArguments */
    protected function buildStep(int $stepConfirmationId, string $toolName, array $toolArguments, string $targetLine, string $consequenceLine): AgentStepConfirmation
    {
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = $stepConfirmationId;
        $agentStepConfirmation->accountId = self::OWNER_ACCOUNT_ID;
        $agentStepConfirmation->aiConversationId = self::CONVERSATION_ID;
        $agentStepConfirmation->toolName = $toolName;
        $agentStepConfirmation->toolArgumentsJson = (string)json_encode($toolArguments);
        $agentStepConfirmation->contentHash = 'hash-' . $stepConfirmationId;
        $agentStepConfirmation->targetLine = $targetLine;
        $agentStepConfirmation->consequenceLine = $consequenceLine;
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_OPEN;
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+1 hour');
        $agentStepConfirmation->bundleKey = null;
        $agentStepConfirmation->bundleStepConfirmationId = null;
        return $agentStepConfirmation;
    }

    protected function buildClick(string $token, string $optionKey, string $externalUserId): AgentConnectionInbound
    {
        $inbound = new AgentConnectionInbound();
        $inbound->kind = AgentConnectionInbound::KIND_BUTTON;
        $inbound->channelId = self::CHANNEL_ID;
        $inbound->messageId = '1765000000.000593';
        foreach ($this->cardsService->stepsById as $agentStepConfirmation) {
            if (($agentStepConfirmation->chatCard ?? null)?->token === $token) {
                $inbound->messageId = $agentStepConfirmation->chatCard->messageId;
            }
        }
        $inbound->threadId = self::THREAD_TS;
        $inbound->externalUserId = $externalUserId;
        $inbound->approvalToken = $token;
        $inbound->optionKey = $optionKey;
        return $inbound;
    }

    protected function buildMessage(string $text, string $externalUserId): AgentConnectionInbound
    {
        $inbound = new AgentConnectionInbound();
        $inbound->kind = AgentConnectionInbound::KIND_MESSAGE;
        $inbound->channelId = self::CHANNEL_ID;
        $inbound->threadId = self::THREAD_TS;
        $inbound->isThreadReply = true;
        $inbound->messageId = '1765000100.000001';
        $inbound->externalUserId = $externalUserId;
        $inbound->text = $text;
        return $inbound;
    }

    protected function buildRunningThreads(): AgentConnectionThreads
    {
        $runningThreads = AgentConnectionThreads::newInstance();
        $ownerThread = $this->buildThread(self::THREAD_ID, self::OWNER_ACCOUNT_ID, self::CONVERSATION_ID);
        $runningThreads->add($ownerThread);
        return $runningThreads;
    }

    protected function buildThread(int $threadId, int $accountId, int $aiConversationId): AgentConnectionThread
    {
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = $threadId;
        $agentConnectionThread->agentConnectionId = 28;
        $agentConnectionThread->externalChannelId = self::CHANNEL_ID;
        $agentConnectionThread->externalThreadId = self::THREAD_TS;
        $agentConnectionThread->aiConversationId = $aiConversationId;
        $agentConnectionThread->openedByAccountId = $accountId;
        $agentConnectionThread->scope = AgentConnectionThread::SCOPE_THREAD;
        return $agentConnectionThread;
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->accountId = self::OWNER_ACCOUNT_ID;
        return $conversation;
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 28;
        $agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        return $agentConnection;
    }
}
