<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A chat post the agent sends: exactly what a person approves.
 */
class AgentConnectionChatPost extends ValueObject
{
    public string $channelId = '';
    public ?string $threadId = null;
    public string $text = '';
    /** @var AgentConnectionChatButtons|null buttons under the post (approvals) */
    public ?AgentConnectionChatButtons $buttons = null;

    public function addButton(AgentConnectionChatButton $chatButton): void
    {
        $this->buttons ??= new AgentConnectionChatButtons();
        $this->buttons->add($chatButton);
    }
    /** @var string|null An existing post that is replaced (a closed escalation shortened to its outcome) */
    public ?string $replacesMessageId = null;
    /** @var AgentConnectionChatPostFiles|null Files posted with the message (one message, several files) */
    public ?AgentConnectionChatPostFiles $files = null;

    /**
     * @var string[] The http(s) URLs of the text's Markdown links that keep their label in the chat: URLs an owner
     * message or a tool result of the conversation showed. Any other `[label](https://…)` is posted as the raw URL, so a
     * label the model wrote never hides where a link goes. A host path (`/admin/…`) always keeps its label.
     */
    public array $labelledLinkUrls = [];

    public function hasFiles(): bool
    {
        return $this->files !== null && $this->files->count() > 0;
    }

    /** Whether the application's flow rule wants a yes before one of the files reaches the channel */
    public function hasFileRequiringOwnerConsent(): bool
    {
        foreach ($this->files?->getElements() ?? [] as $chatPostFile) {
            if ($chatPostFile->requiresOwnerConsent) {
                return true;
            }
        }
        return false;
    }

    public function describeForApproval(): string
    {
        $description = 'Channel: ' . $this->channelId . ($this->threadId !== null ? ' (thread ' . $this->threadId . ')' : '') . "\n\n" . $this->text;
        if ($this->hasFiles()) {
            $fileLines = [];
            foreach ($this->files->getElements() as $chatPostFile) {
                $fileLines[] = '- ' . $chatPostFile->name . ($chatPostFile->sizeBytes !== null ? ' (' . number_format($chatPostFile->sizeBytes / 1024, 1, '.', '') . ' KB)' : '') . ' · ' . $chatPostFile->reference;
            }
            $description .= "\n\nFiles:\n" . implode("\n", $fileLines);
        }
        return $description;
    }
}
