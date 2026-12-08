<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackWorkspaceRead;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLink;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLinks;
use DDD\Domain\AI\Entities\Connections\AgentConnectionActions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddressChoice;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddressChoices;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddresses;
use DDD\Domain\AI\Entities\Connections\AgentConnectionChannelsOverview;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRateLimitedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSlackWorkspaceService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAccountLinkRemovePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAddressRemovePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionSlackWorkspaceGetRequestDto;
use DDD\Tests\Agents\Support\Connections\RecordingAgentConnectionActionsService;
use DDD\Tests\Agents\Support\Connections\SlackWorkspaceAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\TestAgentConnectionSlackWorkspaceService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use Throwable;

/**
 * The channel and people screens of the agent's Slack connection: the workspace reads (merged with the releases and
 * links, cached, refreshed on request), their degraded answers (scopes missing: never an error, never counted; a 429:
 * counted once, the wait kept, the last read served), taking a release back, unlinking a chat user, the host's choices
 * of the form, and that every route asks the host's access hook first.
 */
class AdminAgentConnectionSlackTraitTest extends IntegrationTestCase
{
    protected const int CONNECTION_ID = 71;
    protected const int ADMIN_ACCOUNT_ID = 4;

    protected AdminAgentConnectionSlackFixtureController $controller;

    protected SlackWorkspaceAgentConnectionsService $agentConnectionsService;

    protected TestAgentConnectionSlackWorkspaceService $workspaceService;

    protected RecordingAgentConnectionActionsService $actionsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        $this->agentConnectionsService = new SlackWorkspaceAgentConnectionsService();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = self::CONNECTION_ID;
        $this->agentConnection->displayName = 'Slack Team';
        $this->agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->agentConnectionsService->connectionsById[self::CONNECTION_ID] = $this->agentConnection;
        $this->addAddress('C1', '#support', AgentConnectionAddress::BEHAVIOUR_MAY_POST, AgentConnectionAddress::USE_REPORTS);
        $this->addAddress('C9', '#gone', AgentConnectionAddress::BEHAVIOUR_ANSWER_MENTIONS, AgentConnectionAddress::USE_NONE);
        $agentConnectionAccountLink = AgentConnectionAccountLink::newInstance();
        $agentConnectionAccountLink->id = 501;
        $agentConnectionAccountLink->agentConnectionId = self::CONNECTION_ID;
        $agentConnectionAccountLink->externalUserId = 'U1';
        $agentConnectionAccountLink->externalDisplayName = 'Ana';
        $agentConnectionAccountLink->accountId = self::ADMIN_ACCOUNT_ID;
        $agentConnectionAccountLink->verificationMethod = AgentConnectionAccountLink::VERIFIED_BY_EMAIL_MATCH;
        $this->agentConnectionsService->accountLinks->add($agentConnectionAccountLink);

        $this->actionsService = new class extends RecordingAgentConnectionActionsService {
            public function findLatestOfConnection(int $agentConnectionId, int $limit = 50): AgentConnectionActions
            {
                return new AgentConnectionActions();
            }
        };
        $this->workspaceService = new TestAgentConnectionSlackWorkspaceService();
        $this->workspaceService->slackAdapter
            ->answer('auth.test', ['ok' => true, 'user_id' => 'UBOT', 'user' => 'helper', 'team_id' => 'T1', 'team' => 'Team'])
            ->answer('conversations.list', ['ok' => true, 'channels' => [
                ['id' => 'C1', 'name' => 'support', 'is_private' => false, 'num_members' => 12],
                ['id' => 'C2', 'name' => 'announcements', 'is_private' => false, 'num_members' => 40],
                ['id' => 'G3', 'name' => 'finance', 'is_private' => true, 'num_members' => 3],
            ], 'response_metadata' => ['next_cursor' => '']])
            ->answer('users.conversations', ['ok' => true, 'channels' => [['id' => 'C1'], ['id' => 'G3', 'name' => 'finance', 'is_private' => true]]])
            ->answer('users.list', ['ok' => true, 'members' => [
                ['id' => 'U1', 'name' => 'ana', 'profile' => ['display_name' => 'Ana', 'email' => 'Ana@Example.com']],
                ['id' => 'U2', 'name' => 'ben', 'real_name' => 'Ben', 'profile' => ['email' => 'ben@example.com']],
                ['id' => 'U3', 'name' => 'gone', 'deleted' => true],
                ['id' => 'B1', 'name' => 'otherbot', 'is_bot' => true],
                ['id' => 'USLACKBOT', 'name' => 'slackbot'],
            ]]);

