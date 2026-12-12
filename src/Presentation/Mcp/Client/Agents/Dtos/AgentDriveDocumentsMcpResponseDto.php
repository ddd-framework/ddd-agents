<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The result of `readDocuments`: one line with the counts, then every document read as `readDocument` answers it
 * (header line with its path, its text as one untrusted passage), then one line per document that could not be read.
 * A failing document never stops the others.
 *
 * Example:
 *   2 documents read · 1 not read
 *   <untrusted-content source="drive path">drivespaces/Sales/Invoices/R-01.pdf</untrusted-content> · document 3f9a0c1d22e4 · PDF · pages 1–1 of 1
 *   <untrusted-content source="drive document">
 *   …
 *   </untrusted-content>
 *   …
 *   Not read: external/77: no such file
 */
class AgentDriveDocumentsMcpResponseDto extends RestResponseDto implements LlmMarkdownRenderable, MCPToolResponsePlatformNoteProvider
{
    /** @var string[] The platform's guidance for the model (how to read more), beside the result: never screened */
    protected array $guidanceLines = [];

    /** @var int The documents read */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $readCount = 0;

    /** @var int The documents that could not be read (each has a line in `failures`) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $failedCount = 0;

    /** @var string Every document read: its header line and its text as one untrusted passage */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $text = '';

    /** @var string[] One line per document not read: the path as given and the reason */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $failures = [];

    /** @var string|null A note for the reader (the share of text each document got) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $note = null;

    public function addDocument(AgentDriveDocumentMcpResponseDto $agentDriveDocumentMcpResponseDto): void
    {
        $documentMarkdown = $agentDriveDocumentMcpResponseDto->toLlmMarkdown();
        $this->text = $this->text === '' ? $documentMarkdown : $this->text . "\n\n" . $documentMarkdown;
        $this->readCount++;
    }

    public function addFailure(string $pathArgument, string $reason): void
    {
        $this->failures[] = $pathArgument . ': ' . $reason;
        $this->failedCount++;
    }

    public function toLlmMarkdown(): string
    {
        $headLine = sprintf('%d document%s read', $this->readCount, $this->readCount === 1 ? '' : 's');
        if ($this->failedCount > 0) {
            $headLine .= sprintf(' · %d not read', $this->failedCount);
        }
        $lines = [$headLine];
        if ($this->note !== null && $this->note !== '') {
            $lines[] = $this->note;
        }
        if ($this->text !== '') {
            $lines[] = $this->text;
        }
        foreach ($this->failures as $failureLine) {
            $lines[] = 'Not read: ' . $failureLine;
        }
        return implode("\n", $lines);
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
        if (str_contains($this->text, ToolResultUntrustedSegments::OPENING_TAG)) {
            $noteLines[] = ToolResultUntrustedSegments::READING_RULE;
        }
        return $noteLines !== [] ? implode("\n", $noteLines) : null;
    }
}
