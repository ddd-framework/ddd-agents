<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailSendAsAddresses;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;

/**
 * A mailbox that keeps signatures per send-as address at the provider (Gmail `users.settings.sendAs`). Optional beside
 * {@see MailAgentConnectionAdapter}: a mailbox without it keeps its signatures MANAGED. Since 0.41.0.
 */
interface MailSignaturesAgentConnectionAdapter extends SentMailsAgentConnectionAdapter
{
    /** The send-as addresses with the provider's signatures (Gmail: works with `gmail.readonly`) */
    public function listSendAsAddresses(): AgentConnectionMailSendAsAddresses;

    /**
     * Sets the provider's signature of one send-as address (Gmail: `sendAs.patch`, needs `gmail.settings.basic`).
     * Called only through the connection gate, after the owner's yes.
     *
     * @throws AgentConnectionRefusedException an address the mailbox does not send as
     */
    public function updateSendAsSignature(string $address, string $signatureHtml): void;
}
