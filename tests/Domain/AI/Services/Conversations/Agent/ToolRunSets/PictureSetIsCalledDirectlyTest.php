<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRefusal;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolStartsToolRunsOfItsOwn;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use ReflectionMethod;
use PHPUnit\Framework\TestCase;

/**
 * A model that wraps `generateImageSet` in `delegate` (`toolName: generateImageSet`) is told to call it directly —
 * never pointed to one tool run per picture (that loses the shared description and the one wake); `delegate`'s own
 * description says so.
 */
class PictureSetIsCalledDirectlyTest extends TestCase
{
    public function testThePictureSetDeclaresThatItFansOutByItselfAndSinglePicturesDoNot(): void
    {
        self::assertNotSame([], (new ReflectionMethod(AgentImageGenerationMCPPackage::class, 'generateImageSet'))->getAttributes(MCPToolStartsToolRunsOfItsOwn::class));
        self::assertSame([], (new ReflectionMethod(AgentImageGenerationMCPPackage::class, 'generateImages'))->getAttributes(MCPToolStartsToolRunsOfItsOwn::class));
        $unknownToolTask = new AgentDelegationToolRunTask();
        $unknownToolTask->toolName = 'aToolNoPackageDeclares';
        self::assertFalse($unknownToolTask->callsToolThatStartsToolRunsOfItsOwn());
    }

    public function testTheRefusalSaysCallItDirectlyAndNeverPointsToSinglePictures(): void
    {
        $corrective = DelegationSubAgentRefusal::forToolThatStartsToolRunsOfItsOwn('generateImageSet')->corrective;
        self::assertStringContainsString('call generateImageSet yourself, directly, not through delegate', $corrective);
        self::assertStringContainsString('Nothing was generated.', $corrective);
        self::assertStringNotContainsString('generateImages ', $corrective);
        self::assertStringNotContainsString('once per picture', $corrective);
    }

    public function testTheDelegateDescriptionSaysAToolThatFansOutByItselfIsCalledDirectly(): void
    {
        $delegateDescription = (string)DelegateTool::forCatalog(new AISkills())->toOpenAiToolSchema()['function']['description'];
        self::assertStringContainsString('A tool that fans out by itself (a picture set: `generateImageSet`) is called directly, never through delegate.', $delegateDescription);
    }
}
