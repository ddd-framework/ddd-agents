<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\UpdateTaskPlanTool;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Services\SystemPrompts\AgentBaseSystemPromptCacheService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The plan trigger of the base prompt in both modes keeps a few short calls of the same kind the owner spelled out
 * ("start these three commands", "rename these four files") without a plan: the model makes them right away. The
 * trigger is composed in PHP and the built base prompt is cached, so the change raised both build versions of the
 * cache key. The `update_task_plan` description says the same.
 */
class TaskPlanTriggerTextTest extends UnitTestCase
{
    public function testTheTriggerByTheRequestItselfKeepsAFewShortCallsWithoutAPlan(): void
    {
        $triggerText = ArgusAIAgentConversation::buildTaskPlanTriggerText(false);

        self::assertStringContainsString(
            "(several actions, a list, \"and\" chains) — except a few short calls of the same kind the owner spelled\n  out: make those right away, without a plan — CREATE the plan BEFORE any other tool call",
            $triggerText
        );
    }

    public function testTheGuidedTriggerNamesAFewShortCallsAmongTheRequestsWithoutAPlan(): void
    {
        $triggerText = ArgusAIAgentConversation::buildTaskPlanTriggerText(true);

        self::assertStringContainsString('(each needing work of its own, not one ready-made call)', $triggerText);
        self::assertStringNotContainsString('(each made by its own call and reported on its own)', $triggerText);
        self::assertStringContainsString("a few short calls of the same kind the\n  owner spelled out (three commands, four renames), a preference", $triggerText);
        // the tick rule of the plan header, never "with your answer" (a response with a call is no final answer)
        self::assertStringContainsString('tick every item you owe in ONE call with the', $triggerText);
        self::assertStringNotContainsString('never as a step of its own', $triggerText);
    }

    public function testTheCachedBasePromptAndItsTemplateCarryTheNewBuildVersion(): void
    {
        self::assertSame('3', AgentBaseSystemPromptCacheService::BUILD_FORMAT_VERSION);
        self::assertSame('6', AgentBaseSystemPromptCacheService::TEMPLATE_BUILD_FORMAT_VERSION);
    }

    public function testTheToolDescriptionKeepsAFewShortCallsOutOfThePlan(): void
    {
        $toolSchema = UpdateTaskPlanTool::create()->toOpenAiToolSchema();

        self::assertStringStartsWith(
            'Create or change your task plan for work of several parts that each take several steps; not for a few short calls you make right away.',
            (string)($toolSchema['function']['description'] ?? '')
        );
    }
}
