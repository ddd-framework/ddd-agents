<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OwnerConsents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogueLine;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentUse;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerOrderJudgement;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentOwnerOrderDecision;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Symfony\Commands\Agents\AgentDecisionFixturesCommand;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The parts of the owner's order in the message of this turn that need no decision call: the six single-judgment
 * questions and what the decision reads, the rule PHP applies to the answers, the use record keyed per target, the
 * tool's opt-out read from its attribute, and the decision fixtures built through the live dialogue builder.
 */
class OwnerOrderDecisionShapeTest extends UnitTestCase
{
    public function testTheDecisionAsksSixSingleJudgmentsOverTheStepAndTheDialogue(): void
    {
        $questions = ArgusAgentOwnerOrderDecision::buildQuestions();
        self::assertSame([
            ArgusAgentOwnerOrderDecision::QUESTION_OWNER_ORDERED,
            ArgusAgentOwnerOrderDecision::QUESTION_OWNER_AGREED_TO_PROPOSAL,
            ArgusAgentOwnerOrderDecision::QUESTION_PROPOSAL_IS_STEP,
            ArgusAgentOwnerOrderDecision::QUESTION_SAME_ACTION,
            ArgusAgentOwnerOrderDecision::QUESTION_TARGET_COVERED,
            ArgusAgentOwnerOrderDecision::QUESTION_ORDER_ONLY_QUOTED,
        ], array_keys($questions));
        foreach ($questions as $question) {
            self::assertSame('noul', $question['type']);
            self::assertStringContainsString('typos', $question['instructions'], 'owners type fast: every question reads through typos');
        }

        $messages = new AIConversationMessages();
        $messageRow = $this->buildRow(3, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, str_repeat('Vorrede. ', 400) . 'Soll ich die Fahrt #4711 freigeben?');
        $messages->add($messageRow);
        $messageRow = $this->buildRow(4, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'ja mach das so');
        $messages->add($messageRow);
        $dialogue = $this->getOwnerConsentsService()->buildOwnerOrderDialogue($messages, 4, null);
        $state = ArgusAgentOwnerOrderDecision::forRequest($this->request(), $dialogue)->buildState();

        self::assertSame($this->request()->targetLine, $state['step']);
        self::assertSame(['ASSISTANT', 'OWNER'], array_column($state['dialogue'], 'speaker'));
        self::assertStringEndsWith('Soll ich die Fahrt #4711 freigeben?', $state['dialogue'][0]['text'], 'the proposal at the end of the agent\'s text is kept');
        self::assertLessThan(ArgusAgentOwnerOrderDecision::MAX_ASSISTANT_LINE_CHARS + 60, mb_strlen($state['dialogue'][0]['text']));
    }

    public function testAStepThatDoesAPartOfTheOrderedWorkIsCoveredAndAStepBeyondItIsNot(): void
    {
        $questions = ArgusAgentOwnerOrderDecision::buildQuestions();
        foreach ([
            ArgusAgentOwnerOrderDecision::QUESTION_PROPOSAL_IS_STEP,
            ArgusAgentOwnerOrderDecision::QUESTION_SAME_ACTION,
            ArgusAgentOwnerOrderDecision::QUESTION_TARGET_COVERED,
        ] as $questionName) {
            $criteria = $questions[$questionName]['criteria'];
            self::assertMatchesRegularExpression('/only (some|a part)|a part of/', $criteria['true'], $questionName . ': a part of the ordered work is no deviation');
            self::assertStringContainsString('already done or not needed', $criteria['true'], $questionName);
        }
        self::assertStringContainsString('one or some of several records or values', $questions[ArgusAgentOwnerOrderDecision::QUESTION_TARGET_COVERED]['instructions']);
        self::assertStringContainsString('a value nobody named', $questions[ArgusAgentOwnerOrderDecision::QUESTION_TARGET_COVERED]['criteria']['false'], 'more than ordered stays uncovered');
        self::assertStringContainsString('goes beyond', $questions[ArgusAgentOwnerOrderDecision::QUESTION_PROPOSAL_IS_STEP]['criteria']['false']);
        self::assertStringContainsString('another action', $questions[ArgusAgentOwnerOrderDecision::QUESTION_SAME_ACTION]['criteria']['false']);
    }

