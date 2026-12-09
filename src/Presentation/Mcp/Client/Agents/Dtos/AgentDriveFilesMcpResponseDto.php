<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseOutcomeProvider;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeFileReference;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeTarget;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Drives\AgentDriveCopyTargetResults;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of the drive tools: the files (one line each), the mounts when listed, the next page and a note. The
 * platform's own guidance (a compute hint, the places not mounted) goes beside the result ({@see buildPlatformNoteForModel()}):
 * inside it the injection screening reads it as an instruction to an assistant.
 */
class AgentDriveFilesMcpResponseDto extends RestResponseDto implements LlmMarkdownRenderable, MCPToolResponsePlatformNoteProvider, MCPToolResponseOutcomeProvider
{
    /** The reason code of an entry a write left out (its line names path and reason in words) */
    public const string OUTCOME_REASON_NOT_SAVED = 'NOT_SAVED';

    /** @var string|null The action key of a writing tool (`files.copied`); null for a read: no outcome */
    protected ?string $outcomeActionKey = null;

    protected ?ToolCallOutcomeTarget $outcomeTarget = null;
    /** The platform note of a listing with more entries (the result names the cursor: `more: cursor "…"`). */
    public const string NEXT_PAGE_GUIDANCE_LINE = 'More entries exist: call the tool again with the same arguments and `cursor` set to the cursor of the "more:" line.';

    /** @var string[] The platform's guidance for the model, beside the result */
    protected array $guidanceLines = [];

    /** @var string|null The listed folder's workspace path */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $path = null;

    /** @var AgentDriveFiles|null The files and folders */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentDriveFiles $files = null;

    /** @var AgentDriveMounts|null The mounts (listing of `drivespaces`) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentDriveMounts $mounts = null;

    /** @var string|null Pass it as `cursor` for the next page */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $nextCursor = null;

    /** @var int|null Entries of the folder in total */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $totalCount = null;

    /** @var string[] Files that were not written, with the reason */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public array $refusedLines = [];

    /** @var AgentDriveCopyTargetResults|null One result per target of a `copyFiles` call with several targets (`copies`) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentDriveCopyTargetResults $targets = null;

    /** @var string|null What happened, for the model */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $note = null;

    public function toLlmMarkdown(): string
    {
        $markdownLines = [];
        if ($this->note !== null && $this->note !== '') {
            $markdownLines[] = $this->note;
        }
        if ($this->mounts !== null) {
            $markdownLines[] = $this->mounts->count() > 0 ? $this->mounts->buildStateLines() : '(no drive mounted)';
        }
        if ($this->files !== null) {
            if ($this->path !== null) {
                $markdownLines[] = ($this->path === '' ? '(own drive root)' : $this->path . '/')
                    . ($this->totalCount !== null ? ' · ' . $this->totalCount . ' entries' : '');
            }
            $markdownLines[] = $this->files->toLlmMarkdown();
        }
        if ($this->targets !== null) {
            // several targets: each with its own files and refused entries
            $markdownLines[] = $this->targets->toLlmMarkdown();
        } else {
            foreach ($this->refusedLines as $refusedLine) {
                $markdownLines[] = 'not saved: ' . $refusedLine;
            }
        }
        if ($this->nextCursor !== null) {
            // a fact in the result; how to read the next page is the platform note
            $markdownLines[] = 'more: cursor "' . $this->nextCursor . '"';
        }
        return implode("\n", $markdownLines);
    }

    /**
     * Marks the answer of a writing tool: the call's outcome for the conversation view names the action, the target,
     * the stored files and each entry left out. The text the model reads does not change.
     */
    public function reportOutcomeAs(string $actionKey, ?ToolCallOutcomeTarget $toolCallOutcomeTarget = null): void
    {
        $this->outcomeActionKey = $actionKey;
        $this->outcomeTarget = $toolCallOutcomeTarget;
    }

    public function buildToolCallOutcome(): ?ToolCallOutcome
    {
        if ($this->outcomeActionKey === null) {
            return null;
        }
        $storedFiles = [];
        foreach ($this->files?->getElements() ?? [] as $agentDriveFile) {
            if (!$agentDriveFile->isFolder) {
                $storedFiles[] = $agentDriveFile;
            }
        }
        $status = match (true) {
            $storedFiles !== [] && $this->refusedLines === [] => ToolCallOutcome::STATUS_DONE,
            $storedFiles !== [] => ToolCallOutcome::STATUS_PARTIAL,
            $this->refusedLines !== [] => ToolCallOutcome::STATUS_FAILED,
            default => ToolCallOutcome::STATUS_NOTHING,
        };
        $toolCallOutcome = ToolCallOutcome::of($this->outcomeActionKey, $status, $this->outcomeTarget);
        $toolCallOutcome->addCount('files', count($storedFiles));
        foreach ($this->refusedLines as $refusedLine) {
            $separatorPosition = strpos($refusedLine, ': ');
            $toolCallOutcome->addIssue(null, $separatorPosition !== false ? substr($refusedLine, 0, $separatorPosition) : $refusedLine, self::OUTCOME_REASON_NOT_SAVED);
        }
        foreach ($storedFiles as $agentDriveFile) {
            $driveNodeId = preg_match('#^drive/(\d+)$#', $agentDriveFile->reference, $referenceMatch) === 1 ? (int)$referenceMatch[1] : null;
            $toolCallOutcomeFileReference = ToolCallOutcomeFileReference::of($agentDriveFile->path, null, $agentDriveFile->sizeBytes, $agentDriveFile->contentType, $driveNodeId, $agentDriveFile->storeName !== '' ? $agentDriveFile->storeName : null);
            $toolCallOutcome->addFileReference($toolCallOutcomeFileReference);
        }
        return $toolCallOutcome;
    }

    public function addGuidanceLine(?string $guidanceLine): void
    {
        if ($guidanceLine !== null && trim($guidanceLine) !== '') {
            $this->guidanceLines[] = $guidanceLine;
        }
    }

    public function buildPlatformNoteForModel(): ?string
    {
        $noteLines = $this->guidanceLines;
        if ($this->nextCursor !== null) {
            $noteLines[] = self::NEXT_PAGE_GUIDANCE_LINE;
        }
        if ($this->mounts !== null) {
            array_push($noteLines, ...$this->mounts->buildOmissionNoteLines());
        }
        return $noteLines !== [] ? implode("\n", $noteLines) : null;
    }

}
