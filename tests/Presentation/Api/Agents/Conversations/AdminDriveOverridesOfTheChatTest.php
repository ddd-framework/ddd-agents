<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettingsOverride;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationPostMessagePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * The admin settings of the web chat send their overrides as the query parameters of a start and a posted message:
 * every value the chat sends reaches the run-settings override, and the override is applied only while an admin
 * operates the session — for anybody else it is dropped before anything is written.
 */
class AdminDriveOverridesOfTheChatTest extends IntegrationTestCase
{
    public function testEveryValueTheChatSendsReachesTheOverrideOfAStartAndAPost(): void
    {
        $fixtureController = new AgentConversationAdminOverridesFixtureController();
        foreach ([AIConversationStartWithMessagePostRequestDto::class, AIConversationPostMessagePostRequestDto::class] as $dtoClassName) {
            $requestDto = (new ReflectionClass($dtoClassName))->newInstanceWithoutConstructor();
            $requestDto->decisionModelSkillPreload = 'off';
            $requestDto->decisionModelTurnClosing = 'counterThenDecisionModel';
            $requestDto->decisionModelOff = true;
            $requestDto->decisionModelReasoningEffort = 'high';
            $requestDto->decisionModelStallRecovery = 'on';
            $requestDto->decisionModelReplyLanguage = 'off';
            $requestDto->planDynamicsAskDecisionModel = 'yes';
            $requestDto->planDynamicsModelReceivesVerdict = 'no';

            $runSettingsOverride = $fixtureController->callBuildRunSettingsOverride($requestDto);

            self::assertInstanceOf(RunSettingsOverride::class, $runSettingsOverride, $dtoClassName);
            self::assertSame('off', $runSettingsOverride->decisionModelSkillPreload);
            self::assertSame('counterThenDecisionModel', $runSettingsOverride->decisionModelTurnClosing);
            self::assertTrue($runSettingsOverride->decisionModelOff);
            self::assertSame('high', $runSettingsOverride->decisionModelReasoningEffort);
            self::assertSame('on', $runSettingsOverride->decisionModelStallRecovery);
            self::assertSame('off', $runSettingsOverride->decisionModelReplyLanguage);
            self::assertSame('yes', $runSettingsOverride->planDynamicsAskDecisionModel);
            self::assertSame('no', $runSettingsOverride->planDynamicsModelReceivesVerdict);
        }
    }

    public function testADriveWithoutOverridesBuildsNone(): void
    {
        $requestDto = (new ReflectionClass(AIConversationPostMessagePostRequestDto::class))->newInstanceWithoutConstructor();
        self::assertNull((new AgentConversationAdminOverridesFixtureController())->callBuildRunSettingsOverride($requestDto));
    }

    public function testTheOverrideOfSomebodyWhoIsNoOperatingAdminIsDroppedBeforeAnythingIsWritten(): void
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $conversation = new AIConversation();
        $conversation->id = 41;
        $runSettingsOverride = RunSettingsOverride::fromValues(decisionModelOff: true, decisionModelReasoningEffort: 'high');
        self::assertInstanceOf(RunSettingsOverride::class, $runSettingsOverride);

        // a write would need the database: the customer's override returns before it
        $aIConversationsService->applyAdminRunSettingsOverride($conversation, $runSettingsOverride, false);

        self::assertFalse(isset($conversation->runSettings), 'a customer\'s override leaves the run settings untouched');
    }
}