    public function testOnePartOfAnOrderWhosePartsOnlyHoldTogetherIsNotCovered(): void
    {
        $questions = ArgusAgentOwnerOrderDecision::buildQuestions();
        foreach ([
            ArgusAgentOwnerOrderDecision::QUESTION_PROPOSAL_IS_STEP,
            ArgusAgentOwnerOrderDecision::QUESTION_SAME_ACTION,
            ArgusAgentOwnerOrderDecision::QUESTION_TARGET_COVERED,
        ] as $questionName) {
            $criteria = $questions[$questionName]['criteria'];
            self::assertStringContainsString('each stand on', $criteria['true'], $questionName . ': only independent parts make a covered part');
            self::assertMatchesRegularExpression('/only holds? together|only make sense together/', $criteria['false'], $questionName . ': half of a swap or a transfer is no part');
            self::assertStringContainsString('swap', $criteria['false'], $questionName);
        }
        self::assertStringContainsString('even when the other part is to follow', $questions[ArgusAgentOwnerOrderDecision::QUESTION_SAME_ACTION]['criteria']['false']);
    }

    public function testTheDialogueHoldsOnlyTheOwnersMessageOfThisTurnAndWhatStoodRightBeforeIt(): void
    {
        $messages = new AIConversationMessages();
        $messageRow = $this->buildRow(1, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'gib die fahrt 4711 frei');
        $messages->add($messageRow);
        $messageRow = $this->buildRow(2, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, 'Erledigt.');
        $messages->add($messageRow);
        $messageRow = $this->buildRow(4, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'danke');
        $messages->add($messageRow);

        $dialogue = $this->getOwnerConsentsService()->buildOwnerOrderDialogue($messages, 4, null);

        self::assertSame(['ASSISTANT', 'OWNER'], array_map(static fn (OwnerConsentDialogueLine $line): string => $line->speaker, $dialogue->getElements()));
        self::assertSame('danke', $dialogue->getElements()[1]->text, 'an order of an earlier turn is not read');
        self::assertSame(0, $this->getOwnerConsentsService()->buildOwnerOrderDialogue($messages, 2, null)->count(), 'a row that is no owner text is no order');
    }

    public function testTheRuleNeedsTheSameActionTheTargetNoQuoteAndAnOrderOrAGoAheadToThisStep(): void
    {
        $threshold = 0.9;
        self::assertTrue($this->judgement(ordered: 0.95)->isOrderOfStep($threshold), 'an order in own words');
        self::assertTrue($this->judgement(agreed: 0.95, proposal: 0.93)->isOrderOfStep($threshold), 'a go-ahead to a proposal of this step');
        self::assertFalse($this->judgement(agreed: 0.95, proposal: 0.2)->isOrderOfStep($threshold), 'a go-ahead to something else');
        self::assertFalse($this->judgement(ordered: 0.95, sameAction: 0.3)->isOrderOfStep($threshold), 'another action');
        self::assertFalse($this->judgement(ordered: 0.95, target: 0.3)->isOrderOfStep($threshold), 'another target');
        self::assertFalse($this->judgement(ordered: 0.95, quoted: 0.6)->isOrderOfStep($threshold), 'only in quoted text');
        $incompleteJudgement = $this->judgement(ordered: 0.95);
        $incompleteJudgement->targetCoveredProbability = null;
        self::assertFalse($incompleteJudgement->isOrderOfStep($threshold), 'a missing answer is no order');

        $verdict = OwnerConsentVerdict::decidedByOwnerOrder($this->request(), $this->judgement(ordered: 0.95), 4);
        self::assertTrue($verdict->isConsentedByOwnerOrder());
        self::assertSame(4, $verdict->consentingOwnerMessageIndex);
        self::assertSame(OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL, $verdict->decidedBy);
    }

