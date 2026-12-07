<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of `showConnections`: which connections the owner now sees as the `ConnectionStatus` overview, or why
 * nothing was shown. What the model does next is the platform note, never part of the screened result.
 */
class AgentConnectionsShowMcpResponseDto extends RestResponseDto implements MCPToolResponsePlatformNoteProvider
{
    /** The platform note after the overview was written. */
    public const string SHOWN_GUIDANCE_LINE = 'The owner sees the connections as a live overview in the chat: add at most one short line, never repeat the levels or statuses.';

    /** @var int[] The connections the overview shows, in order */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $shownConnectionIds = [];

    /** @var string What happened, as a fact */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $note = '';

    /** @var string|null The note for the model when the overview could not be written into the chat (a phone call, a sub-task) */
    public ?string $dictationNote = null;

    public function buildPlatformNoteForModel(): ?string
    {
        if ($this->shownConnectionIds === []) {
            return null;
        }
        return $this->dictationNote ?? self::SHOWN_GUIDANCE_LINE;
    }
}
