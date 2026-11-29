<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Purposes;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use PHPUnit\Framework\TestCase;

/**
 * The kickoff preload of a purpose comes from AIConversationPurpose::findPreloadSkillNamesForConversation(): by
 * default the frontmatter list, extendable per conversation by a purpose class (a record decides the skill).
 */
class PurposePreloadSkillNamesForConversationTest extends TestCase
{
    public function testTheDefaultIsTheFrontmatterListAndASubclassExtendsIt(): void
    {
        $aIConversationPurpose = new AIConversationPurpose();
        $aIConversationPurpose->preloadSkillNames = ['Shop.Orders'];
        self::assertSame(['Shop.Orders'], $aIConversationPurpose->findPreloadSkillNamesForConversation(new AIConversation()));

        $recordDecidedPurpose = new class extends AIConversationPurpose {
            public function findPreloadSkillNamesForConversation(AIConversation $conversation): array
            {
                return [...parent::findPreloadSkillNamesForConversation($conversation), 'Shop.Refunds'];
            }
        };
        $recordDecidedPurpose->preloadSkillNames = ['Shop.Orders'];
        self::assertSame(['Shop.Orders', 'Shop.Refunds'], $recordDecidedPurpose->findPreloadSkillNamesForConversation(new AIConversation()));
    }
}
