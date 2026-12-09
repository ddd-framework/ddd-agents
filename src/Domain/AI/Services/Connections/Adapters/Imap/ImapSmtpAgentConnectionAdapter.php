<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Imap;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionImapCredentials;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMailAttachmentTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionResponseTooLargeException;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\SentMailsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * A mailbox by IMAP and SMTP, typically the agent's own address (mode 2), without OAuth. The credentials (host,
 * port, user, password of IMAP and SMTP) are stored per connection, encrypted. No PHP extension needed: a small IMAP
 * client over TLS ({@see ImapClient}) and an SMTP client ({@see SmtpClient}).
 *
 * IMAP has no threads: a message is its own thread (`threadId` = its UID); a reply carries In-Reply-To. Unread is a
 * message without `\Seen`; the attachments come from the BODYSTRUCTURE ({@see ImapFetchResponseParser}); IMAP has no
 * page of its own for a mail, so `webLink` stays null.
 */
#[Exclude]
class ImapSmtpAgentConnectionAdapter extends AgentConnectionAdapter implements MailAgentConnectionAdapter, SentMailsAgentConnectionAdapter
{
    public const string PROVIDER = AgentConnection::PROVIDER_IMAP;

    public const int MAXIMUM_BODY_CHARACTERS = 20000;

    public function getCapabilities(): array
    {
        return [AgentConnectionPermission::CAPABILITY_MAIL];
    }

    /** Checks the credentials before a connection is stored (a login on both servers; public hosts, standard ports) */
    public static function verifyCredentials(AgentConnectionImapCredentials $imapCredentials): void
    {
        $imapClient = ImapClient::open($imapCredentials->imapHost, $imapCredentials->imapPort, $imapCredentials->username, $imapCredentials->password);
        $imapClient->logout();
        $smtpClient = SmtpClient::open($imapCredentials->smtpHost, $imapCredentials->smtpPort, $imapCredentials->username, $imapCredentials->password);
        $smtpClient->quit();
    }

    public function searchMail(string $query, int $maximumResults): AgentConnectionMailMessages
    {
        $imapClient = $this->openImap();
        try {
            $imapClient->select('INBOX');
            $uids = $imapClient->searchUids($query);
            $mailMessages = new AgentConnectionMailMessages();
            foreach (array_slice(array_reverse($uids), 0, max(1, min(50, $maximumResults))) as $uid) {
                $addedElement = $this->toMailMessage($uid, $imapClient->fetchHeaders($uid), null, $imapClient->fetchFlagsAndBodyStructure($uid));
                $mailMessages->add($addedElement);
            }
            return $mailMessages;
        } finally {
            $imapClient->logout();
        }
    }

    public function readMailThread(string $threadId): AgentConnectionMailMessages
    {
        if (!ctype_digit($threadId)) {
            throw new AgentConnectionRefusedException('An IMAP thread id is the message UID (digits).');
        }
        $imapClient = $this->openImap();
        try {
            $imapClient->select('INBOX');
            $mailMessages = new AgentConnectionMailMessages();
            $addedElement = $this->toMailMessage((int)$threadId, $imapClient->fetchHeaders((int)$threadId), $imapClient->fetchPlainBody((int)$threadId), $imapClient->fetchFlagsAndBodyStructure((int)$threadId));
            $mailMessages->add($addedElement);
            return $mailMessages;
        } finally {
            $imapClient->logout();
        }
    }

    /**
     * The newest sent mails with their text, from the sent folder (the credentials' `sentFolder`, else `Sent`). Since 0.43.0
     */
    public function readSentMails(int $maximumResults): AgentConnectionMailMessages
    {
        $imapClient = $this->openImap();
        try {
            $imapClient->select((string)($this->readSecrets()->get('sentFolder') ?: 'Sent'));
            $mailMessages = new AgentConnectionMailMessages();
            foreach (array_slice(array_reverse($imapClient->searchUids('')), 0, max(1, min(100, $maximumResults))) as $uid) {
                $sentMail = $this->toMailMessage($uid, $imapClient->fetchHeaders($uid), $imapClient->fetchPlainBody($uid), $imapClient->fetchFlagsAndBodyStructure($uid));
                $mailMessages->add($sentMail);
            }
            return $mailMessages;
        } finally {
            $imapClient->logout();
        }
    }

    /**
     * The most bytes the encoded part may take for `$maximumBytes` decoded: base64 carries 3 bytes in 4 characters
     * plus line breaks (about 1.37 times), quoted-printable up to 3 characters per byte (`=XX`) plus soft line breaks
     */
    public static function findMaximumEncodedBytes(string $transferEncoding, int $maximumBytes): int
    {
        return match ($transferEncoding) {
            'base64' => intdiv($maximumBytes * 3, 2) + 4096,
            'quoted-printable' => $maximumBytes * 3 + intdiv($maximumBytes, 25) + 4096,
            default => $maximumBytes,
        };
    }

