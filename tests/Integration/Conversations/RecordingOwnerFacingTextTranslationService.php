<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService;
use DDD\Domain\Base\Entities\Translatable\Translatable;

/**
 * The translation service that records every text it is asked for with its language and answers the English text
 * behind a marker of that language (`[de] …`), so a test reads the language a text was written in from the stored row.
 */
class RecordingOwnerFacingTextTranslationService extends AgentOwnerFacingTextTranslationService
{
    /** @var array<int, array{0: string, 1: string|null}> Every asked text as `[key, languageCode]`, in call order */
    public array $translatedTexts = [];

    public function translateOwnerFacingText(
        string $englishSourceKey,
        ?string $languageCode = null,
        array $placeholders = [],
        ?string $englishFallbackText = null,
        string $countContext = Translatable::CONTEXT_ONE
    ): string {
        $this->translatedTexts[] = [$englishSourceKey, $languageCode];
        return '[' . ($languageCode ?? 'current') . '] ' . Translatable::replacePlaceholders($englishFallbackText ?? $englishSourceKey, $placeholders);
    }
}
