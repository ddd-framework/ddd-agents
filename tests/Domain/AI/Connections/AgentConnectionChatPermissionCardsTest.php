<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionExplanation;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionLimit;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionWayOut;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPermissionRefusalConversationWidget;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatPermissionCardsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetTestRows;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\PermissionCardsTestService;
use DDD\Tests\Agents\Support\Connections\SlackStepCardRecordingSlackAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The Slack side of a permission refusal: the card in the thread with its buttons, the owner-only offer
 * as an ephemeral message, a click of anyone but the owner on an owner-only button, the asker's "Ask <owner>" that
 * sends the release request as a direct message, the owner's direct message card of one mail, and the parse of a
 * `permission:` button value.
 */
class AgentConnectionChatPermissionCardsTest extends UnitTestCase
{
    use ConversationWidgetTestRows;

    protected const int OWNER_ACCOUNT_ID = 31;
    protected const int COLLEAGUE_ACCOUNT_ID = 32;
    protected const string OWNER_SLACK_USER = 'UTESTOWNER';
    protected const string COLLEAGUE_SLACK_USER = 'UTESTCOLLEAGUE';
    protected const string CHANNEL_ID = 'CTESTCHANNEL';
    protected const string THREAD_TS = '1764999999.000001';

    public function testTheRefusalCardShowsTheChainAndTheButtonsOfAColleague(): void
    {
        $permissionCardsService = $this->buildService();
        $refusalWidget = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: true, offersOwnerRequest: false);