    /**
     * One attachment of the message with the UID `$messageId` in INBOX: the part is looked up in its BODYSTRUCTURE
     * (its number, name and estimated size), its transfer encoding read from the part's MIME headers, then
     * `BODY.PEEK[<part>]` read with a cap on the encoded bytes and decoded (base64, quoted-printable, else as stored).
     * IMAP has no labels: the content carries none.
     */
    public function readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent
    {
        if (preg_match('/^[1-9][0-9]{0,17}$/', $messageId) !== 1 || preg_match('/^[0-9]{1,4}(\.[0-9]{1,4}){0,7}$/', $attachmentId) !== 1) {
            throw new AgentConnectionRefusedException('An IMAP attachment is named by the message UID and its part number.');
        }
        $uid = (int)$messageId;
        $imapClient = $this->openImap();
        try {
            $imapClient->select('INBOX');
            $flagsAndStructure = $imapClient->fetchFlagsAndBodyStructure($uid);
            $mailAttachment = ImapFetchResponseParser::readAttachments($flagsAndStructure)->getByUniqueKey(AgentConnectionMailAttachment::uniqueKeyStatic($attachmentId));
            if (!$mailAttachment instanceof AgentConnectionMailAttachment) {
                return null;
            }
            if ($mailAttachment->isKnownToBeLargerThan($maximumBytes)) {
                throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
            }
            $transferEncoding = mb_strtolower(trim($imapClient->fetchBodyPartMimeHeaders($uid, $attachmentId)['content-transfer-encoding'] ?? ''));
            $maximumEncodedBytes = static::findMaximumEncodedBytes($transferEncoding, $maximumBytes);
            try {
                $encodedContent = $imapClient->fetchBodyPart($uid, $attachmentId, $maximumEncodedBytes);
            } catch (AgentConnectionResponseTooLargeException) {
                // the client's cap on the answer: refused while it arrived, nothing cut
                throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
            }
            $content = match ($transferEncoding) {
                'base64' => (string)base64_decode((string)preg_replace('/\s+/', '', $encodedContent)),
                'quoted-printable' => quoted_printable_decode($encodedContent),
                default => $encodedContent,
            };
            if (strlen($content) > $maximumBytes) {
                throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
            }
            $subject = static::decodeHeader($imapClient->fetchHeaders($uid)['subject'] ?? '');
            return AgentConnectionMailAttachmentContent::fromAttachmentAndContent($mailAttachment, $messageId, $content, [], $subject);
        } finally {
            $imapClient->logout();
        }
    }

    public function createMailDraft(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        $secrets = $this->readSecrets();
        $imapClient = $this->openImap();
        try {
            $draftsFolder = $secrets->get('draftsFolder') ?: 'Drafts';
            $imapClient->append($draftsFolder, AgentConnectionMimeMessageBuilder::build($mailDraft, (string)$secrets->get('fromAddress'), null, true), '(\\Draft)');
        } finally {
            $imapClient->logout();
        }
        $sendResult = new AgentConnectionSendResult();
        $sendResult->externalId = 'draft';
        return $sendResult;
    }

    public function sendMail(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        $secrets = $this->readSecrets();
        $fromAddress = (string)$secrets->get('fromAddress');
        $mimeText = AgentConnectionMimeMessageBuilder::build($mailDraft, $fromAddress);
        $smtpClient = SmtpClient::open((string)$secrets->get('smtpHost'), (int)$secrets->getInt('smtpPort'), (string)$secrets->get('username'), (string)$secrets->get('password'));
        try {
            $smtpClient->send($fromAddress, $mailDraft->getAllRecipients(), $mimeText);
        } finally {
            $smtpClient->quit();
        }
        preg_match('/^Message-ID: (<[^>]+>)/mi', $mimeText, $matches);
        $sendResult = new AgentConnectionSendResult();
        $sendResult->externalId = $matches[1] ?? 'sent';
        return $sendResult;
    }

    protected function openImap(): ImapClient
    {
        $secrets = $this->readSecrets();
        return ImapClient::open((string)$secrets->get('imapHost'), (int)$secrets->getInt('imapPort'), (string)$secrets->get('username'), (string)$secrets->get('password'));
    }

    /**
     * @param array<string, string> $headers
     * @param string $flagsAndStructure the answer of {@see ImapClient::fetchFlagsAndBodyStructure()}; empty = unknown
     */
    protected function toMailMessage(int $uid, array $headers, ?string $bodyText, string $flagsAndStructure = ''): AgentConnectionMailMessage
    {
        $mailMessage = new AgentConnectionMailMessage();
        $mailMessage->messageId = (string)$uid;
        $mailMessage->threadId = (string)$uid;
        $mailMessage->internetMessageId = $headers['message-id'] ?? null;
        $mailMessage->applyFromHeader(static::decodeHeader($headers['from'] ?? ''));
        $mailMessage->to = array_values(array_filter(array_map('trim', explode(',', static::decodeHeader($headers['to'] ?? '')))));
        $mailMessage->cc = array_values(array_filter(array_map('trim', explode(',', static::decodeHeader($headers['cc'] ?? '')))));
        $mailMessage->subject = static::decodeHeader($headers['subject'] ?? '');
        $mailMessage->sentAt = static::parseProviderTime($headers['date'] ?? null);
        $mailMessage->senderAuthenticated = static::isSenderAuthenticated(isset($headers['authentication-results']) ? [$headers['authentication-results']] : [], $mailMessage->from, $this->getSettings()->trustedAuthenticationServerIds);
        $mailMessage->isUnread = ImapFetchResponseParser::isUnread($flagsAndStructure);
        $mailMessage->isComposedByAgent = isset($headers[mb_strtolower(AgentConnectionMimeMessageBuilder::COMPOSED_BY_AGENT_HEADER)]);
        foreach (ImapFetchResponseParser::readAttachments($flagsAndStructure)->getElements() as $mailAttachment) {
            $mailMessage->addAttachment($mailAttachment);
        }
        if ($bodyText !== null) {
            $mailMessage->bodyText = static::shorten($bodyText, static::MAXIMUM_BODY_CHARACTERS);
            $mailMessage->snippet = static::shorten(trim((string)preg_replace('/\s+/', ' ', $bodyText)), 140);
        }
        return $mailMessage;
    }

    protected static function decodeHeader(string $value): string
    {
        return function_exists('iconv_mime_decode') ? (string)iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : $value;
    }
}
