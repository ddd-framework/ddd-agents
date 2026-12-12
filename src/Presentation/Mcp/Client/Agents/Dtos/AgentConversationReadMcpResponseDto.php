<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentClock;
use DDD\Domain\AI\Entities\Conversations\Recall\AgentConversationRecallTranscript;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The result of `readConversation`: one header line (conversation, space, owner, the next page) and the title and the
 * dialogue of the page as one untrusted passage. Stored text never stands outside a mark: the screening of a result
 * with a marked passage reads only the marked text, so the title goes into the passage and the owner's label
 * ({@see \DDD\Domain\AI\Services\Conversations\AgentConversationRecallService::describeOwnerOfConversation()}, a host
 * may name a person) into a mark of its own.
 */
class AgentConversationReadMcpResponseDto extends RestResponseDto implements LlmMarkdownRenderable, MCPToolResponsePlatformNoteProvider
{
    /** @var AgentConversationRecallTranscript The page read */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConversationRecallTranscript $transcript;

    /** @var string The source of the mark around the owner's label */
    public const string OWNER_LABEL_SOURCE = 'the name of the conversation\'s owner';

    public static function forTranscript(AgentConversationRecallTranscript $transcript): static
    {
        $responseDto = new static();
        $responseDto->transcript = $transcript;
        return $responseDto;
    }

    public function toLlmMarkdown(): string
    {
        $row = $this->transcript->conversation;
        $headParts = ['conversation #' . $row->conversationId, 'space: ' . $row->agentSpace];
        if ($row->owner !== null) {
            $headParts[] = 'of: ' . ToolResultUntrustedSegments::wrapSingleLine(static::OWNER_LABEL_SOURCE, $row->owner) . ' (not the owner\'s own conversation)';
        }
        if ($this->transcript->aroundIndex !== null) {
            $headParts[] = 'around message ' . $this->transcript->aroundIndex;
        }
        $headParts[] = $this->transcript->nextFromIndex !== null ? 'more: fromIndex ' . $this->transcript->nextFromIndex : 'end of conversation';
        $lines = [implode(' · ', $headParts)];
        if ($this->transcript->messages->isEmpty()) {
            $lines[] = 'No messages from this index on.';
            return implode("\n", $lines);
        }
        $dialogue = [];
        if ($row->title !== null && $row->title !== '') {
            $dialogue[] = 'Title: ' . str_replace("\n", ' ', $row->title);
        }
        foreach ($this->transcript->messages->getElements() as $message) {
            $when = $message->created !== null ? ' (' . AgentClock::formatMoment($message->created) . ')' : '';
            $matchMark = $this->transcript->aroundIndex === $message->indexInConversation ? ' (the match)' : '';
            $dialogue[] = '[' . $message->indexInConversation . '] ' . $message->role . $when . $matchMark . ': ' . $message->text;
        }
        $lines[] = ToolResultUntrustedSegments::wrap('conversation #' . $row->conversationId, implode("\n", $dialogue));
        return implode("\n", $lines);
    }

    public function buildPlatformNoteForModel(): ?string
    {
        return !$this->transcript->messages->isEmpty() ? ToolResultUntrustedSegments::READING_RULE : null;
    }
}
