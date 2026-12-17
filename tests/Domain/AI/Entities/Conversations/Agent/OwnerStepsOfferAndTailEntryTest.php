<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegmentType;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentModelInputTailEntry;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\ShowOwnerStepTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedTools;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedToolsInputs;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentAppendOnlyCall;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentPrefixEpoch;
use DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepShowAgainOutcome;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The waiting owner steps in a long conversation, pure:
 *
 * - `show_owner_step` is a follow-up of the conversation's first stored step: offered once the conversation has one,
 *   under append-only loading through the history (the top-level tools hold);
 * - the `[SIGNAL:waiting-steps]` tail entry rides right before the background work, only while a note is given, and
 *   never for a sub-agent;
 * - the tool's arguments and answers: it shows, it never runs; a step that no longer waits says why;
 * - a waiting step's line carries the stored arguments in short; the call held for an earlier waiting step of its tool
 *   names that step and both next moves.
 */
class OwnerStepsOfferAndTailEntryTest extends UnitTestCase
{
    public function testTheFirstStoredStepOpensShowOwnerStepAndItStays(): void
    {
        self::assertNotContains(ShowOwnerStepTool::NAME, AgentOfferedTools::buildFor($this->catalog(), $this->inputs(false))->getToolNames(), 'no step yet');
        self::assertContains(ShowOwnerStepTool::NAME, AgentOfferedTools::buildFor($this->catalog(), $this->inputs(true))->getToolNames());
        self::assertSame([ShowOwnerStepTool::NAME], AgentMetaToolFollowUps::getFollowUpToolNames([AgentMetaToolFollowUps::GROUP_OWNER_STEPS]));
        self::assertTrue(AgentMetaToolFollowUps::isFollowUpToolName(ShowOwnerStepTool::NAME));
    }

    public function testUnderAppendOnlyLoadingItJoinsThroughTheHistoryAndTheTopLevelHolds(): void
    {
        $before = $this->appendOnlyCall($this->inputs(false, true));
        $after = $this->appendOnlyCall($this->inputs(true, true));

        self::assertSame($before->topLevelToolSchemas, $after->topLevelToolSchemas, 'the cached tools prefix holds');
        self::assertSame([ShowOwnerStepTool::NAME], $after->appendedToolNamesOfThisCall);
        self::assertArrayHasKey(ShowOwnerStepTool::NAME, AgentAppendOnlyCall::buildConditionalMetaToolSchemasByName());
    }

    public function testTheNoteRidesBeforeTheBackgroundWorkOnlyWhileGivenAndNeverForASubAgent(): void
    {
        $agentModelInput = new AgentModelInput();
        $agentModelInput->systemPrompt = 'BASE';
        $agentModelInput->timezone = new \DateTimeZone('Europe/Berlin');
        $agentModelInput->clockInstant = DateTime::fromTimestamp(1_789_000_000);
        self::assertNotContains(AgentModelInputTailEntry::KIND_WAITING_OWNER_STEPS, $this->tailKinds($agentModelInput), 'nothing waits: no entry');

        $agentModelInput->waitingOwnerStepsNote = 'Steps of this conversation that wait for the owner\'s click on their widget (nothing of them ran):' . "\n"
            . '#12 replyToTicket (Reply to ticket #7) — arguments: {"ticketId":7}';
        $agentModelInput->runningBackgroundJobsNote = 'Running in the background: background job #3.';
        $tailKinds = $this->tailKinds($agentModelInput);
        $waitingStepsPosition = (int)array_search(AgentModelInputTailEntry::KIND_WAITING_OWNER_STEPS, $tailKinds, true);
        self::assertSame(AgentModelInputTailEntry::KIND_BACKGROUND_WORK, $tailKinds[$waitingStepsPosition + 1]);
        $waitingStepsEntry = null;
        foreach ($agentModelInput->buildTailEntries(null, false)->getElements() as $agentModelInputTailEntry) {
            if ($agentModelInputTailEntry->kind === AgentModelInputTailEntry::KIND_WAITING_OWNER_STEPS) {
                $waitingStepsEntry = $agentModelInputTailEntry;
            }
        }
        self::assertSame(AgentContextSegmentType::SIGNAL, $waitingStepsEntry?->segmentType);
        self::assertStringStartsWith(AgentModelInput::WAITING_OWNER_STEPS_SIGNAL_PREFIX . 'Steps of this conversation', (string)$waitingStepsEntry?->text);

        $agentModelInput->isDelegation = true;
        self::assertNotContains(AgentModelInputTailEntry::KIND_WAITING_OWNER_STEPS, $this->tailKinds($agentModelInput), 'a sub-agent has no steps');
        $agentModelInput->isDelegation = false;
        $agentModelInput->waitingOwnerStepsNote = ' ';
        self::assertNotContains(AgentModelInputTailEntry::KIND_WAITING_OWNER_STEPS, $this->tailKinds($agentModelInput), 'a blank note is no entry');
    }

