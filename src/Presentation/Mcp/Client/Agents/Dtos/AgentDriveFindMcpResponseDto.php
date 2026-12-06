<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of `findFiles`: per place its identity line and its hits, what was left out, and the continuation. The
 * platform's guidance (what to do next, what to do on no hits) is the platform note, never part of the result: the
 * injection screening reads only the result and removed a "nothing found" answer for its instructions.
 */
class AgentDriveFindMcpResponseDto extends RestResponseDto implements LlmMarkdownRenderable, MCPToolResponsePlatformNoteProvider
{
    /** @var string[] The platform's guidance lines for the model (next steps with references and paths, hints, places not mounted) */
    protected array $guidanceLines = [];

    /** @var string[] The answer, line by line: a place line (`## …`) followed by its hits */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public array $lines = [];

    /** @var string|null Pass it as `continuation` with the same words and filters for more hits */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $continuation = null;

    /** @var string|null What the answer leaves out (cut, places not searched, filters not applied) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $note = null;

    public function toLlmMarkdown(): string
    {
        $markdownLines = $this->lines !== [] ? $this->lines : ['(nothing found)'];
        if ($this->note !== null && $this->note !== '') {
            $markdownLines[] = $this->note;
        }
        if ($this->continuation !== null) {
            $markdownLines[] = 'continuation: ' . $this->continuation;
        }
        return implode("\n", $markdownLines);
    }

    /** @param string[] $guidanceLines */
    public function setGuidanceLines(array $guidanceLines): void
    {
        $this->guidanceLines = array_values(array_filter(array_map('strval', $guidanceLines), static fn(string $line): bool => trim($line) !== ''));
    }

    public function buildPlatformNoteForModel(): ?string
    {
        $noteLines = $this->guidanceLines;
        if ($this->continuation !== null) {
            $noteLines[] = 'More hits: call findFiles again with the continuation of the result.';
        }
        return $noteLines !== [] ? implode("\n", $noteLines) : null;
    }
}
