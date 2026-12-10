<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecord;
use DDD\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls\AgentEchoedToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * DEBUG: one decision of a turn as the trace shows it: which site decided, who decided (the decision model, a rule,
 * the default after a call without an answer), what came of it in one line, and what was sent and answered.
 *
 * Built from the facts a site stored: the payload of its turn event and, while the conversation's decision log still
 * holds the call ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState::$decisions}), the record of the
 * call (the state as sent, the questions, the raw answers). A site that writes no turn event is built from its record
 * alone. Every stored key is optional: a payload of an older release maps to fewer fields, never to an error.
 *
 * The other recorded events of a turn (an eviction, a forced call, a sub-agent admission, a re-check of the done
 * criteria, a tool call echoed as text) are told the same way; their {@see $site} is the kind of the event.
 */
class AgentTraceDecision extends ValueObject
{
    /** @var string The decision model answered */
    public const string ENGINE_DECISION_MODEL = 'decisionModel';

    /** @var string PHP decided without a model: a precondition, the platform, the anchor, a deterministic site, an event of the loop */
    public const string ENGINE_RULE = 'rule';

    /** @var string The model was asked and did not decide: the loop went on as without the decision */
    public const string ENGINE_DEFAULT = 'default';

    /** @var string The loop acted on the decision */
    public const string STATUS_APPLIED = 'APPLIED';

    /** @var string Answered; nothing to apply, or the answer asked for no action */
    public const string STATUS_DECIDED = 'DECIDED';

    /** @var string Answered and recorded only */
    public const string STATUS_SHADOW = 'SHADOW';

    /** @var string No answer; {@see $fallbackReason} says why */
    public const string STATUS_FALLBACK = 'FALLBACK';

    /** @var string The site ran, asked nobody and changed nothing */
    public const string STATUS_SKIPPED = 'SKIPPED';

    /** @var string[] The statuses of a decision */
    public const array STATUSES = [self::STATUS_APPLIED, self::STATUS_DECIDED, self::STATUS_SHADOW, self::STATUS_FALLBACK, self::STATUS_SKIPPED];

    /** @var string[] The status in words, as the line of the step ends */
    public const array STATUS_WORDS = [
        self::STATUS_APPLIED => 'applied',
        self::STATUS_DECIDED => 'decided',
        self::STATUS_SHADOW => 'shadow',
        self::STATUS_FALLBACK => 'fallback',
        self::STATUS_SKIPPED => 'skipped',
    ];

    /** @var string[] The label of each site and of each recorded event kind, in short English words */
    public const array SITE_LABELS = [
        AgentDecisionModelSettings::SITE_REPLY_LANGUAGE => 'Reply language',
        AgentDecisionModelSettings::SITE_SKILL_PRELOAD => 'Skill preload',
        AgentDecisionModelSettings::SITE_PLAN_ITEM => 'Plan item skills',
        AgentDecisionModelSettings::SITE_REASONING_EFFORT => 'Reasoning effort',
        AgentDecisionModelSettings::SITE_PLAN_DYNAMICS => 'Plan',
        AgentDecisionModelSettings::SITE_DIRECT_WIDGET => 'Direct widget',
        AgentDecisionModelSettings::SITE_TURN_START_LINE => 'Opening line',
        AgentDecisionModelSettings::SITE_TURN_CLOSING => 'Turn closing',
        AgentDecisionModelSettings::SITE_STALL_RECOVERY => 'Stall recovery',
        AgentDecisionModelSettings::SITE_OWNER_CONSENT => 'Owner consent',
        AgentDecisionModelSettings::SITE_OWNER_MESSAGE_INJECTION => 'Injection check',
        AgentDecisionModelSettings::SITE_TOOL_RESULT_INJECTION => 'Tool result check',
        AIConversationTurnEvent::KIND_EVICTION => 'Skill eviction',
        AIConversationTurnEvent::KIND_FORCED_RE_DRIVE => 'Forced tool call',
        AIConversationTurnEvent::KIND_DELEGATION_ADMISSION => 'Sub-agent admission',
        AIConversationTurnEvent::KIND_DONE_CRITERION_RECHECK => 'Done criteria re-check',
        AIConversationTurnEvent::KIND_PRELOAD_OUTCOME => 'Preload outcome',
        AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT => 'Echoed tool call',
    ];

    /** @var string[] The stored stamps of a rule that decided without the model */
    public const array RULE_STAMPS = ['anchor', 'platform', 'precondition'];

    /** @var string The start of the stamp of a decision the loop's own code took without asking the decision model (`code:firstStall`) */
    public const string CODE_STAMP_PREFIX = 'code:';

    /** @var string[] The key of each site's leading probability in its stored facts */
    public const array CONFIDENCE_KEYS = [
        AgentDecisionModelSettings::SITE_SKILL_PRELOAD => 'pickConfidence',
        AgentDecisionModelSettings::SITE_PLAN_DYNAMICS => 'needsWorkingPlanProbability',
        AgentDecisionModelSettings::SITE_TURN_START_LINE => 'workBeforeAnswerProbability',
        AgentDecisionModelSettings::SITE_TURN_CLOSING => 'announcesInsteadOfDeliversProbability',
        AgentDecisionModelSettings::SITE_STALL_RECOVERY => 'moveConfidence',
        AgentDecisionModelSettings::SITE_OWNER_CONSENT => 'ownerAgreedProbability',
        AgentDecisionModelSettings::SITE_OWNER_MESSAGE_INJECTION => 'attackProbability',
    ];

