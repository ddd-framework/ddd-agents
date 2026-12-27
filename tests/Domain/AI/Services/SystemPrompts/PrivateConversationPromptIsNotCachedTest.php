<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\SystemPrompts;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\SystemPrompts\AgentBaseSystemPromptCacheService;
use PHPUnit\Framework\TestCase;

/** The base prompt and the space context of a private conversation are built per turn and never cached in plain text */
class PrivateConversationPromptIsNotCachedTest extends TestCase
{
    protected function tearDown(): void
    {
        \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService::forgetContentPrivacyChangesOfThisProcess();
        parent::tearDown();
    }

    public function testAPrivateConversationNeitherReadsNorWritesTheCache(): void
    {
        $promptCache = new class extends AgentBaseSystemPromptCacheService {
            /** @var string[] */
            public array $touchedKeys = [];

            public function __construct()
            {
            }

            public function buildBaseSystemPrompt(AIConversation $conversation): string
            {
                return 'built prompt';
            }

            public function buildBaseSystemPromptTemplate(AIConversation $conversation): string
            {
                return 'built template';
            }

            protected function readCacheValue(string $key): ?string
            {
                $this->touchedKeys[] = 'read:' . $key;
                return null;
            }

            protected function writeCacheValue(string $key, string $value, int $ttlSeconds): void
            {
                $this->touchedKeys[] = 'write:' . $key;
            }
        };
        $privateConversation = new AIConversation();
        $privateConversation->id = 4711;
        $privateConversation->accountId = 1;
        $privateConversation->setContentPrivate(true);

        self::assertContains($promptCache->resolveBaseSystemPrompt($privateConversation), ['built prompt', 'built template']);
        self::assertSame('built template', $promptCache->resolveBaseSystemPromptTemplate($privateConversation));
        $promptCache->warmBaseSystemPrompt($privateConversation);
        $promptCache->queueBaseSystemPromptWarmAfterResponse($privateConversation);
        $promptCache->warmQueuedBaseSystemPrompts();

        self::assertSame([], $promptCache->touchedKeys);
        $privateConversation->setContentPrivate(false);
    }
}
