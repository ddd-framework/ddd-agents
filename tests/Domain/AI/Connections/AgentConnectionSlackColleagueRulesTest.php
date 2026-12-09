<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPostFile;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPostFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatUpload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatUploads;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatAddressedVerdict;
use DDD\Domain\AI\Entities\Models\CustomerSelection\AgentCustomerSelectableModel;
use DDD\Domain\AI\Entities\Models\CustomerSelection\AgentCustomerSelectableModels;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentChatAddressedDecision;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentDecisions;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatAddressedService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatPostFilesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\Connections\ScriptedSlackAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The rules of the Slack colleague mode that need no database: what the adapter reads of a delivery (messages,
 * mentions, replies to the agent, files, ignored events), the channel's behaviours and cooldown, the classifier's
 * thresholds, its fallback and the stand-down after a correction, Markdown as Slack mrkdwn, the model switch's short
 * forms, the conversation's own chat connection, and the file upload (only Slack's upload host, escaped names).
 */
class AgentConnectionSlackColleagueRulesTest extends UnitTestCase
{
    protected const string BOT = 'UBOT1';
    protected const string HUMAN = 'U02HUMAN1';
    protected const string CHANNEL = 'C0CHANNEL';
    protected const string AGENT_NAME = 'Ada';

    // --- the adapter: what a delivery is ---

    public function testEveryHumanChannelMessageIsDeliveredAndAMentionSharesTheDeliveryKeyOfItsAppMention(): void
    {
        $plainMessage = $this->parse(['type' => 'message', 'channel_type' => 'channel', 'user' => self::HUMAN, 'channel' => self::CHANNEL, 'ts' => '10.1', 'text' => 'Wer hat die Zahlen?']);
        self::assertSame(AgentConnectionInbound::KIND_MESSAGE, $plainMessage->kind);
        self::assertFalse($plainMessage->isAddressedByItself());
        self::assertNull($plainMessage->findExternalThreadKey());
        self::assertSame(self::BOT, $plainMessage->agentUserId);

        $message = $this->parse(['type' => 'message', 'channel_type' => 'channel', 'user' => self::HUMAN, 'channel' => self::CHANNEL, 'ts' => '11.1', 'text' => '<@' . self::BOT . '> wie viele?'], 'EvA');
        $appMention = $this->parse(['type' => 'app_mention', 'user' => self::HUMAN, 'channel' => self::CHANNEL, 'ts' => '11.1', 'text' => '<@' . self::BOT . '> wie viele?'], 'EvB');
        self::assertSame(AgentConnectionInbound::KIND_MENTION, $message->kind);
        self::assertSame('wie viele?', $message->text, 'the mention of the bot is no content');
        self::assertSame($message->providerEventId, $appMention->providerEventId, 'one message is handled once');
    }

    public function testAThreadReplyToAPostOfTheAgentAddressesIt(): void
    {
        $reply = $this->parse(['type' => 'message', 'channel_type' => 'channel', 'user' => self::HUMAN, 'channel' => self::CHANNEL, 'ts' => '12.2', 'thread_ts' => '12.1', 'parent_user_id' => self::BOT, 'text' => 'und für März?']);
        self::assertTrue($reply->isThreadReply);
        self::assertTrue($reply->repliesToAgent);
        self::assertTrue($reply->isAddressedByItself());
        self::assertSame('12.1', $reply->findExternalThreadKey());
        $otherReply = $this->parse(['type' => 'message', 'channel_type' => 'channel', 'user' => self::HUMAN, 'channel' => self::CHANNEL, 'ts' => '12.3', 'thread_ts' => '12.1', 'parent_user_id' => 'UOTHER', 'text' => 'ok']);
        self::assertFalse($otherReply->repliesToAgent);
    }