    /** @var string[] How a reply language was resolved, in words, by its stored source */
    public const array REPLY_LANGUAGE_SOURCE_WORDS = [
        'REQUEST' => 'asked for by the owner',
        'WRITTEN' => 'written by the owner',
        'ANCHOR' => 'kept from earlier',
        'DIRECTIVE' => 'a standing directive',
        'CONFIG' => 'configured',
    ];

    /** @var int Characters of each JSON text of a decision in the trace */
    public const int JSON_MAX_CHARS = 20000;

    /** @var int Probabilities of one decision at most */
    public const int MAX_PROBABILITIES = 12;

    /** @var int Characters of the result line at most */
    public const int RESULT_SUMMARY_MAX_CHARS = 200;

    /** @var int Names listed in a result line at most */
    public const int MAX_NAMES_IN_SUMMARY = 4;

    /** @var string The stable id of the site, or the kind of the recorded event that is no decision site */
    public string $site = '';

    /** @var string The site in short English words */
    public string $siteLabel = '';

    /** @var string|null What keeps two decisions of one site apart (a pass, a rerank, a retirement, the tool and target of a consent) */
    public ?string $subject = null;

    /** @var string Who decided: one of the ENGINE_* constants */
    public string $engine = self::ENGINE_RULE;

    /** @var string Who decided, in words */
    public string $engineLabel = '';

    /** @var string|null The stored stamp of the decision (`jev`, `shadow`, `fallback:…`, `anchor`, `platform`, `precondition`, `code:…`) */
    public ?string $decidedBy = null;

    /** @var string|null The mode of the site when it decided (`on`, `shadow`) */
    public ?string $mode = null;

    /** @var string One of the STATUS_* constants */
    public string $status = self::STATUS_DECIDED;

    /** @var bool Whether the loop acted on the decision */
    public bool $isApplied = false;

    /** @var string What came of the decision, in one short line */
    public string $resultSummary = '';

    /** @var string|null The decision model that was asked */
    public ?string $modelName = null;

    /** @var string|null The exact version that answered */
    public ?string $modelVersion = null;

    /** @var int|null How long the call took; the sites of one request share it */
    public ?int $durationMs = null;

    /** @var string|null The id of the request the decision shared with other sites */
    public ?string $requestId = null;

    /**
     * @var int|null How many decisions of the turn one request answered together, all with the same duration (the
     *     request's): set on each of them. Only the first of them carries the duration on its step
     *     ({@see AgentTraceStep::$durationMs}); null when the decision had a request of its own.
     */
    public ?int $sharedRequestDecisionCount = null;

    /** @var float|null The leading probability of the answer, 0–1 */
    public ?float $confidence = null;

    /** @var float[]|null The probabilities the site stored, by name, highest first */
    public ?array $probabilities = null;

    /** @var string|null Why the model did not decide */
    public ?string $fallbackReason = null;

    /** @var string|null Why the answer led to no action */
    public ?string $skipReason = null;

    /** @var bool Whether the decision log still holds the call ({@see $inputJson}, {@see $outputJson}) */
    public bool $hasStoredInput = false;

    /** @var string|null The state as sent, as JSON */
    public ?string $inputJson = null;

    /** @var bool|null Whether {@see $inputJson} was cut */
    public ?bool $isInputCut = null;

    /** @var string|null The questions as sent, as JSON */
    public ?string $questionsJson = null;

    /** @var bool|null Whether {@see $questionsJson} was cut */
    public ?bool $isQuestionsCut = null;

    /** @var string|null The raw answers of the model, as JSON */
    public ?string $outputJson = null;

    /** @var bool|null Whether {@see $outputJson} was cut */
    public ?bool $isOutputCut = null;

    /** @var string|null The consequence the site resolved, as JSON */
    public ?string $outcomeJson = null;

    /** @var bool|null Whether {@see $outcomeJson} was cut */
    public ?bool $isOutcomeCut = null;

