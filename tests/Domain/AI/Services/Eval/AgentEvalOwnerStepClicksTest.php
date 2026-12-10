<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalExpectation;
use DDD\Domain\AI\Entities\Evals\AgentEvalFollowUp;
use DDD\Domain\AI\Entities\Evals\AgentEvalOwnerStepClick;
use DDD\Domain\AI\Entities\Evals\AgentEvalOwnerStepClicks;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalShownOwnerStep;
use DDD\Domain\AI\Entities\Evals\AgentEvalShownOwnerSteps;
use DDD\Domain\AI\Entities\Evals\AgentEvalSimCase;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The evaluation owner's click on a shown step (a typed "yes" runs nothing in the chat, only the click on a widget
 * bound to a stored step does: OwnerStepConfirmation and the proposals MailDraftPreview, ContactChangeProposal,
 * CalendarEventProposal): the follow-up entry in its object and short form, the step the click takes, the
 * click through the button's service call without a resume, the outcome the expectations read, and the failure when
 * nothing could be clicked. Without a database and without a model call.
 */
class AgentEvalOwnerStepClicksTest extends IntegrationTestCase
{
    protected const int CONVERSATION_ID = 33525;

    protected const string TOOL_CALL_ID = 'call_53ebfffd11734dd3b8106e5d360514dc';

    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
    }

    protected function onTearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
    }

    public function testAFollowUpEntryIsATypedMessageOrAClickInItsObjectOrShortForm(): void
    {
        self::assertTrue(AgentEvalFollowUp::fromFollowUpEntry(['ownerStep' => 'run'])->runsOwnerStep());
        self::assertSame('[[ownerStep:discard]]', AgentEvalFollowUp::fromFollowUpEntry(['ownerStep' => 'discard'])->toFollowUpPrompt());
        self::assertTrue(AgentEvalFollowUp::fromFollowUpPrompt(' [[ownerStep:run]] ')->isOwnerStepClick());
        self::assertFalse(AgentEvalFollowUp::fromFollowUpPrompt('Yes, pause it.')->isOwnerStepClick());
        self::assertFalse(AgentEvalFollowUp::fromFollowUpPrompt('Run it: [[ownerStep:run]]')->isOwnerStepClick(), 'only a whole entry is a click');

        $agentEvalCase = AgentEvalCase::fromArray(['id' => 'click', 'prompt' => 'Pause it.', 'followUpPrompts' => [['ownerStep' => 'run'], 'And now?', '[[ownerStep:discard]]']]);
        self::assertSame(['[[ownerStep:run]]', 'And now?', '[[ownerStep:discard]]'], $agentEvalCase->getFollowUpPrompts());
        $agentEvalSimCase = AgentEvalSimCase::fromArray(['id' => 'click', 'goal' => 'x', 'openingPrompt' => 'Pause it.', 'followUpPrompts' => [['ownerStep' => 'run']]]);
        self::assertSame(['[[ownerStep:run]]'], $agentEvalSimCase->getFollowUpPrompts());
    }

    public function testAnUnknownClickIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('[[ownerStep:run]] or [[ownerStep:discard]]');
        AgentEvalFollowUp::fromFollowUpEntry(['ownerStep' => 'confirm']);
    }

    public function testTheNewestShownStepComesFirst(): void
    {
        $messages = self::buildMessages(
            self::buildToolCallRow(1, self::TOOL_CALL_ID, 'NOT DONE YET — the step is stored exactly as you called it (#23)'),
            self::buildStepWidgetRow(2, 23),
            self::buildTextRow(3, 'Waiting for your click.'),
            self::buildStepWidgetRow(5, 24),
            self::buildTextRow(6, '```widget' . "\n" . '{"type":"OwnerStepConfirmation","stepConfirmationId":"x"}' . "\n```")
        );

        $shownOwnerSteps = AgentEvalShownOwnerSteps::fromMessagesNewestFirst($messages);

        self::assertSame([24, 23], array_map(static fn (AgentEvalShownOwnerStep $shownOwnerStep): int => $shownOwnerStep->stepConfirmationId, $shownOwnerSteps->getElements()));
        self::assertSame('hash-24', $shownOwnerSteps->first()?->contentHash);
        self::assertSame(5, $shownOwnerSteps->first()?->hostIndexInConversation);
    }

    public function testARunStepGivesItsOutcomeToTheCallThatStoredIt(): void
    {
        $toolCallRow = self::buildToolCallRow(1, self::TOOL_CALL_ID, 'NOT DONE YET — the step is stored exactly as you called it (#24)');
        $messages = self::buildMessages($toolCallRow, self::buildStepWidgetRow(2, 24));
        $agentEvalOwnerStepClicks = AgentEvalOwnerStepClicks::newInstance();
        $executedClick = self::buildClick(AgentEvalFollowUp::OWNER_STEP_RUN, AgentStepConfirmation::STATUS_EXECUTED, "Saved: challenge #20207949\narchived: was no, now yes");
        $agentEvalOwnerStepClicks->add($executedClick);
        $expectation = AgentEvalExpectation::fromExpectBlock(['tool' => 'setChallengeArchived', 'resultContains' => 'archived: was no, now yes']);
        self::assertNotSame([], $expectation->buildResultContainsFailures($messages, $toolCallRow), 'before the click the call says NOT DONE YET');

        self::assertSame([self::TOOL_CALL_ID], $agentEvalOwnerStepClicks->applyRunStepResultsToToolCalls($messages, self::CONVERSATION_ID));

        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $toolCallRow->toolCall->status);
        self::assertSame([], $expectation->buildResultContainsFailures($messages, $toolCallRow));
    }

    public function testAFailedRunFailsTheCallAndADiscardedOrForeignStepLeavesItAsItIs(): void
    {
        $failedToolCallRow = self::buildToolCallRow(1, self::TOOL_CALL_ID, 'NOT DONE YET (#24)');
        $discardedToolCallRow = self::buildToolCallRow(3, 'call_discarded', 'NOT DONE YET (#25)');
        $messages = self::buildMessages($failedToolCallRow, $discardedToolCallRow);
        $agentEvalOwnerStepClicks = AgentEvalOwnerStepClicks::newInstance();
        $failedClick = self::buildClick(AgentEvalFollowUp::OWNER_STEP_RUN, AgentStepConfirmation::STATUS_FAILED, 'The challenge has ended.');
        $discardedClick = self::buildClick(AgentEvalFollowUp::OWNER_STEP_DISCARD, AgentStepConfirmation::STATUS_DISCARDED, null, 'call_discarded');
        $agentEvalOwnerStepClicks->add($failedClick);
        $agentEvalOwnerStepClicks->add($discardedClick);

        self::assertSame([], $agentEvalOwnerStepClicks->applyRunStepResultsToToolCalls($messages, 4711), 'a click of another conversation changes nothing');
        $agentEvalOwnerStepClicks->applyRunStepResultsToToolCalls($messages, self::CONVERSATION_ID);

        self::assertSame(AIConversationMessage::STATUS_FAILED, $failedToolCallRow->toolCall->status);
        self::assertStringContainsString('The challenge has ended.', (string)$failedToolCallRow->toolCall->result);
        self::assertStringContainsString('"isError":true', (string)$failedToolCallRow->toolCall->result);
        self::assertStringContainsString('NOT DONE YET (#25)', (string)$discardedToolCallRow->toolCall->result);
        self::assertSame([], $agentEvalOwnerStepClicks->buildFailures(), 'a clicked step is no failure; the expectations judge its outcome');
    }

    public function testAClickThatClickedNothingFailsTheCaseWithItsReason(): void
    {
        $agentEvalOwnerStepClicks = AgentEvalOwnerStepClicks::newInstance();
        $noStepClick = AgentEvalOwnerStepClick::notClicked(AgentEvalFollowUp::OWNER_STEP_RUN, self::CONVERSATION_ID, AgentEvalOwnerStepClick::REASON_NO_STEP_SHOWN);
        $agentEvalOwnerStepClicks->add($noStepClick);
        $refusedClick = AgentEvalOwnerStepClick::notClicked(
            AgentEvalFollowUp::OWNER_STEP_RUN,
            self::CONVERSATION_ID,
            AgentEvalOwnerStepClick::REASON_CLICK_REFUSED,
            'This step changed meanwhile; only the step shown in the chat can run.',
            24
        );
        $agentEvalOwnerStepClicks->add($refusedClick);

        $failures = $agentEvalOwnerStepClicks->buildFailures();

        self::assertCount(2, $failures);
        self::assertStringStartsWith('[[ownerStep:run]]: the agent showed no step to click', $failures[0]);
        self::assertSame('[[ownerStep:run]]: the click was refused (step #24): This step changed meanwhile; only the step shown in the chat can run.', $failures[1]);
    }

    public function testAClickInATransientConversationClicksNothingAndATypedMessageIsTyped(): void
    {
        $runner = new AgentEvalRunnerServiceWithRecordedOwnerTurnsDouble();
        $runner->startCase();
        $conversation = new AIConversation();
        $conversation->messages = new AIConversationMessages();
        $agentEvalRunOptions = new AgentEvalRunOptions();

        self::assertTrue($runner->sendFollowUp($conversation, 'Yes, pause it.', $agentEvalRunOptions));
        self::assertFalse($runner->sendFollowUp($conversation, '[[ownerStep:run]]', $agentEvalRunOptions), 'the turn after a click that clicked nothing is not driven');

        self::assertSame(['Yes, pause it.'], $runner->typedOwnerMessages, 'the click is never typed into the chat');
        self::assertSame(
            ['[[ownerStep:run]]: ' . AgentEvalOwnerStepClick::REASON_TEXTS[AgentEvalOwnerStepClick::REASON_CONVERSATION_NOT_STORED]],
            $runner->getOwnerStepClicksOfCase()->buildFailures()
        );
    }

    public function testTheClickRunsTheNewestOpenStepThroughTheButtonsCallWithoutAResume(): void
    {
        $stepConfirmationsDouble = new AgentStepConfirmationsServiceRecordingClicksDouble();
        $stepConfirmationsDouble->stepsById = [23 => self::buildStoredStep(23, AgentStepConfirmation::STATUS_OPEN), 24 => self::buildStoredStep(24, AgentStepConfirmation::STATUS_EXECUTED)];
        $this->replaceService(AgentStepConfirmationsService::class, $stepConfirmationsDouble);
        $clickingAccount = self::buildAccount(7);
        AuthService::instance()->setAccount($clickingAccount);
        $runner = new AgentEvalRunnerServiceWithRecordedOwnerTurnsDouble();
        $runner->startCase();
        $conversation = new AIConversation();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->messages = self::buildMessages(self::buildStepWidgetRow(2, 23), self::buildStepWidgetRow(5, 24));

        self::assertTrue($runner->sendFollowUp($conversation, '[[ownerStep:run]]', new AgentEvalRunOptions()));

        self::assertSame([['execute', 23, 'hash-23', 7, false]], $stepConfirmationsDouble->clicks, 'the answered step #24 is passed over; the click resumes nothing');
        self::assertSame([], $runner->getOwnerStepClicksOfCase()->buildFailures());
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $runner->getOwnerStepClicksOfCase()->first()?->stepStatus);

        $stepConfirmationsDouble->refusal = new BadRequestException('This step changed meanwhile; only the step shown in the chat can run.');
        $stepConfirmationsDouble->stepsById[23]->status = AgentStepConfirmation::STATUS_OPEN;
        self::assertFalse($runner->sendFollowUp($conversation, '[[ownerStep:discard]]', new AgentEvalRunOptions()));
        self::assertSame(
            ['[[ownerStep:discard]]: the click was refused (step #23): This step changed meanwhile; only the step shown in the chat can run.'],
            $runner->getOwnerStepClicksOfCase()->buildFailures()
        );
    }

    /**
     * The set in memory lacks the row of the step's widget (the loop replaced it with the context tail past the
     * compaction cover edge, or a tool call in a child process wrote the row only to the database, below rows written
     * later): the click finds the step among the stored rows, as the owner's screen shows them.
     */
    public function testTheClickFindsAnOpenStepWhoseWidgetRowIsStoredButNotInMemory(): void
    {
        $stepConfirmationsDouble = new AgentStepConfirmationsServiceRecordingClicksDouble();
        $stepConfirmationsDouble->stepsById = [31 => self::buildStoredStep(31, AgentStepConfirmation::STATUS_OPEN)];
        $this->replaceService(AgentStepConfirmationsService::class, $stepConfirmationsDouble);
        $clickingAccount = self::buildAccount(7);
        AuthService::instance()->setAccount($clickingAccount);
        $runner = new AgentEvalRunnerServiceWithRecordedOwnerTurnsDouble();
        $runner->startCase();
        $conversation = new AIConversation();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->messages = self::buildMessages(self::buildToolCallRow(9, self::TOOL_CALL_ID, 'Logo uploaded.'));
        $runner->storedMessages = self::buildMessages(self::buildStepWidgetRow(4, 31), self::buildToolCallRow(9, self::TOOL_CALL_ID, 'Logo uploaded.'));

        self::assertTrue($runner->sendFollowUp($conversation, '[[ownerStep:run]]', new AgentEvalRunOptions()));

        self::assertSame([['execute', 31, 'hash-31', 7, false]], $stepConfirmationsDouble->clicks);
        self::assertSame([], $runner->getOwnerStepClicksOfCase()->buildFailures());
    }

    public function testTheClickOnTheCardOfABundleSendsTheHashOfItsListAsTheButtonDoes(): void
    {
        $stepConfirmationsDouble = new AgentStepConfirmationsServiceRecordingClicksDouble();
        $stepConfirmationsDouble->stepsById = [
            23 => self::buildStoredStep(23, AgentStepConfirmation::STATUS_OPEN),
            25 => self::buildStoredStep(25, AgentStepConfirmation::STATUS_OPEN),
            26 => self::buildStoredStep(26, AgentStepConfirmation::STATUS_OPEN),
        ];
        $stepConfirmationsDouble->bundleMemberIdsByHeadId = [23 => [25, 26]];
        $this->replaceService(AgentStepConfirmationsService::class, $stepConfirmationsDouble);
        $clickingAccount = self::buildAccount(7);
        AuthService::instance()->setAccount($clickingAccount);
        $runner = new AgentEvalRunnerServiceWithRecordedOwnerTurnsDouble();
        $runner->startCase();
        $conversation = new AIConversation();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->messages = self::buildMessages(self::buildStepWidgetRow(2, 23));

        self::assertTrue($runner->sendFollowUp($conversation, '[[ownerStep:run]]', new AgentEvalRunOptions()));

        $expectedBundleHash = AgentStepConfirmation::computeBundleHash($stepConfirmationsDouble->findStepsOfBundle($stepConfirmationsDouble->stepsById[23]));
        self::assertSame([['execute', 23, 'hash-23', 7, false]], $stepConfirmationsDouble->clicks, 'the card of the head is clicked, once');
        self::assertSame([$expectedBundleHash], $stepConfirmationsDouble->bundleHashesOfRuns, 'the click sends the hash of the three-step list');
    }

    public function testEveryWidgetBoundToAStoredStepIsAShownStepAndNoOtherIs(): void
    {
        $messages = self::buildMessages(
            self::buildStepWidgetRow(1, 21),
            self::buildWidgetRow(2, ['type' => 'MailDraftPreview', 'stepConfirmationId' => 22, 'contentHash' => 'hash-22', 'changeKind' => 'SEND', 'status' => 'DRAFT', 'connectionId' => 4, 'to' => ['anna@example.org'], 'subject' => 'Offer', 'bodyText' => 'Hello']),
            self::buildWidgetRow(3, ['type' => 'ContactChangeProposal', 'stepConfirmationId' => 23, 'contentHash' => 'hash-23', 'changeKind' => 'CREATE', 'contactName' => 'Petra Vogel']),
            self::buildWidgetRow(4, ['type' => 'CalendarEventProposal', 'stepConfirmationId' => 24, 'contentHash' => 'hash-24', 'changeKind' => 'CREATE', 'title' => 'Review']),
            // no Run / Discard here: a sent mail, a proposal waiting for an approval, an unbound draft, a proposal without its hash
            self::buildWidgetRow(5, ['type' => 'MailDraftPreview', 'stepConfirmationId' => 25, 'contentHash' => 'hash-25', 'changeKind' => 'SEND', 'status' => 'SENT', 'to' => ['anna@example.org']]),
            self::buildWidgetRow(6, ['type' => 'CalendarEventProposal', 'approvalRequestId' => 9, 'contentHash' => 'hash-a9', 'changeKind' => 'UPDATE', 'title' => 'Review']),
            self::buildWidgetRow(7, ['type' => 'MailDraftPreview', 'contentHash' => 'hash-unbound', 'status' => 'DRAFT', 'to' => ['anna@example.org']]),
            self::buildWidgetRow(8, ['type' => 'ContactChangeProposal', 'stepConfirmationId' => 28, 'changeKind' => 'DELETE'])
        );

        $shownOwnerSteps = AgentEvalShownOwnerSteps::fromMessagesNewestFirst($messages);

        self::assertSame([24, 23, 22, 21], array_map(static fn (AgentEvalShownOwnerStep $shownOwnerStep): int => $shownOwnerStep->stepConfirmationId, $shownOwnerSteps->getElements()));
        self::assertSame(
            ['CalendarEventProposal', 'ContactChangeProposal', 'MailDraftPreview', 'OwnerStepConfirmation'],
            array_map(static fn (AgentEvalShownOwnerStep $shownOwnerStep): ?string => $shownOwnerStep->widgetType, $shownOwnerSteps->getElements())
        );
        self::assertSame('hash-22', $shownOwnerSteps->getByUniqueKey(AgentEvalShownOwnerStep::uniqueKeyStatic('22'))?->contentHash);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function proposalWidgetFieldsProvider(): array
    {
        return [
            'MailDraftPreview (send after yes)' => [['type' => 'MailDraftPreview', 'changeKind' => 'SEND', 'status' => 'DRAFT', 'connectionId' => 4, 'to' => ['anna@example.org', 'otto@example.org'], 'subject' => 'Offer', 'bodyText' => 'Hello']],
            'ContactChangeProposal (create, add to a label)' => [['type' => 'ContactChangeProposal', 'changeKind' => 'LINK', 'group' => ['groupId' => 'contactGroups/partners', 'name' => 'Partners', 'isNew' => false]]],
            'CalendarEventProposal (create own event)' => [['type' => 'CalendarEventProposal', 'changeKind' => 'CREATE', 'title' => 'Review', 'startsAt' => '2026-12-11T15:00:00+01:00', 'endsAt' => '2026-12-11T16:00:00+01:00']],
        ];
    }

    /** @param array<string, mixed> $proposalFields */
    #[DataProvider('proposalWidgetFieldsProvider')]
    public function testTheClickRunsOrDiscardsAProposalThroughTheButtonsCallWithItsStoredHash(array $proposalFields): void
    {
        $stepConfirmationsDouble = new AgentStepConfirmationsServiceRecordingClicksDouble();
        $stepConfirmationsDouble->stepsById = [41 => self::buildStoredStep(41, AgentStepConfirmation::STATUS_OPEN)];
        $this->replaceService(AgentStepConfirmationsService::class, $stepConfirmationsDouble);
        $clickingAccount = self::buildAccount(7);
        AuthService::instance()->setAccount($clickingAccount);
        $runner = new AgentEvalRunnerServiceWithRecordedOwnerTurnsDouble();
        $runner->startCase();
        $conversation = new AIConversation();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->messages = self::buildMessages(self::buildWidgetRow(3, array_merge($proposalFields, ['stepConfirmationId' => 41, 'contentHash' => 'hash-41'])));

        self::assertTrue($runner->sendFollowUp($conversation, '[[ownerStep:run]]', new AgentEvalRunOptions()));

        self::assertSame([['execute', 41, 'hash-41', 7, false]], $stepConfirmationsDouble->clicks, 'Run: the button\'s call with the hash the widget was written for');
        self::assertSame([], $runner->getOwnerStepClicksOfCase()->buildFailures());
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $runner->getOwnerStepClicksOfCase()->first()?->stepStatus);

        $stepConfirmationsDouble->stepsById[41]->status = AgentStepConfirmation::STATUS_OPEN;
        self::assertTrue($runner->sendFollowUp($conversation, '[[ownerStep:discard]]', new AgentEvalRunOptions()));
        self::assertSame(['discard', 41, '', 7, false], $stepConfirmationsDouble->clicks[1], 'Discard: the button\'s call');
        self::assertSame([], $runner->typedOwnerMessages, 'a click is never typed into the chat');
    }

    protected static function buildClick(string $ownerStepAction, string $stepStatus, ?string $resultExcerpt, string $toolCallId = self::TOOL_CALL_ID): AgentEvalOwnerStepClick
    {
        $agentStepConfirmation = self::buildStoredStep(24, $stepStatus);
        $agentStepConfirmation->toolCallId = $toolCallId;
        $agentStepConfirmation->resultExcerpt = $resultExcerpt;
        return AgentEvalOwnerStepClick::clicked($ownerStepAction, $agentStepConfirmation);
    }

    protected static function buildStoredStep(int $stepConfirmationId, string $status): AgentStepConfirmation
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->id = $stepConfirmationId;
        $agentStepConfirmation->aiConversationId = self::CONVERSATION_ID;
        $agentStepConfirmation->toolName = 'setChallengeArchived';
        $agentStepConfirmation->toolCallId = self::TOOL_CALL_ID;
        $agentStepConfirmation->contentHash = 'hash-' . $stepConfirmationId;
        $agentStepConfirmation->status = $status;
        return $agentStepConfirmation;
    }

    protected static function buildAccount(int $accountId): Account
    {
        $account = new Account();
        $account->id = $accountId;
        return $account;
    }

    protected static function buildToolCallRow(int $indexInConversation, string $toolCallId, string $resultText): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = $toolCallId;
        $toolCall->name = 'setChallengeArchived';
        $toolCall->arguments = ['challengeId' => 20207949, 'archived' => true];
        $toolCall->result = AgentEvalOwnerStepClicks::buildToolResultText($resultText, false);
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $conversationMessage = new AIConversationMessage();
        $conversationMessage->indexInConversation = $indexInConversation;
        $conversationMessage->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $conversationMessage->toolCall = $toolCall;
        return $conversationMessage;
    }

    protected static function buildStepWidgetRow(int $indexInConversation, int $stepConfirmationId): AIConversationMessage
    {
        $conversationMessage = new AIConversationMessage();
        $conversationMessage->indexInConversation = $indexInConversation;
        $conversationMessage->role = AIConversationMessage::ROLE_ASSISTANT;
        $conversationMessage->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
        $conversationMessage->authorType = AIConversationMessage::AUTHOR_TOOL;
        $conversationMessage->message = "```widget\n" . json_encode([
            'type' => 'OwnerStepConfirmation',
            'stepConfirmationId' => $stepConfirmationId,
            'contentHash' => 'hash-' . $stepConfirmationId,
            'emittedBy' => 'tool:setChallengeArchived',
        ]) . "\n```";
        return $conversationMessage;
    }

    /** @param array<string, mixed> $widgetFields */
    protected static function buildWidgetRow(int $indexInConversation, array $widgetFields): AIConversationMessage
    {
        $conversationMessage = new AIConversationMessage();
        $conversationMessage->indexInConversation = $indexInConversation;
        $conversationMessage->role = AIConversationMessage::ROLE_ASSISTANT;
        $conversationMessage->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
        $conversationMessage->authorType = AIConversationMessage::AUTHOR_TOOL;
        $conversationMessage->message = "```widget\n" . json_encode($widgetFields + ['emittedBy' => 'tool:connectionGate']) . "\n```";
        return $conversationMessage;
    }

    protected static function buildTextRow(int $indexInConversation, string $text): AIConversationMessage
    {
        $conversationMessage = new AIConversationMessage();
        $conversationMessage->indexInConversation = $indexInConversation;
        $conversationMessage->role = AIConversationMessage::ROLE_ASSISTANT;
        $conversationMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $conversationMessage->message = $text;
        return $conversationMessage;
    }

    protected static function buildMessages(AIConversationMessage ...$conversationMessages): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        foreach ($conversationMessages as $conversationMessage) {
            $messages->add($conversationMessage);
        }
        return $messages;
    }
}