    public function testFilesOfAMessageKeepOnlySlackFileUrlsAndValidIds(): void
    {
        $inbound = $this->parse(['type' => 'message', 'subtype' => 'file_share', 'channel_type' => 'channel', 'user' => self::HUMAN, 'channel' => self::CHANNEL, 'ts' => '13.1', 'text' => 'hier', 'files' => [
            ['id' => 'F0AAA1111', 'name' => 'logo.png', 'mimetype' => 'image/png', 'size' => 2048, 'url_private' => 'https://files.slack.com/files-pri/T/logo.png'],
            ['id' => 'F0BBB2222', 'name' => 'other.pdf', 'mimetype' => 'application/pdf', 'size' => 10, 'url_private' => 'https://files.slack.com.example.test/x.pdf'],
            ['id' => 'bad id', 'name' => 'x'],
        ]]);
        self::assertSame(AgentConnectionInbound::KIND_MESSAGE, $inbound->kind);
        self::assertSame(2, $inbound->files?->count(), 'an id that is no Slack file id is dropped');
        self::assertSame('https://files.slack.com/files-pri/T/logo.png', $inbound->files->findByFileId('F0AAA1111')?->privateUrl);
        self::assertNull($inbound->files->findByFileId('F0BBB2222')?->privateUrl, 'a URL outside Slack\'s file host is never kept');
        self::assertFalse(SlackAgentConnectionAdapter::isSlackFileUrl('https://files.slack.com.example.test/x'));
    }

    public function testTheBotsOwnMessagesEditsAndJoinsAreIgnoredButABroadcastAndADirectMessageAreRead(): void
    {
        foreach ([['bot_id' => 'B1'], ['subtype' => 'bot_message', 'bot_id' => 'B1', 'user' => 'U0OTHERBOT'], ['bot_id' => 'B1', 'user' => 'U0OTHERBOT', 'bot_profile' => ['user_id' => 'U0OTHERBOT']],
            ['user' => self::BOT], ['bot_id' => 'B0OWN', 'user' => self::BOT], ['subtype' => 'message_changed', 'user' => self::HUMAN], ['subtype' => 'channel_join', 'user' => self::HUMAN], []] as $extraFields) {
            $inbound = $this->parse(['type' => 'message', 'channel_type' => 'channel', 'channel' => self::CHANNEL, 'ts' => '14.1', 'text' => 'x'] + $extraFields);
            self::assertSame(AgentConnectionInbound::KIND_IGNORED, $inbound->kind, (string)json_encode($extraFields));
        }
        // a person's post through another app (a user token): the person's message
        $throughApp = $this->parse(['type' => 'message', 'channel_type' => 'channel', 'channel' => self::CHANNEL, 'ts' => '14.5', 'text' => 'x', 'bot_id' => 'B1', 'app_id' => 'A0OTHER', 'user' => self::HUMAN]);
        self::assertSame(AgentConnectionInbound::KIND_MESSAGE, $throughApp->kind);
        self::assertSame(self::HUMAN, $throughApp->externalUserId);
        $broadcast = $this->parse(['type' => 'message', 'subtype' => 'thread_broadcast', 'channel_type' => 'channel', 'user' => self::HUMAN, 'channel' => self::CHANNEL, 'ts' => '14.3', 'thread_ts' => '14.2', 'text' => 'auch hier']);
        self::assertSame(AgentConnectionInbound::KIND_MESSAGE, $broadcast->kind);
        $directMessage = $this->parse(['type' => 'message', 'channel_type' => 'im', 'user' => self::HUMAN, 'channel' => 'D1', 'ts' => '14.4', 'text' => 'hi']);
        self::assertSame(AgentConnectionInbound::KIND_DIRECT_MESSAGE, $directMessage->kind);
    }

    // --- the channel's settings ---

