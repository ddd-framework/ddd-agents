<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Who stamps an owner input as an admin's: only a verified admin operating the session of an HTTP request (the
 * impersonating admin first, else an authenticated admin), never a schedule's run, a relayed channel or a process
 * without a request; the stamp names the row by index and id.
 */
class AgentAdminOperatedOwnerInputServiceTest extends UnitTestCase
{
    protected const int ADMIN_ACCOUNT_ID = 9;
    protected const int OWNER_ACCOUNT_ID = 21;

    protected function tearDown(): void
    {
        AuthService::clearAuthenticatedAccounts();
        parent::tearDown();
    }

    public function testTheImpersonatingAdminIsTheOperatingAdmin(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $this->authenticate(self::OWNER_ACCOUNT_ID, self::ADMIN_ACCOUNT_ID);
        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOperatingCurrentRequest());
    }

    public function testAnAuthenticatedAdminIsTheOperatingAdmin(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $this->authenticate(self::ADMIN_ACCOUNT_ID, null);
        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOperatingCurrentRequest());
    }

    public function testTheOwnersOwnSessionAndAnUnverifiedAdminHaveNone(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $this->authenticate(self::OWNER_ACCOUNT_ID, null);
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOperatingCurrentRequest());

        $this->authenticate(self::OWNER_ACCOUNT_ID, 77);
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOperatingCurrentRequest(), 'an impersonating account without full admin access');
    }

    public function testAProcessWithoutAnHttpRequestHasNone(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $agentAdminOperatedOwnerInputService->handlesHttpRequest = false;
        $this->authenticate(self::ADMIN_ACCOUNT_ID, null);
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOperatingCurrentRequest(), 'a worker, cron or console command');

        /** @var AgentAdminOperatedOwnerInputService $packageService */
        $packageService = DDDService::instance()->getService(AgentAdminOperatedOwnerInputService::class);
        self::assertNull($packageService->findAdminAccountIdOperatingCurrentRequest(), 'the test process serves no request');
    }

    public function testADriveStampsOnlyAnAdminOperatedSessionOfTheOwnersOwnChannel(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $this->authenticate(self::ADMIN_ACCOUNT_ID, null);

        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOfDriveOwnerInput(true, null, null, OwnerDevice::adminConsole()));
        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOfDriveOwnerInput(true, null, null, null));
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfDriveOwnerInput(false, null, null, null), 'not an admin-operated session');
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfDriveOwnerInput(true, AIConversation::INITIATOR_TYPE_SCHEDULE, null, null), 'a schedule run');
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfDriveOwnerInput(true, null, 33, null), 'a run of a schedule');
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfDriveOwnerInput(true, null, null, OwnerDevice::phoneCall()), 'a phone call');
        $chatConnectionDevice = new OwnerDevice();
        $chatConnectionDevice->kind = OwnerDevice::KIND_CHAT_CONNECTION;
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfDriveOwnerInput(true, null, null, $chatConnectionDevice), 'a chat connection');
    }

    public function testOnlyASignalTheClientPostsIsStamped(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $this->authenticate(self::OWNER_ACCOUNT_ID, self::ADMIN_ACCOUNT_ID);

        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOfInjectedSignal(AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, null));
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfInjectedSignal(AIConversationMessage::SIGNAL_SOURCE_MID_TURN_OWNER_INBOUND, null), 'a signal of the loop');
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfInjectedSignal('NO_SUCH_SOURCE', null), 'an unknown source');
    }

    public function testTheStampLivesInThisProcessAndInTheCacheNeverInTheStoredWorkingState(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $conversation = new AIConversation();
        $conversation->id = 70;
        $ownerRow = AIConversationMessage::newInstance();
        $ownerRow->indexInConversation = 4;
        $ownerRow->id = 104;

        $agentAdminOperatedOwnerInputService->stampOwnerInputOperatedByAdmin($conversation, $ownerRow, self::ADMIN_ACCOUNT_ID);
        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($conversation, 4, 104));
        self::assertSame([4 => ['messageId' => 104, 'adminAccountId' => self::ADMIN_ACCOUNT_ID]], $agentAdminOperatedOwnerInputService->cachedStampsByConversationId[70], 'the cache carries the map keyed by the row index');
        self::assertSame(['adminOperatedOwnerMessages' => null], $conversation->getAgentWorkingState()->buildSlice('adminOperatedOwnerMessages'), 'nothing about an admin is stored');
        self::assertArrayNotHasKey('adminOperatedOwnerMessages', array_filter($conversation->getAgentWorkingState()->mapToRepository(), static fn (mixed $value): bool => $value !== null));

        $unpersistedRow = AIConversationMessage::newInstance();
        $unpersistedRow->indexInConversation = 5;
        $agentAdminOperatedOwnerInputService->stampOwnerInputOperatedByAdmin($conversation, $unpersistedRow, self::ADMIN_ACCOUNT_ID);
        self::assertCount(1, $agentAdminOperatedOwnerInputService->cachedStampsByConversationId[70], 'a row without an id is not stamped');
    }

    public function testAWorkerFindsTheStampInTheCacheAndTheFinishedTurnDeletesIt(): void
    {
        $agentAdminOperatedOwnerInputService = $this->buildService();
        $dispatchingConversation = new AIConversation();
        $dispatchingConversation->id = 70;
        foreach ([[4, 104], [9, 109]] as [$messageIndex, $messageId]) {
            $ownerRow = AIConversationMessage::newInstance();
            $ownerRow->indexInConversation = $messageIndex;
            $ownerRow->id = $messageId;
            $agentAdminOperatedOwnerInputService->stampOwnerInputOperatedByAdmin($dispatchingConversation, $ownerRow, self::ADMIN_ACCOUNT_ID);
        }

        // the worker loads the conversation fresh: no stamp on its working state, the cache carries it
        $workerConversation = new AIConversation();
        $workerConversation->id = 70;
        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($workerConversation, 4, 104));
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($workerConversation, 4, 999), 'another row at the index');

        $agentAdminOperatedOwnerInputService->forgetStampsAnsweredByTurn($workerConversation, 4);
        self::assertNull($agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($workerConversation, 4, 104), 'the answered row: execution state ended');
        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput($workerConversation, 9, 109), 'a newer row waits for its own turn');

        $agentAdminOperatedOwnerInputService->forgetStampsAnsweredByTurn($workerConversation, 9);
        self::assertArrayNotHasKey(70, $agentAdminOperatedOwnerInputService->cachedStampsByConversationId, 'the entry is deleted');
    }

    public function testAMissIsNoAdmin(): void
    {
        $conversation = new AIConversation();
        $conversation->id = 71;
        self::assertNull($this->buildService()->findAdminAccountIdOfOwnerInput($conversation, 4, 104));
    }

    protected function buildService(): AgentAdminOperatedOwnerInputServiceDouble
    {
        $agentAdminOperatedOwnerInputServiceDouble = new AgentAdminOperatedOwnerInputServiceDouble();
        $agentAdminOperatedOwnerInputServiceDouble->verifiedAdminAccountIds = [self::ADMIN_ACCOUNT_ID];
        return $agentAdminOperatedOwnerInputServiceDouble;
    }

    protected function authenticate(int $accountId, ?int $impersonatingAdminAccountId): void
    {
        AuthService::clearAuthenticatedAccounts();
        $account = Account::newInstance();
        $account->id = $accountId;
        AuthService::instance()->setAccount($account);
        if ($impersonatingAdminAccountId !== null) {
            $adminAccount = Account::newInstance();
            $adminAccount->id = $impersonatingAdminAccountId;
            AuthService::instance()->setAdminAccount($adminAccount);
        }
    }
}
