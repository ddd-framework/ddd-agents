<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\ModelInputOptions;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\OwnerPresence;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewKitSpec;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The base prompt keeps the core rules of widgets and the widgets written without a skill
 * (`{%DIRECTLY_WRITTEN_WIDGETS%}`); the `ComposedView` kit rides the skill `Agent.Widgets` (`{%COMPOSED_VIEW_KIT%}` in
 * its body), filled the same way where the kit is taught and removed elsewhere. A host prompt that still carries the
 * kit placeholder alone gets both parts in it, as before.
 */
class WidgetKitRidesTheWidgetsSkillTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ComposedViewKitSpec::forgetBuiltSections();
    }

    protected function tearDown(): void
    {
        // the built sections are process state: a later test builds them under its own registries
        ComposedViewKitSpec::forgetBuiltSections();
        parent::tearDown();
    }

    public function testTheSkillTextGetsTheKitWithoutTheWidgetsTheBasePromptLists(): void
    {
        $agentModelInput = $this->buildModelInput("## Widgets\nCore.\n\n{%DIRECTLY_WRITTEN_WIDGETS%}\n\n## Tail\nEnd.");

        $skillText = $agentModelInput->fillWidgetKitPlaceholdersOf("# Widgets — the kit\n\n{%COMPOSED_VIEW_KIT%}");

        self::assertStringContainsString('### The widget kit — `ComposedView`', $skillText);
        self::assertStringNotContainsString('### Widgets you write directly', $skillText, 'the base prompt lists them');
        self::assertStringNotContainsString('{%', $skillText);
        self::assertSame(
            str_replace('{%DIRECTLY_WRITTEN_WIDGETS%}', ComposedViewKitSpec::buildDirectlyWrittenWidgetsSection(), "## Widgets\nCore.\n\n{%DIRECTLY_WRITTEN_WIDGETS%}\n\n## Tail\nEnd."),
            $agentModelInput->buildBasePromptForThisCall()
        );
    }

    public function testAHostPromptWithTheKitPlaceholderAloneKeepsBothParts(): void
    {
        $agentModelInput = $this->buildModelInput("## Widgets\nCore.\n\n{%COMPOSED_VIEW_KIT%}");

        self::assertSame("## Widgets\nCore.\n\n" . ComposedViewKitSpec::build(), $agentModelInput->buildBasePromptForThisCall());
    }

    public function testWhereTheKitIsNotTaughtBothPlaceholdersAreRemoved(): void
    {
        $agentModelInput = $this->buildModelInput("## Widgets\n{%DIRECTLY_WRITTEN_WIDGETS%}");
        $agentModelInput->isDelegation = true;

        self::assertSame("## Widgets\n", $agentModelInput->buildBasePromptForThisCall());
        self::assertSame('Kit: ', $agentModelInput->fillWidgetKitPlaceholdersOf('Kit: {%COMPOSED_VIEW_KIT%}'));
        self::assertSame('No placeholder.', $agentModelInput->fillWidgetKitPlaceholdersOf('No placeholder.'));
    }

    public function testThePackageSkillCarriesTheKitPlaceholderAndThePromptTheDirectOne(): void
    {
        $packageRoot = dirname(__DIR__, 7);
        $skillText = (string)file_get_contents($packageRoot . '/config/app/AI/Skills/Agent/Widgets.md');
        $basePrompt = (string)file_get_contents($packageRoot . '/config/app/AI/Prompts/AI/Agent/Agentic.md');

        self::assertSame('Agent.Widgets', AISkill::AGENT_WIDGETS);
        self::assertStringContainsString('{%COMPOSED_VIEW_KIT%}', $skillText);
        self::assertStringNotContainsString('{%COMPOSED_VIEW_KIT%}', $basePrompt, 'the kit left the base prompt');
        self::assertStringContainsString('{%DIRECTLY_WRITTEN_WIDGETS%}', $basePrompt);
        self::assertStringContainsString('`Agent.Widgets`', $basePrompt, 'the core names the skill');
    }

    protected function buildModelInput(string $systemPrompt): AgentModelInput
    {
        $agentModelInput = new AgentModelInput();
        $agentModelInput->systemPrompt = $systemPrompt;
        $agentModelInput->ownerPresence = OwnerPresence::PRESENT_IN_CHAT;
        return $agentModelInput;
    }
}
