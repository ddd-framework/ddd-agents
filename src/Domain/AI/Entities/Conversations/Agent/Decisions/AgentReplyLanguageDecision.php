<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;

use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The reply-language decision of ONE owner turn: which language the assistant answers in, which
 * SOURCE won, and who decided — persisted as its own slice on the conversation's
 * {@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState} (ONE writer: the turn's decision step, via
 * {@see \DDD\Domain\AI\Services\Conversations\AIConversationsService::persistAgentWorkingStateSlice()}).
 *
 * The precedence is RECENCY: the youngest non-abstaining source wins, and the owner's
 * words in THIS turn are by definition the youngest — so what the owner asks for now, else writes now, beats the
 * conversation's earlier anchor, a standing directive and the configured default. Anchor and directive are ordered
 * against each other by their own instants. The chain is resolved HERE, in PHP ({@see resolveByRecency()}), from the typed
 * facts a decision model returns — never inside a model question.
 *
 * A stamp with {@see $decidedBy} = {@see DECIDED_BY_DECISION_MODEL} or {@see DECIDED_BY_ANCHOR} is APPLIED by the context build;
 * every other value is a record only (shadow mode, or a fallback that names why the model did not decide and no
 * anchor carried), and the context keeps today's configured language.
 *
 * @phpstan-consistent-constructor
 */
class AgentReplyLanguageDecision extends AgentDecision
{
    public const string SOURCE_REQUEST = 'REQUEST';
    public const string SOURCE_WRITTEN = 'WRITTEN';
    public const string SOURCE_ANCHOR = 'ANCHOR';
    public const string SOURCE_DIRECTIVE = 'DIRECTIVE';
    public const string SOURCE_CONFIG = 'CONFIG';

    /**
     * The model did not answer this turn (timeout, breaker, unparsable) but the chain resolved to the conversation's
     * own ANCHOR — an earlier APPLIED decision. That needs no model call, so in mode `on` it is applied: a provider
     * hiccup must not flip an owner who was answered in Romanian back to the configured language.
     */
    public const string DECIDED_BY_ANCHOR = 'anchor';
    /**
     * A USER-ABSENT run (a scheduled run, an admin task, a run the application starts itself): there is no owner message
     * to measure — the seed is platform-composed text (the schedule's mission, a delivery contract, the previous
     * run's result), and measuring it answered 131 of 259 scheduled runs in English for non-English customers.
     * The platform stamps the space's configured language itself; the model is never asked.
     * Applied like a model decision, so the context build names it in the reply-language cue.
     */
    public const string DECIDED_BY_PLATFORM = 'platform';

    /** The answer-space tokens a decision model uses to abstain — never a language. */
    public const string ANSWER_NONE = 'none';
    public const string ANSWER_UNDECIDABLE = 'undecidable';
    public const string ANSWER_OTHER = 'other';
    public const string ANSWER_CONFLICTING = 'conflicting';

    /** Below this confidence a typed answer counts as an abstention (to be fitted per question type). */
    public const float MINIMUM_CONFIDENCE = 0.9;

    /**
     * The fewest words of running text (written in lower case, see {@see writtenEvidenceIsUndetermined()}) an owner
     * message needs before its written language may decide. One word ("danke", "thanks", "Hola") is no running text.
     */
    public const int MINIMUM_RUNNING_WORDS = 2;

    /**
     * The owner's words the language question reads: the first and the last words of the newest owner message, after
     * the tokens without language evidence are removed ({@see buildOwnerWordsSampleForLanguageQuestion()}). The start
     * of a message is often its most typical part, the end holds a late switch or a request.
     */
    public const int LANGUAGE_SAMPLE_WORDS_AT_START = 30;

    /** The last words of the newest owner message in the sample, see {@see LANGUAGE_SAMPLE_WORDS_AT_START} */
    public const int LANGUAGE_SAMPLE_WORDS_AT_END = 30;

    /** The most characters of the sample, both parts together (each part keeps at most half) */
    public const int LANGUAGE_SAMPLE_MAX_CHARACTERS = 600;

