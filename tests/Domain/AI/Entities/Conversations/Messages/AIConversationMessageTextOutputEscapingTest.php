<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder;
use DDD\Presentation\Mcp\Agents\ConversationHtmlTranscript;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The message text is stored verbatim (no HTML purifier on the way in), so every HTML output of it escapes it: the
 * HTML transcript and the HTML part of an outgoing mail never carry a tag of the text.
 */
class AIConversationMessageTextOutputEscapingTest extends UnitTestCase
{
    protected const string OWNER_TEXT = 'drive pin drivespaces/<ordner>/<datei> <script>alert(1)</script><img src=x onerror=alert(2)>';

    public function testTheHtmlTranscriptEscapesTheMessageText(): void
    {
        $aiConversationMessage = new AIConversationMessage();
        $aiConversationMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $aiConversationMessage->role = AIConversationMessage::ROLE_USER;
        $aiConversationMessage->message = self::OWNER_TEXT;
        $aiConversationMessages = new AIConversationMessages();
        $aiConversationMessages->add($aiConversationMessage);
        $aiConversation = new AIConversation();
        $aiConversation->messages = $aiConversationMessages;

        $transcriptHtml = (new ConversationHtmlTranscript())->render($aiConversation);

        self::assertStringContainsString('drivespaces/&lt;ordner&gt;/&lt;datei&gt;', $transcriptHtml);
        self::assertStringNotContainsString('<script>alert', $transcriptHtml);
        self::assertStringNotContainsString('<img src=x', $transcriptHtml);
        self::assertStringNotContainsString('<ordner>', $transcriptHtml);
    }

    public function testTheHtmlPartOfAMailCarriesNoTagOfTheText(): void
    {
        $mailHtml = AgentConnectionMimeMessageBuilder::buildHtmlBody(self::OWNER_TEXT);

        self::assertStringNotContainsString('<script', $mailHtml);
        self::assertStringNotContainsString('<img', $mailHtml);
        self::assertStringNotContainsString('<ordner>', $mailHtml);
        self::assertStringContainsString('&lt;ordner&gt;', $mailHtml);
    }
}
