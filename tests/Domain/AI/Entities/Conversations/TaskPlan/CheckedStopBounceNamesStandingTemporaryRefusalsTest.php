<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\TaskPlan;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentCheckedStopPolicy;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The group "Items you tick" of the checked-stop bounce: one sentence per way out (work not done yet: do it and tick it;
 * cannot be done: blocked; does not apply: not_applicable) — and, only while the turn holds a call the platform refused
 * for now and nothing ran since, the sentence that names that call and asks for its item blocked and retryable instead
 * of a repeat.
 */
class CheckedStopBounceNamesStandingTemporaryRefusalsTest extends UnitTestCase
{
    protected const string REFUSAL_SENTENCE = ' A call the platform refused in this turn (shell) was not run: do not repeat it — mark its item {"updates":[{"task":"<number>","status":"blocked","statusNote":"<the refusal in one line>","retryable":true}]}.';

    protected function buildTaskPlan(): TaskPlan
    {
        return TaskPlan::fromRepositoryArray(['items' => [
            ['text' => 'Command 1', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE, 'statusNote' => 'job #215'],
            ['text' => 'Command 3', 'key' => '3', 'status' => TaskPlanItem::STATUS_OPEN],
        ], 'highestItemKeyNumber' => 3]);
    }

    public function testTheGroupOfTheItemsYouTickNamesEachWayOut(): void
    {
        $bounceText = AgentCheckedStopPolicy::buildCheckedStopBounceText($this->buildTaskPlan());

        self::assertStringStartsWith('Your task plan still has OPEN items. Your previous answer was discarded: it ended the turn while they are open and asked the owner nothing.', $bounceText);
        self::assertStringContainsString(
            " Items you tick: 3 'Command 3'. For each, use set_task_status."
                . ' An item whose work you have not done yet: do it now, then tick it: {"updates":[{"task":"<number>","status":"done","statusNote":"<one line: what you produced/found>"}]}.'
                . ' An item that cannot be done: {"updates":[{"task":"<number>","status":"blocked","statusNote":"<the concrete obstacle>","requiresUserAction":true|false,"retryable":true|false}]}.'
                . ' An item that does not apply to this workspace: {"updates":[{"task":"<number>","status":"not_applicable","statusNote":"<why it does not apply>"}]}.'
                . ' An item only the owner\'s reply can resolve',
            $bounceText
        );
        self::assertStringNotContainsString('A call the platform refused', $bounceText, 'no refusal stands');
    }

    public function testAStandingTemporaryRefusalIsNamedBeforeTheOtherWaysOut(): void
    {
        $bounceText = AgentCheckedStopPolicy::buildCheckedStopBounceText($this->buildTaskPlan(), false, ['shell']);

        self::assertStringContainsString(" Items you tick: 3 'Command 3'. For each, use set_task_status." . self::REFUSAL_SENTENCE . ' An item whose work you have not done yet', $bounceText);
    }

    public function testABusyServiceRefusalIsToldToWaitAndRetryNotToStop(): void
    {
        $bounceText = AgentCheckedStopPolicy::buildCheckedStopBounceTextWithBusyServiceRefusals($this->buildTaskPlan(), false, ['shell', 'editImage'], ['editImage']);

        self::assertStringContainsString(self::REFUSAL_SENTENCE, $bounceText, 'the other refusal keeps its sentence');
        self::assertStringContainsString(
            ' A call a busy service refused in this turn (editImage) was not run: wait the time its refusal named and call it again; once it is refused with "stop retrying it in this turn", mark its item',
            $bounceText
        );
        self::assertStringNotContainsString('(shell, editImage)', $bounceText, 'a busy service\'s refusal is named apart');
    }
}