    /** Placed between the start and the end of a sampled message */
    public const string LANGUAGE_SAMPLE_GAP = ' … ';

    /**
     * Step 1 of {@see writtenEvidenceIsUndetermined()}: the tokens removed before a word may carry a language — code
     * (fenced, inline, identifiers such as `snake_case`, `Foo::bar`, `$a->b`, `call()`), URLs (also a bare lower-case
     * host such as `example.lu`), e-mail addresses, file paths, @mentions and #tags. A country domain reads as
     * evidence of that country's language, so the language question never sees these either. Words stay: a bare host
     * ends in two or three letters or a common longer ending (`info`, `shop`, …), so a missing space after a full stop
     * (`gut.danke`) is no host; inline code never opens right after a letter (`geht`s`) and never spans a line.
     */
    public const array TOKENS_WITHOUT_LANGUAGE_EVIDENCE_PATTERNS = [
        '/```.*?```/su',
        '/(?<!\p{L})`[^`\n]*`/u',
        '~(?:https?://|www\.)\S+~iu',
        '/\S+@\S+\.\S+/u',
        '/(?<!\S)[@#]\S+/u',
        '~(?<!\S)(?:[a-z0-9-]+\.)+(?:[a-z]{2,3}|info|shop|online|store|site|cloud|tech|email)(?:[/:?#]\S*)?(?=[.,;:!?)\]"\']*(?:\s|$))~u',
        '#(?<!\S)(?:~|\.{1,2})?/\S+#u',
        '~(?<!\S)[A-Za-z]:\\\\\S*~u',
        '~(?<!\S)\S*(?:/\S*/|\\\\)\S*~u',
        '/(?<!\S)\S*(?:::|->|=>|\(\))\S*/u',
        '/(?<!\S)\S*[\p{L}\p{N}]_[\p{L}\p{N}]\S*/u',
    ];

    /**
     * Tokens that greet, acknowledge, laugh or fill and are used alike across the languages a platform carries: they
     * never count as running text ("hey", "ok", "thx", "lol"). Lower case, compared after a run of three or more equal
     * letters is collapsed to one ("heyyy" → "hey", "okkk" → "ok"). Words of one language ("danke", "thanks", "ja",
     * "yes") are NOT listed: alone they stay below {@see MINIMUM_RUNNING_WORDS}, in a phrase ("danke dir", "thanks a
     * lot") they carry the language.
     */
    public const array LANGUAGE_NEUTRAL_TOKENS = [
        'hey', 'hei', 'hi', 'hii', 'hello', 'hallo', 'helo', 'hola', 'ciao', 'salut', 'servus', 'moin', 'moinsen', 'yo',
        'ahoi', 'huhu', 'ok', 'okay', 'okey', 'oki', 'okidoki', 'k', 'kk', 'thx', 'thnx', 'ty', 'cool', 'super', 'top', 'nice',
        'wow', 'yay', 'lol', 'lmao', 'rofl', 'xd', 'omg', 'hm', 'ah', 'oh', 'uh', 'äh', 'ähm', 'öh', 'eh', 'pls', 'plz',
    ];

    /** @var string|null The language the reply must be written in (lowercase ISO code). */
    public ?string $languageCode = null;

    /** @var string|null Which SOURCE_* the chain applied. */
    public ?string $source = null;

    public ?string $requestedLanguageCode = null;
    public ?float $requestedConfidence = null;
    public ?string $writtenLanguageCode = null;
    public ?float $writtenConfidence = null;
    /** @var array<string, float> The validated distribution of the written answer (answer => probability); empty when none was usable */
    public array $writtenProbabilities = [];
    public ?string $directiveLanguageCode = null;
    public ?float $directiveConfidence = null;

    /** @var string|null The previous turn's decided language (the sticky anchor this chain saw). */
    public ?string $anchorLanguageCode = null;
    public ?string $anchorDecidedAt = null;

    /** @var string|null `validFrom` of the newest current DIRECTIVE memory in scope — the directive's instant. */
    public ?string $directiveValidFrom = null;

