<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleAttention;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeText;
use DDD\Domain\AI\Entities\Conversations\Agent\Prompts\AgentAIPromptNames;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Prompts\AIPrompt;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Traits\ArgusAILanguageModelTrait;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;
use DDD\Infrastructure\Libs\Config;

/**
 * Writes the model's part of one chronicle entry from the code's fact sheet (one call per entry, not cached: an entry is
 * written once). The answer is cut to the limits of the entry; numbers never come from here. The prompt
 * ({@see AgentAIPromptNames::APP_AI_CHRONICLE_NODE_TEXT}) reads the platform description and the language of the
 * settings `AI.chronicle.platformDescription` and `AI.chronicle.language`.
 *
 * @method ChronicleNodeText toEntity()
 */
#[ArgusLoad(loadEndpoint: 'POST:https://openrouter.ai/api/v1/chat/completions', cacheLevel: ArgusCache::CACHELEVEL_NONE, cacheTtl: ArgusCache::CACHELEVEL_NONE, timeout: 240)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::MODEL_OPENAI_GPT6_LUNA,
    defaultAIPromptName: AgentAIPromptNames::APP_AI_CHRONICLE_NODE_TEXT,
    temperature: 0.2,
    responseFormat: ArgusLanguageModel::RESPONSE_FORMAT_JSON_OBJECT,
    aiUsageScope: AgentAIUsageScope::AI_CHRONICLE_WRITE_NODE,
)]
class ArgusChronicleNodeText extends ChronicleNodeText
{
    use ArgusTrait, ArgusAILanguageModelTrait;

    /** @var string The language of the entries when the setting names none */
    public const string DEFAULT_LANGUAGE = 'English';

    /**
     * Writes with the named model instead of the default one (a cheaper model for a backfill).
     *
     * @param string $aiModelName
     * @return void
     */
    public function useAIModelName(string $aiModelName): void
    {
        $this->aiModel = $this->findAIModelByNameOrThrow($aiModelName);
    }

    public function getAIPromptWithParametersApplied(): AIPrompt
    {
        $aiPrompt = $this->getAIPrompt();
        $aiPrompt->setParameter('maxSummaryLength', $this->maxSummaryLength);
        $aiPrompt->setParameter('language', $this->findLanguage());
        $aiPrompt->setParameter('platformDescription', $this->findPlatformDescription());
        return $aiPrompt;
    }

    public function getUserContent(): string|array
    {
        $content = "# Fact sheet\n\n" . trim($this->factSheetText);
        if (trim($this->previousNodeText) !== '') {
            $content .= "\n\n# Previous entry of the same area and interval\n\n" . trim($this->previousNodeText);
        }
        return $content;
    }

    /**
     * @return string The language the entries are written in (`AI.chronicle.language`)
     */
    protected function findLanguage(): string
    {
        $language = Config::getSetting('AI.chronicle.language');
        return is_string($language) && trim($language) !== '' ? trim($language) : static::DEFAULT_LANGUAGE;
    }

    /**
     * @return string What the platform is, as the host describes it (`AI.chronicle.platformDescription`); a neutral
     *     sentence without one
     */
    protected function findPlatformDescription(): string
    {
        $platformDescription = Config::getSetting('AI.chronicle.platformDescription');
        return is_string($platformDescription) && trim($platformDescription) !== ''
            ? trim($platformDescription)
            : 'an online platform run by a team';
    }

    protected function applyLoadResult(string $resultText): void
    {
        $decoded = json_decode($this->removeProgrammingLanguageMarkup($resultText), true);
        if (!is_array($decoded)) {
            return;
        }
        $headline = is_string($decoded['headline'] ?? null) ? trim($decoded['headline']) : '';
        $summary = is_string($decoded['summary'] ?? null) ? trim($decoded['summary']) : '';
        $this->headline = $headline !== '' ? mb_substr($headline, 0, ChronicleNode::HEADLINE_MAX_LENGTH) : null;
        $this->summary = $summary !== '' ? mb_substr($summary, 0, $this->maxSummaryLength) : null;
        $this->attention = ChronicleAttention::fromModelItems($decoded['attention'] ?? []);
        $importance = $decoded['importance'] ?? null;
        $this->importance = is_numeric($importance) ? max(1, min(5, (int)round((float)$importance))) : null;
    }
}
