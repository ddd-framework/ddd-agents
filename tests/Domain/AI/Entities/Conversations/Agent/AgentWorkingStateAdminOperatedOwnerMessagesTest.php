<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AdminOperatedOwnerMessages;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The stamp "a verified admin sent this owner input" on the working state: one entry per row index with the row's id
 * and the admin's account id, read only for the row it names — execution state of this process, never stored (3.28.0).
 */
class AgentWorkingStateAdminOperatedOwnerMessagesTest extends UnitTestCase
{
    public function testAStampIsReadForItsRowOnly(): void
    {
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(4, 104, 9);

        self::assertSame(9, $agentWorkingState->findAdminAccountIdOfOwnerMessage(4, 104));
        self::assertNull($agentWorkingState->findAdminAccountIdOfOwnerMessage(5, 105), 'another row carries no stamp');
        self::assertNull($agentWorkingState->findAdminAccountIdOfOwnerMessage(4, 222), 'the same index re-issued after an edit is another row');
    }

    public function testASecondStampOfTheSameIndexReplacesTheFirst(): void
    {
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(4, 104, 9);
        $agentWorkingState->markOwnerMessageOperatedByAdmin(4, 104, 11);

        self::assertSame(1, $agentWorkingState->getAdminOperatedOwnerMessages()->count());
        self::assertSame(11, $agentWorkingState->findAdminAccountIdOfOwnerMessage(4, 104));
    }

    public function testTheStampIsNeverWrittenAndAStoredOneIsNeverRead(): void
    {
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(0, 100, 9);

        // execution state only: the repository shape carries the key as null, which deletes a value stored before
        self::assertSame(['adminOperatedOwnerMessages' => null], $agentWorkingState->buildSlice(AgentAdminOperatedOwnerInputService::WORKING_STATE_SLICE_KEY));
        self::assertNull($agentWorkingState->mapToRepository()['adminOperatedOwnerMessages']);

        $rehydratedWorkingState = new AgentWorkingState();
        $rehydratedWorkingState->mapFromRepository(['adminOperatedOwnerMessages' => ['3' => ['messageId' => 103, 'adminAccountId' => 9]]]);
        self::assertNull($rehydratedWorkingState->adminOperatedOwnerMessages, 'a stamp stored before 3.28.0 is ignored');
        self::assertNull($rehydratedWorkingState->findAdminAccountIdOfOwnerMessage(3, 103));
    }

    public function testTheStampIsAWorkingStateSliceOfItsOwn(): void
    {
        self::assertContains(AgentAdminOperatedOwnerInputService::WORKING_STATE_SLICE_KEY, AgentWorkingState::REPOSITORY_KEYS);
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(4, 104, 9);
        $agentWorkingState->markOwnerMessageWrittenByPlatform(4);
        self::assertSame(['platformWrittenOwnerMessageIndexes' => [4]], $agentWorkingState->buildSlice('platformWrittenOwnerMessageIndexes'), 'the platform-written marker is another slice');
        self::assertNotContains('adminOperatedOwnerMessages', array_keys(array_filter($agentWorkingState->mapToRepository(), static fn (mixed $value): bool => $value !== null)));
    }
}