    /** @var string|null What {@see \DDD\Domain\AI\Entities\Conversations\AIConversation::resolveUserLanguageCode()} said — the fallback. */
    public ?string $configuredLanguageCode = null;

    /** True when the context build must NAME this decision's language instead of the configured default. */
    public function isApplied(): bool
    {
        return in_array($this->decidedBy, [self::DECIDED_BY_DECISION_MODEL, self::DECIDED_BY_ANCHOR, self::DECIDED_BY_PLATFORM], true)
            && $this->languageCode !== null && $this->languageCode !== '';
    }

    /**
     * The stamp of a USER-ABSENT run ({@see DECIDED_BY_PLATFORM}): the configured language, source CONFIG, applied —
     * pure, no model. `$ownerMessageIndex` is the index of the run's seed message (the per-turn key every reader
     * compares against the newest user message).
     */
    public static function forUserAbsentRun(int $ownerMessageIndex, string $configuredLanguageCode, DateTime $decidedAt): static
    {
        $decision = new static();
        $decision->ownerMessageIndex = $ownerMessageIndex;
        $decision->decidedAt = $decidedAt->format('Y-m-d H:i:s');
        $decision->configuredLanguageCode = $configuredLanguageCode;
        $decision->languageCode = $configuredLanguageCode;
        $decision->source = self::SOURCE_CONFIG;
        $decision->decidedBy = self::DECIDED_BY_PLATFORM;
        return $decision;
    }

    /**
     * Whether an applied decision of an EARLIER owner turn carries over a newer owner row without words (an attachment
     * alone, an empty text): such a row measures no language and starts no decision, so the conversation keeps its
     * language instead of falling back to the configured one. False for a row with words (its own decision runs) and
     * for a row that is not newer than the stamp.
     */
    public static function carriesOverOwnerRowWithoutWords(self $replyLanguageDecision, AIConversationMessage $newestOwnerMessage): bool
    {
        return $replyLanguageDecision->isApplied()
            && $replyLanguageDecision->ownerMessageIndex !== null
            && isset($newestOwnerMessage->indexInConversation)
            && $replyLanguageDecision->ownerMessageIndex < $newestOwnerMessage->indexInConversation
            && !$newestOwnerMessage->carriesWords();
    }

    /** True when the language was measured from the owner's own words in the current turn (request or written). */
    public function isMeasuredFromOwnerWords(): bool
    {
        return in_array($this->source, [self::SOURCE_REQUEST, self::SOURCE_WRITTEN], true);
    }

    /**
     * The language of a standing directive this decision OVERRULED: the directive named a real language (not an
     * abstention, at or above the confidence floor) and a younger source of the chain (request, written, anchor)
     * decided another one. Null when no directive stood, when the directive itself won, or when it named the decided
     * language. The directive's text still stands in the prompt ("always follow them"), so the cue must name it as
     * overruled, or status updates follow the directive while the answer follows the cue.
     */
    public function findOverruledDirectiveLanguageCode(): ?string
    {
        $directiveLanguageCode = trim((string)($this->directiveLanguageCode ?? ''));
        if ($this->source === self::SOURCE_DIRECTIVE
            || $directiveLanguageCode === ''
            || $directiveLanguageCode === $this->languageCode
            || in_array($directiveLanguageCode, [self::ANSWER_NONE, self::ANSWER_UNDECIDABLE, self::ANSWER_OTHER, self::ANSWER_CONFLICTING], true)
            || (float)($this->directiveConfidence ?? 0.0) < self::MINIMUM_CONFIDENCE
        ) {
            return null;
        }
        return $directiveLanguageCode;
    }

