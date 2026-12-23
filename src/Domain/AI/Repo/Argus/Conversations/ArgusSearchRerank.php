<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Prompts\AIPrompt;
use DDD\Domain\AI\Entities\Conversations\Agent\Prompts\AgentAIPromptNames;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Traits\ArgusAILanguageModelTrait;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;

/**
 * The LLM precision stage of conversation/memory search: given a query + N short candidate texts
 * (already vector-retrieved), the model returns the candidate indices ordered by true relevance — vector = recall,
 * LLM = precision. Reranking a handful of short snippets is light CLASSIFICATION, not generation, and the user is
 * waiting on a search. One small call per search → negligible cost.
 *
 * The model is gpt-oss-120b at reasoning effort `low`, named here rather than resolved from the scope `FAST_CHEAP`
 * (measured in an application's rerank evaluation at the size of a production call — 40
 * candidates): 47 of 48 runs right, one irrelevant
 * candidate kept in 282, a median of 0.49 s and no call above a second. Without the effort the same model spent
 * about 270 reasoning tokens per call and needed 0.78 s; GPT-6 Luna at effort `low` was as accurate but took
 * 1.1 s with a tail of 3.7 s, without effort it kept eleven irrelevant candidates. Naming the model keeps a later
 * change of the scope's speed pick from changing the rerank unmeasured.
 *
 * A language-model Argus op routed via the direct openrouter.ai egress (direct OpenRouter egress, no LiteLLM hop).
 * Mirrors the application's memory-reconcile Argus call.
 *
 * @deprecated The search no longer calls it: {@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::rerankTextIndices()}
 *     delegates to ddd-ai's `AIPassageRerankService` (op `ArgusPassageRerank`, same model, prompt and usage scope). Kept
 *     for the raw-verdict probe of `app:ai:search:inspect`; an application's subclass of it no longer changes the search.
 */
#[ArgusLoad(
    loadEndpoint: 'POST:https://openrouter.ai/api/v1/chat/completions',
    cacheLevel: ArgusCache::CACHELEVEL_NONE,
    cacheTtl: ArgusCache::CACHELEVEL_NONE
)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::MODEL_OPENAI_GPT_OSS_120B,
    reasoningEffort: 'low',
    defaultAIPromptName: AgentAIPromptNames::APP_AI_SEARCH_RERANK,
    temperature: 0.0,
    responseFormat: ArgusLanguageModel::RESPONSE_FORMAT_JSON_OBJECT,
    aiUsageScope: AgentAIUsageScope::AI_SEARCH_RERANK,
    // Speed-route to the fastest provider (the user is waiting on the search) — explicit now that provider routing is
    // attribute-declared, not scope-inferred.
    providerPrioritizationStrategy: ArgusLanguageModel::PROVIDER_PRIORITIZATION_STRATEGY_SPEED,
    // Infrastructure op: search precision, not a billable deliverable → NEVER capped by the customer's AI value-budget
    // (the same pipeline's query embedding isn't either). Spend is still logged via the AI envelope. See the trait's
    // isAIBudgetEnforcedForOperation(). So the search box stays full-quality even on a budget-exhausted account.
    enforceBudget: false,
)]
class ArgusSearchRerank extends ValueObject
{
    use ArgusTrait;
    use ArgusAILanguageModelTrait {
        ArgusAILanguageModelTrait::resolveOpenRouterProviderPreference as protected resolveOpenRouterProviderPreferenceOfModel;
    }

    /**
     * @var string[] OpenRouter providers the rerank is never sent to. Google's endpoints of gpt-oss-120b end the answer
     * one token early with `finish_reason` `stop` (`{"ranking":["c0"]` without its `}`, `{"ranking":["c0","c2","c1`
     * without its `"]}`, `{"ranking":` without its `[]}`): no JSON, no ranking, the search fell back to the vector order
     * in most calls on that provider. `provider.ignore` keeps the speed sort over every other host of the model. An
     * application's same-path subclass changes the list.
     */
    public const array IGNORED_OPENROUTER_PROVIDERS = ['google-vertex', 'google-ai-studio'];

    /** @var string The search query the candidates are ranked against. */
    public string $query = '';