        $blocks = $permissionCardsService->buildRefusalCardBlocks($refusalWidget);
        $blocksJson = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        self::assertSame('section', $blocks[0]['type']);
        self::assertStringContainsString('*"Anna (Google)" is not released for mail here (Admin team).*', $blocks[0]['text']['text']);
        self::assertStringContainsString('✓ Level of the connection: send with approval · enough', $blocks[0]['text']['text']);
        self::assertStringContainsString('✗ Release for Admin team: not released · stops', $blocks[0]['text']['text']);
        self::assertStringContainsString('From "Team mailbox" (team@example.com) I may do it here.', $blocks[0]['text']['text']);
        self::assertSame('context', $blocks[1]['type'], 'only the owner releases it');
        $actions = $blocks[2];
        self::assertSame('actions', $actions['type']);
        self::assertSame('Send from "Team mailbox"', $actions['elements'][0]['text']['text']);
        self::assertSame('permission:' . $refusalWidget->cardToken . ':AGENT', $actions['elements'][0]['value']);
        self::assertSame('primary', $actions['elements'][0]['style']);
        self::assertSame('Ask Anna', $actions['elements'][1]['text']['text']);
        self::assertSame('permission:' . $refusalWidget->cardToken . ':ASK_OWNER', $actions['elements'][1]['value']);
        self::assertSame('Why?', $actions['elements'][2]['text']['text']);
        self::assertSame('https://admin.example.com/connections?profile=12&capability=MAIL&place=space-7', $actions['elements'][2]['url']);
        self::assertArrayNotHasKey('value', $actions['elements'][2], 'a link button carries no value');
        self::assertStringNotContainsString('OWN_ONCE', (string)$blocksJson, 'the colleague never gets the owner\'s button');
    }

    public function testTheOwnersOwnRefusalWithoutAgentConnectionIsAnEphemeralOfferToTheOwnerOnly(): void
    {
        $permissionCardsService = $this->buildService();
        $permissionCardsService->linkedExternalUserIds = [self::OWNER_ACCOUNT_ID => self::OWNER_SLACK_USER];
        $refusalWidget = $this->buildRefusal(self::OWNER_ACCOUNT_ID, withAgentConnection: false, offersOwnerRequest: true)->asOwnerRequestOffer();
        $messages = self::buildMessages(self::buildOwnerTextRow(1, 'Send the offer'), self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'sendMail'));

        $postedCards = $permissionCardsService->postRefusalCardsOfMessages($messages, $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);

        self::assertSame(1, $postedCards);
        /** @var SlackStepCardRecordingSlackAdapter $slackAdapter */
        $slackAdapter = $permissionCardsService->slackAdapter;
        self::assertSame([], $slackAdapter->findParametersOfMethod('chat.postMessage'), 'nothing for everybody in the thread');
        $ephemeralCalls = $slackAdapter->findParametersOfMethod('chat.postEphemeral');
        self::assertCount(1, $ephemeralCalls);
        self::assertSame(self::OWNER_SLACK_USER, $ephemeralCalls[0]['user']);
        self::assertSame(self::THREAD_TS, $ephemeralCalls[0]['thread_ts']);
        $offerJson = (string)json_encode($ephemeralCalls[0]['blocks'], JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Shall I send it through your own account?', $offerJson);
        self::assertStringContainsString('permission:' . $refusalWidget->cardToken . ':OWN_ONCE', $offerJson);
        self::assertStringContainsString('Yes, through my account', $offerJson);

        self::assertSame(0, $permissionCardsService->postRefusalCardsOfMessages($messages, $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter), 'once per refusal');
    }

    public function testACalendarEntryRefusedToTheOwnerIsOfferedWithoutAnySendWording(): void
    {
        $permissionCardsService = $this->buildService();
        $permissionCardsService->linkedExternalUserIds = [self::OWNER_ACCOUNT_ID => self::OWNER_SLACK_USER];
        $refusalWidget = $this->buildRefusal(self::OWNER_ACCOUNT_ID, withAgentConnection: false, offersOwnerRequest: true, capability: 'CALENDAR', operation: 'CREATE')->asOwnerRequestOffer();
        $messages = self::buildMessages(self::buildOwnerTextRow(1, 'Put the meeting into my calendar'), self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'createCalendarEvent'));

        $permissionCardsService->postRefusalCardsOfMessages($messages, $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);

        self::assertFalse($refusalWidget->isSendStep());
        /** @var SlackStepCardRecordingSlackAdapter $slackAdapter */
        $slackAdapter = $permissionCardsService->slackAdapter;
        $ephemeralCalls = $slackAdapter->findParametersOfMethod('chat.postEphemeral');
        $offerJson = (string)json_encode($ephemeralCalls[0]['blocks'], JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Shall I do it through your own account?', $offerJson);
        self::assertStringContainsString('Shall I do it through your own account?', (string)$ephemeralCalls[0]['text']);
        $ownAccountOnceMessage = $permissionCardsService->buildOwnAccountOnceMessage($refusalWidget);
        self::assertSame('Yes, do it through my own account (connection 12), only this once.', $ownAccountOnceMessage);
        foreach ([$offerJson, (string)$ephemeralCalls[0]['text'], $ownAccountOnceMessage] as $calendarText) {
            self::assertDoesNotMatchRegularExpression('/\bsen[dt]\b/i', $calendarText, 'a calendar entry is never "sent"');
        }
    }

    public function testACalendarEntryRefusedToAColleagueNamesTheAgentConnectionWithoutSendWording(): void
    {
        $permissionCardsService = $this->buildService();
        $permissionCardsService->linkedExternalUserIds = [self::OWNER_ACCOUNT_ID => self::OWNER_SLACK_USER];
        $refusalWidget = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: true, offersOwnerRequest: false, capability: 'CALENDAR', operation: 'CREATE');
        $permissionCardsService->refusalWidget = $refusalWidget;

        $cardBlocks = $permissionCardsService->buildRefusalCardBlocks($refusalWidget);
        $releaseRequestBlocks = $permissionCardsService->buildReleaseRequestBlocks($refusalWidget, 'Ben', self::CHANNEL_ID);
        $permissionCardsService->postRefusalCardsOfMessages(self::buildMessages(self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'createCalendarEvent')), $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);
        $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'AGENT', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);

        self::assertSame('Do it with "Team mailbox"', $cardBlocks[2]['elements'][0]['text']['text']);
        self::assertSame([['accountId' => self::COLLEAGUE_ACCOUNT_ID, 'text' => 'Do it with "Team mailbox" (connection 40).']], $permissionCardsService->startedTurns);
        $releaseRequestJson = (string)json_encode($releaseRequestBlocks, JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Ask me yourself in the channel to do it with your account.', $releaseRequestJson);
        foreach ([(string)json_encode($cardBlocks, JSON_UNESCAPED_UNICODE), $releaseRequestJson, $permissionCardsService->startedTurns[0]['text']] as $calendarText) {
            self::assertDoesNotMatchRegularExpression('/\bsen[dt]\b/i', $calendarText, 'a calendar entry is never "sent"');
        }
    }

    public function testAMailSendKeepsItsSendOffers(): void
    {
        $permissionCardsService = $this->buildService();
        $ownerRefusal = $this->buildRefusal(self::OWNER_ACCOUNT_ID, withAgentConnection: false, offersOwnerRequest: true);
        $colleagueRefusal = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: true, offersOwnerRequest: false);

        self::assertTrue($ownerRefusal->isSendStep());
        self::assertStringStartsWith('Shall I send it through your own account?', $permissionCardsService->buildOwnerRequestOfferText($ownerRefusal));
        self::assertSame('Yes, send it through my own account (connection 12), only this once.', $permissionCardsService->buildOwnAccountOnceMessage($ownerRefusal));
        self::assertSame('Send it from "Team mailbox" (connection 40).', $permissionCardsService->buildUseAgentConnectionMessage($colleagueRefusal));
        self::assertSame('Send from "Team mailbox"', $permissionCardsService->buildUseAgentConnectionButtonLabel($colleagueRefusal, 'Team mailbox'));
        self::assertStringContainsString('Ask me yourself in the channel to send it with your account.', (string)json_encode($permissionCardsService->buildReleaseRequestBlocks($colleagueRefusal, 'Ben', self::CHANNEL_ID), JSON_UNESCAPED_UNICODE));
    }

    public function testAColleaguesRefusalGetsNoOfferToTheOwner(): void
    {
        $permissionCardsService = $this->buildService();
        $permissionCardsService->linkedExternalUserIds = [self::OWNER_ACCOUNT_ID => self::OWNER_SLACK_USER, self::COLLEAGUE_ACCOUNT_ID => self::COLLEAGUE_SLACK_USER];
        $refusalWidget = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: false, offersOwnerRequest: true);
        self::assertFalse($refusalWidget->offersOwnerRequest, 'the offer is the owner\'s alone, decided when the refusal is built');
        $messages = self::buildMessages(self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'sendMail'));

        $permissionCardsService->postRefusalCardsOfMessages($messages, $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);

        /** @var SlackStepCardRecordingSlackAdapter $slackAdapter */
        $slackAdapter = $permissionCardsService->slackAdapter;
        self::assertSame([], $slackAdapter->findParametersOfMethod('chat.postEphemeral'));
        self::assertCount(1, $slackAdapter->findParametersOfMethod('chat.postMessage'), 'the card in the thread');
    }

    public function testAClickOfAnyoneButTheOwnerOnAnOwnerOnlyButtonIsRefusedToThemAlone(): void
    {
        $permissionCardsService = $this->buildService();
        $refusalWidget = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: true, offersOwnerRequest: false);
        $permissionCardsService->refusalWidget = $refusalWidget;
        $permissionCardsService->postRefusalCardsOfMessages(self::buildMessages(self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'sendMail')), $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);

        $outcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'RELEASE', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);

        self::assertSame('permission card: RELEASE refused (not the owner, account 32)', $outcome);
        /** @var SlackStepCardRecordingSlackAdapter $slackAdapter */
        $slackAdapter = $permissionCardsService->slackAdapter;
        $ephemeralCalls = $slackAdapter->findParametersOfMethod('chat.postEphemeral');
        self::assertCount(1, $ephemeralCalls);
        self::assertSame(self::COLLEAGUE_SLACK_USER, $ephemeralCalls[0]['user']);
        self::assertSame('Only Anna can do that.', $ephemeralCalls[0]['text']);
        self::assertSame([], $permissionCardsService->signals, 'nothing changed');

        $ownOnceOutcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'OWN_ONCE', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);
        self::assertStringContainsString('refused (not the owner', (string)$ownOnceOutcome);
        self::assertSame([], $permissionCardsService->startedTurns);

        self::assertNull($permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick(str_repeat('0', 32), 'RELEASE', self::OWNER_SLACK_USER), self::OWNER_ACCOUNT_ID), 'another token names no card');
    }

    public function testTheAskerSendsFromTheAgentConnectionAndOthersMayNot(): void
    {
        $permissionCardsService = $this->buildService();
        $refusalWidget = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: true, offersOwnerRequest: false);
        $permissionCardsService->refusalWidget = $refusalWidget;
        $permissionCardsService->postRefusalCardsOfMessages(self::buildMessages(self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'sendMail')), $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);

        $strangerOutcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'AGENT', 'UTESTSTRANGER'), 99);
        self::assertSame('permission card: AGENT refused (not the asker, account 99)', $strangerOutcome);

        $askerOutcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'AGENT', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);
        self::assertSame('permission card: turn with the agent\'s connection 40', $askerOutcome);
        self::assertSame([['accountId' => self::COLLEAGUE_ACCOUNT_ID, 'text' => 'Send it from "Team mailbox" (connection 40).']], $permissionCardsService->startedTurns);
    }

    public function testACardAnswersOneClickAndAnOldCardNone(): void
    {
        $permissionCardsService = $this->buildService();
        $refusalWidget = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: true, offersOwnerRequest: false);
        $permissionCardsService->refusalWidget = $refusalWidget;
        $permissionCardsService->postRefusalCardsOfMessages(self::buildMessages(self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'sendMail')), $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);

        $strangerOutcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'AGENT', 'UTESTSTRANGER'), 99);
        self::assertStringContainsString('not the asker', (string)$strangerOutcome);
        self::assertSame(AgentConnectionThreadMessage::MARKER_PERMISSION_CARD, $permissionCardsService->cardMessages[0]->marker, 'a refused click does not use up the card');

        $firstOutcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'AGENT', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);
        self::assertSame('permission card: turn with the agent\'s connection 40', $firstOutcome);
        $secondOutcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'AGENT', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);
        self::assertSame('permission card: AGENT refused (answered already)', $secondOutcome);
        self::assertCount(1, $permissionCardsService->startedTurns, 'one turn, not two');

        $oldCardsService = $this->buildService();
        $oldCardsService->refusalWidget = $refusalWidget;
        $oldCardsService->postRefusalCardsOfMessages(self::buildMessages(self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'sendMail')), $this->buildChatConnection(), $oldCardsService->agentConnectionThread, $oldCardsService->slackAdapter);
        $oldCardsService->cardMessages[0]->postedAt = (new \DDD\Infrastructure\Base\DateTime\DateTime())->modify('-8 days');
        $oldOutcome = $oldCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'AGENT', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);
        self::assertSame('permission card: AGENT refused (card expired)', $oldOutcome);
        self::assertSame([], $oldCardsService->startedTurns);
    }

    public function testAskOwnerSendsTheReleaseRequestAsADirectMessageAndTellsTheThread(): void
    {
        $permissionCardsService = $this->buildService();
        $permissionCardsService->linkedExternalUserIds = [self::OWNER_ACCOUNT_ID => self::OWNER_SLACK_USER];
        $refusalWidget = $this->buildRefusal(self::COLLEAGUE_ACCOUNT_ID, withAgentConnection: true, offersOwnerRequest: false);
        $permissionCardsService->refusalWidget = $refusalWidget;
        $permissionCardsService->postRefusalCardsOfMessages(self::buildMessages(self::buildToolRow(2, $refusalWidget->buildWidgetBlock(), 'sendMail')), $this->buildChatConnection(), $permissionCardsService->agentConnectionThread, $permissionCardsService->slackAdapter);

        $outcome = $permissionCardsService->answerPermissionButton($this->buildChatConnection(), $this->buildClick($refusalWidget->cardToken, 'ASK_OWNER', self::COLLEAGUE_SLACK_USER), self::COLLEAGUE_ACCOUNT_ID);

        self::assertSame('permission card: release request sent to the owner', $outcome);
        /** @var SlackStepCardRecordingSlackAdapter $slackAdapter */
        $slackAdapter = $permissionCardsService->slackAdapter;
        $posts = $slackAdapter->findParametersOfMethod('chat.postMessage');
        self::assertSame(self::OWNER_SLACK_USER, $posts[1]['channel'], 'the request goes to the owner as a direct message');
        self::assertArrayNotHasKey('thread_ts', $posts[1]);
        $requestJson = (string)json_encode($posts[1]['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('Release mail for Admin team?', $requestJson);
        self::assertStringContainsString('*Before:* not released', $requestJson);
        self::assertStringContainsString('*After:* send with approval', $requestJson);
        self::assertStringContainsString('*Who approves:*', $requestJson);
        self::assertStringContainsString('<#' . self::CHANNEL_ID . '>', $requestJson);
        self::assertStringContainsString('permission:' . $refusalWidget->cardToken . ':RELEASE', $requestJson);
        self::assertStringContainsString('permission:' . $refusalWidget->cardToken . ':NO', $requestJson);
        self::assertStringContainsString('"text":"Choose a level"', $requestJson);
        self::assertStringContainsString('I asked Anna. As soon as they answer, I will report back here.', (string)json_encode($posts[2]['blocks'], JSON_UNESCAPED_UNICODE));
        self::assertSame(self::THREAD_TS, $posts[2]['thread_ts']);
        self::assertCount(2, $permissionCardsService->cardMessages, 'the direct message is a card row of the same refusal');
        self::assertSame(2, $permissionCardsService->cardMessages[1]->conversationMessageIndex);
    }

    public function testTheOwnersDirectMessageCardNamesTheOneMailInFull(): void
    {
        $permissionCardsService = $this->buildService();
        $mailConnection = AgentConnection::newInstance();
        $mailConnection->id = 12;
        $mailConnection->displayName = 'Anna (Google)';
        $mailConnection->externalAddress = 'anna@example.com';
        $permissionCardsService->inMemoryAgentConnectionsService->connectionsById[12] = $mailConnection;
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->toolName = 'sendMail';
        $agentStepConfirmation->toolArgumentsJson = (string)json_encode([
            'connection' => '12', 'to' => ['a.huber@example.com'], 'subject' => 'Offer <Q1>', 'bodyText' => "Hello Mrs Huber,\nhere is the offer.",
        ]);

        $cardMrkdwn = $permissionCardsService->buildOwnerRequestCardMrkdwn($agentStepConfirmation, self::CHANNEL_ID);
        $cardButtons = $permissionCardsService->buildOwnerRequestCardButtons(str_repeat('ab', 16), AgentConnectionChatStepCardsService::OPTION_APPROVE, AgentConnectionChatStepCardsService::OPTION_CANCEL, 'https://admin.example.com/connections?profile=12');

        self::assertStringContainsString('You asked me in <#' . self::CHANNEL_ID . '> to do this with your own account.', $cardMrkdwn);
        self::assertStringContainsString('*Send this one mail?*', $cardMrkdwn);
        self::assertStringContainsString('*From:* anna@example.com', $cardMrkdwn);
        self::assertStringContainsString('*To:* a.huber@example.com', $cardMrkdwn);
        self::assertStringContainsString('*Subject:* Offer &lt;Q1&gt;', $cardMrkdwn);
        self::assertStringContainsString(">Hello Mrs Huber,\n>here is the offer.", $cardMrkdwn);
        self::assertStringContainsString('_Only this one. No release for the channel, and I read nothing in your account._', $cardMrkdwn);
        self::assertSame('Send this one mail?', $permissionCardsService->buildOwnerRequestCardTitle($agentStepConfirmation));
        $buttonLabels = [];
        foreach ($cardButtons->getElements() as $chatButton) {
            $buttonLabels[] = $chatButton->label;
        }
        self::assertSame(['Send', 'View in the admin', 'No'], $buttonLabels);
        self::assertSame('approval:' . str_repeat('ab', 16) . ':' . AgentConnectionChatStepCardsService::OPTION_APPROVE, $cardButtons->getElements()[0]->actionValue);
        self::assertSame('https://admin.example.com/connections?profile=12', $cardButtons->getElements()[1]->url);
        $blocks = SlackAgentConnectionAdapter::buildStepCardBlocks($cardMrkdwn, $cardButtons, null);
        self::assertArrayHasKey('url', $blocks[1]['elements'][1]);
        self::assertCount(2, $permissionCardsService->buildOwnerRequestCardButtons('cd', 'APPROVE', 'CANCEL', '/admin/connections')->getElements(), 'a relative link gets no button');
    }

    public function testAPermissionButtonValueParsesWithItsPrefixAndALinkButtonIsHandled(): void
    {
        $token = str_repeat('cd', 16);
        $inbounds = SlackAgentConnectionAdapter::parsePayload([
            'type' => 'block_actions', 'trigger_id' => 'T1', 'team' => ['id' => 'TEAM'], 'user' => ['id' => self::OWNER_SLACK_USER],
            'channel' => ['id' => self::CHANNEL_ID], 'container' => ['message_ts' => SlackStepCardRecordingSlackAdapter::CARD_TS],
            'message' => ['ts' => SlackStepCardRecordingSlackAdapter::CARD_TS, 'thread_ts' => self::THREAD_TS],
            'actions' => [['value' => 'permission:' . $token . ':OWN_ONCE', 'action_ts' => '1']],
        ]);
        $inbound = $inbounds->getElements()[0];
        self::assertSame(AgentConnectionInbound::KIND_BUTTON, $inbound->kind);
        self::assertSame($token, $inbound->approvalToken);
        self::assertSame(SlackAgentConnectionAdapter::PERMISSION_OPTION_PREFIX . AgentConnectionChatPermissionCardsService::OPTION_OWN_ACCOUNT_ONCE, $inbound->optionKey);

        $linkInbounds = SlackAgentConnectionAdapter::parsePayload([
            'type' => 'block_actions', 'trigger_id' => 'T2', 'team' => ['id' => 'TEAM'], 'user' => ['id' => self::OWNER_SLACK_USER],
            'actions' => [['url' => 'https://admin.example.com/connections', 'action_ts' => '2']],
        ]);
        self::assertSame(0, $linkInbounds->count(), 'a link button\'s click is neither an answer nor an unhandled payload');
    }

    protected function buildService(): PermissionCardsTestService
    {
        $permissionCardsService = new PermissionCardsTestService(new SlackStepCardRecordingSlackAdapter(), new InMemoryAgentConnectionsService());
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = 501;
        $agentConnectionThread->agentConnectionId = 90;
        $agentConnectionThread->aiConversationId = 701;
        $agentConnectionThread->externalChannelId = self::CHANNEL_ID;
        $agentConnectionThread->externalThreadId = self::THREAD_TS;
        $agentConnectionThread->agentSpaceId = 7;
        $permissionCardsService->agentConnectionThread = $agentConnectionThread;
        return $permissionCardsService;
    }

    protected function buildChatConnection(): AgentConnection
    {
        $chatConnection = AgentConnection::newInstance();
        $chatConnection->id = 90;
        $chatConnection->provider = AgentConnection::PROVIDER_SLACK;
        return $chatConnection;
    }

    protected function buildRefusal(int $askerAccountId, bool $withAgentConnection, bool $offersOwnerRequest, string $capability = 'MAIL', string $operation = 'SEND'): ConnectionPermissionRefusalConversationWidget
    {
        $mailConnection = AgentConnection::newInstance();
        $mailConnection->id = 12;
        $mailConnection->displayName = 'Anna (Google)';
        $mailConnection->provider = 'GOOGLE';
        $mailConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $mailConnection->accountId = self::OWNER_ACCOUNT_ID;
        $explanation = new AgentConnectionPermissionExplanation();
        $explanation->agentConnectionId = 12;
        $explanation->connectionLabel = 'Anna (Google)';
        $explanation->capability = $capability;
        $explanation->placeKey = 'space-7';
        $explanation->agentSpaceId = 7;
        $explanation->placeLabel = 'Admin team';
        $explanation->neededLevel = 'SEND_WITH_APPROVAL';
        $explanation->effectiveLevel = 'OFF';
        $explanation->stoppingLimitKind = AgentConnectionPermissionLimit::KIND_RELEASE;
        foreach ([[AgentConnectionPermissionLimit::KIND_CONNECTION_LEVEL, 'SEND_WITH_APPROVAL', true], [AgentConnectionPermissionLimit::KIND_RELEASE, 'OFF', false], [AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING, 'SEND_BY_RULE', true]] as [$kind, $level, $isEnough]) {
            $permissionLimit = new AgentConnectionPermissionLimit();
            $permissionLimit->kind = $kind;
            $permissionLimit->level = $level;
            $permissionLimit->isEnough = $isEnough;
            $explanation->limits->add($permissionLimit);
        }
        if ($withAgentConnection) {
            $agentWayOut = new AgentConnectionPermissionWayOut();
            $agentWayOut->kind = AgentConnectionPermissionWayOut::KIND_USE_AGENT_CONNECTION;
            $agentWayOut->agentConnectionId = 40;
            $agentWayOut->connectionLabel = 'Team mailbox';
            $agentWayOut->connectionAddress = 'team@example.com';
            $explanation->waysOut->add($agentWayOut);
        }
        $releaseWayOut = new AgentConnectionPermissionWayOut();
        $releaseWayOut->kind = AgentConnectionPermissionWayOut::KIND_ASK_OWNER;
        $releaseWayOut->level = 'SEND_WITH_APPROVAL';
        $explanation->waysOut->add($releaseWayOut);
        return ConnectionPermissionRefusalConversationWidget::fromExplanation(
            $explanation,
            $mailConnection,
            $operation,
            $askerAccountId,
            $offersOwnerRequest,
            'Anna',
            'https://admin.example.com/connections?profile=12&capability=MAIL&place=space-7'
        );
    }

    protected function buildClick(string $token, string $optionKey, string $externalUserId): AgentConnectionInbound
    {
        $inbound = new AgentConnectionInbound();
        $inbound->kind = AgentConnectionInbound::KIND_BUTTON;
        $inbound->channelId = self::CHANNEL_ID;
        $inbound->messageId = SlackStepCardRecordingSlackAdapter::CARD_TS;
        $inbound->threadId = self::THREAD_TS;
        $inbound->externalUserId = $externalUserId;
        $inbound->approvalToken = $token;
        $inbound->optionKey = SlackAgentConnectionAdapter::PERMISSION_OPTION_PREFIX . $optionKey;
        return $inbound;
    }
}
