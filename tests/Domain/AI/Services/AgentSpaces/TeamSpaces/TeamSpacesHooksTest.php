<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces\TeamSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchorsConfiguration;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceDescription;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovePreviewsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The team-space hooks without a database: the keys hook's default is the configured key for a member (an existing
 * host is unchanged), its answer is guarded (valid keys once, an exception denies), the description hook falls back to
 * the configuration, a kind beside the application's spaces leaves no anchored default, and the move preview names
 * exactly one target.
 */
class TeamSpacesHooksTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
    }

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testTheKeysHookDefaultsToTheConfiguredKeyOfAMember(): void
    {
        $agentSpaceAnchorsService = new ConfiguredAudienceMemberAgentSpaceAnchorsService();
        $agentSpaceAnchorsService->memberAccountIds = [7];
        self::assertSame(['INTERNAL_ADMINS'], $agentSpaceAnchorsService->findSharedAudienceKeysOfAccount($this->buildAccount(7)));
        self::assertSame([], $agentSpaceAnchorsService->findSharedAudienceKeysOfAccount($this->buildAccount(8)));
        self::assertTrue($agentSpaceAnchorsService->isMemberOfSharedAudienceOrDenied($this->buildAccount(7), 'INTERNAL_ADMINS'));
        self::assertFalse($agentSpaceAnchorsService->isMemberOfSharedAudienceOrDenied($this->buildAccount(7), 'customer-42'));
        self::assertSame('shared:INTERNAL_ADMINS', $agentSpaceAnchorsService->findDefaultAgentSpaceKeyOfAccount($this->buildAccount(7))?->toString(), 'the default as before');
        self::assertTrue($agentSpaceAnchorsService->isAllowedToUsePersonalSpaceOrDenied($this->buildAccount(7)), 'the personal default as before');

        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', false);
        self::assertSame([], $agentSpaceAnchorsService->findSharedAudienceKeysOfMember($this->buildAccount(7)), 'the shared kind off: no key');
    }

    public function testTheAnswerOfTheKeysHookIsGuardedAndAnExceptionDenies(): void
    {
        $agentSpaceAnchorsService = new ConfiguredAudienceMemberAgentSpaceAnchorsService();
        $agentSpaceAnchorsService->audienceKeysByAccountId = [7 => ['customer-42', 'bad key!', 'customer-42', 13, 'customer-43']];
        self::assertSame(['customer-42', 'customer-43'], $agentSpaceAnchorsService->findSharedAudienceKeysOfMember($this->buildAccount(7)));
        self::assertSame('shared:customer-42', $agentSpaceAnchorsService->findDefaultAgentSpaceKeyOfAccount($this->buildAccount(7))?->toString(), 'the first key is the default');
        self::assertSame([], $agentSpaceAnchorsService->findSharedAudienceKeysOfMember(new Account()), 'an account without id has none');

        $agentSpaceAnchorsService->keysHookThrows = true;
        self::assertSame([], $agentSpaceAnchorsService->findSharedAudienceKeysOfMember($this->buildAccount(7)));
        self::assertFalse($agentSpaceAnchorsService->isMemberOfSharedAudienceOrDenied($this->buildAccount(7), 'customer-42'));
    }

    public function testTheDescriptionHookNamesATeamSpaceAndFallsBackToTheConfiguration(): void
    {
        $agentSpaceAnchorsService = new ConfiguredAudienceMemberAgentSpaceAnchorsService();
        $agentSpaceAnchorsService->descriptionsByAudienceKey = ['customer-42' => AgentSpaceDescription::fromLabelAndIcon('Team Acme', null, 'Teams')];
        $description = $agentSpaceAnchorsService->describeSharedAgentSpaceOfAccountOrDefault($this->buildAccount(7), 'customer-42');
        self::assertSame(['Team Acme', AgentSpaceAnchorsConfiguration::DEFAULT_SHARED_SPACE_ICON, 'Teams'], [$description->label, $description->icon, $description->groupLabel]);
        $configured = $agentSpaceAnchorsService->describeSharedAgentSpaceOfAccountOrDefault($this->buildAccount(7), 'customer-43');
        self::assertSame(AgentSpaceAnchorsConfiguration::DEFAULT_SHARED_SPACE_NAME, $configured->label, 'the default: the configured name');
        self::assertSame(AgentSpaceAnchorsConfiguration::DEFAULT_SHARED_SPACE_NAME, $agentSpaceAnchorsService->describeSharedAgentSpaceOfAccountOrDefault(null, 'customer-42')->label, 'no account: the configured name');
        $agentSpaceAnchorsService->descriptionHookThrows = true;
        self::assertSame(AgentSpaceAnchorsConfiguration::DEFAULT_SHARED_SPACE_NAME, $agentSpaceAnchorsService->describeSharedAgentSpaceOfAccountOrDefault($this->buildAccount(7), 'customer-42')->label, 'a throwing hook keeps the default');
    }

    public function testAKindBesideTheApplicationsSpacesLeavesNoAnchoredDefault(): void
    {
        self::assertFalse(AgentSpaceAnchorsConfiguration::fromArray(['shared' => ['enabled' => true]])->isSharedBesideApplicationSpaces(), 'default false');
        self::assertFalse(AgentSpaceAnchorsConfiguration::fromArray(['shared' => ['besideApplicationSpaces' => true]])->isSharedBesideApplicationSpaces(), 'nothing while the kind is off');
        $configuration = AgentSpaceAnchorsConfiguration::fromArray(['shared' => ['enabled' => true, 'besideApplicationSpaces' => true]]);
        self::assertTrue($configuration->isSharedBesideApplicationSpaces());
        self::assertTrue($configuration->isKindBesideApplicationSpaces(AgentSpaceAnchor::KIND_SHARED));
        self::assertFalse($configuration->isKindBesideApplicationSpaces(AgentSpaceAnchor::KIND_PERSONAL));

        $agentSpaceAnchorsService = new ConfiguredAudienceMemberAgentSpaceAnchorsService();
        $agentSpaceAnchorsService->audienceKeysByAccountId = [7 => ['customer-42']];
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.besideApplicationSpaces', true);
        self::assertNull($agentSpaceAnchorsService->findDefaultAgentSpaceKeyOfAccount($this->buildAccount(7)), 'a start without a key stays in the application\'s space');
    }

    public function testThePreviewNamesExactlyOneTargetAndTheOwnersOwnConnectionNeedsATargetNobodyElseReads(): void
    {
        $agentSpaceMovePreviewsService = new AgentSpaceMovePreviewsService();
        $aIConversation = new AIConversation();
        $aIConversation->id = 5;
        foreach ([[null, null], [AgentSpaceKey::forPersonal(), 61], [null, 0]] as [$agentSpaceKey, $targetAgentSpaceId]) {
            try {
                $agentSpaceMovePreviewsService->buildMovePreview($aIConversation, $this->buildAccount(7), $agentSpaceKey, $targetAgentSpaceId);
                self::fail('exactly one target');
            } catch (BadRequestException $badRequestException) {
                self::assertSame(AgentSpaceMovePreviewsService::ONE_TARGET_REQUIRED_MESSAGE, $badRequestException->getMessage());
            }
        }
        $ownConnection = new AgentConnection();
        $ownConnection->accountId = 7;
        $ownConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $isUsable = new ReflectionMethod($agentSpaceMovePreviewsService, 'isConnectionUsableInTargetAgentSpace');
        self::assertTrue($isUsable->invoke($agentSpaceMovePreviewsService, $ownConnection, 7, null, false), 'the own connection where nobody else reads');
        self::assertFalse($isUsable->invoke($agentSpaceMovePreviewsService, $ownConnection, 7, null, true), 'not where others read, without a release');
        self::assertFalse($isUsable->invoke($agentSpaceMovePreviewsService, $ownConnection, 8, null, false), 'another account\'s connection');
    }

    protected function buildAccount(int $accountId): Account
    {
        $account = new Account();
        $account->id = $accountId;
        return $account;
    }
}
