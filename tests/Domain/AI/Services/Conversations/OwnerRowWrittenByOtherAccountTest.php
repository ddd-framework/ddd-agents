<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use PHPUnit\Framework\TestCase;

/**
 * A customer drive whose signed-in account is not the conversation's own account (an application whose write rule
 * lets a parent account or a colleague write) marks its owner row as written by another account; the conversation's
 * own account, an admin drive, a platform row and a row a verified admin typed are not marked so.
 */
class OwnerRowWrittenByOtherAccountTest extends TestCase
{
    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        $this->accountBefore = AuthService::instance()->getAccount();
    }

    protected function tearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
    }

    public function testOnlyACustomerDriveOfAnotherAccountIsMarked(): void
    {
        $conversation = AIConversation::newInstance();
        $conversation->accountId = 11;
        $service = new class extends AIConversationAgentService {
            public function decide(AIConversation $conversation, bool $isAdminDrive, bool $messageWrittenByPlatform, ?int $adminAccountIdOfOwnerInput): bool
            {
                return $this->isOwnerRowWrittenByOtherAccount($conversation, $isAdminDrive, $messageWrittenByPlatform, $adminAccountIdOfOwnerInput);
            }
        };

        $this->signIn(11);
        self::assertFalse($service->decide($conversation, false, false, null), 'the conversation\'s own account');

        $this->signIn(12);
        self::assertTrue($service->decide($conversation, false, false, null), 'a parent account or a colleague');
        self::assertFalse($service->decide($conversation, true, false, null), 'an admin drive impersonates the owner');
        self::assertFalse($service->decide($conversation, false, true, null), 'a platform row is marked as such');
        self::assertFalse($service->decide($conversation, false, false, 99), 'a verified admin\'s row is stamped as such');
    }

    protected function signIn(int $accountId): void
    {
        $account = new Account();
        $account->id = $accountId;
        AuthService::instance()->setAccount($account);
    }
}