    /**
     * The RECENCY chain, pure. Returns the language code and the source that decided it.
     *
     * 1. A request in this turn (a real code, confidence ≥ the minimum) — youngest, and it outranks the written
     *    language of the same turn ("Antworte bitte auf Rumänisch" written in German → ro).
     * 2. The written language of this turn (a real code, confidence ≥ the minimum) — also now. Below the minimum it
     *    still decides when `$agentReplyLanguageSettings` is given and it is a clear leader of `$writtenProbabilities`
     *    ({@see isClearWrittenLeaderByMargin()}); the request, the directive and the anchor keep the plain minimum.
     * 3. The younger of the conversation's anchor and the standing directive, by their instants; a source without
     *    an instant ranks oldest of the two; a directive that abstained (`none` / `conflicting` / low confidence)
     *    is skipped.
     * 4. The configured language.
     *
     * `none` / `undecidable` / `other` / `conflicting` are abstentions, never languages: `other` (a requested
     * language the app does not carry) is deliberately NOT applied until a product decision rules on it.
     *
     * `$writtenEvidenceUndetermined`: the owner's words of this turn carry no language — too
     * short, only a greeting with a name, an emoji, a URL ({@see writtenEvidenceIsUndetermined()}), or the decision model
     * answered `undecidable`. Then the written answer abstains AND the anchor (the language of the previous turn) does
     * not count: an undetermined turn falls to the standing directive, else the configured language. A request of this
     * turn still decides, however short ("answer in English").
     *
     * @param string|null $requestedLanguageCode
     * @param float $requestedConfidence
     * @param string|null $writtenLanguageCode
     * @param float $writtenConfidence
     * @param string|null $anchorLanguageCode
     * @param DateTime|null $anchorDecidedAt
     * @param string|null $directiveLanguageCode
     * @param float $directiveConfidence
     * @param DateTime|null $directiveValidFrom
     * @param string $configuredLanguageCode
     * @param string[] $supportedLanguageCodes the closed answer set; a code outside it is treated as an abstention
     * @param float $minimumConfidence
     * @param bool $writtenEvidenceUndetermined the owner's words of this turn carry no language: written and anchor abstain
     * @param AgentDecisionAnswerProbabilities|null $writtenProbabilities the validated distribution of the written answer
     * @param AgentReplyLanguageSettings|null $agentReplyLanguageSettings null = no margin rule (the plain minimum only)
     * @return AgentReplyLanguageResolution
     */
    public static function resolveByRecency(
        ?string $requestedLanguageCode,
        float $requestedConfidence,
        ?string $writtenLanguageCode,
        float $writtenConfidence,
        ?string $anchorLanguageCode,
        ?DateTime $anchorDecidedAt,
        ?string $directiveLanguageCode,
        float $directiveConfidence,
        ?DateTime $directiveValidFrom,
        string $configuredLanguageCode,
        array $supportedLanguageCodes,
        float $minimumConfidence = self::MINIMUM_CONFIDENCE,
        bool $writtenEvidenceUndetermined = false,
        ?AgentDecisionAnswerProbabilities $writtenProbabilities = null,
        ?AgentReplyLanguageSettings $agentReplyLanguageSettings = null
    ): AgentReplyLanguageResolution {
        if (self::isDecisiveLanguage($requestedLanguageCode, $requestedConfidence, $supportedLanguageCodes, $minimumConfidence)) {
            return AgentReplyLanguageResolution::forLanguageCodeAndSource($requestedLanguageCode, self::SOURCE_REQUEST);
        }
        if (!$writtenEvidenceUndetermined && (
            self::isDecisiveLanguage($writtenLanguageCode, $writtenConfidence, $supportedLanguageCodes, $minimumConfidence)
            || ($agentReplyLanguageSettings !== null
                && self::isClearWrittenLeaderByMargin($writtenLanguageCode, $writtenProbabilities, $supportedLanguageCodes, $agentReplyLanguageSettings))
        )) {
            return AgentReplyLanguageResolution::forLanguageCodeAndSource($writtenLanguageCode, self::SOURCE_WRITTEN);
        }
        $anchorIsUsable = !$writtenEvidenceUndetermined && self::isDecisiveLanguage($anchorLanguageCode, 1.0, $supportedLanguageCodes, $minimumConfidence);
        $directiveIsUsable = self::isDecisiveLanguage($directiveLanguageCode, $directiveConfidence, $supportedLanguageCodes, $minimumConfidence);
        if ($anchorIsUsable && $directiveIsUsable) {
            // Both present: the younger instant wins; a missing instant ranks as the older of the two.
            $anchorInstant = $anchorDecidedAt?->getTimestamp() ?? PHP_INT_MIN;
            $directiveInstant = $directiveValidFrom?->getTimestamp() ?? PHP_INT_MIN;
            return $directiveInstant > $anchorInstant
                ? AgentReplyLanguageResolution::forLanguageCodeAndSource($directiveLanguageCode, self::SOURCE_DIRECTIVE)
                : AgentReplyLanguageResolution::forLanguageCodeAndSource($anchorLanguageCode, self::SOURCE_ANCHOR);
        }
        if ($anchorIsUsable) {
            return AgentReplyLanguageResolution::forLanguageCodeAndSource($anchorLanguageCode, self::SOURCE_ANCHOR);
        }
        if ($directiveIsUsable) {
            return AgentReplyLanguageResolution::forLanguageCodeAndSource($directiveLanguageCode, self::SOURCE_DIRECTIVE);
        }
        return AgentReplyLanguageResolution::forLanguageCodeAndSource($configuredLanguageCode, self::SOURCE_CONFIG);
    }

