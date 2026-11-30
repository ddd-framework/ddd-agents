<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy;
use DDD\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The trace view policy: the switch flag derived from the allowed levels, the default lowered to the maximum, the
 * lock on the server (a request above the maximum is lowered), and the package default of the policy service.
 */
class AgentTraceViewPolicyTest extends UnitTestCase
{
    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
    }

    protected function tearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
        parent::tearDown();
    }

    public function testTheSwitchIsShownOnlyWhenMoreThanOneLevelIsAllowed(): void
    {
        self::assertFalse(AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_RESULT)->isSwitchShown);
        self::assertTrue(AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_STEPS)->isSwitchShown);
        self::assertTrue(AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG)->isSwitchShown);
        self::assertSame([AgentTraceOptions::DETAIL_LEVEL_RESULT], AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_RESULT)->getAllowedDetailLevels());
        self::assertSame(
            [AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::DETAIL_LEVEL_STEPS],
            AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_STEPS)->getAllowedDetailLevels()
        );
    }

    public function testTheDefaultIsLoweredToTheMaximumAndAnUnknownMaximumFailsClosed(): void
    {
        $stepsWithDebugDefault = AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_DEBUG);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, $stepsWithDebugDefault->defaultDetailLevel);
        $debugWithStepsDefault = AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_STEPS);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_DEBUG, $debugWithStepsDefault->maxDetailLevel);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, $debugWithStepsDefault->defaultDetailLevel);
        self::assertTrue($debugWithStepsDefault->allowsDebug());
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG)->defaultDetailLevel, 'no default: the maximum');
        $unknown = AgentTraceViewPolicy::of('ADMIN', 'ADMIN');
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, $unknown->maxDetailLevel);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, $unknown->defaultDetailLevel);
        self::assertTrue($unknown->isResultOnly());
    }

    public function testAClientRequestAboveTheMaximumIsLoweredAndBelowItKept(): void
    {
        $resultOnly = AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_RESULT);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, $resultOnly->resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, $resultOnly->resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_STEPS));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, $resultOnly->resolveDetailLevel(null));
        $debugWithStepsDefault = AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_STEPS);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, $debugWithStepsDefault->resolveDetailLevel(null));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_DEBUG, $debugWithStepsDefault->resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, $debugWithStepsDefault->resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_RESULT));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_STEPS)->resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
    }

    public function testThePolicySerialisesItsThreeFields(): void
    {
        $serialized = AgentTraceViewPolicy::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_STEPS)->toObject();
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_DEBUG, $serialized['maxDetailLevel']);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, $serialized['defaultDetailLevel']);
        self::assertTrue($serialized['isSwitchShown']);
    }

    public function testThePackageDefaultIsStepsInTheChatAndDebugInTheInspection(): void
    {
        /** @var AgentTraceViewPolicyService $agentTraceViewPolicyService */
        $agentTraceViewPolicyService = DDDService::instance()->getService(AgentTraceViewPolicyService::class);
        $reader = new Account();
        $conversation = new AIConversation();

        $chatPolicy = $agentTraceViewPolicyService->findPolicyForReader($reader, $conversation);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, $chatPolicy->maxDetailLevel);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, $chatPolicy->defaultDetailLevel);
        self::assertFalse($chatPolicy->allowsDebug());

        $inspectPolicy = $agentTraceViewPolicyService->findPolicyForReader($reader, $conversation, AgentTraceViewPolicyService::SURFACE_INSPECT);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_DEBUG, $inspectPolicy->maxDetailLevel);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_DEBUG, $inspectPolicy->defaultDetailLevel);

        $noAccount = null;
        AuthService::instance()->setAccount($noAccount);
        $withoutReader = $agentTraceViewPolicyService->findPolicyForSignedInReader($conversation, AgentTraceViewPolicyService::SURFACE_INSPECT);
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, $withoutReader->maxDetailLevel, 'no signed-in account: STEPS on every surface');
    }
}
