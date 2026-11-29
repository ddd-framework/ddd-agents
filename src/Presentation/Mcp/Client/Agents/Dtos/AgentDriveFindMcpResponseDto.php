<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The answer of `findFiles`: per place its identity line and its hits, what was left out, and the continuation. */
class AgentDriveFindMcpResponseDto extends RestResponseDto implements LlmMarkdownRenderable
{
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
            $markdownLines[] = 'More hits: call findFiles again with continuation "' . $this->continuation . '".';
        }
        return implode("\n", $markdownLines);
    }
}
