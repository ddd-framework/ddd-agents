<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailLabel;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailLabels;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailSendAsAddress;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailSendAsAddresses;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMailAttachmentTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Imap\MimeTextExtractor;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionHtmlTextExtractor;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder;
use Google\Service\Exception as GoogleServiceException;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use Google\Service\Gmail as GoogleGmail;

/**
 * The mail side of the Google adapter ({@see \DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter}):
 * Gmail search, threads, drafts and send. The using class provides `getAuthorizedClient()`, `splitAddresses()` and the
 * body limits (`MAXIMUM_BODY_CHARACTERS`, `MAXIMUM_MIME_DEPTH`).
 *
 * Per mail: unread from the label UNREAD, the attachments from the parts with a file name (a search reads the headers
 * only and knows them from `multipart/mixed`), the link to the thread on the provider's page.
 */
trait GoogleMailAgentConnectionAdapterTrait
{
    /**
     * The labels of the mailbox (Gmail `users/me/labels`): system labels and the person's own
     * ({@see \DDD\Domain\AI\Services\Connections\Adapters\MailLabelsAgentConnectionAdapter}). A label's name is text
     * of the mailbox's owner: its unsafe characters are escaped ({@see UnsafeNameCharacters}).
     */
    public function listMailLabels(): AgentConnectionMailLabels
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $mailLabels = new AgentConnectionMailLabels();
        foreach ($gmail->users_labels->listUsersLabels('me')->getLabels() ?? [] as $gmailLabel) {
            $mailLabel = new AgentConnectionMailLabel();
            $mailLabel->labelId = (string)$gmailLabel->getId();
            $mailLabel->name = UnsafeNameCharacters::escapeUnsafeNameCharacters((string)($gmailLabel->getName() ?: $gmailLabel->getId()));
            $mailLabel->labelType = strtolower((string)$gmailLabel->getType()) === 'system' ? AgentConnectionMailLabel::TYPE_SYSTEM : AgentConnectionMailLabel::TYPE_USER;
            $mailLabels->add($mailLabel);
        }
        return $mailLabels;
    }

    public function searchMail(string $query, int $maximumResults): AgentConnectionMailMessages
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $mailMessages = new AgentConnectionMailMessages();
        $listAnswer = $gmail->users_messages->listUsersMessages('me', ['q' => $query, 'maxResults' => max(1, min(50, $maximumResults))]);
        foreach ($listAnswer->getMessages() ?? [] as $listedMessage) {
            $gmailMessage = $gmail->users_messages->get('me', $listedMessage->getId(), ['format' => 'metadata', 'metadataHeaders' => ['From', 'To', 'Cc', 'Subject', 'Date', 'Message-ID', 'Authentication-Results', 'Content-Type', 'X-Agent-Composed']]);
            $addedElement = $this->toMailMessage($gmailMessage, false);
            $mailMessages->add($addedElement);
        }
        return $mailMessages;
    }

    public function readMailThread(string $threadId): AgentConnectionMailMessages
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $mailMessages = new AgentConnectionMailMessages();
        $gmailThread = $gmail->users_threads->get('me', $threadId, ['format' => 'full']);
        foreach ($gmailThread->getMessages() ?? [] as $gmailMessage) {
            $addedElement = $this->toMailMessage($gmailMessage, true);
            $mailMessages->add($addedElement);
        }
        return $mailMessages;
    }

    /**
     * The newest sent mails with their text (`in:sent`, format `full` per mail), newest first. Since 0.43.0
     */
    public function readSentMails(int $maximumResults): AgentConnectionMailMessages
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $mailMessages = new AgentConnectionMailMessages();
        $listAnswer = $gmail->users_messages->listUsersMessages('me', ['q' => 'in:sent', 'maxResults' => max(1, min(100, $maximumResults))]);
        foreach ($listAnswer->getMessages() ?? [] as $listedMessage) {
            $sentMail = $this->toMailMessage($gmail->users_messages->get('me', $listedMessage->getId(), ['format' => 'full']), true);
            $mailMessages->add($sentMail);
        }
        return $mailMessages;
    }

    /** Gmail's "Send mail as" addresses with their signatures (`users.settings.sendAs.list`, works with gmail.readonly). Since 0.43.0 */
    public function listSendAsAddresses(): AgentConnectionMailSendAsAddresses
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $sendAsAddresses = new AgentConnectionMailSendAsAddresses();
        foreach ($gmail->users_settings_sendAs->listUsersSettingsSendAs('me')->getSendAs() ?? [] as $gmailSendAs) {
            $sendAsAddress = AgentConnectionMailSendAsAddress::of(
                (string)$gmailSendAs->getSendAsEmail(),
                $gmailSendAs->getDisplayName(),
                (bool)$gmailSendAs->getIsPrimary(),
                (bool)$gmailSendAs->getIsDefault(),
                $gmailSendAs->getSignature()
            );
            $sendAsAddresses->add($sendAsAddress);
        }
        return $sendAsAddresses;
    }

    /** Sets the signature of one send-as address (`users.settings.sendAs.patch`, needs gmail.settings.basic). Since 0.43.0 */
    public function updateSendAsSignature(string $address, string $signatureHtml): void
    {
        $address = mb_strtolower(trim($address));
        if ($this->listSendAsAddresses()->findByAddress($address) === null) {
            throw new AgentConnectionRefusedException("The mailbox does not send as $address.");
        }
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $gmailSendAs = new GoogleGmail\SendAs();
        $gmailSendAs->setSignature($signatureHtml);
        $gmail->users_settings_sendAs->patch('me', $address, $gmailSendAs);
    }

    /**
     * One attachment through `users.messages.get` (format `full`, to find the part by its part id) and
     * `users.messages.attachments.get` (the bytes of a part Gmail keeps apart; a small part carries its data inline).
     * The Gmail attachment id is taken from the part, never from the caller. The cap is checked with the part's size
     * before the bytes are fetched and with the decoded bytes after.
     */
    public function readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent
    {
        if (preg_match('/^[A-Za-z0-9]{1,64}$/', $messageId) !== 1 || preg_match('/^[0-9]{1,4}(\.[0-9]{1,4}){0,7}$/', $attachmentId) !== 1) {
            throw new AgentConnectionRefusedException('A Gmail attachment is named by the mail\'s id and the part id its listing gives.');
        }
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        try {
            $gmailMessage = $gmail->users_messages->get('me', $messageId, ['format' => 'full']);
        } catch (GoogleServiceException $googleServiceException) {
            // an unknown or malformed id (a stale or injected reference) is "not found", never an error of the mailbox
            if (in_array($googleServiceException->getCode(), static::GMAIL_UNKNOWN_ID_STATUSES, true)) {
                return null;
            }
            throw $googleServiceException;
        }
        $messagePart = static::findMessagePartById($gmailMessage->getPayload(), $attachmentId);
        $mailMessageListing = new AgentConnectionMailMessage();
        static::addAttachmentsOfPart($mailMessageListing, $messagePart);
        // the listing of the part itself decides (a named part, a picture in the text, a mail in the mail), as in a read
        $listedAttachment = $mailMessageListing->attachments->getByUniqueKey(AgentConnectionMailAttachment::uniqueKeyStatic($attachmentId));
        if ($messagePart === null || !$listedAttachment instanceof AgentConnectionMailAttachment) {
            return null;
        }
        $mailAttachment = $listedAttachment;
        if ($mailAttachment->isKnownToBeLargerThan($maximumBytes)) {
            throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
        }
        $gmailAttachmentId = (string)$messagePart->getBody()?->getAttachmentId();
        try {
            if ($gmailAttachmentId === '' && $mailAttachment->isMessage) {
                // Gmail splits a mail in the mail into its parts: its .eml is cut from the raw message
                $content = static::readMessagePartFromRawMessage($gmail, $messageId, $attachmentId, $maximumBytes);
            } else {
                $content = static::base64UrlDecode($gmailAttachmentId !== ''
                    ? (string)$gmail->users_messages_attachments->get('me', $messageId, $gmailAttachmentId)->getData()
                    : (string)$messagePart->getBody()?->getData());
            }
        } catch (GoogleServiceException $googleServiceException) {
            if (in_array($googleServiceException->getCode(), static::GMAIL_UNKNOWN_ID_STATUSES, true)) {
                return null;   // deleted between the two reads
            }
            throw $googleServiceException;
        }
        if ($content === null) {
            return null;
        }
        if (strlen($content) > $maximumBytes) {
            throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
        }
        $subject = '';
        foreach ($gmailMessage->getPayload()?->getHeaders() ?? [] as $header) {
            if (mb_strtolower((string)$header->getName()) === 'subject') {
                $subject = (string)$header->getValue();
            }
        }
        return AgentConnectionMailAttachmentContent::fromAttachmentAndContent($mailAttachment, $messageId, $content, $gmailMessage->getLabelIds() ?? [], $subject);
    }

    /**
     * The bytes of one part cut from the raw message (`users.messages.get` format `raw`): Gmail's part ids count from 0
     * below the top part. Null when the part is not there; over the cap refused, never cut.
     */
    protected static function readMessagePartFromRawMessage(GoogleGmail $gmail, string $messageId, string $partId, int $maximumBytes): ?string
    {
        $rawGmailMessage = $gmail->users_messages->get('me', $messageId, ['format' => 'raw']);
        $rawMessage = static::base64UrlDecode((string)$rawGmailMessage->getRaw());
        $partContent = MimeTextExtractor::findDecodedPart($rawMessage, $partId, 0);
        if ($partContent !== null && strlen($partContent) > $maximumBytes) {
            throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($partId . '.eml', $maximumBytes));
        }
        return $partContent;
    }

    /** The part with the part id `$partId` below `$messagePart`; depth-limited like the listing */
    protected static function findMessagePartById(?GoogleGmail\MessagePart $messagePart, string $partId, int $depth = 0): ?GoogleGmail\MessagePart
    {
        if ($messagePart === null || $depth > static::MAXIMUM_MIME_DEPTH) {
            return null;
        }
        if ((string)$messagePart->getPartId() === $partId) {
            return $messagePart;
        }
        foreach ($messagePart->getParts() ?? [] as $childPart) {
            $foundPart = static::findMessagePartById($childPart, $partId, $depth + 1);
            if ($foundPart !== null) {
                return $foundPart;
            }
        }
        return null;
    }

    public function createMailDraft(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $mimeText = AgentConnectionMimeMessageBuilder::build($mailDraft, (string)$this->requireConnection()->externalAddress, null, true);
        $gmailMessage = new GoogleGmail\Message();
        if ($mailDraft->threadId !== null) {
            $gmailMessage->setThreadId($mailDraft->threadId);
        }
        $gmailDraft = new GoogleGmail\Draft();
        $gmailDraft->setMessage($gmailMessage);
        // a mail with large files goes through the media upload (the JSON body of `raw` is limited), since 0.43.0
        $createdDraft = $gmail->users_drafts->create('me', $gmailDraft, static::buildGmailUploadParameters($gmailMessage, $mimeText));
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$createdDraft->getId();
        $sendResult->threadId = $createdDraft->getMessage()?->getThreadId();
        return $sendResult;
    }

    public function sendMail(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $mimeText = AgentConnectionMimeMessageBuilder::build($mailDraft, (string)$this->requireConnection()->externalAddress, null, true);
        $gmailMessage = new GoogleGmail\Message();
        if ($mailDraft->threadId !== null) {
            $gmailMessage->setThreadId($mailDraft->threadId);
        }
        $sentMessage = $gmail->users_messages->send('me', $gmailMessage, static::buildGmailUploadParameters($gmailMessage, $mimeText));
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$sentMessage->getId();
        $sendResult->threadId = $sentMessage->getThreadId();
        return $sendResult;
    }

    /** @var int Above this many bytes of MIME text a draft or send goes through the media upload endpoint */
    public const int GMAIL_RAW_UPLOAD_THRESHOLD_BYTES = 4194304;

    /** @var int Gmail's limit of one message (25 MB of files; the encoded message may take up to 35 MB) */
    public const int GMAIL_MAXIMUM_MESSAGE_BYTES = 36700160;

    /**
     * The optional parameters of a draft or send: a small message as `raw` on the message (no parameters), a larger one
     * through the media upload (`uploadType` multipart, the MIME text as `data`), so a mail with 25 MB of files fits.
     *
     * @return array<string, string>
     * @throws AgentConnectionRefusedException above Gmail's limit of one message
     */
    protected static function buildGmailUploadParameters(GoogleGmail\Message $gmailMessage, string $mimeText): array
    {
        if (strlen($mimeText) > static::GMAIL_MAXIMUM_MESSAGE_BYTES) {
            throw new AgentConnectionRefusedException('The mail with its files is larger than Gmail takes (25 MB of files); nothing was sent. Share the large files as a drive link instead.');
        }
        if (strlen($mimeText) <= static::GMAIL_RAW_UPLOAD_THRESHOLD_BYTES) {
            $gmailMessage->setRaw(static::base64UrlEncode($mimeText));
            return [];
        }
        return ['data' => $mimeText, 'mimeType' => 'message/rfc822', 'uploadType' => 'multipart'];
    }

    protected function toMailMessage(GoogleGmail\Message $gmailMessage, bool $withBody): AgentConnectionMailMessage
    {
        $headers = [];
        $authenticationResultsHeaders = [];
        foreach ($gmailMessage->getPayload()?->getHeaders() ?? [] as $header) {
            $headerName = mb_strtolower((string)$header->getName());
            if ($headerName === 'authentication-results') {
                $authenticationResultsHeaders[] = (string)$header->getValue();
                continue;
            }
            $headers[$headerName] = (string)$header->getValue();
        }
        $mailMessage = new AgentConnectionMailMessage();
        $mailMessage->messageId = (string)$gmailMessage->getId();
        $mailMessage->threadId = $gmailMessage->getThreadId();
        $mailMessage->internetMessageId = $headers['message-id'] ?? null;
        $mailMessage->applyFromHeader($headers['from'] ?? '');
        $mailMessage->to = static::splitAddresses($headers['to'] ?? '');
        $mailMessage->cc = static::splitAddresses($headers['cc'] ?? '');
        $mailMessage->subject = $headers['subject'] ?? '';
        $mailMessage->snippet = html_entity_decode((string)$gmailMessage->getSnippet(), ENT_QUOTES);
        $mailMessage->sentAt = static::parseProviderTime($headers['date'] ?? null);
        $mailMessage->senderAuthenticated = static::isSenderAuthenticated($authenticationResultsHeaders, $mailMessage->from, static::TRUSTED_AUTHENTICATION_SERVER_IDS);
        $mailMessage->isComposedByAgent = isset($headers[mb_strtolower(AgentConnectionMimeMessageBuilder::COMPOSED_BY_AGENT_HEADER)]);
        $mailMessage->labels = $gmailMessage->getLabelIds() ?? [];
        $mailMessage->isDraft = in_array('DRAFT', $mailMessage->labels, true);
        $mailMessage->isUnread = in_array('UNREAD', $mailMessage->labels, true);
        $mailMessage->webLink = static::buildMailThreadWebLink($mailMessage->threadId);
        static::addAttachmentsOfPart($mailMessage, $gmailMessage->getPayload());
        $topMimeType = mb_strtolower((string)($gmailMessage->getPayload()?->getMimeType() ?: ($headers['content-type'] ?? '')));
        if (str_starts_with(trim($topMimeType), 'multipart/mixed')) {
            $mailMessage->hasAttachments = true;
        }
        if ($withBody) {
            $mailMessage->bodyText = static::shorten(static::extractPlainText($gmailMessage->getPayload()), static::MAXIMUM_BODY_CHARACTERS);
        }
        return $mailMessage;
    }

    /** The thread on the provider's own page; null without a thread id. */
    public static function buildMailThreadWebLink(?string $threadId): ?string
    {
        return $threadId !== null && $threadId !== '' ? 'https://mail.google.com/mail/#all/' . rawurlencode($threadId) : null;
    }

    /**
     * Where the owner finds a saved draft on the provider's own page: the thread a reply draft belongs to (the draft
     * shows in it), else the drafts folder.
     */
    public static function buildMailDraftWebLink(?string $threadId): string
    {
        return static::buildMailThreadWebLink($threadId) ?? 'https://mail.google.com/mail/#drafts';
    }

    /**
     * Adds every part with a file name below `$messagePart` as an attachment (its part id, name, type and size; never
     * the bytes). Depth-limited like the text extraction.
     */
    protected static function addAttachmentsOfPart(AgentConnectionMailMessage $mailMessage, ?GoogleGmail\MessagePart $messagePart, int $depth = 0): void
    {
        if ($messagePart === null || $depth > static::MAXIMUM_MIME_DEPTH) {
            return;
        }
        $mimeType = mb_strtolower((string)$messagePart->getMimeType());
        $partId = (string)$messagePart->getPartId();
        $partHeaders = static::readPartHeaders($messagePart);
        $disposition = isset($partHeaders['content-disposition']) ? trim(explode(';', $partHeaders['content-disposition'])[0]) : null;
        $contentId = $partHeaders['content-id'] ?? null;
        $isInline = AgentConnectionMailAttachment::isInlinePart($disposition, $mimeType, $contentId);
        $fileName = static::chooseFileNameOfPart($messagePart);
        // since 0.43.0: an unnamed picture in the text and an unnamed mail in the mail are listed under a generated name
        if ($fileName === '' && $partId !== '' && ($isInline || $mimeType === 'message/rfc822')) {
            $fileName = AgentConnectionMailAttachment::buildGeneratedFileName($partId, $mimeType, static::findInnerSubjectOfMessagePart($messagePart));
        }
        if ($fileName !== '') {
            $mailMessage->addAttachment(AgentConnectionMailAttachment::of(
                $partId !== '' ? $partId : $fileName,
                $fileName,
                $mimeType,
                $messagePart->getBody()?->getSize() !== null ? (int)$messagePart->getBody()->getSize() : null
            )->withPlacement($isInline, $contentId));
        }
        // a mail in the mail is ONE file (its .eml); its own parts are not attachments of this mail
        if ($mimeType === 'message/rfc822') {
            return;
        }
        foreach ($messagePart->getParts() ?? [] as $childPart) {
            static::addAttachmentsOfPart($mailMessage, $childPart, $depth + 1);
        }
    }

    /** @return array<string, string> the part's own headers, lower-case names, the first of each */
    protected static function readPartHeaders(GoogleGmail\MessagePart $messagePart): array
    {
        $partHeaders = [];
        foreach ($messagePart->getHeaders() ?? [] as $header) {
            $partHeaders[mb_strtolower(trim((string)$header->getName()))] ??= (string)$header->getValue();
        }
        return $partHeaders;
    }

    /** The Subject of a mail in the mail (Gmail lists the inner message's headers on its first child part); null without one */
    protected static function findInnerSubjectOfMessagePart(GoogleGmail\MessagePart $messagePart): ?string
    {
        foreach ([$messagePart, ...($messagePart->getParts() ?? [])] as $candidatePart) {
            $subject = static::readPartHeaders($candidatePart)['subject'] ?? null;
            if ($subject !== null && trim($subject) !== '') {
                return $subject;
            }
        }
        return null;
    }

    /**
     * The declared name of a part ({@see AgentConnectionMailAttachmentFileName::chooseDeclaredFileName()}): the
     * `Content-Disposition` `filename` (RFC 2231 decoded), else the `Content-Type` `name` (RFC 2047 decoded), else
     * Gmail's `filename` (which is `attachment` for parts that name none); empty for a part without any.
     */
    protected static function chooseFileNameOfPart(GoogleGmail\MessagePart $messagePart): string
    {
        $contentDispositionHeader = null;
        $contentTypeHeader = null;
        foreach ($messagePart->getHeaders() ?? [] as $header) {
            $headerName = mb_strtolower(trim((string)$header->getName()));
            if ($headerName === 'content-disposition') {
                $contentDispositionHeader ??= (string)$header->getValue();
            } elseif ($headerName === 'content-type') {
                $contentTypeHeader ??= (string)$header->getValue();
            }
        }
        return AgentConnectionMailAttachmentFileName::chooseDeclaredFileNameFromHeaders(
            $contentDispositionHeader,
            $contentTypeHeader,
            (string)$messagePart->getFilename()
        );
    }

    protected static function extractPlainText(?GoogleGmail\MessagePart $messagePart, int $depth = 0): string
    {
        if ($messagePart === null || $depth > static::MAXIMUM_MIME_DEPTH) {
            return '';
        }
        $mimeType = (string)$messagePart->getMimeType();
        if ($mimeType === 'text/plain' && $messagePart->getBody()?->getData() !== null) {
            return static::base64UrlDecode((string)$messagePart->getBody()->getData());
        }
        $htmlFallback = '';
        foreach ($messagePart->getParts() ?? [] as $childPart) {
            $childText = static::extractPlainText($childPart, $depth + 1);
            if ($childText !== '' && $childPart->getMimeType() !== 'text/html') {
                return $childText;
            }
            if ($childPart->getMimeType() === 'text/html' && $childPart->getBody()?->getData() !== null) {
                $htmlFallback = AgentConnectionHtmlTextExtractor::extractVisibleText(static::base64UrlDecode((string)$childPart->getBody()->getData()));
            }
        }
        if ($htmlFallback === '' && $mimeType === 'text/html' && $messagePart->getBody()?->getData() !== null) {
            $htmlFallback = AgentConnectionHtmlTextExtractor::extractVisibleText(static::base64UrlDecode((string)$messagePart->getBody()->getData()));
        }
        return $htmlFallback;
    }
}
