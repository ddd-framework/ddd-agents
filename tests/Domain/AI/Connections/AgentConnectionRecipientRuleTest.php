<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionsListMcpResponseDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionSummaryDto;
use DDD\Tests\Agents\Support\Connections\RecipientRuleAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * `listConnections` names per connection whom a send through it may reach (`recipients`), from the send path's own
 * checks: a FAKE connection any address, a real one outside production only the stage allow-list (and its internal
 * chat channels), in an eval run only the test inboxes; production outside an eval any address. What the line names
 * passes the guard, what it leaves out is refused — and the refusal names the connection, so it never reads as a rule
 * of every connection.
 */
class AgentConnectionRecipientRuleTest extends UnitTestCase
{
    protected const array MAIL_CAPABILITIES = [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_CALENDAR];

    protected RecipientRuleAgentConnectionOperationsService $operationsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operationsService = new RecipientRuleAgentConnectionOperationsService();
    }

    public function testAFakeAndARealConnectionCarryTheirOwnLineOutsideProduction(): void
    {
        self::assertSame(
            AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS,
            $this->operationsService->describeRecipientsOfConnection(static::buildConnection(AgentConnection::PROVIDER_FAKE), self::MAIL_CAPABILITIES, null, 12)
        );
        self::assertSame(
            'only anna@example.com, bob@example.com',
            $this->operationsService->describeRecipientsOfConnection(static::buildConnection('GOOGLE'), self::MAIL_CAPABILITIES, null, 12)
        );
    }

    public function testWhatTheLineNamesPassesTheGuardAndAnythingElseIsRefusedNamingTheConnection(): void
    {
        $realConnection = static::buildConnection('GOOGLE');
        $this->operationsService->requireStageGuardForTest(static::buildMailSend($realConnection, ['anna@example.com', 'BOB@example.com'], null));

        try {
            $this->operationsService->requireStageGuardForTest(static::buildMailSend($realConnection, ['carla@example.com'], null));
            self::fail('an address the line leaves out is refused');
        } catch (AgentConnectionRefusedException $refusal) {
            self::assertStringContainsString('"Owner mailbox" reaches only anna@example.com, bob@example.com', $refusal->getMessage());
            self::assertStringContainsString('a FAKE connection takes any address', $refusal->getMessage());
        }
        self::assertSame(AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $this->operationsService->recordingActionsService->lastRecordedAction()?->outcome);

        // the FAKE connection's "any address" holds on the send path too
        $this->operationsService->requireStageGuardForTest(static::buildMailSend(static::buildConnection(AgentConnection::PROVIDER_FAKE), ['carla@example.com'], null));
    }

    public function testProductionOutsideAnEvalReachesAnyAddress(): void
    {
        $this->operationsService->stage = 'prod';
        $realConnection = static::buildConnection('GOOGLE');

        self::assertSame(AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS, $this->operationsService->describeRecipientsOfConnection($realConnection, self::MAIL_CAPABILITIES, null, 12));
        $this->operationsService->requireStageGuardForTest(static::buildMailSend($realConnection, ['carla@example.com'], null));
    }

    public function testAStageThatAllowsEveryRecipientLetsEveryRecipientThroughOutsideProduction(): void
    {
        $this->operationsService->nonProductionAllowsEveryRecipient = true;
        $this->operationsService->internalChannelIds = ['C100'];
        $realConnection = static::buildConnection('GOOGLE');

        self::assertSame(AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS, $this->operationsService->describeRecipientsOfConnection($realConnection, self::MAIL_CAPABILITIES, null, 12));
        $this->operationsService->requireStageGuardForTest(static::buildMailSend($realConnection, ['carla@example.com'], null));
        $post = AgentConnectionOperation::create(static::buildConnection('SLACK'), AgentConnectionPermission::CAPABILITY_CHAT, AgentConnectionAction::OPERATION_SEND, 'postChatMessage', 12, null);
        $post->recipients = ['C200'];
        $this->operationsService->requireStageGuardForTest($post);
        self::assertNull($this->operationsService->recordingActionsService->lastRecordedAction(), 'nothing refused');
    }

    public function testTheSettingOffOrNotSetKeepsTheAllowList(): void
    {
        $realConnection = static::buildConnection('GOOGLE');
        foreach ([false, null] as $settingValue) {
            $this->operationsService->nonProductionAllowsEveryRecipient = $settingValue;
            self::assertSame('only anna@example.com, bob@example.com', $this->operationsService->describeRecipientsOfConnection($realConnection, self::MAIL_CAPABILITIES, null, 12));
            try {
                $this->operationsService->requireStageGuardForTest(static::buildMailSend($realConnection, ['carla@example.com'], null));
                self::fail('an address outside the allow-list is refused');
            } catch (AgentConnectionRefusedException) {
            }
        }
    }

    public function testTheSettingChangesNothingInProductionAndNotTheEvalGuard(): void
    {
        $this->operationsService->stage = 'prod';
        $this->operationsService->nonProductionAllowsEveryRecipient = true;
        $this->operationsService->evalOutboundRecipientsService->allowedEmailAddresses = ['owner@example.com'];
        $realConnection = static::buildConnection('GOOGLE');

        self::assertSame(AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS, $this->operationsService->describeRecipientsOfConnection($realConnection, self::MAIL_CAPABILITIES, null, 12));
        self::assertSame('only owner@example.com', $this->operationsService->describeRecipientsOfConnection($realConnection, self::MAIL_CAPABILITIES, static::buildEvalCallProvenance(), 12));
    }

    public function testAnEvalRunOnARealConnectionReachesOnlyTheTestInboxesAndItsRefusalNamesTheConnection(): void
    {
        $this->operationsService->stage = 'prod';
        $this->operationsService->evalOutboundRecipientsService->allowedEmailAddresses = ['owner@example.com'];
        $this->operationsService->evalOutboundRecipientsService->allowedEmailDomains = ['test.example'];
        $callProvenance = static::buildEvalCallProvenance();
        $realConnection = static::buildConnection('GOOGLE');

        self::assertSame(
            'only owner@example.com, any address at test.example',
            $this->operationsService->describeRecipientsOfConnection($realConnection, self::MAIL_CAPABILITIES, $callProvenance, 12)
        );
        self::assertSame(
            AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS,
            $this->operationsService->describeRecipientsOfConnection(static::buildConnection(AgentConnection::PROVIDER_FAKE), self::MAIL_CAPABILITIES, $callProvenance, 12)
        );
        $this->operationsService->requireStageGuardForTest(static::buildMailSend($realConnection, ['someone@test.example'], $callProvenance));
        try {
            $this->operationsService->requireStageGuardForTest(static::buildMailSend($realConnection, ['carla@example.com'], $callProvenance));
            self::fail('an address outside the test inboxes is refused in an eval run');
        } catch (AgentConnectionRefusedException $refusal) {
            self::assertStringStartsWith('"Owner mailbox" is a real connection: ', $refusal->getMessage());
            self::assertStringEndsWith('A FAKE connection takes any address.', $refusal->getMessage());
        }
    }

    public function testStageAndEvalTogetherNameOnlyWhatBothLetThrough(): void
    {
        $this->operationsService->evalOutboundRecipientsService->allowedEmailDomains = ['example.com'];
        $this->operationsService->evalOutboundRecipientsService->allowedPhoneNumbers = ['+4930123456'];
        $capabilities = [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::CAPABILITY_MESSAGING, AgentConnectionPermission::CAPABILITY_CHAT];

        self::assertSame(
            'only anna@example.com, bob@example.com; shares: none; text messages: only +4930123456; posts: none',
            $this->operationsService->describeRecipientsOfConnection(static::buildConnection('GOOGLE'), $capabilities, static::buildEvalCallProvenance(), 12)
        );
    }

    public function testAChatConnectionOutsideProductionPostsOnlyIntoItsInternalChannels(): void
    {
        $this->operationsService->internalChannelIds = ['C100'];
        $chatConnection = static::buildConnection('SLACK');

        self::assertSame('posts: only C100', $this->operationsService->describeRecipientsOfConnection($chatConnection, [AgentConnectionPermission::CAPABILITY_CHAT], null, 12));
        $post = AgentConnectionOperation::create($chatConnection, AgentConnectionPermission::CAPABILITY_CHAT, AgentConnectionAction::OPERATION_SEND, 'postChatMessage', 12, null);
        $post->recipients = ['C200'];
        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('a post through "Owner mailbox" reaches only its internal channels; C200 is not one');
        $this->operationsService->requireStageGuardForTest($post);
    }

    public function testAnEvalHarnessCallReachesNobodyThroughARealConnection(): void
    {
        $callProvenance = new AgentToolCallProvenance();
        $callProvenance->isEvalHarnessCall = true;

        self::assertSame(AgentConnectionOperationsService::RECIPIENTS_NONE_IN_EVAL_HARNESS, $this->operationsService->describeRecipientsOfConnection(static::buildConnection('GOOGLE'), self::MAIL_CAPABILITIES, $callProvenance, 12));
        self::assertSame(AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS, $this->operationsService->describeRecipientsOfConnection(static::buildConnection(AgentConnection::PROVIDER_FAKE), self::MAIL_CAPABILITIES, $callProvenance, 12));
    }

    public function testThePlatformNoteFollowsOnlyARestrictedConnection(): void
    {
        $responseDto = new AgentConnectionsListMcpResponseDto();
        $fakeSummaryDto = new AgentConnectionSummaryDto();
        $fakeSummaryDto->recipients = AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS;
        $responseDto->connections[] = $fakeSummaryDto;
        self::assertNull($responseDto->buildPlatformNoteForModel());

        $realSummaryDto = new AgentConnectionSummaryDto();
        $realSummaryDto->recipients = 'only anna@example.com';
        $responseDto->connections[] = $realSummaryDto;
        self::assertSame(AgentConnectionsListMcpResponseDto::STAGE_RECIPIENTS_GUIDANCE_LINE, $responseDto->buildPlatformNoteForModel());
    }

    protected static function buildConnection(string $provider): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = $provider === AgentConnection::PROVIDER_FAKE ? 51 : 52;
        $agentConnection->provider = $provider;
        $agentConnection->displayName = $provider === AgentConnection::PROVIDER_FAKE ? 'Test mailbox' : 'Owner mailbox';
        return $agentConnection;
    }

    /** @param string[] $recipients */
    protected static function buildMailSend(AgentConnection $agentConnection, array $recipients, ?AgentToolCallProvenance $callProvenance): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', 12, $callProvenance);
        $agentConnectionOperation->recipients = $recipients;
        return $agentConnectionOperation;
    }

    protected static function buildEvalCallProvenance(): AgentToolCallProvenance
    {
        $runSettings = RunSettings::newInstance();
        $runSettings->evalRun = true;
        $conversation = new AIConversation();
        $conversation->id = 7300;
        $conversation->runSettings = $runSettings;
        $callProvenance = new AgentToolCallProvenance();
        $callProvenance->conversation = $conversation;
        $callProvenance->conversationId = 7300;
        $callProvenance->rootConversationId = 7300;
        return $callProvenance;
    }
}
