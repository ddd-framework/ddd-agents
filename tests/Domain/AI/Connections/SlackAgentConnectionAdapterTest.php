<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionGrantRevokedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMissingScopeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRateLimitedException;
use DDD\Tests\Agents\Support\Connections\ScriptedSlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Throwable;

/**
 * Slack inbound: the v0 signature with its time window and the payload fixtures of the events the agent reacts to. And
 * which error answers of the API count as a revoked grant.
 */
class SlackAgentConnectionAdapterTest extends UnitTestCase
{
    protected const string SECRET = 'test-signing-secret';

    public function testAValidSignatureInsideTheWindowPasses(): void
    {
        $body = '{"type":"event_callback"}';
        $signature = 'v0=' . hash_hmac('sha256', 'v0:1000:' . $body, self::SECRET);
        self::assertTrue(SlackAgentConnectionAdapter::isSignatureValid(self::SECRET, '1000', $body, $signature, 1100));
    }

    public function testATamperedBodyOrAnOldDeliveryFails(): void
    {
        $body = '{"type":"event_callback"}';
        $signature = 'v0=' . hash_hmac('sha256', 'v0:1000:' . $body, self::SECRET);
        self::assertFalse(SlackAgentConnectionAdapter::isSignatureValid(self::SECRET, '1000', $body . ' ', $signature, 1100));
        self::assertFalse(SlackAgentConnectionAdapter::isSignatureValid(self::SECRET, '1000', $body, $signature, 1000 + 301));
        self::assertFalse(SlackAgentConnectionAdapter::isSignatureValid(self::SECRET, 'abc', $body, $signature, 1000));
    }

    public function testTheHandshakeIsAnswered(): void
    {
        $inbounds = SlackAgentConnectionAdapter::parsePayload(['type' => 'url_verification', 'challenge' => 'xyz']);
        self::assertSame(AgentConnectionInbound::KIND_HANDSHAKE, $inbounds[0]->kind);
        self::assertSame('xyz', $inbounds[0]->handshakeChallenge);
    }