    public function testOldBehavioursReadAsWatchAndAnExternalChannelRefusesAlwaysAndASpace(): void
    {
        $address = AgentConnectionAddress::newInstance();
        self::assertSame(AgentConnectionAddress::BEHAVIOUR_WATCH, $address->getEffectiveBehaviour());
        self::assertSame(AgentConnectionAddress::DEFAULT_WATCH_COOLDOWN_MINUTES, $address->getWatchCooldownMinutes());
        self::assertNull($address->agentSpaceId, 'a row of an older version works in no space');
        foreach ([AgentConnectionAddress::BEHAVIOUR_ANSWER_MENTIONS, AgentConnectionAddress::BEHAVIOUR_MAY_POST] as $oldBehaviour) {
            $address->behaviour = $oldBehaviour;
            self::assertSame(AgentConnectionAddress::BEHAVIOUR_WATCH, $address->getEffectiveBehaviour());
        }
        $address->audience = AgentConnectionAddress::AUDIENCE_EXTERNAL;
        $address->behaviour = AgentConnectionAddress::BEHAVIOUR_ALWAYS;
        self::assertSame(AgentConnectionAddress::ALWAYS_REFUSED_FOR_EXTERNAL, $address->findInvalidSettingsReason());
        $address->behaviour = AgentConnectionAddress::BEHAVIOUR_WATCH;
        $address->agentSpaceId = 13;
        self::assertSame(AgentConnectionAddress::AGENT_SPACE_REFUSED_FOR_EXTERNAL, $address->findInvalidSettingsReason());
        self::assertNull($address->findEffectiveAgentSpaceId());
    }

    public function testTheCooldownRunsFromTheLastActivityAndAnEndedRowNeverReads(): void
    {
        $now = new DateTime('2026-12-08 12:00:00');
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->lastAgentActivityAt = new DateTime('2026-12-08 11:10:00');
        self::assertTrue($agentConnectionThread->isWithinWatchCooldown($now, 60));
        self::assertFalse($agentConnectionThread->isWithinWatchCooldown($now, 30));
        $agentConnectionThread->endedAt = new DateTime('2026-12-08 11:30:00');
        self::assertFalse($agentConnectionThread->isWithinWatchCooldown($now, 60));
        $olderRow = AgentConnectionThread::newInstance();
        $olderRow->lastInboundAt = new DateTime('2026-12-08 11:50:00');
        self::assertTrue($olderRow->isWithinWatchCooldown($now, 60), 'a row of an older version starts its cooldown at its last inbound message');
        $olderRow->readByOwnerOnly = true;
        self::assertSame(AgentConnectionThread::SCOPE_DIRECT, $olderRow->getEffectiveScope());
    }

    // --- the classifier ---

    public function testTheClassifierThresholdsAndTheFallbackRule(): void
    {
        self::assertSame(AgentConnectionChatAddressedVerdict::ADDRESSED_SURE, AgentConnectionChatAddressedVerdict::fromProbabilities(0.85, 0.1)->addressed);
        self::assertSame(AgentConnectionChatAddressedVerdict::ADDRESSED_UNSURE, AgentConnectionChatAddressedVerdict::fromProbabilities(0.6, null)->addressed);
        self::assertSame(AgentConnectionChatAddressedVerdict::ADDRESSED_NO, AgentConnectionChatAddressedVerdict::fromProbabilities(0.3, null)->addressed);
        $correction = AgentConnectionChatAddressedVerdict::fromProbabilities(0.4, 0.9);
        self::assertTrue($correction->startsATurn(), 'a correction is a short turn');
        self::assertSame(AgentConnectionThreadMessage::MARKER_CORRECTION, $correction->getMarker());
        $named = AgentConnectionChatAddressedVerdict::fromFallbackRule('Ada, kannst du das prüfen?', self::AGENT_NAME, 'breakerOpen');
        self::assertSame(AgentConnectionChatAddressedVerdict::ADDRESSED_UNSURE, $named->addressed);
        self::assertSame(AgentConnectionThreadMessage::DECIDED_BY_FALLBACK, $named->decidedBy);
        self::assertSame(AgentConnectionChatAddressedVerdict::ADDRESSED_NO, AgentConnectionChatAddressedVerdict::fromFallbackRule('Das ist adaptiv.', self::AGENT_NAME, 'timeout')->addressed, 'a word that only starts with the name');
        self::assertSame(AgentConnectionChatAddressedVerdict::ADDRESSED_NO, AgentConnectionChatAddressedVerdict::fromFallbackRule('Mittag um 12?', self::AGENT_NAME, 'timeout')->addressed);
        self::assertContains(ArgusAgentChatAddressedDecision::class, ArgusAgentDecisions::DECISION_CHILD_CLASSES);
        self::assertSame([ArgusAgentChatAddressedDecision::QUESTION_ADDRESSED, ArgusAgentChatAddressedDecision::QUESTION_CORRECTION], array_keys(ArgusAgentChatAddressedDecision::buildQuestions()));
    }

