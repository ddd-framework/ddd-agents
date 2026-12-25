<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\ModelPick;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Compaction\CompactionCharacterization\CompactionThresholdPurposesServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionMethod;

/**
 * The model a conversation's purpose prefers is the host's choice: a customer drive applies it without the customer
 * picker whitelist (a model without a customer selection entry, e.g. one without a benchmark, still runs). Any other
 * name stays a customer pick.
 */
class PurposePreferredModelOfCustomerDriveTest extends IntegrationTestCase
{
    protected const string PURPOSE_WITH_MODEL = 'Test.PurposeWithModel';
    protected const string PURPOSE_WITHOUT_MODEL = 'Test.PurposeWithoutModel';
    protected const string PREFERRED_MODEL = 'ANTHROPIC.CLAUDE_OPUS_5_6';

    protected function setUp(): void
    {
        parent::setUp();
        $purposesServiceDouble = new CompactionThresholdPurposesServiceDouble();
        $purposeWithModel = CompactionThresholdPurposesServiceDouble::buildPurpose(self::PURPOSE_WITH_MODEL, null);
        $purposeWithModel->preferredModelName = self::PREFERRED_MODEL;
        $purposeWithoutModel = CompactionThresholdPurposesServiceDouble::buildPurpose(self::PURPOSE_WITHOUT_MODEL, null);
        $purposeWithoutModel->preferredModelName = null;
        $purposesServiceDouble->purposesByName = [
            self::PURPOSE_WITH_MODEL => $purposeWithModel,
            self::PURPOSE_WITHOUT_MODEL => $purposeWithoutModel,
        ];
        $this->replaceService(AIConversationPurposesService::class, $purposesServiceDouble);
    }

    protected function isPreferredByPurpose(?string $purposeName, string $aiModelName): bool
    {
        /** @var AIConversationAgentService $aIConversationAgentService */
        $aIConversationAgentService = DDDService::instance()->getService(AIConversationAgentService::class);
        $conversation = new AIConversation();
        if ($purposeName !== null) {
            $conversation->purposeName = $purposeName;
        }
        $isModelPreferredByPurposeOfConversation = new ReflectionMethod($aIConversationAgentService, 'isModelPreferredByPurposeOfConversation');
        return $isModelPreferredByPurposeOfConversation->invoke($aIConversationAgentService, $conversation, $aiModelName);
    }

    public function testThePurposesOwnModelIsTheHostsChoice(): void
    {
        self::assertTrue($this->isPreferredByPurpose(self::PURPOSE_WITH_MODEL, self::PREFERRED_MODEL));
    }

    public function testAnotherModelStaysACustomerPick(): void
    {
        self::assertFalse($this->isPreferredByPurpose(self::PURPOSE_WITH_MODEL, 'OPENAI.GPT6'));
    }

    public function testAPurposeWithoutAModelAndAPlainConversationPreferNothing(): void
    {
        self::assertFalse($this->isPreferredByPurpose(self::PURPOSE_WITHOUT_MODEL, self::PREFERRED_MODEL));
        self::assertFalse($this->isPreferredByPurpose(null, self::PREFERRED_MODEL));
    }
}