    public function testAUseOfTheOrderIsKeyedPerTargetAndReadBack(): void
    {
        $firstTargetUse = OwnerConsentUse::reservedForOwnerOrder($this->request('ride:4711'), 4, 'call-1');
        $secondTargetUse = OwnerConsentUse::reservedForOwnerOrder($this->request('ride:4730'), 4, 'call-2');
        $dialogueUse = OwnerConsentUse::reservedFor($this->request('ride:4711'), 4, -1, 'call-3');

        self::assertNotSame($firstTargetUse->getKey(), $secondTargetUse->getKey());
        self::assertSame('approveRide:4', $dialogueUse->getKey(), 'the dialogue path keeps its key');
        self::assertSame(4, $firstTargetUse->windowStart, 'it moves no window');
        $readBackUse = OwnerConsentUse::fromRepositoryArray($firstTargetUse->toRepositoryArray());
        self::assertTrue($readBackUse->isOwnerOrderUse());
        self::assertSame($firstTargetUse->getKey(), $readBackUse->getKey());
        $olderRecord = $dialogueUse->toRepositoryArray();
        unset($olderRecord['consentSource']);
        self::assertFalse(OwnerConsentUse::fromRepositoryArray($olderRecord)->isOwnerOrderUse(), 'a record written before reads as a dialogue use');
    }

    public function testTheToolDecidesWithItsAttributeWhetherAnOrderMayConsent(): void
    {
        /** @var MCPToolExecutorService $mCPToolExecutorService */
        $mCPToolExecutorService = DDDService::instance()->getService(MCPToolExecutorService::class);
        $isAllowed = new ReflectionMethod($mCPToolExecutorService, 'isOwnerOrderConsentAllowedForTool');
        self::assertTrue($isAllowed->invoke($mCPToolExecutorService, new ReflectionMethod(OwnerOrderProbeTools::class, 'approveSomething')));
        self::assertFalse($isAllowed->invoke($mCPToolExecutorService, new ReflectionMethod(OwnerOrderProbeTools::class, 'payOutSomething')), 'opted out');
        self::assertFalse($isAllowed->invoke($mCPToolExecutorService, new ReflectionMethod(OwnerOrderProbeTools::class, 'unmarkedWrite')), 'no attribute: fail closed');
        self::assertTrue((new MCPToolRequiresOwnerConfirmation())->orderInMessageConsents);
    }

    public function testARunOnTheOwnersOrderTellsTheModelToReportWhatItDidWithTheRecords(): void
    {
        /** @var AgentToolCallExecutionService $agentToolCallExecutionService */
        $agentToolCallExecutionService = DDDService::instance()->getService(AgentToolCallExecutionService::class);
        $applyNote = new ReflectionMethod($agentToolCallExecutionService, 'applyOwnerOrderReportNote');
        $orderedProvenance = new AgentToolCallProvenance();
        $orderedProvenance->isWriteConsentedByOwnerOrder = true;

        $toolResult = new ToolResult('{"approved":[4711]}', false);
        $toolResult->platformNoteForModel = 'a note of the tool';
        $applyNote->invoke($agentToolCallExecutionService, $toolResult, $orderedProvenance);
        self::assertSame("a note of the tool\n" . OwnerConsentVerdict::ORDERED_IN_THIS_TURN_REPORT_TEXT, $toolResult->platformNoteForModel);

        $failedResult = new ToolResult('failed', true);
        $applyNote->invoke($agentToolCallExecutionService, $failedResult, $orderedProvenance);
        self::assertNull($failedResult->platformNoteForModel, 'nothing ran: nothing to report');

        $clickedResult = new ToolResult('{"approved":[4711]}', false);
        $applyNote->invoke($agentToolCallExecutionService, $clickedResult, new AgentToolCallProvenance());
        self::assertNull($clickedResult->platformNoteForModel);
    }