    public function testAfterACorrectionTheAgentStandsDownUntilMentionedOrNamed(): void
    {
        $recentMessages = new AgentConnectionThreadMessages();
        foreach ([
            ['1', AgentConnectionThreadMessage::MARKER_MENTION, 'wie viele Kampagnen laufen?', 'U1'],
            ['2', AgentConnectionThreadMessage::MARKER_AGENT_POST, '11 Kampagnen.', null],
            ['3', AgentConnectionThreadMessage::MARKER_CORRECTION, 'Ada, was jetzt kommt, ist nicht für dich.', 'U1'],
            ['4', AgentConnectionThreadMessage::MARKER_AGENT_POST, 'Alles klar, ich halte mich raus.', null],
        ] as [$externalMessageId, $marker, $text, $author]) {
            $storedMessage = $this->buildThreadMessage($externalMessageId, $marker, $text, $author);
            $recentMessages->add($storedMessage);
        }
        $unnamedMessage = $this->buildThreadMessage('5', AgentConnectionThreadMessage::MARKER_READ_SILENT, 'Kannst du mir bis morgen die Zahlen schicken?', 'U1');
        self::assertTrue(AgentConnectionChatAddressedService::isStandingDown($recentMessages, $unnamedMessage, self::AGENT_NAME));
        $standingDown = AgentConnectionChatAddressedVerdict::fromProbabilities(0.7, 0.1)->standDown();
        self::assertSame(AgentConnectionChatAddressedVerdict::ADDRESSED_NO, $standingDown->addressed);
        self::assertSame(AgentConnectionThreadMessage::DECIDED_BY_STAND_DOWN, $standingDown->decidedBy);
        self::assertFalse(AgentConnectionChatAddressedService::isStandingDown($recentMessages, $this->buildThreadMessage('6', AgentConnectionThreadMessage::MARKER_READ_SILENT, 'Ada, jetzt wieder du: wie viele?', 'U1'), self::AGENT_NAME), 'the name ends the stand-down');
        $newMention = $this->buildThreadMessage('7', AgentConnectionThreadMessage::MARKER_MENTION, 'neue Frage', 'U1');
        $recentMessages->add($newMention);
        self::assertFalse(AgentConnectionChatAddressedService::isStandingDown($recentMessages, $unnamedMessage, self::AGENT_NAME), 'a mention after the correction ends it');
        self::assertTrue(AgentConnectionChatAddressedVerdict::fromProbabilities(0.2, 0.9)->standDown()->startsATurn(), 'a new correction still gets its acknowledgement');
    }

    // --- what the agent posts ---

    public function testMarkdownBecomesSlackMrkdwnAndStaysEscaped(): void
    {
        $converted = SlackAgentConnectionAdapter::escapeTextAsMrkdwn("## Stand\nDu hast **16** in <@U1> & [Admin](https://x.test/a?b=1) `**code**`", null, ['https://x.test/a?b=1']);
        self::assertSame("*Stand*\nDu hast *16* in &lt;@U1&gt; &amp; <https://x.test/a?b=1|Admin> `**code**`", $converted);
        self::assertSame('<https://elsewhere.test/pay>', SlackAgentConnectionAdapter::escapeTextAsMrkdwn('[Rechnung](https://elsewhere.test/pay)'), 'a label for a URL nobody showed is dropped');
        self::assertStringNotContainsString('<javascript', SlackAgentConnectionAdapter::escapeTextAsMrkdwn('[x](javascript:alert(1))'));
        self::assertSame('<https://app.test/admin/drive?space=1&amp;file=2|Deck>', SlackAgentConnectionAdapter::escapeTextAsMrkdwn('[Deck](/admin/drive?space=1&file=2)', 'https://app.test/'));
        self::assertSame('Deck (/admin/x)', SlackAgentConnectionAdapter::escapeTextAsMrkdwn('[Deck](/admin/x)', ''));
        self::assertStringNotContainsString('<//', SlackAgentConnectionAdapter::escapeTextAsMrkdwn('[x](//elsewhere.test/a)', 'https://app.test'));
    }

