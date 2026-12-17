<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Decisions\SiteOutcomes;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentUse;
use DDD\Domain\AI\Entities\Conversations\AIConversation;

/**
 * The owner-consent service with the guarded records kept in memory (no database): a use of the owner's order is
 * reserved once per key, a refusal and a reservation of the dialogue path are recorded. The conversation is never in a
 * chat thread of a connection. The rest is the live code.
 */
class OwnerConsentsServiceWithOwnerOrderRecordsDouble extends OwnerConsentsServiceWithScriptedMandateDouble
{
    /** @var string[] The keys of the order uses reserved, in call order */
    public array $reservedOrderUseKeys = [];

    /** @var string[] The keys of the dialogue path's reservations and refusals, in call order */
    public array $recordedDialogueUseKeys = [];

    public function recordOwnerOrderReservation(AIConversation $conversation, OwnerConsentUse $reservedUse, ?string $runToken): bool
    {
        if (in_array($reservedUse->getKey(), $this->reservedOrderUseKeys, true)) {
            return false;
        }
        $this->reservedOrderUseKeys[] = $reservedUse->getKey();
        $conversation->getOrCreateAgentWorkingState()->getOrCreateOwnerConsentUses()->replaceUse($reservedUse);
        return true;
    }

    public function recordOwnerConsentReservation(AIConversation $conversation, OwnerConsentUse $reservedUse, ?string $runToken): bool
    {
        $this->recordedDialogueUseKeys[] = $reservedUse->getKey();
        return true;
    }

    public function recordOwnerConsentRefusal(AIConversation $conversation, OwnerConsentUse $refusedUse, ?string $runToken): bool
    {
        $this->recordedDialogueUseKeys[] = $refusedUse->getKey();
        return true;
    }

    /** @var bool Whether the conversation answers in a chat thread of a connection */
    public bool $answersInConnectionChatThread = false;

    protected function isConversationAnsweredInConnectionChatThread(AIConversation $conversation): bool
    {
        return $this->answersInConnectionChatThread;
    }
}
