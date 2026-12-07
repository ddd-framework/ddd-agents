<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;

/** Capability MAIL. */
interface MailAgentConnectionAdapter
{
    /** Newest first; `$query` in the provider's search syntax (Gmail: `from:x newer_than:7d`; IMAP: plain text) */
    public function searchMail(string $query, int $maximumResults): AgentConnectionMailMessages;

    /** Every message of the thread, oldest first, with bodies */
    public function readMailThread(string $threadId): AgentConnectionMailMessages;

    /**
     * The bytes of ONE attachment of one mail: `$attachmentId` is the part id the mail's listing names
     * ({@see \DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment::$attachmentId}), looked up
     * again in the mail (never a provider id the caller made up). Null when the mail or the attachment does not exist.
     * Called only through the connection gate (level READ or higher). The cap is checked twice: before the read with
     * the size the provider states, after it with the bytes; over the cap the call refuses with
     * {@see AgentConnectionMailAttachmentContent::buildTooLargeText()} and never cuts.
     *
     * @throws AgentConnectionRefusedException over the cap, or an id of a form the provider does not use
     */
    public function readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent;

    public function createMailDraft(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult;

    public function sendMail(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult;
}
