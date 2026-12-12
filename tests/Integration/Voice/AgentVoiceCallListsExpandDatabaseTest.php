<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Voice;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Voice\Calls\DBAgentVoiceCallModel;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\AI\Services\Voice\AgentVoiceCallsService;
use DDD\Domain\Base\Entities\QueryOptions\ExpandDefinitions;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Voice\Dtos\AdminAgentVoiceCallsGetRequestDto;
use DDD\Presentation\Mcp\Client\Voice\AgentVoiceMCPPackage;
use DDD\Presentation\Mcp\Client\Voice\Dtos\AgentVoiceCallsGetRequestDto;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithoutReadersOfAllRowsDouble;
use DDD\Tests\Agents\Integration\AgentSpaces\Anchors\MemberListAgentSpaceAnchorsService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestEnvironment;
use DDD\Tests\Agents\Voice\Support\AgentVoiceTestConfiguration;
use Symfony\Component\HttpFoundation\Request;

/**
 * The two call lists against the database, on both engines — `GET …/calls` of the admin trait and the tool
 * `getVoiceCalls` — expand the calls they read: the call's conversation and its space come from the database join,
 * the space's `agentSpaceChoice` (loaded by a method) only from the expand. Asked with
 * `expand=aiConversation(expand=agentSpace(expand=agentSpaceChoice))`, each call carries the choice of its space.
 */
class AgentVoiceCallListsExpandDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 41;

    protected const int CONVERSATION_ID = 451;

    protected const int CALL_ID = 61;

    protected const string CALLS_EXPAND = 'aiConversation(expand=agentSpace(expand=agentSpaceChoice))';

    protected MemberListAgentSpaceAnchorsService $agentSpaceAnchorsService;

    /** @var array<string, mixed>|null what Config held before the voice channel was switched on */
    protected ?array $configValuesBeforeVoice = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The fixture application anchors its spaces on its own entity: an application of that kind keeps the anchored spaces switched off.');
        }
        AgentSpaceAnchorsService::forgetAnchorCaches();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
        // the space is the conversation's parent: a request expands it only where the application allows the expand of
        // parent relations (the framework's default refuses it with 400)
        Config::overrideSettingForTest('Base.QueryOptions.expandOnParentElements', true);
        $this->forgetExpandDefinitions();
        $this->configValuesBeforeVoice = AgentVoiceTestConfiguration::declareAgentVoiceConfiguration(AgentVoiceTestConfiguration::buildSwitchedOnConfiguration());
        $this->replaceService(AgentAccountRightsService::class, new AgentAccountRightsServiceWithoutReadersOfAllRowsDouble());
        $this->agentSpaceAnchorsService = new MemberListAgentSpaceAnchorsService();
        $this->agentSpaceAnchorsService->memberAccountIds = [self::ACCOUNT_ID];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);

        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'voice-expand@example.test']);
        $account = $this->authenticateAsAccount(self::ACCOUNT_ID);
        $personalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($account)->id;
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'accountId' => self::ACCOUNT_ID, 'agentSpaceId' => $personalAgentSpaceId]);
        $this->insertRow(DBAgentVoiceCallModel::getTableName(), [
            'id' => self::CALL_ID,
            'accountId' => self::ACCOUNT_ID,
            'aiConversationId' => self::CONVERSATION_ID,
            'voiceProvider' => 'test',
            'direction' => 'INBOUND',
            'bookedSeconds' => 0,
            'startedAt' => '2026-12-01 08:00:00',
            'endedAt' => '2026-12-01 08:05:00',
        ]);
    }

    protected function onTearDown(): void
    {
        if ($this->configValuesBeforeVoice !== null) {
            AgentVoiceTestConfiguration::restoreConfigValues($this->configValuesBeforeVoice);
        }
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
        $this->forgetExpandDefinitions();
    }

    public function testTheAdminCallListExpandsTheSpaceChoiceOfEachCallsConversation(): void
    {
        $requestDto = $this->buildRequestDto(new AdminAgentVoiceCallsGetRequestDto(), ['expand' => self::CALLS_EXPAND]);
        $responseDto = (new AdminAgentVoiceCallsFixtureController())->listAgentVoiceCalls($requestDto);

        $wireCalls = json_decode((string)$responseDto->getContent(), true, 512, JSON_THROW_ON_ERROR)['agentVoiceCalls']['elements'];
        $this->assertTheCallCarriesItsSpaceChoice($wireCalls);
    }

    public function testTheCallsToolExpandsTheSpaceChoiceOfEachCallsConversation(): void
    {
        $requestDto = $this->buildRequestDto(new AgentVoiceCallsGetRequestDto(), ['expand' => self::CALLS_EXPAND]);
        /** @var AgentVoiceCallsService $agentVoiceCallsService */
        $agentVoiceCallsService = DDDService::instance()->getService(AgentVoiceCallsService::class);
        $responseDto = (new AgentVoiceMCPPackage())->getVoiceCalls($requestDto, $agentVoiceCallsService, new AgentToolCallProvenance());

        $wireCalls = json_decode((string)$responseDto->getContent(), true, 512, JSON_THROW_ON_ERROR)['voiceCalls']['elements'];
        $this->assertTheCallCarriesItsSpaceChoice($wireCalls);
    }

    /** @param array<int, array<string, mixed>> $wireCalls */
    protected function assertTheCallCarriesItsSpaceChoice(array $wireCalls): void
    {
        self::assertCount(1, $wireCalls);
        self::assertSame(self::CALL_ID, $wireCalls[0]['id']);
        self::assertSame(self::CONVERSATION_ID, $wireCalls[0]['aiConversation']['id'] ?? null, 'the conversation comes from the join');
        $agentSpaceChoice = $wireCalls[0]['aiConversation']['agentSpace']['agentSpaceChoice'] ?? null;
        self::assertIsArray($agentSpaceChoice, 'the method-loaded choice of the space comes from the expand');
        self::assertSame(AgentSpaceAnchor::KIND_PERSONAL, $agentSpaceChoice['kind']);
        self::assertSame($this->agentSpaceAnchorsService->getConfiguration()->getPersonalSpaceName(), $agentSpaceChoice['label']);
    }

    /**
     * @template T of RequestDto
     * @param T $requestDto
     * @param array<string, string> $queryParameters
     * @return T
     */
    protected function buildRequestDto(RequestDto $requestDto, array $queryParameters): RequestDto
    {
        $requestDto->setPropertiesFromRequest(Request::create('/calls', 'GET', $queryParameters));
        return $requestDto;
    }

    protected function authenticateAsAccount(int $accountId): Account
    {
        $role = Role::newInstance();
        $role->setName('USER');
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
        return $account;
    }

    /** The expand definitions are kept per class and process; a test that switches `expandOnParentElements` reads them anew. */
    protected function forgetExpandDefinitions(): void
    {
        (fn () => static::$expandDefinitionsForClass = [])->bindTo(null, ExpandDefinitions::class)();
    }
}
