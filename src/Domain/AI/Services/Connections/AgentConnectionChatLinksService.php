<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Infrastructure\Services\Service;

/**
 * Which Markdown links of a chat post keep their label (plan 06, links). A label hides where a link goes, so in a chat
 * a label is kept only for a URL a person or a tool result showed: a URL an owner message or a stored tool result of
 * the conversation holds. A link the model built (`[Rechnung](https://elsewhere.example/…)`) is posted as the raw URL
 * ({@see \DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter::escapeTextAsMrkdwn()}). A host
 * path (`/admin/…`) is the application's own screen and always keeps its label.
 */
class AgentConnectionChatLinksService extends Service
{
    /** @var string The Markdown links of a text with an http(s) target: 1 = label, 2 = URL */
    public const string MARKDOWN_HTTP_LINK_PATTERN = '/\[([^\]\n]+)\]\((https?:\/\/[^\s)|]+)\)/u';

    /** Whether the text holds a Markdown link with an http(s) target (only then the conversation is read) */
    public static function hasMarkdownHttpLink(string $text): bool
    {
        return preg_match(static::MARKDOWN_HTTP_LINK_PATTERN, $text) === 1;
    }

    /**
     * The http(s) URLs of the text's Markdown links that an owner message or a tool result of `$conversationMessages`
     * holds (exactly, or JSON-escaped in a stored result); none without messages.
     *
     * @return string[]
     */
    public function findLabelledLinkUrlsOfText(string $text, ?AIConversationMessages $conversationMessages): array
    {
        if ($conversationMessages === null || preg_match_all(static::MARKDOWN_HTTP_LINK_PATTERN, $text, $matches) < 1) {
            return [];
        }
        $shownTexts = $this->collectOwnerAndToolResultTexts($conversationMessages);
        $labelledLinkUrls = [];
        foreach (array_unique($matches[2]) as $url) {
            if (str_contains($shownTexts, $url) || str_contains($shownTexts, str_replace('/', '\\/', $url))) {
                $labelledLinkUrls[] = $url;
            }
        }
        return $labelledLinkUrls;
    }

    /** The owner messages and the stored tool results of the conversation, joined (the texts a shown URL comes from) */
    protected function collectOwnerAndToolResultTexts(AIConversationMessages $conversationMessages): string
    {
        $texts = [];
        foreach ($conversationMessages->getElements() as $conversationMessage) {
            if ($conversationMessage->isOwnerText()) {
                $texts[] = (string)($conversationMessage->message ?? '');
            }
            if (isset($conversationMessage->toolCall)) {
                $texts[] = (string)($conversationMessage->toolCall->result ?? '');
            }
        }
        return implode("\n", $texts);
    }
}
