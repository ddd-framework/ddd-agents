<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Mandates;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Repo\DB\Mandates\DBAgentMandateModel;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Admin\Mandates\Dtos\AdminAgentMandatesGetRequestDto;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * `GET …/agentMandates/list` against the database, on both engines: the route expands the mandates it read, so a
 * relation no database join serves (`sourceConversation`, loaded by a method of the mandate) comes with the list when
 * the request names it, and stays away when it does not.
 */
class AdminAgentMandatesListExpandDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 31;

    protected const int SOURCE_CONVERSATION_ID = 410;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'mandates@example.test']);
        $this->insertRow(DBAgentMandateModel::getTableName(), [
            'id' => 1,
            'accountId' => self::ACCOUNT_ID,
            'actionClass' => AgentMandate::ACTION_CLASSES[0],
            'scopeType' => AgentMandate::SCOPE_UNLIMITED,
            'status' => AgentMandate::STATUS_ACTIVE,
            'validFrom' => (new DateTime())->modify('-60 seconds')->format(DateTime::SIMPLE),
            'sourceConversationId' => self::SOURCE_CONVERSATION_ID,
        ]);
        $this->authenticateAsAccount(self::ACCOUNT_ID);
    }

    public function testTheListExpandsTheSourceConversationOfEachMandate(): void
    {
        $wireMandate = $this->readListedMandate(['expand' => 'sourceConversation']);

        self::assertIsArray($wireMandate['sourceConversation'] ?? null, 'the method-loaded relation comes with the list');
        self::assertSame(self::SOURCE_CONVERSATION_ID, $wireMandate['sourceConversation']['conversationId']);
    }

    public function testWithoutTheExpandTheListCarriesNoSourceConversation(): void
    {
        $wireMandate = $this->readListedMandate([]);

        self::assertSame(1, $wireMandate['id']);
        self::assertArrayNotHasKey('sourceConversation', $wireMandate);
    }

    /**
     * The one listed mandate as the wire carries it.
     *
     * @param array<string, string> $queryParameters
     * @return array<string, mixed>
     */
    protected function readListedMandate(array $queryParameters): array
    {
        $requestDto = new AdminAgentMandatesGetRequestDto();
        $requestDto->setPropertiesFromRequest(Request::create('/list', 'GET', $queryParameters));
        $responseDto = (new AdminAgentMandatesFixtureController())->listAgentMandates($requestDto);

        $wireItems = json_decode((string)$responseDto->getContent(), true, 512, JSON_THROW_ON_ERROR)['items']['elements'];
        self::assertCount(1, $wireItems);
        return $wireItems[0]['mandate'];
    }

    protected function authenticateAsAccount(int $accountId): void
    {
        $role = Role::newInstance();
        $role->setName('USER');
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
    }
}