    public function testTheToolReadsTheStepNumber(): void
    {
        self::assertSame(12, ShowOwnerStepTool::readStepNumberFromArguments(['step' => 12]));
        self::assertSame(12, ShowOwnerStepTool::readStepNumberFromArguments(['step' => '#12']));
        self::assertNull(ShowOwnerStepTool::readStepNumberFromArguments(['step' => 0]));
        self::assertNull(ShowOwnerStepTool::readStepNumberFromArguments(['step' => 'the mail']));
        self::assertNull(ShowOwnerStepTool::readStepNumberFromArguments([]));
        self::assertSame(['step'], ShowOwnerStepTool::create()->toOpenAiToolSchema()['function']['parameters']['required']);
        self::assertNull(ShowOwnerStepTool::DECLARED_EFFECT, 'neither a read nor a write of the space\'s data');
    }

    public function testTheAnswersShowOrSayWhyNotAndNeverRun(): void
    {
        $step = $this->step(12, AgentStepConfirmation::STATUS_OPEN);
        $shown = ShowOwnerStepTool::answerOutcome(AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_SHOWN, 12, $step));
        self::assertStringContainsString('Shown again: its widget is in this reply now — step #12 replyToTicket (Reply to ticket #7)', $shown->text);
        self::assertStringContainsString('nothing ran', $shown->text);
        self::assertStringContainsString('do not call the step\'s tool for it', $shown->text);

