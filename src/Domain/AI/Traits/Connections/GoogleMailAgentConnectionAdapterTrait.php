<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMailAttachmentTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionHtmlTextExtractor;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder;
use Google\Service\Exception as GoogleServiceException;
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

    public function searchMail(string $query, int $maximumResults): AgentConnectionMailMessages
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $mailMessages = new AgentConnectionMailMessages();
        $listAnswer = $gmail->users_messages->listUsersMessages('me', ['q' => $query, 'maxResults' => max(1, min(50, $maximumResults))]);
        foreach ($listAnswer->getMessages() ?? [] as $listedMessage) {
            $gmailMessage = $gmail->users_messages->get('me', $listedMessage->getId(), ['format' => 'metadata', 'metadataHeaders' => ['From', 'To', 'Cc', 'Subject', 'Date', 'Message-ID', 'Authentication-Results', 'Content-Type']]);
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
        $fileName = $messagePart !== null ? static::chooseFileNameOfPart($messagePart) : '';
        if ($messagePart === null || $fileName === '') {
            return null;
        }
        $mailAttachment = AgentConnectionMailAttachment::of(
            $attachmentId,
            $fileName,
            (string)$messagePart->getMimeType(),
            $messagePart->getBody()?->getSize() !== null ? (int)$messagePart->getBody()->getSize() : null
        );
        if ($mailAttachment->isKnownToBeLargerThan($maximumBytes)) {
            throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
        }
        $gmailAttachmentId = (string)$messagePart->getBody()?->getAttachmentId();
        try {
            $encodedData = $gmailAttachmentId !== ''
                ? (string)$gmail->users_messages_attachments->get('me', $messageId, $gmailAttachmentId)->getData()
                : (string)$messagePart->getBody()?->getData();
        } catch (GoogleServiceException $googleServiceException) {
            if (in_array($googleServiceException->getCode(), static::GMAIL_UNKNOWN_ID_STATUSES, true)) {
                return null;   // deleted between the two reads
            }
            throw $googleServiceException;
        }
        $content = static::base64UrlDecode($encodedData);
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
        $gmailMessage = new GoogleGmail\Message();
        $gmailMessage->setRaw(static::base64UrlEncode(AgentConnectionMimeMessageBuilder::build($mailDraft, (string)$this->requireConnection()->externalAddress, null, true)));
        if ($mailDraft->threadId !== null) {
            $gmailMessage->setThreadId($mailDraft->threadId);
        }
        $gmailDraft = new GoogleGmail\Draft();
        $gmailDraft->setMessage($gmailMessage);
        $createdDraft = $gmail->users_drafts->create('me', $gmailDraft);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$createdDraft->getId();
        $sendResult->threadId = $createdDraft->getMessage()?->getThreadId();
        return $sendResult;
    }

    public function sendMail(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        $gmail = new GoogleGmail($this->getAuthorizedClient());
        $gmailMessage = new GoogleGmail\Message();
        $gmailMessage->setRaw(static::base64UrlEncode(AgentConnectionMimeMessageBuilder::build($mailDraft, (string)$this->requireConnection()->externalAddress, null, true)));
        if ($mailDraft->threadId !== null) {
            $gmailMessage->setThreadId($mailDraft->threadId);
        }
        $sentMessage = $gmail->users_messages->send('me', $gmailMessage);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$sentMessage->getId();
        $sendResult->threadId = $sentMessage->getThreadId();
        return $sendResult;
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
        $fileName = static::chooseFileNameOfPart($messagePart);
        if ($fileName !== '') {
            $partId = (string)$messagePart->getPartId();
            $mailMessage->addAttachment(AgentConnectionMailAttachment::of(
                $partId !== '' ? $partId : $fileName,
                $fileName,
                (string)$messagePart->getMimeType(),
                $messagePart->getBody()?->getSize() !== null ? (int)$messagePart->getBody()->getSize() : null
            ));
        }
        foreach ($messagePart->getParts() ?? [] as $childPart) {
            static::addAttachmentsOfPart($mailMessage, $childPart, $depth + 1);
        }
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