    public function testAMentionLosesTheBotMention(): void
    {
        $inbounds = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev1', 'team_id' => 'T1', 'event' => [
            'type' => 'app_mention', 'user' => 'U1', 'channel' => 'C1', 'ts' => '1.1', 'text' => '<@UBOT> how many orders?',
        ]]);
        self::assertSame(AgentConnectionInbound::KIND_MENTION, $inbounds[0]->kind);
        self::assertSame('how many orders?', $inbounds[0]->text);
        self::assertSame('1.1', $inbounds[0]->threadId);
    }

    public function testADirectMessageAndAThreadReplyAreRecognised(): void
    {
        $directMessage = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev2', 'event' => [
            'type' => 'message', 'channel_type' => 'im', 'user' => 'U1', 'channel' => 'D1', 'ts' => '2.2', 'text' => 'hi',
        ]]);
        self::assertSame(AgentConnectionInbound::KIND_DIRECT_MESSAGE, $directMessage[0]->kind);
        $threadReply = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev3', 'event' => [
            'type' => 'message', 'channel_type' => 'channel', 'user' => 'U1', 'channel' => 'C1', 'ts' => '3.3', 'thread_ts' => '1.1', 'text' => 'und?',
        ]]);
        self::assertSame(AgentConnectionInbound::KIND_MESSAGE, $threadReply[0]->kind);
        self::assertSame('1.1', $threadReply[0]->threadId);
    }

    public function testBotMessagesAndEditsAreIgnored(): void
    {
        foreach ([['bot_id' => 'B1', 'user' => 'U1'], ['subtype' => 'message_changed', 'user' => 'U1'], []] as $extra) {
            $inbounds = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev4', 'event' => [
                'type' => 'message', 'channel_type' => 'im', 'channel' => 'D1', 'ts' => '4.4', 'text' => 'x',
            ] + $extra]);
            self::assertSame(AgentConnectionInbound::KIND_IGNORED, $inbounds[0]->kind);
        }
    }

    public function testOutgoingTextCannotNotifyOrSpoofLinksAndQuotedContentCannotCloseItsFence(): void
    {
        self::assertSame('&lt;!channel&gt; &amp; &lt;https://evil.example|bank&gt;', SlackAgentConnectionAdapter::escapeText('<!channel> & <https://evil.example|bank>'));
        $fenced = SlackAgentConnectionAdapter::fenceAsCode("text\n```\n*now bold outside*");
        self::assertStringStartsWith("```\n", $fenced);
        self::assertStringEndsWith("\n```", $fenced);
        self::assertSame(2, substr_count($fenced, '```'));
    }

    public function testAButtonWithoutADeliveryKeyIsDropped(): void
    {
        $token = str_repeat('cd', 16);
        $inbounds = SlackAgentConnectionAdapter::parsePayload(['type' => 'block_actions', 'user' => ['id' => 'U1'], 'actions' => [['value' => "approval:$token:APPROVE"]]]);
        self::assertCount(1, $inbounds);
        self::assertSame(AgentConnectionInbound::KIND_IGNORED, $inbounds[0]->kind);
        self::assertSame(AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED, $inbounds[0]->ignoredReason);
    }

    public function testAnApprovalButtonCarriesTokenAndOption(): void
    {
        $token = str_repeat('ab', 16);
        $inbounds = SlackAgentConnectionAdapter::parsePayload(['type' => 'block_actions', 'trigger_id' => 'tr1', 'user' => ['id' => 'U1'],
            'channel' => ['id' => 'C9'], 'container' => ['message_ts' => '5.5'],
            'actions' => [['value' => "approval:$token:APPROVE"], ['value' => 'something-else']]]);
        self::assertCount(1, $inbounds);
        self::assertSame(AgentConnectionInbound::KIND_BUTTON, $inbounds[0]->kind);
        self::assertSame($token, $inbounds[0]->approvalToken);
        self::assertSame('APPROVE', $inbounds[0]->optionKey);
    }

    public function testOnlyARefusedTokenIsARevokedGrantAndAMissingTokenIsAProviderError(): void
    {
        foreach (['invalid_auth', 'account_inactive', 'token_revoked'] as $revokedError) {
            self::assertInstanceOf(AgentConnectionGrantRevokedException::class, $this->callApiAnswering($revokedError), $revokedError);
        }
        foreach (['not_authed', 'token_expired', 'missing_scope', 'ratelimited', 'fatal_error'] as $otherError) {
            $failure = $this->callApiAnswering($otherError);
            self::assertInstanceOf(AgentConnectionProviderException::class, $failure, $otherError);
            self::assertNotInstanceOf(AgentConnectionGrantRevokedException::class, $failure, $otherError . ' is no revoked grant');
        }
        self::assertStringContainsString('no token was sent', $this->callApiAnswering('not_authed')->getMessage());
    }

    public function testTheBotJoiningOrLeavingAChannelAndChannelChangesAreWorkspaceChanges(): void
    {
        $joined = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev7', 'team_id' => 'T1', 'event_time' => 1_800_000_000, 'event' => [
            'type' => 'member_joined_channel', 'user' => 'UBOT', 'channel' => 'C5', 'channel_type' => 'C', 'inviter' => 'U1',
        ]]);
        self::assertSame(AgentConnectionInbound::KIND_WORKSPACE_CHANGE, $joined[0]->kind);
        self::assertSame(AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_JOINED, $joined[0]->workspaceChange);
        self::assertSame('UBOT', $joined[0]->externalUserId);
        self::assertSame('C5', $joined[0]->channelId);
        self::assertSame(1_800_000_000, $joined[0]->occurredAt);
        self::assertSame('T1', $joined[0]->externalAccountId, 'routed to the connection of the workspace');

        $renamed = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev8', 'team_id' => 'T1', 'event' => [
            'type' => 'channel_rename', 'channel' => ['id' => 'C5', 'name' => 'new-name', 'created' => 1],
        ]]);
        self::assertSame(AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_CHANGED, $renamed[0]->workspaceChange);
        self::assertSame('C5', $renamed[0]->channelId, 'the id of the channel object');
        foreach (['member_left_channel' => AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_LEFT, 'group_archive' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_ARCHIVED, 'channel_unarchive' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_UNARCHIVED] as $eventType => $workspaceChange) {
            $inbounds = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev9', 'team_id' => 'T1', 'event' => ['type' => $eventType, 'user' => 'U1', 'channel' => 'C5']]);
            self::assertSame($workspaceChange, $inbounds[0]->workspaceChange, $eventType);
        }
        $unknown = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev10', 'team_id' => 'T1', 'event' => ['type' => 'team_join', 'user' => ['id' => 'U7']]]);
        self::assertSame(AgentConnectionInbound::KIND_IGNORED, $unknown[0]->kind, 'an event the package does not follow stays ignored');
        $withoutChannel = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev11', 'team_id' => 'T1', 'event' => ['type' => 'member_joined_channel', 'user' => 'UBOT']]);
        self::assertSame(AgentConnectionInbound::KIND_IGNORED, $withoutChannel[0]->kind);
    }

    public function testTheWorkspaceChannelsArePagedAndMarkedWithTheBotsMembership(): void
    {
        $slackAdapter = (new ScriptedSlackAgentConnectionAdapter())
            ->answer('conversations.list',
                ['ok' => true, 'channels' => [['id' => 'C2', 'name' => 'zeta', 'num_members' => 4]], 'response_metadata' => ['next_cursor' => 'page2']],
                ['ok' => true, 'channels' => [['id' => 'C1', 'name' => 'alpha', 'is_ext_shared' => true], ['id' => ''], ['id' => 'C2', 'name' => 'zeta']], 'response_metadata' => ['next_cursor' => '']])
            ->answer('users.conversations', ['ok' => true, 'channels' => [['id' => 'C1'], ['id' => 'G9', 'name' => 'private-one', 'is_private' => true]]]);
        $channels = $slackAdapter->listWorkspaceChannels();

        self::assertSame(['C1', 'G9', 'C2'], $channels->getChannelIds(), 'by name; each channel once; a private one known only from the membership');
        self::assertTrue($channels->findByChannelId('C1')->botIsMember);
        self::assertTrue($channels->findByChannelId('C1')->isExternallyShared);
        self::assertFalse($channels->findByChannelId('C2')->botIsMember);
        self::assertSame(4, $channels->findByChannelId('C2')->memberCount);
        self::assertTrue($channels->findByChannelId('G9')->isPrivate);
        self::assertStringContainsString('cursor=page2', $slackAdapter->calls[1]);
        self::assertStringContainsString('types=public_channel%2Cprivate_channel', $slackAdapter->calls[0]);
    }

    public function testA429CarriesItsWaitAndAMissingScopeNamesTheScopes(): void
    {
        $rateLimited = $this->readChannelsFailure((new ScriptedSlackAgentConnectionAdapter())->answerRateLimited('conversations.list', '17'));
        self::assertInstanceOf(AgentConnectionRateLimitedException::class, $rateLimited);
        self::assertSame(17, $rateLimited->getRetryAfterSeconds());
        $withoutHeader = $this->readChannelsFailure((new ScriptedSlackAgentConnectionAdapter())->answerRateLimited('conversations.list', null));
        self::assertSame(AgentConnectionRateLimitedException::DEFAULT_RETRY_AFTER_SECONDS, $withoutHeader->getRetryAfterSeconds());
        $endless = $this->readChannelsFailure((new ScriptedSlackAgentConnectionAdapter())->answerRateLimited('conversations.list', '999999'));
        self::assertSame(AgentConnectionRateLimitedException::MAXIMUM_RETRY_AFTER_SECONDS, $endless->getRetryAfterSeconds());

        $missingScope = $this->readChannelsFailure((new ScriptedSlackAgentConnectionAdapter())->answer('conversations.list', ['ok' => false, 'error' => 'missing_scope', 'needed' => 'channels:read, groups:read']));
        self::assertInstanceOf(AgentConnectionMissingScopeException::class, $missingScope);
        self::assertSame(['channels:read', 'groups:read'], $missingScope->getNeededScopes());
    }

    public function testTheWorkspacePeopleLeaveOutBotsSlackbotAndDeletedUsers(): void
    {
        $slackAdapter = (new ScriptedSlackAgentConnectionAdapter())->answer('users.list', ['ok' => true, 'members' => [
            ['id' => 'U1', 'name' => 'ana', 'profile' => ['real_name' => 'Ana Lee', 'email' => 'ANA@example.com']],
            ['id' => 'U2', 'name' => 'guest', 'is_restricted' => true, 'profile' => []],
            ['id' => 'U3', 'deleted' => true], ['id' => 'B1', 'is_bot' => true], ['id' => 'A1', 'is_app_user' => true], ['id' => 'USLACKBOT'],
        ]]);
        $users = $slackAdapter->listWorkspaceUsers();
        self::assertSame(2, $users->count());
        self::assertSame('Ana Lee', $users->findByUserId('U1')->name);
        self::assertSame('ana@example.com', $users->findByUserId('U1')->email);
        self::assertTrue($users->findByUserId('U2')->isGuest);
        self::assertNull($users->findByUserId('U2')->email, 'without users:read.email');
    }

    protected function readChannelsFailure(ScriptedSlackAgentConnectionAdapter $slackAdapter): Throwable
    {
        try {
            $slackAdapter->listWorkspaceChannels();
        } catch (Throwable $failure) {
            return $failure;
        }
        self::fail('the read did not fail');
    }

    protected function callApiAnswering(string $slackError): Throwable
    {
        $slackAdapter = new class extends SlackAgentConnectionAdapter {
            /** @param array<string, mixed> $parameters @return array<string, mixed> */
            public function callApiWithTokenForTest(string $method, array $parameters, string $token): array
            {
                return $this->callApiWithToken($method, $parameters, 'POST', $token);
            }
        };
        $slackAdapter->setHttpClient(new HttpClient(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], (string)json_encode(['ok' => false, 'error' => $slackError])),
        ]))]));
        try {
            $slackAdapter->callApiWithTokenForTest('auth.test', [], 'xoxb-test');
        } catch (Throwable $failure) {
            return $failure;
        }
        self::fail("Slack's $slackError was not refused");
    }
}