    public function testAnUploadUrlOutsideSlackIsRefusedBeforeAnyByteLeaves(): void
    {
        $slackAdapter = (new ScriptedSlackAgentConnectionAdapter())->answer('files.getUploadURLExternal', ['ok' => true, 'upload_url' => 'https://elsewhere.test/upload', 'file_id' => 'F001']);
        $chatPost = AgentConnectionChatPost::newInstance();
        $chatPost->channelId = self::CHANNEL;
        $chatUploads = new AgentConnectionChatUploads();
        $chatUpload = AgentConnectionChatUpload::fromNameContentAndType('a.png', 'abc', 'image/png');
        $chatUploads->add($chatUpload);
        try {
            $slackAdapter->postChatMessageWithFiles($chatPost, $chatUploads);
            self::fail('an upload url outside files.slack.com must be refused');
        } catch (AgentConnectionProviderException $refused) {
            self::assertStringContainsString('files.slack.com', $refused->getMessage());
        }
        self::assertSame(['files.getUploadURLExternal'], $slackAdapter->getCalledMethods(), 'no byte went anywhere');
    }

    public function testMoreThanTenFilesAreCompletedInGroupsOfTenAndOnlyTheFirstCarriesTheText(): void
    {
        $uploadAnswers = [];
        for ($fileNumber = 1; $fileNumber <= 23; $fileNumber++) {
            $uploadAnswers[] = ['ok' => true, 'upload_url' => 'https://files.slack.com/upload/v1/' . $fileNumber, 'file_id' => sprintf('F%03d', $fileNumber)];
        }
        $slackAdapter = (new ScriptedSlackAgentConnectionAdapter())
            ->answer('files.getUploadURLExternal', ...$uploadAnswers)
            ->answer('files.completeUploadExternal', ['ok' => true, 'files' => [['id' => 'F001']]]);
        $chatPost = AgentConnectionChatPost::newInstance();
        $chatPost->channelId = self::CHANNEL;
        $chatPost->threadId = '1700000000.000100';
        $chatPost->text = 'Die Dateien';
        $chatUploads = new AgentConnectionChatUploads();
        for ($fileNumber = 1; $fileNumber <= 23; $fileNumber++) {
            $chatUpload = AgentConnectionChatUpload::fromNameContentAndType('file-' . $fileNumber . '.txt', 'abc' . $fileNumber, 'text/plain');
            $chatUploads->add($chatUpload);
        }

        $sendResult = $slackAdapter->postChatMessageWithFiles($chatPost, $chatUploads);

        $completeCalls = array_values(array_filter($slackAdapter->apiCallParameters, static fn (array $apiCall): bool => $apiCall[0] === 'files.completeUploadExternal'));
        self::assertCount(3, $completeCalls, '23 files: groups of 10, 10 and 3');
        $groupSizes = [];
        $completedFileIds = [];
        foreach ($completeCalls as [, $completeParameters]) {
            $groupFiles = json_decode($completeParameters['files'], true);
            $groupSizes[] = count($groupFiles);
            array_push($completedFileIds, ...array_column($groupFiles, 'id'));
            self::assertSame(self::CHANNEL, $completeParameters['channel_id']);
            self::assertSame('1700000000.000100', $completeParameters['thread_ts'], 'every group stays in the thread');
        }
        self::assertSame([10, 10, 3], $groupSizes);
        self::assertCount(23, array_unique($completedFileIds), 'every file completed once');
        self::assertArrayHasKey('initial_comment', $completeCalls[0][1]);
        self::assertArrayNotHasKey('initial_comment', $completeCalls[1][1], 'only the first group carries the text');
        self::assertArrayNotHasKey('initial_comment', $completeCalls[2][1]);
        self::assertSame('F001', $sendResult->externalId);
        self::assertCount(23, $sendResult->writtenLines);
    }

