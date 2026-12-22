<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentModelInputTailEntry;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentMemoryRememberRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\RecurringTaskScheduleCreateRequestDto;
use DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts\ProjectNoteCreateRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The working context without a database: the package's own tools keep the conversation's space, the application's
 * tools take the context; the `[SIGNAL:working-context]` line rides the volatile tail before the clock, never the
 * cached prefix; a held context is taken by one creation only; switched off nothing is in use.
 */
class AgentWorkingContextsServiceTest extends UnitTestCase
{
    public function testThePackagesToolsKeepTheConversationsSpaceAndTheApplicationsToolsTakeTheContext(): void
    {
        $agentWorkingContextsService = new AgentWorkingContextsService();
        self::assertTrue($agentWorkingContextsService->isToolArgumentDefaultKeptOnConversationAgentSpace([AgentMemoryRememberRequestDto::class]));
        self::assertTrue($agentWorkingContextsService->isToolArgumentDefaultKeptOnConversationAgentSpace([RecurringTaskScheduleCreateRequestDto::class]));
        self::assertFalse($agentWorkingContextsService->isToolArgumentDefaultKeptOnConversationAgentSpace([ProjectNoteCreateRequestDto::class]));
        self::assertFalse($agentWorkingContextsService->isToolArgumentDefaultKeptOnConversationAgentSpace([]));
    }

    public function testTheLineRidesTheTailBeforeTheClientContextAndTheClock(): void
    {
        $agentContext = new AgentModelInput();
        $agentContext->messages = [];
        $agentContext->timezone = new \DateTimeZone('UTC');
        $agentContext->clockInstant = DateTime::fromTimestamp(1_789_000_000);
        self::assertNotContains(AgentModelInputTailEntry::KIND_WORKING_CONTEXT, $this->collectTailKinds($agentContext), 'no text, no entry');

        $agentContext->workingContextTailText = AgentWorkingContextsService::WORKING_CONTEXT_SIGNAL_PREFIX . 'the owner is looking at project:61';
        $agentContext->clientContextTailText = '[SIGNAL:client-context] page /projects/61';
        self::assertSame(
            [AgentModelInputTailEntry::KIND_WORKING_CONTEXT, AgentModelInputTailEntry::KIND_CLIENT_CONTEXT, AgentModelInputTailEntry::KIND_CLOCK, AgentModelInputTailEntry::KIND_REPLY_LANGUAGE_CUE],
            $this->collectTailKinds($agentContext)
        );
        self::assertStringNotContainsString('working-context', $agentContext->composeSystemContent(), 'never part of the cached prefix');
    }

    public function testAHeldContextIsTakenByOneCreationAndPutBackAfterTheDrive(): void
    {
        $agentWorkingContextsService = new AgentWorkingContextsService();
        $heldBefore = $agentWorkingContextsService->holdWorkingContextForNextNewConversation(null);
        self::assertNull($heldBefore);
        // nothing held: a creation writes nothing (no database is touched)
        $agentWorkingContextsService->writeHeldWorkingContextOfNewConversation(new AIConversation());
        self::assertNull($agentWorkingContextsService->holdWorkingContextForNextNewConversation(61));
        $agentWorkingContextsService->restoreHeldWorkingContext($heldBefore);
        self::assertNull($agentWorkingContextsService->holdWorkingContextForNextNewConversation(null), 'put back');
    }

    public function testSwitchedOffNoWorkingContextIsInUse(): void
    {
        $agentWorkingContextsService = new AgentWorkingContextsService();
        self::assertFalse($agentWorkingContextsService->isWorkingContextFeatureUsable());
        self::assertSame('NONE', $agentWorkingContextsService->findWorkingContextOfConversationId(1)->status);
        self::assertNull($agentWorkingContextsService->buildWorkingContextTailText(new AIConversation()));
    }

    /** @return string[] */
    protected function collectTailKinds(AgentModelInput $agentContext): array
    {
        $tailKinds = [];
        foreach ($agentContext->buildTailEntries(null, false)->getElements() as $agentModelInputTailEntry) {
            $tailKinds[] = $agentModelInputTailEntry->kind;
        }
        return $tailKinds;
    }
}
