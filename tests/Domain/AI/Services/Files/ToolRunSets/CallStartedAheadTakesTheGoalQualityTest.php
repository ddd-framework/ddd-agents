<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Files\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Files\Images\AgentImageCallAhead;
use PHPUnit\Framework\TestCase;

/**
 * A set item's call started ahead asks for the quality the tool run's `generateImages` will ask for: without a named
 * quality the conversation's goals pick it on both sides, so the fingerprints match and the picture is paid once.
 */
class CallStartedAheadTakesTheGoalQualityTest extends TestCase
{
    public function testACallWithoutQualityTakesTheQualityTheGoalsPick(): void
    {
        $imageGenerationService = new GoalQualitySetRunImageGenerationService();
        $imageGenerationService->pictureQualityOfGoals = 'low';

        $agentImageCallAhead = $this->startAhead($imageGenerationService, ['prompt' => 'a red bicycle']);

        self::assertNull($agentImageCallAhead->startRefusal);
        self::assertSame(
            $this->buildFingerprintOfToolRun($imageGenerationService, ['prompt' => 'a red bicycle', 'quality' => 'low']),
            $agentImageCallAhead->requestFingerprint
        );
    }

    public function testANamedQualityWinsOverTheGoals(): void
    {
        $imageGenerationService = new GoalQualitySetRunImageGenerationService();
        $imageGenerationService->pictureQualityOfGoals = 'low';

        $agentImageCallAhead = $this->startAhead($imageGenerationService, ['prompt' => 'a red bicycle', 'quality' => 'High']);

        self::assertSame(
            $this->buildFingerprintOfToolRun($imageGenerationService, ['prompt' => 'a red bicycle', 'quality' => 'high']),
            $agentImageCallAhead->requestFingerprint
        );
    }

    public function testWithoutGoalsTheQualityStaysOpen(): void
    {
        $imageGenerationService = new GoalQualitySetRunImageGenerationService();

        $agentImageCallAhead = $this->startAhead($imageGenerationService, ['prompt' => 'a red bicycle']);

        self::assertSame(
            $this->buildFingerprintOfToolRun($imageGenerationService, ['prompt' => 'a red bicycle']),
            $agentImageCallAhead->requestFingerprint
        );
    }

    protected function startAhead(GoalQualitySetRunImageGenerationService $imageGenerationService, array $toolArguments): AgentImageCallAhead
    {
        $toolRunConversation = new AIConversation();
        $toolRunConversation->id = 7;
        $agentImageCallAhead = $imageGenerationService->startImageCallAheadOfToolRun($toolRunConversation, 'generateImages', $toolArguments);
        self::assertNotNull($agentImageCallAhead);
        return $agentImageCallAhead;
    }

    /** The fingerprint of the request the tool run's own `generateImages` builds from the arguments it passes */
    protected function buildFingerprintOfToolRun(GoalQualitySetRunImageGenerationService $imageGenerationService, array $toolArguments): string
    {
        $aiImageGenerationRequest = $imageGenerationService->buildRequestOfGenerateImagesArguments($toolArguments);
        $aiImageGenerationRequest->safetyIdentifier = $imageGenerationService->buildSafetyIdentifierOfConversation(7);
        return AgentImageCallAhead::buildRequestFingerprint($aiImageGenerationRequest);
    }
}
