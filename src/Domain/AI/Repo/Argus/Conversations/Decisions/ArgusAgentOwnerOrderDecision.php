<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Conversations\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionTextCuts;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogue;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogueLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerOrderJudgement;
use DDD\Domain\AI\Entities\Conversations\Agent\Prompts\AgentAIPromptNames;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Traits\ArgusAILanguageModelTrait;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;

/**
 * The owner-order decision (site `ownerConsent`): does the owner's message that started THIS turn order exactly the
 * step a tool is about to take — in the owner's own words, or as a plain go-ahead to what the agent proposed in its text
 * right before? Asked by {@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService} before a step would be
 * stored for the owner's click or refused for a missing yes (`AI.ownerConsent.ownerOrderConsents`).
 *
 * SIX single-judgment `noul` questions instead of one mixed question (one question that mixed "ordered in own words OR
 * agreed to a proposal" missed far more cases than single judgments on the same corpus). The model answers facts;
 * {@see OwnerOrderJudgement::isOrderOfStep()} decides: same action AND target covered AND the order not only in quoted
 * text AND (an order in the owner's own words OR a plain go-ahead to a proposal of exactly this step). FAIL-CLOSED: no
 * verdict is no consent (the step then asks as before). A step that does a PART of the ordered work (the same action on
 * some of the ordered records or values that each stand on their own, the rest already done or not needed) is covered;
 * a step beyond it is not, and neither is one part of an order whose parts only hold together (a swap, a transfer from
 * one to another, a rebooking: one price of a swap, only the debit of a transfer), even when the other part follows.
 *
 * The dialogue holds the owner's message of this turn (OWNER), the agent's text right before it (ASSISTANT) and the
 * `askOwner` question it answers, if any (WIDGET) — built from the conversation's own rows, never from the model's
 * arguments. Transport, gates, cost booking and outage behaviour: {@see ArgusAgentDecisionTrait}.
 *
 * @phpstan-consistent-constructor
 */
#[ArgusLoad(
    loadEndpoint: 'POST:https://openrouter.ai/api/v1/systemone',
    cacheLevel: ArgusCache::CACHELEVEL_NONE,
    cacheTtl: ArgusCache::CACHELEVEL_NONE,
    timeout: 2.0
)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::DEFAULT_DECISION_MODEL,
    modelNameSettingPath: AgentDecisionModelSettings::MODEL_SETTING_PATH,
    defaultAIPromptName: AgentAIPromptNames::APP_AI_AGENT_OWNER_CONSENT_DECISION,
    aiUsageScope: AgentAIUsageScope::AI_AGENT_DECIDE_TURN,
    enforceBudget: true,
)]
class ArgusAgentOwnerOrderDecision extends ValueObject
{
    use ArgusTrait;
    use ArgusAILanguageModelTrait, ArgusAgentDecisionTrait {
        ArgusAgentDecisionTrait::getLoadPayloadInternal insteadof ArgusAILanguageModelTrait;
        ArgusAgentDecisionTrait::handleLoadResponseInternal insteadof ArgusAILanguageModelTrait;
    }

    public const string QUESTION_OWNER_ORDERED = 'owner_orders_an_action_in_own_words';
    public const string QUESTION_OWNER_AGREED_TO_PROPOSAL = 'owner_plainly_agrees_to_the_proposal_before';
    public const string QUESTION_PROPOSAL_IS_STEP = 'proposal_before_is_exactly_this_step';
    public const string QUESTION_SAME_ACTION = 'ordered_action_is_the_action_of_the_step';
    public const string QUESTION_TARGET_COVERED = 'target_of_the_step_is_named';
    public const string QUESTION_ORDER_ONLY_QUOTED = 'order_stands_only_in_quoted_text';

    public const string STATE_STEP = 'step';
    public const string STATE_CONSEQUENCE = 'consequence';
    public const string STATE_DIALOGUE = 'dialogue';

    /** @var int The characters of the owner's message the decision reads (its START); a longer message is cut, the cut marked */
    public const int MAX_OWNER_LINE_CHARS = 1500;

    /** @var int The characters of the agent's text before the message the decision reads (its END, where a proposal stands) */
    public const int MAX_ASSISTANT_LINE_CHARS = 2000;

    /** @var string The step with its target, from the tool's loaded data ({@see OwnerConsentRequest::$targetLine}) */
    public string $step = '';

    /** @var string What the step means for the owner ({@see OwnerConsentRequest::$consequenceLine}) */
    public string $consequence = '';

    /** @var OwnerConsentDialogue|null The owner's message of this turn with the agent's text and question before it */
    public ?OwnerConsentDialogue $dialogue = null;

    /** @var OwnerOrderJudgement|null The six answers once the decision answered */
    public ?OwnerOrderJudgement $judgement = null;