    /** @var string[] The candidate texts, index-aligned with the caller's candidate list (the model ranks by index). */
    public array $candidateTexts = [];

    /** @var Account|null Account for AI-budget/cost attribution (the conversation's account). */
    public ?Account $budgetAccount = null;

    /** @var Entity|null The entity within the account the AI costs of this call are billed to (the billing entity of the conversation's space). */
    public ?Entity $billingEntity = null;

    /** @var int[] The model's candidate indices best-first (set by {@see applyLoadResult}); empty when it returned nothing parseable. */
    public array $rankedIndices = [];

    /**
     * @var bool True once the model returned a PARSEABLE ranking (even an empty one = "none of the candidates are
     * relevant"). Distinguishes that verdict from a FAILED/unparseable call: on a real verdict the caller honours
     * {@see $rankedIndices} (empty → drop everything); on a failure it falls back to the vector order.
     */
    public bool $reranked = false;

    /** @var int The characters of an unusable answer a warning quotes (its start: where the JSON broke off) */
    public const int UNUSABLE_ANSWER_QUOTE_CHARS = 160;

    /**
     * @var string|null Why a text answer gave no ranking: cut (`finish_reason` `length`, or a JSON object that breaks
     * off) or unparseable, with the finish reason, the provider, the token counts and the answer's start; null after a
     * ranking or without a text answer (then {@see getLastLoadFailureReason()} tells why)
     */
    public ?string $unrankedReason = null;

    public function getAIPromptWithParametersApplied(): AIPrompt
    {
        // the entity's account, else the budget account (an entity without an account must not leave the call unbilled)
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        $agentSpacesService->billModelCallToBillingEntityOrAccount($this, $this->billingEntity, $this->budgetAccount);
        // The prompt is the instruction alone and the same for every search; the query and the candidates travel
        // once, in the user message.
        return $this->getAIPrompt();
    }

    /**
     * The provider block of the model and the attribute, with {@see IGNORED_OPENROUTER_PROVIDERS} added to its `ignore`
     * (never on a console pin of the provider order: a pin is an explicit choice).
     *
     * @param ArgusLanguageModel|null $argusLanguageModel
     * @param AIModel|null $aiModel
     * @return array<string, mixed>|null
     */
    protected function resolveOpenRouterProviderPreference(?ArgusLanguageModel $argusLanguageModel, ?AIModel $aiModel = null): ?array
    {
        $providerPreference = $this->resolveOpenRouterProviderPreferenceOfModel($argusLanguageModel, $aiModel) ?? [];
        if (static::IGNORED_OPENROUTER_PROVIDERS === [] || (isset($providerPreference['order']) && ($providerPreference['allow_fallbacks'] ?? null) === false)) {
            return $providerPreference !== [] ? $providerPreference : null;
        }
        $ignoredProviders = is_array($providerPreference['ignore'] ?? null) ? $providerPreference['ignore'] : [];
        $providerPreference['ignore'] = array_values(array_unique(array_merge($ignoredProviders, static::IGNORED_OPENROUTER_PROVIDERS)));
        return $providerPreference;
    }

    public function getUserContent(): string|array
    {
        return 'QUERY: ' . $this->query . "\n\nCANDIDATES:\n" . $this->renderCandidates();
    }

    protected function renderCandidates(): string
    {
        $renderedLines = '';
        foreach ($this->candidateTexts as $index => $candidateText) {
            // Label each candidate with a NON-NUMERIC prefix ("c0", "c1", …). A bare integer index makes a cheap model
            // (gpt-oss-120b @ temp 0) FUSE the single-/double-digit indices of its JSON answer into one number — proven:
            // it reasoned the order "2,0,1,3" correctly but emitted {"ranking":[2013]}. The "c" prefix forces each label
            // to stay a distinct quoted token, so the ordering survives serialization. See applyLoadResult().
            $renderedLines .= '[c' . $index . '] ' . trim($candidateText) . "\n";
        }
        return $renderedLines === '' ? '(none)' : $renderedLines;
    }

