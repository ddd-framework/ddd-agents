<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * Declares that a call of an #[MCPTool] is a BULK call whose arguments and result the model needs only while its turn
 * runs: once a later owner turn started, the call goes on the wire as ONE line each — arguments `{"compacted":true}`,
 * the result {@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::buildCompactedResultLine()} (the tool and
 * the file references it made; the files are in the drive). A picture prompt of 2,000 characters and a multi-line
 * result of each of 30 picture calls would otherwise ride in every later turn's input. The compaction lands at the turn
 * boundary, once (a running turn keeps its calls verbatim, the prompt cache with them); the frozen part of a
 * Messages-API history is never rewritten.
 *
 *   #[MCPTool, MCPToolCompactedAfterTurn('the pictures are files in the drive; the prompt is spent')]
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class MCPToolCompactedAfterTurn
{
    public function __construct(public string $reason = '')
    {
    }
}