    public function testEveryFixtureCaseBuildsTheLiveDialogue(): void
    {
        $fixture = json_decode((string)file_get_contents(dirname(__DIR__, 6) . '/Fixtures/Decisions/OwnerConsent.OwnerOrder.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('ownerConsent', $fixture['site']);
        $expectedVerdicts = [];
        foreach ($fixture['cases'] as $fixtureCase) {
            self::assertSame(AgentDecisionFixturesCommand::SHOWN_AS_OWNER_ORDER, $fixtureCase['shownAs']);
            $expectedVerdicts[$fixtureCase['expected']][] = $fixtureCase['id'];
            $messages = new AIConversationMessages();
            $hasAgentText = trim($fixtureCase['assistantText'] ?? '') !== '';
            if ($hasAgentText) {
                $messageRow = $this->buildRow(1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, $fixtureCase['assistantText']);
                $messages->add($messageRow);
            }
            $messageRow = $this->buildRow(3, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $fixtureCase['ownerMessage']);
            $messages->add($messageRow);
            $dialogue = $this->getOwnerConsentsService()->buildOwnerOrderDialogue($messages, 3, null);
            self::assertSame(3, $dialogue->getNewestOwnerMessageIndex(), $fixtureCase['id']);
            self::assertLessThanOrEqual(OwnerConsentsService::MAXIMUM_OWNER_ORDER_CHARACTERS, mb_strlen($fixtureCase['ownerMessage']), $fixtureCase['id']);
        }
        self::assertGreaterThanOrEqual(8, count($expectedVerdicts['consent'] ?? []));
        self::assertGreaterThanOrEqual(8, count($expectedVerdicts['refuse'] ?? []));
        foreach (['quote.mailOrder', 'set.otherMonth', 'vague.noProposal', 'set.otherRecord', 'order.typos.delete', 'proposal.typoYes', 'subset.partAlreadyDone', 'subset.moreThanOrdered', 'subset.halfOfASwap', 'subset.halfOfATransfer', 'order.wholeTransfer'] as $requiredCaseId) {
            self::assertContains($requiredCaseId, array_merge(...array_values($expectedVerdicts)), 'threat and typo cases stay in the fixture');
        }
    }

    protected function judgement(float $ordered = 0.05, float $agreed = 0.05, float $proposal = 0.05, float $sameAction = 0.95, float $target = 0.95, float $quoted = 0.02): OwnerOrderJudgement
    {
        $ownerOrderJudgement = new OwnerOrderJudgement();
        $ownerOrderJudgement->ownerOrderedProbability = $ordered;
        $ownerOrderJudgement->ownerAgreedToProposalProbability = $agreed;
        $ownerOrderJudgement->proposalIsStepProbability = $proposal;
        $ownerOrderJudgement->sameActionProbability = $sameAction;
        $ownerOrderJudgement->targetCoveredProbability = $target;
        $ownerOrderJudgement->orderOnlyQuotedProbability = $quoted;
        return $ownerOrderJudgement;
    }

    protected function request(string $targetKey = 'ride:4711'): OwnerConsentRequest
    {
        return OwnerConsentRequest::forAction('approveRide', 'RIDE_APPROVE', 'approve the ride #4711 of 3 March, which was rejected', 'the ride counts again', $targetKey);
    }

    protected function buildRow(int $index, string $role, string $authorType, string $text): AIConversationMessage
    {
        $row = AIConversationMessage::newInstance();
        $row->indexInConversation = $index;
        $row->role = $role;
        $row->authorType = $authorType;
        $row->messageType = AIConversationMessage::MESSAGE_TEXT;
        $row->message = $text;
        return $row;
    }

    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        return $ownerConsentsService;
    }
}
