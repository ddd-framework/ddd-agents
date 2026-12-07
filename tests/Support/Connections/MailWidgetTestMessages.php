<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Infrastructure\Base\DateTime\DateTime;

/** The mails and the connection the mail widget tests build their widgets of */
trait MailWidgetTestMessages
{
    protected static function buildMailConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 12;
        $agentConnection->displayName = 'Anna (Google)';
        $agentConnection->externalAddress = 'anna@example.org';
        $agentConnection->provider = AgentConnection::PROVIDER_GOOGLE;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = 1;
        return $agentConnection;
    }

    protected static function buildMailMessage(string $messageId, string $sentAt = '2026-12-07T09:12:00+01:00', string $threadId = 'thread-1'): AgentConnectionMailMessage
    {
        $mailMessage = new AgentConnectionMailMessage();
        $mailMessage->messageId = $messageId;
        $mailMessage->threadId = $threadId;
        $mailMessage->applyFromHeader('Lena Berg <lena@example.org>');
        $mailMessage->to = ['anna@example.org'];
        $mailMessage->subject = 'Offer for the wedding cake';
        $mailMessage->snippet = 'Thank you for the offer';
        $mailMessage->bodyText = "Hello Anna,\n\nthank you for the offer.";
        $mailMessage->sentAt = DateTime::fromString($sentAt);
        $mailMessage->isUnread = true;
        $mailMessage->senderAuthenticated = true;
        $mailMessage->webLink = 'https://mail.example.org/thread/' . $threadId;
        return $mailMessage;
    }

    protected static function buildAttachment(string $attachmentId, string $fileName): AgentConnectionMailAttachment
    {
        return AgentConnectionMailAttachment::of($attachmentId, $fileName, 'application/pdf', 245760);
    }
}