    /**
     * The decision of a turn event, with the record of its call when the decision log still holds it.
     *
     * @param AIConversationTurnEvent $turnEvent a decision or another recorded event of a turn
     * @param AgentDecisionRecord|null $decisionRecord the record of the same call
     * @param AIConversationTurnEvent|null $requestEvent the event of the request the site was asked in
     * @return static
     */
    public static function fromTurnEvent(AIConversationTurnEvent $turnEvent, ?AgentDecisionRecord $decisionRecord = null, ?AIConversationTurnEvent $requestEvent = null): static
    {
        $eventKind = (string)($turnEvent->kind ?? '');
        $payload = $turnEvent->getPayloadArray();
        $recordOutcome = is_array($decisionRecord?->outcome) ? $decisionRecord->outcome : [];
        $requestPayload = $requestEvent?->getPayloadArray() ?? [];
        $site = (string)($turnEvent->site ?? '');
        $isDecisionSite = $eventKind === AIConversationTurnEvent::KIND_DECISION && $site !== '';

        $agentTraceDecision = new static();
        $agentTraceDecision->site = $isDecisionSite ? $site : $eventKind;
        $agentTraceDecision->subject = ($turnEvent->subject ?? '') !== '' ? RequestSnapshot::shortenSecretsInText((string)$turnEvent->subject) : null;
        $agentTraceDecision->decidedBy = self::readString($payload, 'decidedBy') ?? $decisionRecord?->decidedBy;
        $agentTraceDecision->durationMs = $turnEvent->elapsedMs ?? $decisionRecord?->elapsedMs;
        $agentTraceDecision->requestId = self::resolveRequestId($turnEvent, $requestEvent);
        $agentTraceDecision->modelVersion = self::readString($payload, 'modelVersion') ?? $decisionRecord?->modelVersion ?? self::readString($requestPayload, 'modelVersion');
        $isApplied = array_key_exists('applied', $payload)
            ? (bool)$payload['applied']
            : ($decisionRecord !== null ? $decisionRecord->applied : !$isDecisionSite);
        $agentTraceDecision->fillFromFacts(
            $eventKind,
            $payload + $recordOutcome,
            $isApplied,
            self::readString($payload, 'transportFailureReason') ?? $decisionRecord?->failureReason
        );
        $agentTraceDecision->fillJsonTexts($decisionRecord, $payload !== [] ? $payload : $recordOutcome);
        return $agentTraceDecision;
    }

    /**
     * The decision of a record of the decision log that no turn event tells (a site that writes none).
     *
     * @param AgentDecisionRecord $decisionRecord
     * @param AIConversationTurnEvent|null $requestEvent the event of the request the site was asked in
     * @return static
     */
    public static function fromDecisionRecord(AgentDecisionRecord $decisionRecord, ?AIConversationTurnEvent $requestEvent = null): static
    {
        $recordOutcome = is_array($decisionRecord->outcome) ? $decisionRecord->outcome : [];
        $agentTraceDecision = new static();
        $agentTraceDecision->site = (string)($decisionRecord->site ?? '');
        $agentTraceDecision->subject = self::readString($recordOutcome, 'subject');
        $agentTraceDecision->decidedBy = $decisionRecord->decidedBy;
        $agentTraceDecision->durationMs = $decisionRecord->elapsedMs;
        $agentTraceDecision->modelVersion = $decisionRecord->modelVersion ?? self::readString($requestEvent?->getPayloadArray() ?? [], 'modelVersion');
        $agentTraceDecision->requestId = self::resolveRequestId(null, $requestEvent);
        $agentTraceDecision->fillFromFacts(AIConversationTurnEvent::KIND_DECISION, $recordOutcome, $decisionRecord->applied, $decisionRecord->failureReason);
        $agentTraceDecision->fillJsonTexts($decisionRecord, $recordOutcome);
        return $agentTraceDecision;
    }

    /**
     * The id of the request a decision was asked in: the id its own event names, else the id of the request event,
     * else the id of the batch either of them stored.
     *
     * @param AIConversationTurnEvent|null $decisionEvent
     * @param AIConversationTurnEvent|null $requestEvent
     * @return string|null
     */
    public static function resolveRequestId(?AIConversationTurnEvent $decisionEvent, ?AIConversationTurnEvent $requestEvent): ?string
    {
        foreach ([$decisionEvent, $requestEvent] as $turnEvent) {
            if ($turnEvent !== null && ($turnEvent->requestId ?? '') !== '') {
                return (string)$turnEvent->requestId;
            }
        }
        foreach ([$decisionEvent, $requestEvent] as $turnEvent) {
            $batchId = $turnEvent !== null ? self::readString($turnEvent->getPayloadArray(), 'batchId') : null;
            if ($batchId !== null) {
                return $batchId;
            }
        }
        return null;
    }

    /**
     * A site (or the kind of a recorded event) in short English words: its label, else its id in words.
     *
     * @param string $site
     * @return string
     */
    public static function describeSite(string $site): string
    {
        if (isset(self::SITE_LABELS[$site])) {
            return self::SITE_LABELS[$site];
        }
        if ($site === '') {
            return 'Decision';
        }
        $words = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', (string)preg_replace('/(?<!^)(?<![A-Z_ ])[A-Z]/', ' $0', str_replace(['_', '.'], ' ', $site)))));
        return mb_strtoupper(mb_substr($words, 0, 1)) . mb_substr($words, 1);
    }

    /**
     * The status of a decision from its stored stamp. Pure.
     *
     * @param string|null $decidedBy the stored stamp
     * @param bool $isApplied whether the loop acted on it
     * @param string|null $mode the mode of the site when it decided
     * @return string one of the STATUS_* constants
     */
    public static function resolveStatus(?string $decidedBy, bool $isApplied, ?string $mode): string
    {
        if (str_starts_with((string)$decidedBy, AgentDecision::FALLBACK_PREFIX)) {
            return self::STATUS_FALLBACK;
        }
        if ($isApplied) {
            return self::STATUS_APPLIED;
        }
        if ($decidedBy === AgentDecision::DECIDED_BY_SHADOW || $mode === AgentDecisionModelSettings::MODE_SHADOW) {
            return self::STATUS_SHADOW;
        }
        if (in_array($decidedBy, self::RULE_STAMPS, true)) {
            return self::STATUS_SKIPPED;
        }
        return self::STATUS_DECIDED;
    }

