<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AdminOperatedOwnerMessages;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The stamp "a verified admin sent this owner input" on the working state: one entry per row index with the row's id
 * and the admin's account id, stored as a map merged key by key, read only for the row it names.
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

    public function testTheStampRoundTripsAsAMapKeyedByTheRowIndex(): void
    {
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(0, 100, 9);
        $agentWorkingState->markOwnerMessageOperatedByAdmin(7, 107, 9);

        $sliceJson = (string)json_encode($agentWorkingState->buildSlice(AgentAdminOperatedOwnerInputService::WORKING_STATE_SLICE_KEY));
        self::assertSame(
            '{"adminOperatedOwnerMessages":{"0":{"messageId":100,"adminAccountId":9},"7":{"messageId":107,"adminAccountId":9}}}',
            $sliceJson,
            'an object keyed by the index, also for index 0: the merge patch adds keys instead of replacing a list'
        );

        $rehydratedWorkingState = new AgentWorkingState();
        $rehydratedWorkingState->mapFromRepository(json_decode((string)json_encode($agentWorkingState->mapToRepository()), true));
        self::assertSame(9, $rehydratedWorkingState->findAdminAccountIdOfOwnerMessage(0, 100));
        self::assertSame(9, $rehydratedWorkingState->findAdminAccountIdOfOwnerMessage(7, 107));
    }

    public function testAnEmptySetIsWrittenAsAnEmptyObjectThatChangesNothing(): void
    {
        $sliceJson = (string)json_encode((new AgentWorkingState())->buildSlice(AgentAdminOperatedOwnerInputService::WORKING_STATE_SLICE_KEY));
        self::assertSame('{"adminOperatedOwnerMessages":{}}', $sliceJson);
    }

    public function testAStateWithoutTheSliceOrWithBrokenEntriesReadsAsNoStamp(): void
    {
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->mapFromRepository(['platformWrittenOwnerMessageIndexes' => [4]]);
        self::assertNull($agentWorkingState->adminOperatedOwnerMessages, 'a state persisted before the stamp existed');
        self::assertNull($agentWorkingState->findAdminAccountIdOfOwnerMessage(4, 104));

        $agentWorkingState->mapFromRepository(null);
        self::assertNull($agentWorkingState->findAdminAccountIdOfOwnerMessage(4, 104));

        $agentWorkingState->mapFromRepository(['adminOperatedOwnerMessages' => [
            '3' => ['messageId' => 103, 'adminAccountId' => 9],
            'x' => ['messageId' => 1, 'adminAccountId' => 9],
            '5' => ['messageId' => 0, 'adminAccountId' => 9],
            '6' => ['messageId' => 106],
            '8' => 'broken',
        ]]);
        self::assertInstanceOf(AdminOperatedOwnerMessages::class, $agentWorkingState->adminOperatedOwnerMessages);
        self::assertSame(1, $agentWorkingState->adminOperatedOwnerMessages->count(), 'only a complete entry is a stamp');
        self::assertSame(9, $agentWorkingState->findAdminAccountIdOfOwnerMessage(3, 103));
        self::assertNull($agentWorkingState->findAdminAccountIdOfOwnerMessage(6, 106));
    }

    public function testTheStampIsAWorkingStateSliceOfItsOwn(): void
    {
        self::assertContains(AgentAdminOperatedOwnerInputService::WORKING_STATE_SLICE_KEY, AgentWorkingState::REPOSITORY_KEYS);
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(4, 104, 9);
        $agentWorkingState->markOwnerMessageWrittenByPlatform(4);
        self::assertSame(['platformWrittenOwnerMessageIndexes' => [4]], $agentWorkingState->buildSlice('platformWrittenOwnerMessageIndexes'), 'the platform-written marker is another slice');
    }
}
