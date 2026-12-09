<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;

/**
 * A mailbox whose sent mails can be read with their text (the source of a derived signature). Optional beside
 * {@see MailAgentConnectionAdapter}. Since 0.43.0.
 */
interface SentMailsAgentConnectionAdapter
{
    /**
     * The newest `$maximumResults` sent mails, newest first, each with its plain-text body and the mark of a mail the
     * package composed ({@see \DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage::$isComposedByAgent})
     */
    public function readSentMails(int $maximumResults): AgentConnectionMailMessages;
}