    public function testPostedFileNamesAreEscapedAndTheApprovalNamesTheFiles(): void
    {
        self::assertSame('Invoice<U+202E>fdp.exe', AgentConnectionChatPostFilesService::buildPostedFileName("../x/Invoice\u{202E}fdp.exe", 'F1'));
        self::assertSame('F1', AgentConnectionChatPostFilesService::buildPostedFileName('..', 'F1'));
        $chatPost = AgentConnectionChatPost::newInstance();
        $chatPost->channelId = self::CHANNEL;
        $chatPost->text = 'Bitte';
        $chatPost->files = new AgentConnectionChatPostFiles();
        $chatPostFile = new AgentConnectionChatPostFile();
        $chatPostFile->reference = 'drive/812';
        $chatPostFile->name = 'praesentation.pptx';
        $chatPostFile->sizeBytes = 2048;
        $chatPost->files->add($chatPostFile);
        self::assertStringContainsString('- praesentation.pptx (2.0 KB) · drive/812', $chatPost->describeForApproval());
    }

    // --- the conversation's own chat connection, the model switch ---

    public function testTheConversationsOwnChatConnectionGivesOnlyChat(): void
    {
        $originAccess = AgentConnectionAccess::asOriginChat();
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $originAccess->getCeiling(AgentConnectionPermission::CAPABILITY_CHAT));
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $originAccess->getCeiling(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $originAccess->getCeiling(AgentConnectionPermission::CAPABILITY_FILES));
    }

    public function testTheModelSwitchResolvesShortFormsOfThePickerList(): void
    {
        $selectableModels = new AgentCustomerSelectableModels();
        foreach ([['vendor-a/model-6-luna', 'Model-6 Luna'], ['vendor-b/opus-5.5', 'Opus 5.5'], ['vendor-a/model-6.2-sol', 'Model-6.2 Sol']] as [$modelName, $displayName]) {
            $selectableModel = new AgentCustomerSelectableModel();
            $selectableModel->name = $modelName;
            $selectableModel->displayName = $displayName;
            $selectableModels->add($selectableModel);
        }
        self::assertSame('vendor-b/opus-5.5', AgentConversationModelSwitchesService::resolveSelectableModel($selectableModels, 'Opus')?->name);
        self::assertSame('vendor-a/model-6.2-sol', AgentConversationModelSwitchesService::resolveSelectableModel($selectableModels, 'sol')?->name);
        self::assertSame('vendor-a/model-6-luna', AgentConversationModelSwitchesService::resolveSelectableModel($selectableModels, 'Model-6 Luna')?->name);
        self::assertNull(AgentConversationModelSwitchesService::resolveSelectableModel($selectableModels, 'Model'), 'ambiguous');
        self::assertNull(AgentConversationModelSwitchesService::resolveSelectableModel($selectableModels, 'Unknown'));
        self::assertFalse((new AgentConversationModelSwitchesService())->mayAccountSwitchConversationModel(null), 'nobody switches by default');
    }

    // --- helpers ---

    /** @param array<string, mixed> $event */
    protected function parse(array $event, string $eventId = 'Ev1'): AgentConnectionInbound
    {
        return SlackAgentConnectionAdapter::parsePayload([
            'type' => 'event_callback', 'event_id' => $eventId, 'team_id' => 'T1',
            'authorizations' => [['user_id' => self::BOT, 'is_bot' => true]],
            'event' => $event,
        ])->getElements()[0];
    }

    protected function buildThreadMessage(string $externalMessageId, string $marker, string $text, ?string $authorExternalUserId): AgentConnectionThreadMessage
    {
        $agentConnectionThreadMessage = AgentConnectionThreadMessage::newInstance();
        $agentConnectionThreadMessage->externalMessageId = $externalMessageId;
        $agentConnectionThreadMessage->marker = $marker;
        $agentConnectionThreadMessage->text = $text;
        $agentConnectionThreadMessage->authorExternalUserId = $authorExternalUserId;
        return $agentConnectionThreadMessage;
    }
}