    /**
     * Why `$answerText` gave no ranking, from the raw response of the call: cut or unparseable, the finish reason (and
     * the provider's own one), the provider, the output tokens (reasoning tokens among them) against the request's
     * `max_tokens`, and the answer's start.
     *
     * @param string $answerText the answer without a code fence
     * @return string
     */
    protected function describeUnusableRankingAnswer(string $answerText): string
    {
        $rawResponse = $this->lastRawResponse;
        $firstChoice = isset($rawResponse->choices[0]) && is_object($rawResponse->choices[0]) ? $rawResponse->choices[0] : null;
        $finishReason = is_scalar($firstChoice->finish_reason ?? null) ? (string)$firstChoice->finish_reason : '?';
        $nativeFinishReason = is_scalar($firstChoice->native_finish_reason ?? null) ? (string)$firstChoice->native_finish_reason : '';
        $isCut = $finishReason === 'length'
            || (str_starts_with($answerText, '{') && !str_ends_with($answerText, '}'));
        $facts = ['finish_reason=' . $finishReason];
        if ($nativeFinishReason !== '' && $nativeFinishReason !== $finishReason) {
            $facts[] = 'native_finish_reason=' . $nativeFinishReason;
        }
        if (is_scalar($rawResponse->provider ?? null)) {
            $facts[] = 'provider=' . $rawResponse->provider;
        }
        if (is_scalar($rawResponse->model ?? null)) {
            $facts[] = 'model=' . $rawResponse->model;
        }
        if (is_numeric($rawResponse->usage->completion_tokens ?? null)) {
            $facts[] = 'completion_tokens=' . (int)$rawResponse->usage->completion_tokens;
        }
        if (is_numeric($rawResponse->usage->completion_tokens_details->reasoning_tokens ?? null)) {
            $facts[] = 'reasoning_tokens=' . (int)$rawResponse->usage->completion_tokens_details->reasoning_tokens;
        }
        if (is_numeric($this->lastRequestPayload['body']['max_tokens'] ?? null)) {
            $facts[] = 'max_tokens=' . (int)$this->lastRequestPayload['body']['max_tokens'];
        }
        $facts[] = 'candidates=' . count($this->candidateTexts);
        return ($isCut ? 'the ranking answer was cut' : 'the ranking answer is no JSON object with a ranking')
            . ' (' . implode(', ', $facts) . '): ' . mb_substr($answerText, 0, static::UNUSABLE_ANSWER_QUOTE_CHARS);
    }

    /**
     * Logs an answer without a ranking as a warning (the search keeps the vector order). The override point of a test.
     *
     * @param string $unrankedReason {@see describeUnusableRankingAnswer()}
     * @return void
     */
    protected function logUnusableRankingAnswer(string $unrankedReason): void
    {
        DDDService::instance()->getLogger()->warning('[ArgusSearchRerank] no ranking, the vector order stays: ' . $unrankedReason);
    }

    protected function applyLoadResult(string $resultText): void
    {
        $this->unrankedReason = null;
        if (trim($resultText) === '') {
            return;
        }
        $cleaned = (string)preg_replace(['/^```[a-zA-Z]*\s*/', '/\s*```$/'], '', trim($resultText));
        $decoded = json_decode($cleaned, true);
        $ranking = is_array($decoded) ? ($decoded['ranking'] ?? null) : null;
        if (!is_array($ranking)) {
            // no verdict: the caller keeps the vector order (fail safe), but the cause is told, never swallowed
            $this->unrankedReason = $this->describeUnusableRankingAnswer($cleaned);
            $this->logUnusableRankingAnswer($this->unrankedReason);
            return;
        }
        // A parseable ranking IS a verdict — even an empty one ("none relevant"). Mark it so the caller honours it
        // instead of treating empty as a failure (which would wrongly fall back to the full vector order).
        $this->reranked = true;
        $rankedIndices = [];
        foreach ($ranking as $rankLabel) {
            // The model echoes each candidate's label ("c2", "c0", …); strip the non-digit prefix back to the index.
            // A bare/legacy integer still parses (no non-digits to strip). A still-fused token ("c2013") collapses to one
            // out-of-range index the caller drops — but the labelled-string format makes that fusion far less likely.
            $indexDigits = preg_replace('/\D+/', '', (string)$rankLabel);
            if ($indexDigits !== '' && $indexDigits !== null) {
                $rankedIndices[] = (int)$indexDigits;
            }
        }
        $this->rankedIndices = $rankedIndices;
    }
}
