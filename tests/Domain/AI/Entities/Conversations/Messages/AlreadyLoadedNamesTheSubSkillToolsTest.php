<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsSubSkillTools;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The "Already loaded" answer to a `load_skills` call of a loaded root names the tools of its loaded sub-skills beside
 * its own, and each sub-skill not loaded yet with its tools: the model that asks for the root again looks for a tool a
 * sub-skill brings.
 */
class AlreadyLoadedNamesTheSubSkillToolsTest extends UnitTestCase
{
    public function testTheAnswerNamesTheToolsOfTheLoadedSubSkillAndTheSubSkillsNotLoadedYet(): void
    {
        $healthSkill = AISkill::getService()->getAISkillByName('System.Health');
        self::assertNotNull($healthSkill);
        self::assertContains('System.Workers', $healthSkill->subSkillNames);
        $workersToolNames = AISkill::getService()->getAISkillByName('System.Workers')?->getToolNames() ?? [];
        self::assertNotSame([], $workersToolNames);
        $cronsToolNames = AISkill::getService()->getAISkillByName('System.Crons')?->getToolNames() ?? [];
        self::assertNotSame([], $cronsToolNames);

        /** @var AIConversationMessage $callMessage */
        $callMessage = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $callMessage->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $callMessage->loadSkills('System.Health', 'System.Workers');

        $answer = $callMessage->loadSkillsFromToolArguments(['skill_names' => ['System.Health']]);

        self::assertStringStartsWith('Already loaded: System.Health', $answer);
        self::assertStringContainsString($workersToolNames[0], $answer, 'a tool of the loaded sub-skill System.Workers');
        self::assertStringContainsString(' Not loaded yet, its sub-skills: ', $answer);
        self::assertStringContainsString('System.Crons (' . $cronsToolNames[0], $answer);
        self::assertStringNotContainsString('System.Workers (', $answer, 'a loaded sub-skill is no "not loaded yet" line');
    }

    public function testTheSentenceOfTheSubSkillsNotLoadedCountsWhatItLeavesOut(): void
    {
        $loadSkillsSubSkillTools = new LoadSkillsSubSkillTools();
        self::assertSame('', $loadSkillsSubSkillTools->renderUnloadedSubSkillsSentence());
        $loadSkillsSubSkillTools->addUnloadedSubSkill('Shop.Returns', ['listReturns', 'acceptReturn', 'a3', 'a4', 'a5', 'a6', 'a7', 'listReturns']);
        $loadSkillsSubSkillTools->addUnloadedSubSkill('Shop.Vouchers', []);
        self::assertSame(
            ' Not loaded yet, its sub-skills: Shop.Returns (listReturns, acceptReturn, a3, a4, a5, a6 and 1 more); Shop.Vouchers — load one of '
                . 'them by its name only when you need one of those tools.',
            $loadSkillsSubSkillTools->renderUnloadedSubSkillsSentence()
        );
    }
}