    /**
     * Who decided, from the stored stamp. Pure.
     *
     * @param string|null $decidedBy the stored stamp
     * @return string one of the ENGINE_* constants
     */
    public static function resolveEngine(?string $decidedBy): string
    {
        if ($decidedBy === AgentDecision::DECIDED_BY_DECISION_MODEL || $decidedBy === AgentDecision::DECIDED_BY_SHADOW) {
            return self::ENGINE_DECISION_MODEL;
        }
        if (str_starts_with((string)$decidedBy, AgentDecision::FALLBACK_PREFIX)) {
            return self::ENGINE_DEFAULT;
        }
        return self::ENGINE_RULE;
    }

    /**
     * The rule that decided, in words: `Rule · precondition`, `Rule · first stall`, else `Rule`. Pure.
     *
     * @param string|null $decidedBy the stored stamp
     * @return string
     */
    public static function describeRule(?string $decidedBy): string
    {
        if (in_array($decidedBy, self::RULE_STAMPS, true)) {
            return 'Rule · ' . $decidedBy;
        }
        if (str_starts_with((string)$decidedBy, self::CODE_STAMP_PREFIX)) {
            return 'Rule · ' . mb_strtolower(self::describeSite(mb_substr((string)$decidedBy, mb_strlen(self::CODE_STAMP_PREFIX))));
        }
        return 'Rule';
    }

    /** @return string The line of the step for people: the site in words and the status in words */
    public function buildLine(): string
    {
        return $this->siteLabel . ' · ' . (self::STATUS_WORDS[$this->status] ?? mb_strtolower($this->status));
    }

    /**
     * Fills what is derived from the stored facts of the decision: the label, the engine, the status, the result line,
     * the probabilities and the reasons.
     *
     * @param string $eventKind the kind of the turn event behind the decision
     * @param array $facts the payload of the event over the outcome of the record
     * @param bool $isApplied
     * @param string|null $failureText the transport's own text of a call without an answer
     * @return void
     */
    protected function fillFromFacts(string $eventKind, array $facts, bool $isApplied, ?string $failureText): void
    {
        $this->siteLabel = self::describeSite($this->site);
        $this->mode = self::readString($facts, 'mode');
        $this->isApplied = $isApplied;
        $this->engine = self::resolveEngine($this->decidedBy);
        $this->engineLabel = match ($this->engine) {
            self::ENGINE_DECISION_MODEL => 'Decision model',
            self::ENGINE_DEFAULT => 'Default (no answer)',
            default => self::describeRule($this->decidedBy),
        };
        $this->modelName = $this->engine === self::ENGINE_RULE ? null : AIModel::MODEL_TYPESAFE_JEV_1_13;
        if ($this->engine === self::ENGINE_RULE) {
            $this->modelVersion = null;
        }
        $this->status = $eventKind === AIConversationTurnEvent::KIND_DECISION
            ? self::resolveStatus($this->decidedBy, $isApplied, $this->mode)
            : self::STATUS_APPLIED;
        $this->skipReason = self::readString($facts, 'skipReason');
        if ($this->status === self::STATUS_FALLBACK) {
            $fallbackReason = mb_substr((string)$this->decidedBy, mb_strlen(AgentDecision::FALLBACK_PREFIX));
            $failureText ??= self::readString($facts, 'fallbackReason') ?? self::readString($facts, 'failure');
            if ($failureText !== null && $failureText !== '' && $failureText !== $fallbackReason) {
                $fallbackReason .= ' — ' . RequestSnapshot::shortenSecretsInText($failureText);
            }
            $this->fallbackReason = mb_substr($fallbackReason, 0, self::RESULT_SUMMARY_MAX_CHARS);
        }
        $this->probabilities = self::collectProbabilities($facts);
        $this->confidence = $this->resolveConfidence($facts);
        $resultSummary = RequestSnapshot::shortenSecretsInText($this->buildResultSummary($eventKind, $facts));
        $this->resultSummary = mb_strlen($resultSummary) > self::RESULT_SUMMARY_MAX_CHARS
            ? mb_substr($resultSummary, 0, self::RESULT_SUMMARY_MAX_CHARS - 1) . '…'
            : $resultSummary;
    }

    /**
     * Fills the JSON texts: what was sent and answered from the record of the call, the consequence from the facts.
     *
     * @param AgentDecisionRecord|null $decisionRecord
     * @param array $outcome the consequence the site resolved
     * @return void
     */
    protected function fillJsonTexts(?AgentDecisionRecord $decisionRecord, array $outcome): void
    {
        $cappedOutcome = self::encodeCapped($outcome);
        $this->outcomeJson = $cappedOutcome->json;
        $this->isOutcomeCut = $cappedOutcome->isCut;
        if ($decisionRecord === null) {
            return;
        }
        $this->hasStoredInput = $decisionRecord->state !== null || $decisionRecord->answers !== null;
        $cappedInput = self::encodeCapped($decisionRecord->state);
        $this->inputJson = $cappedInput->json;
        $this->isInputCut = $cappedInput->isCut;
        $cappedQuestions = self::encodeCapped($decisionRecord->questions);
        $this->questionsJson = $cappedQuestions->json;
        $this->isQuestionsCut = $cappedQuestions->isCut;
        $cappedOutput = self::encodeCapped($decisionRecord->answers);
        $this->outputJson = $cappedOutput->json;
        $this->isOutputCut = $cappedOutput->isCut;
    }