    /**
     * The owner's words of this turn carry no language the chain may act on — in EVERY turn, not only the first
     * (a greeting with the agent name such as "hey sam" is read as English with 0.95 by the decision
     * model). Deterministic, before the model's answer is weighed:
     *
     * 1. Removed first: code, URLs, e-mail addresses, file paths, @mentions and #tags
     *    ({@see removeTokensWithoutLanguageEvidence()}).
     * 2. Every remaining token is cut to its letters at both ends; a token without a letter (an emoji, a number, a
     *    symbol) is dropped, so is a name in `$namesWithoutLanguageEvidence` (the agent's and the product's name,
     *    compared word by word in lower case) and a token of `$languageNeutralTokens` (greetings, acknowledgements,
     *    laughter: {@see LANGUAGE_NEUTRAL_TOKENS}).
     * 3. What is left must hold `$minimumRunningWords` words written in lower case: names, brands and places are
     *    capitalised in every cased language ("Café Sonnenhof Leipzig", "Guten Tag" stay undetermined; "wir sind eine
     *    Bäckerei", "we are a bakery in berlin" decide). A text without cased letters (a script without case) counts
     *    its tokens instead.
     *
     * Undetermined: the written answer AND the anchor abstain ({@see resolveByRecency()}); the request of the turn
     * still decides.
     *
     * @param string $ownerWordsThisTurn
     * @param string[] $namesWithoutLanguageEvidence names that carry no language (any case, one or more words each)
     * @param string[] $languageNeutralTokens lower-case tokens that never count as running text
     * @param int $minimumRunningWords
     * @return bool
     */
    public static function writtenEvidenceIsUndetermined(
        string $ownerWordsThisTurn,
        array $namesWithoutLanguageEvidence = [],
        array $languageNeutralTokens = self::LANGUAGE_NEUTRAL_TOKENS,
        int $minimumRunningWords = self::MINIMUM_RUNNING_WORDS
    ): bool {
        $wordsCarryingLanguage = self::findWordsCarryingLanguage($ownerWordsThisTurn, $namesWithoutLanguageEvidence, $languageNeutralTokens);
        $joinedWords = implode(' ', $wordsCarryingLanguage);
        if (!preg_match('/[\p{Lu}\p{Ll}]/u', $joinedWords)) {
            return count($wordsCarryingLanguage) < $minimumRunningWords;
        }
        $lowerCaseWordCount = 0;
        foreach ($wordsCarryingLanguage as $word) {
            if (preg_match('/^\p{Ll}/u', $word)) {
                $lowerCaseWordCount++;
            }
        }
        return $lowerCaseWordCount < $minimumRunningWords;
    }

