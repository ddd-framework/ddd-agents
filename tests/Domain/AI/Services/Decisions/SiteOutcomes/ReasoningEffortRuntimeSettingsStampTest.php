<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Decisions\SiteOutcomes;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The effort resolver over a conversation that carries the stamp of the runtime settings
 * ({@see RunSettings::$runtimeSettingsStamp}): the stamped default effort and the stamped ceiling come before the
 * model catalog's, a stamped ceiling never lifts the catalog's, a fixed effort ignores the stamp, and a conversation
 * without a stamp resolves as before. Each row: the effort the call is sent with, the configured effort and the
 * ceiling of the limits.
 */
class ReasoningEffortRuntimeSettingsStampTest extends DecisionSiteOutcomeTestCase
{
    /** @var array<string, mixed> catalog `low` / `high`, site `on`, a root conversation, no stamp */
    protected const array DEFAULT_VARIANT = [
        'siteMode' => 'on',
        'catalogEffort' => 'low',
        'catalogCeiling' => 'high',
        'stampedDefault' => null,
        'stampedCeiling' => null,
        'fixedEffort' => null,
        'pin' => null,
        'delegation' => false,
    ];

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function stampedConversations(): array
    {
        return [
            'no stamp, site on' => [[], 'sent "low" configured "low" ceiling "high"'],
            'no stamp, site off' => [['siteMode' => 'off'], 'sent null configured "low" ceiling "high"'],
            'an empty stamp, site off' => [['siteMode' => 'off', 'stampedDefault' => '', 'stampedCeiling' => ''], 'sent null configured "low" ceiling "high"'],
            'stamped default medium, site on' => [['stampedDefault' => 'medium'], 'sent "medium" configured "medium" ceiling "high"'],
            'stamped default medium, site off' => [['siteMode' => 'off', 'stampedDefault' => 'medium'], 'sent "medium" configured "medium" ceiling "high"'],
            'stamped default medium, site shadow' => [['siteMode' => 'shadow', 'stampedDefault' => 'medium'], 'sent "medium" configured "medium" ceiling "high"'],
            'stamped default medium, a delegation' => [['stampedDefault' => 'medium', 'delegation' => true], 'sent "medium" configured "medium" ceiling "high"'],
            'stamped default high under a catalog ceiling medium' => [['stampedDefault' => 'high', 'catalogCeiling' => 'medium'], 'sent "medium" configured "high" ceiling "medium"'],
            'stamped ceiling medium, a row pin high' => [['stampedCeiling' => 'medium', 'pin' => 'high'], 'sent "medium" configured "low" ceiling "medium"'],
            'stamped ceiling high over a catalog ceiling medium' => [['stampedCeiling' => 'high', 'catalogCeiling' => 'medium', 'pin' => 'high'], 'sent "medium" configured "low" ceiling "medium"'],
            'stamped ceiling low, catalog effort medium, site off' => [['siteMode' => 'off', 'stampedCeiling' => 'low', 'catalogEffort' => 'medium'], 'sent "low" configured "medium" ceiling "low"'],
            'stamped ceiling medium, catalog effort low, site off' => [['siteMode' => 'off', 'stampedCeiling' => 'medium'], 'sent null configured "low" ceiling "medium"'],
            'stamped ceiling low, a model without a catalog effort, site off' => [['siteMode' => 'off', 'stampedCeiling' => 'low', 'catalogEffort' => null], 'sent null configured null ceiling "low"'],
            'stamped default medium and ceiling low' => [['stampedDefault' => 'medium', 'stampedCeiling' => 'low'], 'sent "low" configured "medium" ceiling "low"'],
            'a fixed effort high ignores a stamped ceiling medium' => [['fixedEffort' => 'high', 'stampedCeiling' => 'medium', 'stampedDefault' => 'low'], 'sent "high" configured "low" ceiling "high"'],
        ];
    }

    /** @param array<string, mixed> $variantOverrides */
    #[DataProvider('stampedConversations')]
    public function testTheStampedEffortsComeBeforeTheCatalog(array $variantOverrides, string $expected): void
    {
        $variant = $variantOverrides + self::DEFAULT_VARIANT;
        AgentDecisionModelSettings::useForCurrentProcess(AgentDecisionModelSettings::fromConfigured(
            ['mode' => 'on', 'sites' => [AgentDecisionModelSettings::SITE_REASONING_EFFORT => $variant['siteMode']]]
        ));
        $effortService = new ReasoningEffortServiceWithScriptedReadsDouble($this->worldLog);
        $effortService->catalogConfiguredEffort = $variant['catalogEffort'];
        $effortService->catalogCeilingEffort = $variant['catalogCeiling'];

        $conversation = $this->conversationFor($variant);
        $sentEffort = $effortService->resolveDecidedReasoningEffortForCurrentTurn($conversation, false);
        $agentReasoningEffortLimits = $effortService->buildReasoningEffortLimits($conversation, AgentDecisionModelSettings::current(), false);

        self::assertSame(
            $expected,
            'sent ' . json_encode($sentEffort) . ' configured ' . json_encode($agentReasoningEffortLimits->configuredEffort) . ' ceiling ' . json_encode($agentReasoningEffortLimits->ceilingEffort)
        );
    }

    /** @param array<string, mixed> $variant */
    protected function conversationFor(array $variant): AIConversation
    {
        $conversation = $this->ownerTurnConversation(new AgentWorkingState());
        if ($variant['delegation']) {
            $conversation->delegatedFromMessageId = 770002;
        }
        $runSettings = new RunSettings();
        $runSettings->decisionModelReasoningEffort = $variant['pin'];
        $runSettings->fixedReasoningEffort = $variant['fixedEffort'];
        if ($variant['stampedDefault'] !== null || $variant['stampedCeiling'] !== null) {
            $runSettings->runtimeSettingsStamp = new AgentRuntimeSettingsValues();
            $runSettings->runtimeSettingsStamp->defaultReasoningEffort = $variant['stampedDefault'];
            $runSettings->runtimeSettingsStamp->reasoningEffortCeiling = $variant['stampedCeiling'];
        }
        $conversation->runSettings = $runSettings;
        return $conversation;
    }
}