        $alreadyShown = ShowOwnerStepTool::answerOutcome(AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_ALREADY_SHOWN_IN_THIS_TURN, 12, $step));
        self::assertStringContainsString('already stands in this turn', $alreadyShown->text);

        $notHere = ShowOwnerStepTool::answerOutcome(AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NOT_SHOWN_HERE, 12, $step));
        self::assertStringContainsString('no widget can be shown here', $notHere->text);

        $noSuchStep = ShowOwnerStepTool::answerOutcome(AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NO_SUCH_STEP, 99));
        self::assertStringContainsString('no step #99 of this conversation exists', $noSuchStep->text);

        $ran = ShowOwnerStepTool::answerOutcome(AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NO_LONGER_WAITS, 12, $this->step(12, AgentStepConfirmation::STATUS_EXECUTED)));
        self::assertStringContainsString('already RAN', $ran->text);
        $expiredStep = $this->step(12, AgentStepConfirmation::STATUS_OPEN);
        $expiredStep->expiresAt = (new DateTime())->modify('-1 hour');
        $expired = AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NO_LONGER_WAITS, 12, $expiredStep);
        self::assertSame(AgentStepConfirmation::STATUS_EXPIRED, $expired->stepStatus, 'an OPEN step past its expiry reads EXPIRED');
        self::assertStringContainsString('call replyToTicket again with the arguments it needs now', ShowOwnerStepTool::answerOutcome($expired)->text);

        self::assertStringContainsString('a sub-agent has no steps', ShowOwnerStepTool::answerInASubAgent()->text);
        self::assertStringContainsString('{"step": 12}', ShowOwnerStepTool::answerWithoutStepNumber()->text);
    }

    public function testAWaitingStepLineCarriesTheStoredArgumentsInShort(): void
    {
        $step = $this->step(12, AgentStepConfirmation::STATUS_OPEN);
        self::assertSame('#12 replyToTicket (Reply to ticket #7) — arguments: {"ticketId":7,"text":"Thanks"}', $step->buildWaitingStepShortLine());

        $step->toolArgumentsJson = (string)json_encode(['text' => str_repeat('ä', 400)]);
        $shortArguments = $step->buildShortToolArguments();
        self::assertSame(AgentStepConfirmation::SHORT_TOOL_ARGUMENTS_CHARS, mb_strlen($shortArguments));
        self::assertStringEndsWith('…', $shortArguments);
    }

    public function testACallHeldForAnEarlierWaitingStepOfItsToolNamesItAndBothNextMoves(): void
    {
        $verdict = OwnerConsentVerdict::heldForEarlierWaitingStepOfSameTool(12, $this->step(12, AgentStepConfirmation::STATUS_OPEN)->buildWaitingStepShortLine());
        self::assertSame(OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK, $verdict->failure, 'it waits on that step: no question of the tool\'s own');
        self::assertFalse($verdict->consented);
        $modelText = $verdict->buildModelFacingText(OwnerConsentRequest::forAction('replyToTicket', 'send', 'Reply to ticket #7', 'The customer gets the reply', 'ticket:7'));
        self::assertStringStartsWith('NOT DONE YET — nothing was changed, and nothing was stored.', $modelText);
        self::assertStringContainsString('#12 replyToTicket (Reply to ticket #7) — arguments: {"ticketId":7,"text":"Thanks"}', $modelText);
        self::assertStringContainsString('call show_owner_step with {"step": 12}', $modelText);
        self::assertStringContainsString('call this tool again with exactly these arguments in this turn', $modelText);
        self::assertStringContainsString('never say that anything ran', $modelText);
    }

    protected function step(int $stepId, string $status): AgentStepConfirmation
    {
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = $stepId;
        $agentStepConfirmation->toolName = 'replyToTicket';
        $agentStepConfirmation->targetLine = 'Reply to ticket #7';
        $agentStepConfirmation->toolArgumentsJson = '{"ticketId":7,"text":"Thanks"}';
        $agentStepConfirmation->status = $status;
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+1 hour');
        $agentStepConfirmation->bundleStepConfirmationId = null;
        $agentStepConfirmation->bundleKey = null;
        return $agentStepConfirmation;
    }

    protected function inputs(bool $hasOwnerStepHistory, bool $loadsAppendOnly = false): AgentOfferedToolsInputs
    {
        $agentOfferedToolsInputs = new AgentOfferedToolsInputs();
        $agentOfferedToolsInputs->allowThreads = true;
        $agentOfferedToolsInputs->hasOwnerStepHistory = $hasOwnerStepHistory;
        $agentOfferedToolsInputs->loadedSkillToolDefinitions = new ToolDefinitions();
        if ($loadsAppendOnly) {
            $agentOfferedToolsInputs->offersConditionalMetaToolsFromTheStart = true;
            $agentOfferedToolsInputs->loadsSkillsAppendOnly = true;
        }
        return $agentOfferedToolsInputs;
    }

    protected function catalog(): OfferedSkillCatalog
    {
        /** @var OfferedSkillCatalog $offeredSkillCatalog */
        $offeredSkillCatalog = self::instantiateWithoutConstructor(OfferedSkillCatalog::class);
        $offeredSkillCatalog->skills = new AISkills();
        $offeredSkillCatalog->alreadyLoadedSkillNames = [];
        return $offeredSkillCatalog;
    }

    protected function appendOnlyCall(AgentOfferedToolsInputs $agentOfferedToolsInputs): AgentAppendOnlyCall
    {
        $offeredToolSchemas = AgentOfferedTools::buildFor($this->catalog(), $agentOfferedToolsInputs)->toOpenAiToolSchemas();
        $agentPrefixEpoch = new AgentPrefixEpoch();
        $agentPrefixEpoch->toolDelivery = ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL;
        $agentPrefixEpoch->metaToolFollowUpNamesFromTheStart = [];
        $agentPrefixEpoch->carriedConditionalMetaToolNames = [];
        $agentModelInput = new AgentModelInput();
        $agentModelInput->prefixEpoch = $agentPrefixEpoch;
        $agentModelInput->messages = [];
        $toolSchemasByName = [];
        foreach ($offeredToolSchemas as $offeredToolSchema) {
            $toolSchemasByName[(string)$offeredToolSchema['function']['name']] = $offeredToolSchema;
        }
        return AgentAppendOnlyCall::buildFor($agentModelInput, $offeredToolSchemas, $toolSchemasByName, new AISkills(), true);
    }

    /** @return string[] */
    protected function tailKinds(AgentModelInput $agentModelInput): array
    {
        $tailKinds = [];
        foreach ($agentModelInput->buildTailEntries(null, false)->getElements() as $agentModelInputTailEntry) {
            $tailKinds[] = $agentModelInputTailEntry->kind;
        }
        return $tailKinds;
    }
}