    /**
     * The words of `$ownerWordsThisTurn` that may carry a language: steps 1 and 2 of
     * {@see writtenEvidenceIsUndetermined()}, in their order, each cut to its letters at both ends.
     *
     * @param string $ownerWordsThisTurn
     * @param string[] $namesWithoutLanguageEvidence
     * @param string[] $languageNeutralTokens
     * @return string[]
     */
    public static function findWordsCarryingLanguage(string $ownerWordsThisTurn, array $namesWithoutLanguageEvidence = [], array $languageNeutralTokens = self::LANGUAGE_NEUTRAL_TOKENS): array
    {
        $ignoredTokens = [];
        foreach ($languageNeutralTokens as $languageNeutralToken) {
            $ignoredTokens[mb_strtolower((string)$languageNeutralToken)] = true;
        }
        foreach ($namesWithoutLanguageEvidence as $name) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$name)) ?: [] as $nameWord) {
                if ($nameWord !== '') {
                    $ignoredTokens[$nameWord] = true;
                }
            }
        }
        $text = self::removeTokensWithoutLanguageEvidence($ownerWordsThisTurn);
        $wordsCarryingLanguage = [];
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $token) {
            $word = (string)preg_replace('/^[^\p{L}]+|[^\p{L}]+$/u', '', $token);
            if ($word === '' || !preg_match('/\p{L}/u', $word)) {
                continue;
            }
            $comparableWord = (string)preg_replace('/(\p{L})\1{2,}/u', '$1', mb_strtolower($word));
            if (isset($ignoredTokens[$comparableWord]) || isset($ignoredTokens[mb_strtolower($word)]) || preg_match('/^(?:h[aeiu]){2,}h?$/u', $comparableWord)) {
                continue;
            }
            $wordsCarryingLanguage[] = $word;
        }
        return $wordsCarryingLanguage;
    }

    /**
     * @deprecated the rule holds in every turn: {@see writtenEvidenceIsUndetermined()}.
     * Kept for callers outside the package: true only without an anchor, as before.
     */
    public static function writtenEvidenceIsInconclusiveForFirstMessage(?string $anchorLanguageCode, string $ownerWordsThisTurn): bool
    {
        return $anchorLanguageCode === null && self::writtenEvidenceIsUndetermined($ownerWordsThisTurn);
    }

    /**
     * Step 1 of {@see writtenEvidenceIsUndetermined()}, shared with the language question: `$text` without the
     * tokens of {@see TOKENS_WITHOUT_LANGUAGE_EVIDENCE_PATTERNS}, each replaced by a space.
     */
    public static function removeTokensWithoutLanguageEvidence(string $text): string
    {
        return (string)preg_replace(self::TOKENS_WITHOUT_LANGUAGE_EVIDENCE_PATTERNS, ' ', $text);
    }

    /**
     * The owner's words as the language question reads them: without the tokens that carry no language
     * ({@see removeTokensWithoutLanguageEvidence()}), whitespace collapsed; a message longer than
     * `$wordsAtStart` + `$wordsAtEnd` words keeps its first and its last words, joined by {@see LANGUAGE_SAMPLE_GAP};
     * each part keeps at most half of `$maxCharacters` (the start its first characters, the end its last). Words that
     * are nothing but such tokens (only a URL) are kept as they are: the deterministic rule then finds them
     * undetermined, as before.
     */
    public static function buildOwnerWordsSampleForLanguageQuestion(
        string $ownerWords,
        int $wordsAtStart = self::LANGUAGE_SAMPLE_WORDS_AT_START,
        int $wordsAtEnd = self::LANGUAGE_SAMPLE_WORDS_AT_END,
        int $maxCharacters = self::LANGUAGE_SAMPLE_MAX_CHARACTERS
    ): string {
        $cleanedWords = self::splitIntoWords(self::removeTokensWithoutLanguageEvidence($ownerWords));
        $words = $cleanedWords !== [] ? $cleanedWords : self::splitIntoWords($ownerWords);
        if ($words === []) {
            return '';
        }
        $wordsAtStart = max(1, $wordsAtStart);
        $wordsAtEnd = max(0, $wordsAtEnd);
        $partMaxCharacters = max(1, intdiv(max(2, $maxCharacters), 2));
        if (count($words) <= $wordsAtStart + $wordsAtEnd) {
            $wholeText = implode(' ', $words);
            if (mb_strlen($wholeText) <= $maxCharacters) {
                return $wholeText;
            }
            return self::cutStartAtWordBoundary($wholeText, $partMaxCharacters) . self::LANGUAGE_SAMPLE_GAP
                . self::cutEndAtWordBoundary($wholeText, $partMaxCharacters);
        }
        $startText = implode(' ', array_slice($words, 0, $wordsAtStart));
        if ($wordsAtEnd === 0) {
            return self::cutStartAtWordBoundary($startText, $partMaxCharacters);
        }
        $endText = implode(' ', array_slice($words, -$wordsAtEnd));
        return self::cutStartAtWordBoundary($startText, $partMaxCharacters) . self::LANGUAGE_SAMPLE_GAP
            . self::cutEndAtWordBoundary($endText, $partMaxCharacters);
    }

    /**
     * The margin rule of the written answer: `$languageCode` is a real language of the closed set, the unique top
     * answer of the reported distribution, with at least the settings' probability, and it leads the next real
     * language (the abstention answers do not count) by at least the settings' margin. False without a distribution.
     *
     * @param string[] $supportedLanguageCodes
     */
    public static function isClearWrittenLeaderByMargin(
        ?string $languageCode,
        ?AgentDecisionAnswerProbabilities $writtenProbabilities,
        array $supportedLanguageCodes,
        AgentReplyLanguageSettings $agentReplyLanguageSettings
    ): bool {
        // a margin of 1.0 switches the rule off, also for a one-answer distribution ({"de": 1.0} leads by 1.0)
        if ($writtenProbabilities === null
            || $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage >= 1.0
            || !self::isDecisiveLanguage($languageCode, 1.0, $supportedLanguageCodes, 0.0)
        ) {
            return false;
        }
        $languageProbabilities = $writtenProbabilities;
        foreach ([self::ANSWER_NONE, self::ANSWER_UNDECIDABLE, self::ANSWER_OTHER, self::ANSWER_CONFLICTING] as $abstentionAnswer) {
            $languageProbabilities = $languageProbabilities->withoutAnswer($abstentionAnswer);
        }
        return $languageProbabilities->isUniqueTop((string)$languageCode)
            && $languageProbabilities->getTopProbability() >= $agentReplyLanguageSettings->minimumWrittenProbabilityWithMargin
            && $languageProbabilities->getMarginOverSecond() >= $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage;
    }

    /**
     * The first `$maxCharacters` characters of `$text`, ending at a word boundary: a word the cut would split is left
     * out, unless it is the only word (then it is cut).
     */
    protected static function cutStartAtWordBoundary(string $text, int $maxCharacters): string
    {
        if (mb_strlen($text) <= $maxCharacters) {
            return $text;
        }
        $cutText = mb_substr($text, 0, $maxCharacters);
        if (mb_substr($text, $maxCharacters, 1) !== ' ') {
            $lastSpacePosition = mb_strrpos($cutText, ' ');
            if ($lastSpacePosition !== false) {
                $cutText = mb_substr($cutText, 0, $lastSpacePosition);
            }
        }
        return rtrim($cutText);
    }

    /**
     * The last `$maxCharacters` characters of `$text`, starting at a word boundary: a word the cut would split is left
     * out, unless it is the only word (then it is cut).
     */
    protected static function cutEndAtWordBoundary(string $text, int $maxCharacters): string
    {
        $textLength = mb_strlen($text);
        if ($textLength <= $maxCharacters) {
            return $text;
        }
        $cutText = mb_substr($text, -$maxCharacters);
        if (mb_substr($text, $textLength - $maxCharacters - 1, 1) !== ' ') {
            $firstSpacePosition = mb_strpos($cutText, ' ');
            if ($firstSpacePosition !== false) {
                $cutText = mb_substr($cutText, $firstSpacePosition + 1);
            }
        }
        return ltrim($cutText);
    }

    /** @return string[] the non-empty whitespace-separated words of `$text` */
    protected static function splitIntoWords(string $text): array
    {
        $words = [];
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            if ($word !== '') {
                $words[] = $word;
            }
        }
        return $words;
    }

    /** A real language code from the closed set, at or above the confidence floor — not an abstention token. */
    public static function isDecisiveLanguage(?string $languageCode, float $confidence, array $supportedLanguageCodes, float $minimumConfidence): bool
    {
        if ($languageCode === null || $languageCode === '' || $confidence < $minimumConfidence) {
            return false;
        }
        if (in_array($languageCode, [self::ANSWER_NONE, self::ANSWER_UNDECIDABLE, self::ANSWER_OTHER, self::ANSWER_CONFLICTING], true)) {
            return false;
        }
        return in_array($languageCode, $supportedLanguageCodes, true);
    }

    /** @return array<string, mixed> */
    public function mapToRepository(): mixed
    {
        return [
            'languageCode' => $this->languageCode,
            'source' => $this->source,
            'decidedBy' => $this->decidedBy,
            'ownerMessageIndex' => $this->ownerMessageIndex,
            'decidedAt' => $this->decidedAt,
            'requestedLanguageCode' => $this->requestedLanguageCode,
            'requestedConfidence' => $this->requestedConfidence,
            'writtenLanguageCode' => $this->writtenLanguageCode,
            'writtenConfidence' => $this->writtenConfidence,
            'writtenProbabilities' => $this->writtenProbabilities,
            'directiveLanguageCode' => $this->directiveLanguageCode,
            'directiveConfidence' => $this->directiveConfidence,
            'anchorLanguageCode' => $this->anchorLanguageCode,
            'anchorDecidedAt' => $this->anchorDecidedAt,
            'directiveValidFrom' => $this->directiveValidFrom,
            'configuredLanguageCode' => $this->configuredLanguageCode,
            'modelVersion' => $this->modelVersion,
        ];
    }

    public function mapFromRepository(mixed $repoObject): void
    {
        $repoArray = is_array($repoObject) ? $repoObject : [];
        $readString = static function (string $key) use ($repoArray): ?string {
            $value = trim((string)($repoArray[$key] ?? ''));
            return $value !== '' ? $value : null;
        };
        $readFloat = static function (string $key) use ($repoArray): ?float {
            return isset($repoArray[$key]) && is_numeric($repoArray[$key]) ? (float)$repoArray[$key] : null;
        };
        $this->languageCode = $readString('languageCode');
        $this->source = $readString('source');
        $this->decidedBy = $readString('decidedBy');
        $this->ownerMessageIndex = isset($repoArray['ownerMessageIndex']) && is_numeric($repoArray['ownerMessageIndex'])
            ? (int)$repoArray['ownerMessageIndex']
            : null;
        $this->decidedAt = $readString('decidedAt');
        $this->requestedLanguageCode = $readString('requestedLanguageCode');
        $this->requestedConfidence = $readFloat('requestedConfidence');
        $this->writtenLanguageCode = $readString('writtenLanguageCode');
        $this->writtenConfidence = $readFloat('writtenConfidence');
        $this->writtenProbabilities = [];
        foreach (is_array($repoArray['writtenProbabilities'] ?? null) ? $repoArray['writtenProbabilities'] : [] as $answer => $probability) {
            if (is_numeric($probability)) {
                $this->writtenProbabilities[(string)$answer] = (float)$probability;
            }
        }
        $this->directiveLanguageCode = $readString('directiveLanguageCode');
        $this->directiveConfidence = $readFloat('directiveConfidence');
        $this->anchorLanguageCode = $readString('anchorLanguageCode');
        $this->anchorDecidedAt = $readString('anchorDecidedAt');
        $this->directiveValidFrom = $readString('directiveValidFrom');
        $this->configuredLanguageCode = $readString('configuredLanguageCode');
        $this->modelVersion = $readString('modelVersion');
    }
}
