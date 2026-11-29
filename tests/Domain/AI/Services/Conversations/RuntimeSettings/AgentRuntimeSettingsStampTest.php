<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\CompactionSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The stamp of the runtime settings on a conversation that is being created
 * ({@see \DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService::applyToNewConversation()}):
 * nothing without settings, only set values, never over a value the conversation holds, a child takes its parent's
 * stamp without a read.
 */
class AgentRuntimeSettingsStampTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new RuntimeSettingsServiceWithScriptedRowDouble())->forgetValuesForNewConversations();
    }

    protected function onTearDown(): void
    {
        (new RuntimeSettingsServiceWithScriptedRowDouble())->forgetValuesForNewConversations();
    }

    /** @return array<string, array{0: array<string, mixed>|null, 1: bool, 2: bool}> */
    public static function installationsWithoutSettings(): array
    {
        return [
            'no row for the environment' => [null, true, false],
            'a row whose values are all empty' => [['defaultModelName' => null, 'defaultReasoningEffort' => null, 'reasoningEffortCeiling' => null, 'compactionTriggerTokens' => null, 'storeRequestSnapshot' => null, 'decisionModelEnabled' => null], true, false],
            'a row of empty strings' => [['defaultModelName' => '', 'defaultReasoningEffort' => '', 'reasoningEffortCeiling' => ''], true, false],
            'no settings table' => [['defaultModelName' => 'model-large'], false, false],
            'a read that fails' => [['defaultModelName' => 'model-large'], true, true],
        ];
    }

    /** @param array<string, mixed>|null $storedRow */
    #[\PHPUnit\Framework\Attributes\DataProvider('installationsWithoutSettings')]
    public function testAConversationIsCreatedUnchangedWithoutSettings(?array $storedRow, bool $tableAvailable, bool $readThrows): void
    {
        $runtimeSettingsService = new RuntimeSettingsServiceWithScriptedRowDouble();
        $runtimeSettingsService->storedRow = $storedRow;
        $runtimeSettingsService->tableAvailable = $tableAvailable;
        $runtimeSettingsService->readThrows = $readThrows;

        $conversation = AIConversation::newInstance();
        $before = serialize($conversation);
        $runtimeSettingsService->applyToNewConversation($conversation);
        self::assertSame($before, serialize($conversation), 'the conversation object is untouched');
        self::assertFalse(isset($conversation->runSettings));
        self::assertFalse(isset($conversation->compactionSettings));
        self::assertNull($conversation->aiModelNameOverride ?? null);

        $conversationWithRunSettings = AIConversation::newInstance();
        $conversationWithRunSettings->runSettings = RunSettings::newInstance();
        $conversationWithRunSettings->runSettings->maxStepsPerTurn = 40;
        $runSettingsBefore = json_encode($conversationWithRunSettings->runSettings->toObject());
        $runtimeSettingsService->applyToNewConversation($conversationWithRunSettings);
        self::assertSame($runSettingsBefore, json_encode($conversationWithRunSettings->runSettings->toObject()));
        self::assertNull($conversationWithRunSettings->runSettings->runtimeSettingsStamp);
        self::assertSame($readThrows ? 1 : 0, count($runtimeSettingsService->loggedFailures), 'a failed read is logged once, for two conversations');
    }

    public function testSetValuesAreStampedAndOnlyThose(): void
    {
        $runtimeSettingsService = new RuntimeSettingsServiceWithScriptedRowDouble();
        $runtimeSettingsService->storedRow = ['defaultModelName' => 'model-large', 'defaultReasoningEffort' => 'medium', 'reasoningEffortCeiling' => null, 'compactionTriggerTokens' => '90000', 'storeRequestSnapshot' => '1', 'decisionModelEnabled' => '0'];

        $conversation = AIConversation::newInstance();
        $runtimeSettingsService->applyToNewConversation($conversation);

        self::assertSame('model-large', $conversation->aiModelNameOverride);
        self::assertSame(90000, $conversation->compactionSettings->triggerTokens);
        self::assertNull($conversation->compactionSettings->triggerTokensStampedByPurpose);
        self::assertTrue($conversation->runSettings->storeRequestSnapshot);
        self::assertTrue($conversation->runSettings->decisionModelOff);
        $stamp = $conversation->runSettings->runtimeSettingsStamp;
        self::assertInstanceOf(AgentRuntimeSettingsValues::class, $stamp);
        self::assertSame(
            ['defaultModelName' => 'model-large', 'defaultReasoningEffort' => 'medium', 'reasoningEffortCeiling' => null, 'compactionTriggerTokens' => 90000, 'storeRequestSnapshot' => true, 'decisionModelEnabled' => false],
            self::valuesOf($stamp)
        );
        self::assertNull($conversation->runSettings->fixedReasoningEffort, 'the efforts are read from the stamp, nothing else is set');
        self::assertNull($conversation->runSettings->maxStepsPerTurn);

        // one set value: only that one acts
        $runtimeSettingsService->forgetValuesForNewConversations();
        $runtimeSettingsService->storedRow = ['reasoningEffortCeiling' => 'medium', 'storeRequestSnapshot' => '0', 'decisionModelEnabled' => '1'];
        $secondConversation = AIConversation::newInstance();
        $runtimeSettingsService->applyToNewConversation($secondConversation);
        self::assertNull($secondConversation->aiModelNameOverride ?? null);
        self::assertFalse(isset($secondConversation->compactionSettings));
        self::assertNull($secondConversation->runSettings->storeRequestSnapshot, 'false stores nothing: the retention settings decide');
        self::assertNull($secondConversation->runSettings->decisionModelOff, 'true switches no site on that the configuration has off');
        self::assertSame('medium', $secondConversation->runSettings->runtimeSettingsStamp->reasoningEffortCeiling);
    }

    public function testValuesTheConversationHoldsItselfWin(): void
    {
        $runtimeSettingsService = new RuntimeSettingsServiceWithScriptedRowDouble();
        $runtimeSettingsService->storedRow = ['defaultModelName' => 'model-large', 'compactionTriggerTokens' => 90000, 'storeRequestSnapshot' => true, 'decisionModelEnabled' => false];

        $conversation = AIConversation::newInstance();
        $conversation->aiModelNameOverride = 'model-picked-for-this-start';
        $conversation->compactionSettings = new CompactionSettings();
        $conversation->compactionSettings->setTriggerTokensOfPurpose(40000);
        $conversation->runSettings = RunSettings::newInstance();
        $conversation->runSettings->storeRequestSnapshot = false;
        $conversation->runSettings->decisionModelOff = false;
        $conversation->runSettings->fixedReasoningEffort = 'high';
        $runtimeSettingsService->applyToNewConversation($conversation);

        self::assertSame('model-picked-for-this-start', $conversation->aiModelNameOverride);
        self::assertSame(40000, $conversation->compactionSettings->triggerTokens);
        self::assertSame(40000, $conversation->compactionSettings->triggerTokensStampedByPurpose);
        self::assertFalse($conversation->runSettings->storeRequestSnapshot);
        self::assertFalse($conversation->runSettings->decisionModelOff);
        self::assertSame('high', $conversation->runSettings->fixedReasoningEffort);
        self::assertNotNull($conversation->runSettings->runtimeSettingsStamp, 'the stamp records what the conversation was created under');
    }

    public function testASecondStampAfterTheRunSettingsWereReplacedRestoresTheStampAndChangesNothingElse(): void
    {
        $runtimeSettingsService = new RuntimeSettingsServiceWithScriptedRowDouble();
        $runtimeSettingsService->storedRow = ['defaultModelName' => 'model-large', 'defaultReasoningEffort' => 'medium', 'compactionTriggerTokens' => 90000];
        $conversation = AIConversation::newInstance();
        $runtimeSettingsService->applyToNewConversation($conversation);
        // a driven start replaces the run settings with its own and a purpose sets its context budget
        $conversation->runSettings = RunSettings::newInstance();
        $conversation->runSettings->maxStepsPerTurn = 60;
        $conversation->compactionSettings->setTriggerTokensOfPurpose(50000);
        $conversation->aiModelNameOverride = 'model-picked-for-this-start';

        $runtimeSettingsService->applyToNewConversation($conversation);
        self::assertSame('medium', $conversation->runSettings->runtimeSettingsStamp->defaultReasoningEffort);
        self::assertSame(60, $conversation->runSettings->maxStepsPerTurn);
        self::assertSame(50000, $conversation->compactionSettings->triggerTokens);
        self::assertSame('model-picked-for-this-start', $conversation->aiModelNameOverride);
        self::assertSame(1, $runtimeSettingsService->rowReads, 'both stamps of one creation read the table once');

        $stampedState = json_encode([$conversation->runSettings->toObject(), $conversation->compactionSettings->toObject(), $conversation->aiModelNameOverride]);
        $runtimeSettingsService->applyToNewConversation($conversation);
        self::assertSame($stampedState, json_encode([$conversation->runSettings->toObject(), $conversation->compactionSettings->toObject(), $conversation->aiModelNameOverride]));
    }

    public function testADelegationChildTakesItsParentsStampAndNeverReadsTheSettings(): void
    {
        $runtimeSettingsService = new RuntimeSettingsServiceWithScriptedRowDouble();
        $runtimeSettingsService->storedRow = ['defaultModelName' => 'model-large', 'defaultReasoningEffort' => 'medium', 'reasoningEffortCeiling' => 'medium', 'compactionTriggerTokens' => 90000, 'storeRequestSnapshot' => true];
        $parentConversation = AIConversation::newInstance();
        $runtimeSettingsService->applyToNewConversation($parentConversation);
        $parentConversation->id = 4711;
        // an operator changed the parent's model afterwards, and the settings changed after the parent was created
        $parentConversation->aiModelNameOverride = 'model-of-the-parent';
        $runtimeSettingsService->forgetValuesForNewConversations();
        $runtimeSettingsService->storedRow = ['defaultModelName' => 'model-default', 'defaultReasoningEffort' => 'high', 'compactionTriggerTokens' => 20000];
        $rowReadsBeforeTheChild = $runtimeSettingsService->rowReads;

        $delegationCallMessage = new AIConversationMessage();
        $delegationCallMessage->id = 9001;
        $childConversation = AIConversation::newInstance();
        $childConversation->inheritDelegationScopeFrom($parentConversation, $delegationCallMessage);
        $runtimeSettingsService->applyToNewConversation($childConversation);

        self::assertSame($rowReadsBeforeTheChild, $runtimeSettingsService->rowReads, 'no read for a child');
        self::assertSame('model-of-the-parent', $childConversation->aiModelNameOverride, 'the model is the parent\'s, as without runtime settings');
        self::assertSame(self::valuesOf($parentConversation->runSettings->runtimeSettingsStamp), self::valuesOf($childConversation->runSettings->runtimeSettingsStamp));
        self::assertNotSame($parentConversation->runSettings->runtimeSettingsStamp, $childConversation->runSettings->runtimeSettingsStamp);
        self::assertSame(90000, $childConversation->compactionSettings->triggerTokens, 'the trigger of the parent\'s stamp, not the newer setting');
        self::assertTrue($childConversation->runSettings->storeRequestSnapshot);

        // a parent created without runtime settings: its child gets none, whatever the table holds now
        $parentWithoutStamp = AIConversation::newInstance();
        $parentWithoutStamp->id = 4712;
        $childOfParentWithoutStamp = AIConversation::newInstance();
        $childOfParentWithoutStamp->inheritDelegationScopeFrom($parentWithoutStamp, $delegationCallMessage);
        $runtimeSettingsService->applyToNewConversation($childOfParentWithoutStamp);
        self::assertFalse(isset($childOfParentWithoutStamp->runSettings));
        self::assertFalse(isset($childOfParentWithoutStamp->compactionSettings));
        self::assertNull($childOfParentWithoutStamp->aiModelNameOverride ?? null);
        self::assertSame($rowReadsBeforeTheChild, $runtimeSettingsService->rowReads);
    }

    public function testTheStampSurvivesTheStoredRunSettings(): void
    {
        $runSettings = RunSettings::newInstance();
        $runSettings->runtimeSettingsStamp = new AgentRuntimeSettingsValues();
        $runSettings->runtimeSettingsStamp->reasoningEffortCeiling = 'medium';
        $runSettings->runtimeSettingsStamp->compactionTriggerTokens = 90000;
        $runSettings->runtimeSettingsStamp->decisionModelEnabled = false;

        $restoredRunSettings = RunSettings::newInstance();
        $storedRunSettings = json_decode(json_encode($runSettings->toObject(forPersistence: true)));
        $restoredRunSettings->setPropertiesFromObject($storedRunSettings);
        self::assertInstanceOf(AgentRuntimeSettingsValues::class, $restoredRunSettings->runtimeSettingsStamp);
        self::assertSame(self::valuesOf($runSettings->runtimeSettingsStamp), self::valuesOf($restoredRunSettings->runtimeSettingsStamp));

        $withoutStamp = RunSettings::newInstance();
        $storedRunSettingsWithoutStamp = json_decode('{"maxStepsPerTurn":40}');
        $withoutStamp->setPropertiesFromObject($storedRunSettingsWithoutStamp);
        self::assertNull($withoutStamp->runtimeSettingsStamp, 'run settings stored before the stamp existed');
    }

    public function testTheValuesForNewConversationsAreKeptPerProcess(): void
    {
        $runtimeSettingsService = new RuntimeSettingsServiceWithScriptedRowDouble();
        $runtimeSettingsService->storedRow = ['defaultReasoningEffort' => 'medium'];
        self::assertSame('medium', $runtimeSettingsService->findValuesForNewConversations()?->defaultReasoningEffort);
        $runtimeSettingsService->storedRow = ['defaultReasoningEffort' => 'high'];
        self::assertSame('medium', $runtimeSettingsService->findValuesForNewConversations()?->defaultReasoningEffort);
        self::assertSame(1, $runtimeSettingsService->rowReads);
        $runtimeSettingsService->forgetValuesForNewConversations();
        self::assertSame('high', $runtimeSettingsService->findValuesForNewConversations()?->defaultReasoningEffort);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string|null}> */
    public static function valuesAnOperatorSends(): array
    {
        return [
            'all empty' => [[], null],
            'known model, efforts in order' => [['defaultModelName' => 'model-large', 'defaultReasoningEffort' => 'low', 'reasoningEffortCeiling' => 'medium', 'compactionTriggerTokens' => 90000], null],
            'a model the agent may not run on' => [['defaultModelName' => 'model-of-another-kind'], 'is not one of the models'],
            'an unknown effort' => [['defaultReasoningEffort' => 'extreme'], '`defaultReasoningEffort` must be one of'],
            'a default above the ceiling' => [['defaultReasoningEffort' => 'high', 'reasoningEffortCeiling' => 'medium'], 'must not be above'],
            'a trigger below the smallest' => [['compactionTriggerTokens' => 500], '`compactionTriggerTokens` must be between'],
        ];
    }

    /** @param array<string, mixed> $sentValues */
    #[\PHPUnit\Framework\Attributes\DataProvider('valuesAnOperatorSends')]
    public function testValuesAreCheckedBeforeTheyAreStored(array $sentValues, ?string $expectedRefusal): void
    {
        $agentRuntimeSettingsValues = new AgentRuntimeSettingsValues();
        foreach ($sentValues as $settingPropertyName => $value) {
            $agentRuntimeSettingsValues->$settingPropertyName = $value;
        }
        $refusal = null;
        try {
            (new RuntimeSettingsServiceWithScriptedRowDouble())->validateValues($agentRuntimeSettingsValues);
        } catch (BadRequestException $badRequestException) {
            $refusal = $badRequestException->getMessage();
        }
        if ($expectedRefusal === null) {
            self::assertNull($refusal);
            return;
        }
        self::assertStringContainsString($expectedRefusal, (string)$refusal);
    }

    /** @return array<string, mixed> */
    protected static function valuesOf(AgentRuntimeSettingsValues $agentRuntimeSettingsValues): array
    {
        $values = [];
        foreach (AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            $values[$settingPropertyName] = $agentRuntimeSettingsValues->$settingPropertyName;
        }
        return $values;
    }
}
