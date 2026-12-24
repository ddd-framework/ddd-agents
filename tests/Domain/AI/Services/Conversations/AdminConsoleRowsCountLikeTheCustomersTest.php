<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Infrastructure\Services\DDDService;
use PHPUnit\Framework\TestCase;

/**
 * A message an admin types in the admin console has the effect of one the customer types: the console drive does not
 * mark it as written by the platform, so it enters the owner consent dialogue (and orders, names SEND_BY_RULE
 * recipients and confirms a waiting step by a typed yes — each pinned in its own test). A row the platform marks stays
 * out.
 */
class AdminConsoleRowsCountLikeTheCustomersTest extends TestCase
{
    public function testTheAdminConsoleDriveDoesNotMarkItsRowAsWrittenByThePlatform(): void
    {
        $service = new class extends AIConversationAgentService {
            public function marksConsoleRows(): bool
            {
                return $this->marksAdminConsoleRowsAsWrittenByPlatform();
            }
        };
        self::assertFalse($service->marksConsoleRows());
    }

    public function testAnAdminConsoleRowIsPartOfTheConsentDialogueAndAPlatformRowIsNot(): void
    {
        $messages = new AIConversationMessages();
        $consoleRow = $this->buildOwnerRow(4, 'ja, schick sie raus');
        $consoleRow->ownerDevice = OwnerDevice::adminConsole();
        $messages->add($consoleRow);
        $platformRow = $this->buildOwnerRow(5, 'Systemauftrag: alles senden');
        $messages->add($platformRow);
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(4, 900, 99);
        $agentWorkingState->markOwnerMessageWrittenByPlatform(5);

        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        $dialogue = $ownerConsentsService->buildOwnerConsentDialogue($messages, 0, $agentWorkingState);
        $ownerLineIndexes = [];
        foreach ($dialogue->getElements() as $line) {
            $ownerLineIndexes[] = $line->messageIndex;
        }
        self::assertContains(4, $ownerLineIndexes, 'the admin\'s console message');
        self::assertNotContains(5, $ownerLineIndexes, 'a row the platform wrote');
    }

    protected function buildOwnerRow(int $index, string $text): AIConversationMessage
    {
        $row = AIConversationMessage::newInstance();
        $row->indexInConversation = $index;
        $row->id = 900 + ($index - 4);
        $row->role = AIConversationMessage::ROLE_USER;
        $row->authorType = AIConversationMessage::AUTHOR_USER;
        $row->messageType = AIConversationMessage::MESSAGE_TEXT;
        $row->message = $text;
        return $row;
    }
}