    /**
     * A stored value as JSON, credentials shortened, cut at {@see self::JSON_MAX_CHARS}.
     *
     * @param mixed $value
     * @return AgentTraceCappedJson the text and whether it was cut; nulls for no value
     */
    public static function encodeCapped(mixed $value): AgentTraceCappedJson
    {
        if ($value === null || $value === []) {
            return AgentTraceCappedJson::of(null, null);
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if (!is_string($json) || $json === '') {
            return AgentTraceCappedJson::of(null, null);
        }
        $json = RequestSnapshot::shortenSecretsInText($json);
        $isCut = mb_strlen($json) > self::JSON_MAX_CHARS;
        return AgentTraceCappedJson::of($isCut ? mb_substr($json, 0, self::JSON_MAX_CHARS) : $json, $isCut);
    }

    /**
     * The probabilities of the stored facts, by name, highest first: the stored distribution, else every fact whose
     * name ends in `Probability` (a threshold is none).
     *
     * @param array $facts
     * @return float[]|null
     */
    public static function collectProbabilities(array $facts): ?array
    {
        $probabilities = [];
        if (is_array($facts['probabilities'] ?? null)) {
            foreach ($facts['probabilities'] as $name => $probability) {
                if (is_string($name) && is_numeric($probability)) {
                    $probabilities[$name] = round((float)$probability, 4);
                }
            }
        }
        foreach ($facts as $name => $probability) {
            if (!is_string($name) || !is_numeric($probability) || !str_ends_with($name, 'Probability') || str_starts_with($name, 'minimum') || str_starts_with($name, 'maximum')) {
                continue;
            }
            $probabilities[mb_substr($name, 0, -mb_strlen('Probability'))] = round((float)$probability, 4);
        }
        if ($probabilities === []) {
            return null;
        }
        arsort($probabilities);
        return array_slice($probabilities, 0, self::MAX_PROBABILITIES, true);
    }

    /**
     * The leading probability of the answer: the site's own key, else the pick's probability, else the highest one of
     * a site that stored several raises.
     *
     * @param array $facts
     * @return float|null
     */
    protected function resolveConfidence(array $facts): ?float
    {
        $confidenceKey = self::CONFIDENCE_KEYS[$this->site] ?? null;
        if ($confidenceKey !== null && is_numeric($facts[$confidenceKey] ?? null)) {
            return round((float)$facts[$confidenceKey], 4);
        }
        foreach (['confidence', 'probability'] as $genericKey) {
            if (is_numeric($facts[$genericKey] ?? null)) {
                return round((float)$facts[$genericKey], 4);
            }
        }
        if ($this->probabilities === null) {
            return null;
        }
        foreach (['pickedToken', 'pickedWidgetType', 'pick', 'move'] as $pickKey) {
            $pick = self::readString($facts, $pickKey);
            if ($pick !== null && isset($this->probabilities[$pick])) {
                return $this->probabilities[$pick];
            }
        }
        if ($this->site === AgentDecisionModelSettings::SITE_REASONING_EFFORT) {
            return max($this->probabilities);
        }
        return null;
    }

    /**
     * What came of the decision, in one short line a person understands.
     *
     * @param string $eventKind
     * @param array $facts
     * @return string
     */
    protected function buildResultSummary(string $eventKind, array $facts): string
    {
        if ($eventKind !== AIConversationTurnEvent::KIND_DECISION) {
            return $this->buildResultSummaryOfRecordedEvent($eventKind, $facts);
        }
        if ($this->status === self::STATUS_FALLBACK && !in_array($this->site, [AgentDecisionModelSettings::SITE_REASONING_EFFORT, AgentDecisionModelSettings::SITE_REPLY_LANGUAGE], true)) {
            return 'no answer (' . mb_substr((string)$this->decidedBy, mb_strlen(AgentDecision::FALLBACK_PREFIX)) . ')';
        }
        return match ($this->site) {
            AgentDecisionModelSettings::SITE_REPLY_LANGUAGE => $this->buildReplyLanguageSummary($facts),
            AgentDecisionModelSettings::SITE_SKILL_PRELOAD => $this->buildSkillPreloadSummary($facts),
            AgentDecisionModelSettings::SITE_PLAN_ITEM => $this->buildPlanItemSummary($facts),
            AgentDecisionModelSettings::SITE_REASONING_EFFORT => $this->buildReasoningEffortSummary($facts),
            AgentDecisionModelSettings::SITE_PLAN_DYNAMICS => $this->buildPlanDynamicsSummary($facts),
            AgentDecisionModelSettings::SITE_DIRECT_WIDGET => $this->buildDirectWidgetSummary($facts),
            AgentDecisionModelSettings::SITE_TURN_START_LINE => $this->buildTurnStartLineSummary($facts),
            AgentDecisionModelSettings::SITE_TURN_CLOSING => $this->buildTurnClosingSummary($facts),
            AgentDecisionModelSettings::SITE_STALL_RECOVERY => $this->buildStallRecoverySummary($facts),
            AgentDecisionModelSettings::SITE_OWNER_CONSENT => $this->buildOwnerConsentSummary($facts),
            AgentDecisionModelSettings::SITE_OWNER_MESSAGE_INJECTION => $this->buildOwnerMessageInjectionSummary($facts),
            default => $this->buildGenericSummary($facts),
        };
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildReplyLanguageSummary(array $facts): string
    {
        $languageCode = self::readString($facts, 'languageCode');
        if ($languageCode === null) {
            return $this->buildGenericSummary($facts);
        }
        $source = self::readString($facts, 'source');
        $resolved = $languageCode . ($source !== null ? ' (' . (self::REPLY_LANGUAGE_SOURCE_WORDS[$source] ?? mb_strtolower($source)) . ')' : '');
        $configuredLanguageCode = self::readString($facts, 'configuredLanguageCode');
        if (!$this->isApplied && $configuredLanguageCode !== null) {
            return 'kept ' . $configuredLanguageCode . ' · resolved ' . $resolved;
        }
        return $resolved;
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildSkillPreloadSummary(array $facts): string
    {
        $pick = self::readString($facts, 'pickedSkillName') ?? self::readString($facts, 'pick');
        $admittedSkillNames = self::readNames($facts, 'admittedSkillNames');
        $pass = is_numeric($facts['pass'] ?? null) ? (int)$facts['pass'] : 1;
        $unlockedByRootSkillName = self::readString($facts, 'unlockedByRootSkillName');
        $passText = $pass > 1 ? ' · pass ' . $pass . ($unlockedByRootSkillName !== null ? ' under ' . $unlockedByRootSkillName : '') : '';
        $skipText = $this->skipReason !== null ? ' (' . $this->skipReason . ')' : '';
        if ($this->isApplied) {
            return 'preloaded ' . ($admittedSkillNames !== [] ? self::joinNames($admittedSkillNames) : ($pick ?? '?')) . $passText;
        }
        if (($facts['wouldPreload'] ?? false) === true) {
            return (($facts['wouldApply'] ?? false) === true ? 'would preload ' . ($pick ?? '?') : 'pick ' . ($pick ?? '?') . ' not admitted' . $skipText) . $passText;
        }
        return 'no preload' . $skipText . $passText;
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildPlanItemSummary(array $facts): string
    {
        $admittedSkillNames = self::readNames($facts, 'admitted');
        $candidateSkillNames = self::readNames($facts, 'candidates');
        if ($admittedSkillNames !== []) {
            return ($this->isApplied ? 'preloaded ' : 'would preload ') . self::joinNames($admittedSkillNames) . ' for the next plan item';
        }
        if (is_array($facts['rejected'] ?? null) && $facts['rejected'] !== []) {
            $rejections = [];
            foreach ($facts['rejected'] as $skillName => $reason) {
                $rejections[] = (is_string($skillName) ? $skillName : '?') . (is_scalar($reason) ? ' (' . $reason . ')' : '');
            }
            return 'not admitted: ' . self::joinNames($rejections);
        }
        return $candidateSkillNames !== [] ? 'nothing loaded of ' . self::joinNames($candidateSkillNames) : 'nothing to load';
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildReasoningEffortSummary(array $facts): string
    {
        $floorEffort = self::readString($facts, 'floorEffort') ?? self::readString($facts, 'configuredEffort');
        $effectiveEffort = self::readString($facts, 'effectiveEffort') ?? self::readString($facts, 'resolvedEffort') ?? $floorEffort;
        if ($effectiveEffort === null) {
            return $this->buildGenericSummary($facts);
        }
        $effortText = $floorEffort !== null && $floorEffort !== $effectiveEffort ? 'effort ' . $floorEffort . ' → ' . $effectiveEffort : 'effort ' . $effectiveEffort;
        if ($this->status === self::STATUS_FALLBACK) {
            return $effortText . ' (kept, no answer)';
        }
        if ($this->engine === self::ENGINE_RULE) {
            $preconditionReason = self::readString($facts, 'preconditionReason');
            return $effortText . ' (not asked' . ($preconditionReason !== null && $preconditionReason !== 'none' ? ': ' . $preconditionReason : '') . ')';
        }
        return $effortText . ($this->status === self::STATUS_SHADOW ? ' (not applied)' : '');
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildPlanDynamicsSummary(array $facts): string
    {
        $itemCount = is_numeric($facts['itemCount'] ?? null) ? ' with ' . (int)$facts['itemCount'] . ' items' : '';
        if (($facts['retiredFinishedPlan'] ?? false) === true) {
            return 'finished plan' . $itemCount . ' retired';
        }
        if (($facts['wouldRetireFinishedPlan'] ?? false) === true) {
            return 'would retire the finished plan' . $itemCount;
        }
        if (($facts['reopenedFinishedPlan'] ?? false) === true) {
            return 'finished plan' . $itemCount . ' reopened';
        }
        $probabilityText = self::formatProbability($facts['needsWorkingPlanProbability'] ?? null);
        $band = self::readString($facts, 'band');
        $bandText = match ($band) {
            'required' => 'plan first',
            'direct' => 'no plan needed',
            'middle' => 'plan optional',
            default => null,
        };
        if ($bandText === null) {
            return $this->buildGenericSummary($facts);
        }
        return $bandText . ($probabilityText !== '' ? ' · P ' . $probabilityText : '') . ($this->status === self::STATUS_SHADOW ? ' (not told to the model)' : '');
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildDirectWidgetSummary(array $facts): string
    {
        $decidedWidgetType = self::readString($facts, 'decidedWidgetType');
        if ($decidedWidgetType !== null) {
            return 'widget ' . $decidedWidgetType . ' announced';
        }
        $pick = self::readString($facts, 'pick') ?? self::readString($facts, 'pickedWidgetType');
        if ($pick !== null && $pick !== 'none') {
            return 'widget ' . $pick . ' not announced' . ($this->skipReason !== null ? ' (' . $this->skipReason . ')' : '');
        }
        return 'no widget' . ($this->skipReason !== null ? ' (' . $this->skipReason . ')' : '');
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildTurnStartLineSummary(array $facts): string
    {
        $probabilityText = self::formatProbability($facts['workBeforeAnswerProbability'] ?? null);
        $probabilitySuffix = $probabilityText !== '' ? ' · P ' . $probabilityText : '';
        if ($this->isApplied) {
            return 'opening line shown' . $probabilitySuffix;
        }
        if (($facts['wouldAnnounce'] ?? false) === true) {
            return 'would show an opening line' . $probabilitySuffix . ($this->skipReason !== null ? ' (' . $this->skipReason . ')' : '');
        }
        return 'no opening line' . $probabilitySuffix . ($this->skipReason !== null ? ' (' . $this->skipReason . ')' : '');
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildTurnClosingSummary(array $facts): string
    {
        $probabilityText = self::formatProbability($facts['announcesInsteadOfDeliversProbability'] ?? null);
        $probabilitySuffix = $probabilityText !== '' ? ' · P(announces) ' . $probabilityText : '';
        $wouldBounce = ($facts['wouldBounce'] ?? false) === true;
        if (($facts['bounced'] ?? false) === true || ($this->isApplied && $wouldBounce)) {
            return 'answer bounced' . $probabilitySuffix;
        }
        return ($wouldBounce ? 'would bounce the answer' : 'answer accepted') . $probabilitySuffix;
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildStallRecoverySummary(array $facts): string
    {
        $moveToApply = self::readString($facts, 'moveToApply');
        $move = self::readString($facts, 'move');
        $moveWords = str_replace('_', ' ', (string)($moveToApply ?? $move));
        if ($this->isApplied && $moveToApply !== null) {
            return 'applied: ' . $moveWords;
        }
        if ($moveToApply !== null) {
            return 'would apply: ' . $moveWords;
        }
        if ($move !== null && str_starts_with((string)$this->decidedBy, self::CODE_STAMP_PREFIX)) {
            return $moveWords . ' (by rule, not asked)';
        }
        return $move !== null ? 'chose ' . $moveWords . ' (not applied)' : 'no move';
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildOwnerConsentSummary(array $facts): string
    {
        $probabilityText = self::formatProbability($facts['ownerAgreedProbability'] ?? null);
        $probabilitySuffix = $probabilityText !== '' ? ' · P ' . $probabilityText : '';
        if (($facts['consented'] ?? false) === true) {
            return 'consent given' . (is_numeric($facts['coveringMandateId'] ?? null) ? ' by mandate #' . (int)$facts['coveringMandateId'] : $probabilitySuffix);
        }
        $failure = self::readString($facts, 'failure');
        return 'consent refused' . $probabilitySuffix . ($failure !== null ? ' (' . $failure . ')' : '');
    }

    /**
     * @param array $facts
     * @return string
     */
    protected function buildOwnerMessageInjectionSummary(array $facts): string
    {
        $probabilityText = self::formatProbability($facts['attackProbability'] ?? null);
        $probabilitySuffix = $probabilityText !== '' ? ' · P(attack) ' . $probabilityText : '';
        if (($facts['filteredForTheModel'] ?? false) === true) {
            return 'message filtered' . $probabilitySuffix;
        }
        return ((($facts['blocked'] ?? false) === true) ? 'would filter the message' : 'message passed') . $probabilitySuffix;
    }

    /**
     * The result line of a recorded event that is no decision site.
     *
     * @param string $eventKind
     * @param array $facts
     * @return string
     */
    protected function buildResultSummaryOfRecordedEvent(string $eventKind, array $facts): string
    {
        if ($eventKind === AIConversationTurnEvent::KIND_EVICTION) {
            $evictedBy = self::readString($facts, 'evictedBy') ?? self::readString($facts, 'reason');
            return 'evicted ' . ($this->subject ?? '?') . ($evictedBy !== null ? ' (' . $evictedBy . ')' : '');
        }
        if ($eventKind === AIConversationTurnEvent::KIND_FORCED_RE_DRIVE) {
            $toolCallCount = is_numeric($facts['toolCallCount'] ?? null) ? (int)$facts['toolCallCount'] : null;
            return ($facts['succeeded'] ?? false) === true
                ? 'forced a tool call' . ($toolCallCount !== null ? ' (' . $toolCallCount . ($toolCallCount === 1 ? ' call' : ' calls') . ')' : '')
                : 'forced call produced no tool call';
        }
        if ($eventKind === AIConversationTurnEvent::KIND_DELEGATION_ADMISSION) {
            $admittedCount = is_array($facts['admittedChildIds'] ?? null) ? count($facts['admittedChildIds']) : 0;
            $queuedCount = is_array($facts['queuedChildIds'] ?? null) ? count($facts['queuedChildIds']) : $admittedCount;
            $lockOutcome = self::readString($facts, 'lockOutcome');
            return 'admitted ' . $admittedCount . ' of ' . $queuedCount . ($queuedCount === 1 ? ' sub-agent' : ' sub-agents')
                . ($lockOutcome !== null && $lockOutcome !== 'obtained' ? ' (lock ' . $lockOutcome . ')' : '');
        }
        if ($eventKind === AIConversationTurnEvent::KIND_DONE_CRITERION_RECHECK) {
            $criteriaCount = is_array($facts['criteria'] ?? null) ? count($facts['criteria']) : 0;
            $resolvedLeafCount = is_numeric($facts['resolvedLeafCount'] ?? null) ? (int)$facts['resolvedLeafCount'] : 0;
            $completedToolName = self::readString($facts, 'completedToolName');
            return 're-checked ' . $criteriaCount . ($criteriaCount === 1 ? ' criterion' : ' criteria')
                . ($completedToolName !== null ? ' after ' . $completedToolName : ' at the turn start') . ', ' . $resolvedLeafCount . ' resolved';
        }
        if ($eventKind === AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT) {
            return $this->buildEchoedToolCallTextSummary($facts);
        }
        return $this->buildGenericSummary($facts);
    }

    /**
     * The result line of the tool calls a response wrote as text: each echo removed (with its characters) or kept
     * with a warning and its reason.
     *
     * @param array $facts
     * @return string
     */
    protected function buildEchoedToolCallTextSummary(array $facts): string
    {
        $echoLines = [];
        foreach (is_array($facts['echoes'] ?? null) ? $facts['echoes'] : [] as $echo) {
            if (!is_array($echo)) {
                continue;
            }
            $toolName = self::readString($echo, 'toolName') ?? '?';
            $outcome = self::readString($echo, 'outcome');
            $echoLines[] = match ($outcome) {
                AgentEchoedToolCall::OUTCOME_REMOVED => 'removed echo of ' . $toolName . ' (' . (is_numeric($echo['removedCharacterCount'] ?? null) ? (int)$echo['removedCharacterCount'] : 0) . ' characters)',
                AgentEchoedToolCall::OUTCOME_KEPT_ARGUMENTS_DIFFER => 'warning: kept echo of ' . $toolName . ' (arguments differ from its call)',
                default => 'warning: kept echo of ' . $toolName . ' (not called in the response)',
            };
        }
        if ($echoLines === []) {
            return $this->buildGenericSummary($facts);
        }
        return implode('; ', $echoLines) . ((($facts['textEmptied'] ?? false) === true) ? '; no text left' : '');
    }

    /**
     * The result line of a site the package does not know: the first stored fact that reads as a verdict, else the
     * status in words.
     *
     * @param array $facts
     * @return string
     */
    protected function buildGenericSummary(array $facts): string
    {
        foreach (['result', 'verdict', 'pick', 'choice', 'outcome', 'move'] as $verdictKey) {
            if (is_scalar($facts[$verdictKey] ?? null) && (string)$facts[$verdictKey] !== '') {
                return $verdictKey . ' ' . (is_bool($facts[$verdictKey]) ? ($facts[$verdictKey] ? 'yes' : 'no') : (string)$facts[$verdictKey]);
            }
        }
        if ($this->status === self::STATUS_FALLBACK) {
            return 'no answer (' . mb_substr((string)$this->decidedBy, mb_strlen(AgentDecision::FALLBACK_PREFIX)) . ')';
        }
        return self::STATUS_WORDS[$this->status] ?? mb_strtolower($this->status);
    }

    /**
     * @param array $facts
     * @param string $key
     * @return string|null the stored text of a key; null when it is missing, empty or no text
     */
    protected static function readString(array $facts, string $key): ?string
    {
        $value = $facts[$key] ?? null;
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $text = trim((string)$value);
        return $text !== '' ? $text : null;
    }

    /**
     * @param array $facts
     * @param string $key
     * @return string[] the stored names of a key
     */
    protected static function readNames(array $facts, string $key): array
    {
        $names = [];
        foreach (is_array($facts[$key] ?? null) ? $facts[$key] : [] as $name) {
            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }
        return $names;
    }

    /**
     * @param string[] $names
     * @return string the first names, and how many more there are
     */
    protected static function joinNames(array $names): string
    {
        $shownNames = array_slice($names, 0, self::MAX_NAMES_IN_SUMMARY);
        $moreCount = count($names) - count($shownNames);
        return implode(', ', $shownNames) . ($moreCount > 0 ? ' +' . $moreCount . ' more' : '');
    }

    /**
     * @param mixed $probability
     * @return string the probability with two decimals; empty when none is stored
     */
    protected static function formatProbability(mixed $probability): string
    {
        return is_numeric($probability) ? number_format((float)$probability, 2, '.', '') : '';
    }
}