        $this->replaceService(AgentConnectionsService::class, $this->agentConnectionsService);
        $this->replaceService(AgentConnectionActionsService::class, $this->actionsService);
        $this->replaceService(AgentConnectionSlackWorkspaceService::class, $this->workspaceService);
        $this->replaceService(AgentConnectionConnectsService::class, new class ($this->agentConnectionsService, $this->actionsService) extends AgentConnectionConnectsService {
            public function __construct(protected SlackWorkspaceAgentConnectionsService $connectionsOfTest, protected AgentConnectionActionsService $actionsOfTest)
            {
            }

            protected function deleteAddressIgnoringRights(AgentConnectionAddress $agentConnectionAddress): void
            {
                $this->connectionsOfTest->addresses->remove($agentConnectionAddress);
            }

            protected function getActionsService(): AgentConnectionActionsService
            {
                return $this->actionsOfTest;
            }
        });
        $this->replaceService(AgentConnectionInboundService::class, new class ($this->agentConnectionsService) extends AgentConnectionInboundService {
            public function __construct(protected SlackWorkspaceAgentConnectionsService $connectionsOfTest)
            {
            }

            /** @var string[] The channels whose running conversations were ended */
            public array $endedChannelIds = [];

            protected function deleteAccountLinkIgnoringRights(AgentConnectionAccountLink $agentConnectionAccountLink): void
            {
                $this->connectionsOfTest->accountLinks->remove($agentConnectionAccountLink);
            }

            public function endRunningThreadsOfChannel(AgentConnection $agentConnection, string $channelId): int
            {
                $this->endedChannelIds[] = $channelId;
                return 0;
            }
        });
        $this->controller = new AdminAgentConnectionSlackFixtureController();
        $account = new Account();
        $account->id = self::ADMIN_ACCOUNT_ID;
        $account->email = 'admin@example.com';
        $this->controller->signedInAccount = $account;
    }

    public function testTheChannelsOfTheWorkspaceComeWithTheBotsMembershipAndTheReleases(): void
    {
        $doneAt = DateTime::fromTimestamp(1_800_000_000);
        $this->workspaceService->lastDoneByTarget->addLaterOf('C1', $doneAt);
        $responseDto = $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest());

        self::assertSame(AgentConnectionSlackWorkspaceRead::STATUS_READ, $responseDto->workspaceRead->status);
        self::assertFalse($responseDto->workspaceRead->isStale);
        self::assertSame('helper', $responseDto->botName, 'the handle of /invite, from the connection');
        self::assertSame(['announcements', 'finance', 'gone', 'support'], $this->channelNamesOf($responseDto->channels->getElements()), 'by name; a released channel the read did not return stays');
        $support = $responseDto->channels->findByChannelId('C1');
        self::assertTrue($support->botIsMember);
        self::assertSame(12, $support->memberCount);
        self::assertNotNull($support->addressId, 'released');
        self::assertSame($doneAt->getTimestamp(), $support->lastActiveAt?->getTimestamp());
        self::assertFalse($responseDto->channels->findByChannelId('C2')->botIsMember, 'the bot is not in it: not pickable');
        self::assertNull($responseDto->channels->findByChannelId('C2')->addressId);
        self::assertTrue($responseDto->channels->findByChannelId('G3')->isPrivate);
        self::assertTrue($responseDto->channels->findByChannelId('G3')->botIsMember, 'in it, not released: the "not released yet" group');
        self::assertNull($responseDto->channels->findByChannelId('C9')->memberCount, 'only the stored row: no member data');
    }

    public function testAReadIsCachedForMinutesAndRefreshAsksSlackAgain(): void
    {
        $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest());
        $listCalls = $this->countCalls('conversations.list');
        self::assertSame(1, $listCalls);

        $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest());
        self::assertSame(1, $this->countCalls('conversations.list'), 'fresh in the cache: no provider call');

        $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest(true));
        self::assertSame(2, $this->countCalls('conversations.list'), 'refresh after an /invite');

        $cacheKey = 'agentConnectionSlackWorkspace_channels_' . self::CONNECTION_ID;
        self::assertSame(AgentConnectionSlackWorkspaceService::KEEP_SECONDS, $this->workspaceService->workspaceCache->ttlSecondsByKey[$cacheKey]);
        $this->workspaceService->workspaceCache->valuesByKey[$cacheKey]['readAt'] = time() - AgentConnectionSlackWorkspaceService::FRESH_SECONDS;
        $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest());
        self::assertSame(3, $this->countCalls('conversations.list'), 'older than the fresh window: asked again');
    }

    public function testWithoutTheChannelScopesOnlyTheReleasedChannelsAreShownWithoutAnErrorOrACountedFailure(): void
    {
        $this->workspaceService->slackAdapter->answer('conversations.list', ['ok' => false, 'error' => 'missing_scope', 'needed' => 'channels:read,groups:read', 'provided' => 'chat:write']);
        $responseDto = $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest());

        self::assertSame(AgentConnectionSlackWorkspaceRead::STATUS_MISSING_SCOPE, $responseDto->workspaceRead->status);
        self::assertSame(['channels:read', 'groups:read'], $responseDto->workspaceRead->missingScopes);
        self::assertStringContainsString('install the app again', (string)$responseDto->workspaceRead->note);
        self::assertSame(['gone', 'support'], $this->channelNamesOf($responseDto->channels->getElements()), 'the released ones, from the stored rows');
        self::assertNull($responseDto->channels->findByChannelId('C1')->botIsMember, 'not known without the scope');
        self::assertSame([], $this->agentConnectionsService->recordedProviderFailures, 'not counted against the connection');
    }

    public function testA429IsCountedOnceAndItsWaitServesTheLastReadWithoutAskingSlack(): void
    {
        $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest());
        $this->workspaceService->slackAdapter->answerRateLimited('conversations.list', '42');

        $responseDto = $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest(true));
        self::assertSame(AgentConnectionSlackWorkspaceRead::STATUS_RATE_LIMITED, $responseDto->workspaceRead->status);
        self::assertSame(42, $responseDto->workspaceRead->retryAfterSeconds);
        self::assertTrue($responseDto->workspaceRead->isStale, 'the last read, marked');
        self::assertNotNull($responseDto->channels->findByChannelId('C2'), 'the workspace channels of the last read');
        self::assertSame([AgentConnectionRateLimitedException::class], $this->agentConnectionsService->recordedProviderFailures);

        $callsBefore = count($this->workspaceService->slackAdapter->calls);
        $responseDto = $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest(true));
        self::assertSame($callsBefore, count($this->workspaceService->slackAdapter->calls), 'inside the wait: no call, also not with refresh');
        self::assertSame(AgentConnectionSlackWorkspaceRead::STATUS_RATE_LIMITED, $responseDto->workspaceRead->status);
        self::assertCount(1, $this->agentConnectionsService->recordedProviderFailures, 'counted once');
    }

    public function testThePeopleOfTheWorkspaceComeWithTheirLinksAndWithoutBotsOrDeletedUsers(): void
    {
        $lastWithBot = DateTime::fromTimestamp(1_800_000_500);
        $this->workspaceService->lastInboundByAccount->addLaterOf((string)self::ADMIN_ACCOUNT_ID, $lastWithBot);
        $responseDto = $this->controller->listAgentConnectionSlackUsers($this->workspaceRequest());

        self::assertSame(AgentConnectionSlackWorkspaceRead::STATUS_READ, $responseDto->workspaceRead->status);
        $userIds = array_map(static fn ($slackUser): string => $slackUser->userId, $responseDto->users->getElements());
        self::assertSame(['U1', 'U2'], $userIds, 'linked first; no bot, no Slackbot, no deleted user');
        $ana = $responseDto->users->findByUserId('U1');
        self::assertSame('ana@example.com', $ana->email);
        self::assertSame(self::ADMIN_ACCOUNT_ID, $ana->accountId);
        self::assertSame(AgentConnectionAccountLink::VERIFIED_BY_EMAIL_MATCH, $ana->verificationMethod);
        self::assertSame($lastWithBot->getTimestamp(), $ana->lastWithBotAt?->getTimestamp());
        self::assertNull($responseDto->users->findByUserId('U2')->accountId, 'not linked');

        $this->workspaceService->slackAdapter->answer('users.list', ['ok' => false, 'error' => 'missing_scope', 'needed' => 'users:read']);
        $degraded = $this->controller->listAgentConnectionSlackUsers($this->workspaceRequest(true));
        self::assertSame(AgentConnectionSlackWorkspaceRead::STATUS_MISSING_SCOPE, $degraded->workspaceRead->status);
        self::assertSame(['users:read'], $degraded->workspaceRead->missingScopes);
        self::assertSame(['U1'], array_map(static fn ($slackUser): string => $slackUser->userId, $degraded->users->getElements()), 'the linked people from the stored links');
        self::assertSame('Ana', $degraded->users->findByUserId('U1')->name);
        self::assertSame([], $this->agentConnectionsService->recordedProviderFailures);
    }

    public function testAReleaseIsTakenBackAndAudited(): void
    {
        $requestDto = new AdminAgentConnectionAddressRemovePostRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->externalAddress = 'C1';
        $responseDto = $this->controller->removeAgentConnectionAddress($requestDto);

        self::assertSame(['C9'], array_map(static fn (AgentConnectionAddress $agentConnectionAddress): string => (string)$agentConnectionAddress->externalAddress, $responseDto->addresses->getElements()));
        self::assertStringContainsString('removed the release of channel C1', (string)$this->actionsService->lastRecordedAction()?->outcomeText);
        self::assertSame(['C1'], DDDService::instance()->getService(AgentConnectionInboundService::class)->endedChannelIds, 'the running conversations of the channel end with its release');

        $this->expectException(NotFoundException::class);
        $this->controller->removeAgentConnectionAddress($requestDto);
    }

    public function testAChatUserIsUnlinkedAndAnUnknownOneIsNotFound(): void
    {
        $requestDto = new AdminAgentConnectionAccountLinkRemovePostRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->externalUserId = 'U1';
        $responseDto = $this->controller->unlinkAgentConnectionAccount($requestDto);

        self::assertInstanceOf(AgentConnectionAccountLinks::class, $responseDto->accountLinks);
        self::assertSame(0, $responseDto->accountLinks->count());
        self::assertStringContainsString('unlinked chat user U1', (string)$this->actionsService->lastRecordedAction()?->outcomeText);

        $this->expectException(NotFoundException::class);
        $this->controller->unlinkAgentConnectionAccount($requestDto);
    }

    public function testTheChoicesOfTheFormComeFromTheHostAndDefaultToNone(): void
    {
        $requestDto = new AdminAgentConnectionGetRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $responseDto = $this->controller->listAgentConnectionAddressChoices($requestDto);
        self::assertSame(0, $responseDto->rightChoices->count(), 'the package names no rights');
        self::assertSame(0, $responseDto->purposeChoices->count(), 'and no purposes');
        self::assertSame([(string)self::ADMIN_ACCOUNT_ID], array_map(static fn (AgentConnectionAddressChoice $choice): string => $choice->value, $responseDto->accountChoices->getElements()), 'only the signed-in account, as the link route allows');

        $rightChoices = new AgentConnectionAddressChoices();
        $rightChoice = AgentConnectionAddressChoice::of('manageInvoices', 'Invoices');
        $rightChoices->add($rightChoice);
        $this->controller->rightChoices = $rightChoices;
        $responseDto = $this->controller->listAgentConnectionAddressChoices($requestDto);
        self::assertTrue($responseDto->rightChoices->hasValue('manageInvoices'));
    }

    public function testEveryNewRouteAsksTheHostsAccessHookFirst(): void
    {
        $this->controller->accessAllowed = false;
        foreach ($this->newRouteCalls() as $routeName => $routeCall) {
            $callsBefore = $this->controller->accessHookCalls;
            try {
                $routeCall();
                self::fail("$routeName ran without the host's access");
            } catch (ForbiddenException) {
            }
            self::assertSame($callsBefore + 1, $this->controller->accessHookCalls, $routeName);
        }
        self::assertSame([], $this->workspaceService->slackAdapter->calls, 'no provider call before the access');
        self::assertSame(2, $this->agentConnectionsService->addresses->count(), 'nothing removed');
    }

    public function testOnlyAManagerOfSystemConnectionsReachesTheRoutesAndTheWorkspaceRoutesNeedASlackBot(): void
    {
        $this->controller->holdsSystemRight = false;
        foreach ($this->newRouteCalls() as $routeName => $routeCall) {
            try {
                $routeCall();
                self::fail("$routeName ran for an account without the system right");
            } catch (NotFoundException) {
            }
        }

        $this->controller->holdsSystemRight = true;
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        try {
            $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest());
            self::fail('a workspace read of a connection that is no Slack bot');
        } catch (BadRequestException) {
        }
        self::assertSame([], $this->workspaceService->slackAdapter->calls);
    }

    public function testTheListOverviewCountsTheReleasedChannelsAndNamesThePostingOnes(): void
    {
        $agentConnectionChannelsOverview = AgentConnectionChannelsOverview::ofAddresses(self::CONNECTION_ID, $this->agentConnectionsService->addresses);
        self::assertSame(2, $agentConnectionChannelsOverview->releasedChannelCount);
        self::assertSame(['#support'], array_map(static fn (AgentConnectionAddress $agentConnectionAddress): string => (string)$agentConnectionAddress->displayName, $agentConnectionChannelsOverview->postingChannels->getElements()));
        self::assertSame(0, AgentConnectionChannelsOverview::ofAddresses(self::CONNECTION_ID, AgentConnectionAddresses::newInstance())->releasedChannelCount);
    }

    /** @return array<string, callable> the new routes, each with a valid request */
    protected function newRouteCalls(): array
    {
        $removeAddressRequest = new AdminAgentConnectionAddressRemovePostRequestDto();
        $removeAddressRequest->connectionId = self::CONNECTION_ID;
        $removeAddressRequest->externalAddress = 'C1';
        $removeLinkRequest = new AdminAgentConnectionAccountLinkRemovePostRequestDto();
        $removeLinkRequest->connectionId = self::CONNECTION_ID;
        $removeLinkRequest->externalUserId = 'U1';
        $choicesRequest = new AdminAgentConnectionGetRequestDto();
        $choicesRequest->connectionId = self::CONNECTION_ID;
        return [
            'slack channels' => fn () => $this->controller->listAgentConnectionSlackChannels($this->workspaceRequest()),
            'slack users' => fn () => $this->controller->listAgentConnectionSlackUsers($this->workspaceRequest()),
            'address choices' => fn () => $this->controller->listAgentConnectionAddressChoices($choicesRequest),
            'remove address' => fn () => $this->controller->removeAgentConnectionAddress($removeAddressRequest),
            'unlink account' => fn () => $this->controller->unlinkAgentConnectionAccount($removeLinkRequest),
        ];
    }

    public function testTheChannelOverviewOfTheListIsOnlyForTheSystemRight(): void
    {
        $this->agentConnectionsService->usableConnections = [$this->agentConnection];
        $this->controller->holdsSystemRight = false;
        $responseDto = $this->controller->listAgentConnections(new AdminAgentConnectionsGetRequestDto());
        $this->assertCount(1, $responseDto->connections, 'the bot released to a space of the account is listed');
        $this->assertSame(0, $responseDto->channelsOverviews->count(), 'a space member without the system right gets no channel overview');

        $this->agentConnectionsService->usableConnections = [];
        $this->agentConnectionsService->systemConnections = [$this->agentConnection];
        $this->controller->holdsSystemRight = true;
        $responseDto = $this->controller->listAgentConnections(new AdminAgentConnectionsGetRequestDto());
        $this->assertSame(1, $responseDto->channelsOverviews->count());
    }

    public function testTheDetailCarriesChannelsAndLinksOnlyForAManager(): void
    {
        $detailRequest = new AdminAgentConnectionGetRequestDto();
        $detailRequest->connectionId = self::CONNECTION_ID;
        $managerDetail = $this->controller->getAgentConnection($detailRequest);
        self::assertSame(2, $managerDetail->addresses?->count());
        self::assertSame(1, $managerDetail->accountLinks?->count());

        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->agentConnectionId = self::CONNECTION_ID;
        $agentConnectionRelease->agentSpaceId = 13;
        $this->agentConnectionsService->accessRelease = $agentConnectionRelease;
        $this->controller->holdsSystemRight = false;
        $memberDetail = $this->controller->getAgentConnection($detailRequest);
        self::assertSame(self::CONNECTION_ID, $memberDetail->connection->connectionId, 'a space member still reads the connection');
        self::assertNull($memberDetail->addresses, 'but not its channels with their rights and purposes');
        self::assertNull($memberDetail->accountLinks, 'nor which chat user is which account');
    }

    public function testAPostingUseCountsWhateverTheBehaviour(): void
    {
        $this->addAddress('C5', '#quiet', AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED, AgentConnectionAddress::USE_APPROVALS);
        $this->addAddress('C6', '#legacy', AgentConnectionAddress::BEHAVIOUR_ANSWER_MENTIONS, AgentConnectionAddress::USE_ESCALATIONS);
        $agentConnectionChannelsOverview = AgentConnectionChannelsOverview::ofAddresses(self::CONNECTION_ID, $this->agentConnectionsService->addresses);
        $postingChannelIds = array_map(static fn (AgentConnectionAddress $agentConnectionAddress): string => (string)$agentConnectionAddress->externalAddress, $agentConnectionChannelsOverview->postingChannels->getElements());
        $this->assertSame(['C1', 'C5', 'C6'], array_values($postingChannelIds), 'since 0.33 the posting use is independent of the behaviour: READ_WHEN_ASKED and a legacy ANSWER_MENTIONS row keep their stored use');
    }

    public function testAnUnlinkTheHostRefusesIsForbidden(): void
    {
        $this->controller->mayUnlink = false;
        $requestDto = new AdminAgentConnectionAccountLinkRemovePostRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->externalUserId = 'U1';
        try {
            $this->controller->unlinkAgentConnectionAccount($requestDto);
            $this->fail('the host hook refuses');
        } catch (ForbiddenException) {
        }
        $this->assertSame(1, $this->agentConnectionsService->accountLinks->count());
    }

    protected function workspaceRequest(bool $refresh = false): AdminAgentConnectionSlackWorkspaceGetRequestDto
    {
        $requestDto = new AdminAgentConnectionSlackWorkspaceGetRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->refresh = $refresh;
        return $requestDto;
    }

    protected function addAddress(string $channelId, string $displayName, string $behaviour, string $postingUse): void
    {
        $agentConnectionAddress = AgentConnectionAddress::newInstance();
        $agentConnectionAddress->id = 300 + $this->agentConnectionsService->addresses->count();
        $agentConnectionAddress->agentConnectionId = self::CONNECTION_ID;
        $agentConnectionAddress->externalAddress = $channelId;
        $agentConnectionAddress->displayName = $displayName;
        $agentConnectionAddress->behaviour = $behaviour;
        $agentConnectionAddress->postingUse = $postingUse;
        $this->agentConnectionsService->addresses->add($agentConnectionAddress);
    }

    protected function countCalls(string $method): int
    {
        return count(array_filter($this->workspaceService->slackAdapter->getCalledMethods(), static fn (string $calledMethod): bool => $calledMethod === $method));
    }

    /** @return string[] */
    protected function channelNamesOf(array $agentConnectionSlackChannels): array
    {
        return array_map(static fn ($agentConnectionSlackChannel): string => $agentConnectionSlackChannel->name, $agentConnectionSlackChannels);
    }
}
