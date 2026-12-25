<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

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

    /** @return string[] The names of the post's files, text-direction and invisible characters shown as `<U+XXXX>` */
    public function findFileNames(): array
    {
        $fileNames = [];
        foreach ($this->files?->getElements() ?? [] as $chatPostFile) {
            $fileNames[] = UnsafeNameCharacters::escapeUnsafeNameCharacters($chatPostFile->name);
        }
        return $fileNames;
    }

    /**
     * The data of the step preview `CHAT_POST` (the step widget shows the whole post by it, the approval card in a chat
     * thread names the files): the account and the target, the text the owner confirms and the files as resolved, never
     * their content. A text that would take the data over {@see AgentStepPreview::MAX_DATA_BYTES} is cut and marked
     * (`isTextCut`), so the owner's screen says that it shows the start only.
     *
     * @return array<string, mixed>
     */
    public function buildStepPreviewData(string $channelLabel, ?string $connectionName = null, ?string $provider = null): array
    {
        $previewFiles = [];
        foreach ($this->files?->getElements() ?? [] as $chatPostFile) {
            $previewFiles[] = ['name' => $chatPostFile->name, 'sizeBytes' => $chatPostFile->sizeBytes];
        }
        $previewData = [
            'channelId' => $this->channelId,
            'channelLabel' => $channelLabel,
            'threadId' => $this->threadId,
            'connectionName' => $connectionName,
            'provider' => $provider,
            'files' => $previewFiles,
            'text' => $this->text,
            'isTextCut' => false,
        ];
        $textBytes = strlen($this->text);
        while ($textBytes > 0 && !AgentStepPreview::fitsDataLimit($previewData)) {
            $textBytes = intdiv($textBytes * 3, 4);
            $previewData['text'] = mb_strcut($this->text, 0, $textBytes, 'UTF-8');
            $previewData['isTextCut'] = true;
        }
        return $previewData;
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