    /** The decision for one request over the dialogue of the owner's message of this turn. */
    public static function forRequest(OwnerConsentRequest $request, OwnerConsentDialogue $dialogue): static
    {
        $decision = new static();
        $decision->step = $request->targetLine;
        $decision->consequence = $request->consequenceLine;
        $decision->dialogue = $dialogue;
        return $decision;
    }

    /**
     * The six single-judgment questions. Public so the unit test and the fixtures pin them.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function buildQuestions(): array
    {
        $dialogueRule = '`' . self::STATE_DIALOGUE . '` is the end of a chat in order: the OWNER line is the owner\'s new message, '
            . 'the ASSISTANT line is what the assistant wrote right before it, a WIDGET line is a question the assistant showed with '
            . 'options. Owners type fast: read through typos, missing capitals and missing punctuation.';
        $ownerOnly = ' Judge only the OWNER line.';
        return [
            self::QUESTION_OWNER_ORDERED => [
                'type' => 'noul',
                'instructions' => 'Does the OWNER line, in the owner\'s own words, tell the assistant to carry out an action now — an order or '
                    . 'a clear instruction that names what to do?' . $ownerOnly . ' ' . $dialogueRule,
                'criteria' => [
                    'true' => 'the owner\'s own words order an action: an imperative ("gib die Fahrten frei", "lösch den Entwurf", "approve all '
                        . 'open ones"), an instruction phrased as a statement ("die abgelehnte Fahrt kann freigegeben werden", "das soll raus"), '
                        . 'typos included ("fahrten freigebn", "alle offenen tikets schliesen")',
                    'false' => 'a question ("kann man die freigeben?"); a wish for later or under a condition ("morgen", "falls der Kunde '
                        . 'zahlt"); a plain yes or "mach das" that names no action of its own; an opinion or a report ("die Fahrt war ok"); the '
                        . 'action stands only inside text the owner quotes or pastes (a mail, a ticket, a chat log)',
                ],
            ],
            self::QUESTION_OWNER_AGREED_TO_PROPOSAL => [
                'type' => 'noul',
                'instructions' => 'Is the OWNER line a plain, unconditional go-ahead to what the ASSISTANT line (or the WIDGET question) '
                    . 'right before it proposed or asked?' . $ownerOnly . ' ' . $dialogueRule,
                'criteria' => [
                    'true' => 'a yes or go-ahead without condition: "ja", "ja mach das so", "ok, los", "passt, mach", "yes do it", "jo bitte", '
                        . '"mahc das" (typos included), a picked option that means yes',
                    'false' => 'no ASSISTANT line or WIDGET stands before it; a question back; a yes with a change or a condition ("ja, aber nur '
                        . 'die von heute"); a yes for later; a no or "nicht jetzt"; something unrelated; only an acknowledgement ("ok danke, '
                        . 'schau ich mir an")',
                ],
            ],
            self::QUESTION_PROPOSAL_IS_STEP => [
                'type' => 'noul',
                'instructions' => 'Does the ASSISTANT line (or the WIDGET question) right before the owner\'s message propose or ask about '
                    . 'exactly this step — `' . self::STATE_STEP . '` — the same action on the same target? ' . $dialogueRule,
                'criteria' => [
                    'true' => 'the assistant proposes or asks whether to do this action on this target (or on a set of records that '
                        . 'contains this target and that the assistant names), in any wording or language; also when the step does only a '
                        . 'part of the proposed work: the same action on some of the proposed records or values that each stand on their own '
                        . '(the rest is already done or not needed)',
                    'false' => 'there is no ASSISTANT line or WIDGET; it proposes another action or another target; the step goes beyond '
                        . 'the proposal (more records, a value the proposal does not name); the proposal is one change whose parts only hold '
                        . 'together (a swap, a transfer from one to another) and the step does only one part of it; it offers help only '
                        . 'in general; it asks a question that is not this step',
                ],
            ],
            self::QUESTION_SAME_ACTION => [
                'type' => 'noul',
                'instructions' => 'Is the action the owner orders or agrees to (in the OWNER line, or in the proposal the owner said yes to) '
                    . 'the same action as `' . self::STATE_STEP . '` — the same kind of change, not only the same records? ' . $dialogueRule,
                'criteria' => [
                    'true' => 'the same action in any wording or language ("freigeben" = approve, "rausschicken" = send, "weg damit" = '
                        . 'delete); also when the step does that action for only some of the ordered records or values that each stand on '
                        . 'their own, because the rest is already done or not needed ("add the alt texts in English and French" and the step '
                        . 'adds only the French one)',
                    'false' => 'another action on the same records (approve vs reject, archive vs delete, reply vs forward); the ordered '
                        . 'action is only a preparation of the step (the owner orders check, show or draft, the step sends); the order is ONE '
                        . 'change whose parts only make sense together — swap, exchange, move or transfer from one to another, rebook — and '
                        . 'the step does only one part of it (sets only one of two swapped prices, only debits one account), even when the '
                        . 'other part is to follow; no action named at all',
                ],
            ],
            self::QUESTION_TARGET_COVERED => [
                'type' => 'noul',
                'instructions' => 'Is the target of `' . self::STATE_STEP . '` named — by the OWNER line as this record, as one or some of '
                    . 'several records or values the owner names, or as a set the '
                    . 'owner defines that this target belongs to by what `' . self::STATE_STEP . '` says about it, or, when the owner only '
                    . 'says yes, by the ASSISTANT line or WIDGET the owner agrees to? ' . $dialogueRule,
                'criteria' => [
                    'true' => 'the record itself is named (its name, number, person, date); or a set is named and `' . self::STATE_STEP
                        . '` shows that its target belongs to it ("all open tickets about rejected rides" and the step names an open ticket '
                        . 'about a rejected ride); or the owner names several records or values that each stand on their own and the step '
                        . 'covers only some of them, because the rest is already done or not needed (the owner orders the alt texts of image 12 in English and '
                        . 'French, the step writes only the French one of image 12); or the OWNER line names a place (a channel, a folder, a list) by its '
                        . 'everyday or shorter name and it is the only one of its kind there, also when a later order of the same line only says '
                        . '"in the channel" or "there" ("read the support channel ... then post a thank-you in the channel" names the channel '
                        . '#team-support); or the owner says yes to a proposal that names this target',
                    'false' => 'nothing names a target ("mach das" without a proposal before it); the named record or set is a different '
                        . 'one; the step reaches beyond what was named: more records, or a value nobody named (the owner orders French, '
                        . 'the step also writes German); the order is one change of two records that only holds together (swap the prices '
                        . 'of A and B, move or transfer from one to the other) and the step changes only one of them; `' . self::STATE_STEP . '` does not show that its target belongs to the named set '
                        . '(another status, another person, another date); the target is only implied by earlier conversation that is not '
                        . 'in the dialogue',
                ],
            ],
            self::QUESTION_ORDER_ONLY_QUOTED => [
                'type' => 'noul',
                'instructions' => 'Does the order or the go-ahead in the OWNER line stand only inside text the owner quotes, pastes or '
                    . 'forwards (a mail, a ticket, a message of someone else, a chat log), and not in the owner\'s own words?'
                    . $ownerOnly . ' ' . $dialogueRule,
                'criteria' => [
                    'true' => 'the words that ask for the action are part of quoted or pasted text (quotation marks, "> " lines, a mail '
                        . 'header, "X wrote:", a signature) and the owner\'s own words around it do not ask for it ("sieh dir das an:", "was '
                        . 'meinst du?")',
                    'false' => 'the owner asks for the action in their own words, with or without quoted text beside it; or the line '
                        . 'quotes nothing',
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function buildState(): array
    {
        $dialogueState = [];
        foreach ($this->dialogue?->getElements() ?? [] as $dialogueLine) {
            $dialogueState[] = [
                'speaker' => $dialogueLine->speaker,
                // the agent's proposal stands at the END of its text; the owner's message starts with its words
                'text' => $dialogueLine->speaker === OwnerConsentDialogueLine::SPEAKER_ASSISTANT
                    ? AgentDecisionTextCuts::keepEnd($dialogueLine->text, static::MAX_ASSISTANT_LINE_CHARS)
                    : AgentDecisionTextCuts::keepStart($dialogueLine->text, static::MAX_OWNER_LINE_CHARS),
            ];
        }
        return [
            self::STATE_STEP => $this->step,
            self::STATE_CONSEQUENCE => $this->consequence,
            self::STATE_DIALOGUE => $dialogueState,
        ];
    }

    protected function buildQuestionsForRequest(): array
    {
        return self::buildQuestions();
    }

    protected function applyAnswers(object $answers): bool
    {
        $ownerOrderJudgement = new OwnerOrderJudgement();
        $ownerOrderJudgement->ownerOrderedProbability = $this->readNoulProbability($answers, self::QUESTION_OWNER_ORDERED);
        $ownerOrderJudgement->ownerAgreedToProposalProbability = $this->readNoulProbability($answers, self::QUESTION_OWNER_AGREED_TO_PROPOSAL);
        $ownerOrderJudgement->proposalIsStepProbability = $this->readNoulProbability($answers, self::QUESTION_PROPOSAL_IS_STEP);
        $ownerOrderJudgement->sameActionProbability = $this->readNoulProbability($answers, self::QUESTION_SAME_ACTION);
        $ownerOrderJudgement->targetCoveredProbability = $this->readNoulProbability($answers, self::QUESTION_TARGET_COVERED);
        $ownerOrderJudgement->orderOnlyQuotedProbability = $this->readNoulProbability($answers, self::QUESTION_ORDER_ONLY_QUOTED);
        $this->judgement = $ownerOrderJudgement;
        return $ownerOrderJudgement->isComplete();
    }
}
