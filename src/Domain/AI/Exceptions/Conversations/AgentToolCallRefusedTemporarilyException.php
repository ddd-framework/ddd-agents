<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations;

use DDD\Infrastructure\Exceptions\BadRequestException;

/**
 * A tool refused a call for now: nothing was run, and the same call can run later, once what refused it changed (a
 * limit of running work, a busy resource) — never an error of the input. The message is written for the model: what
 * refused the call and when it can run. The MCP executor answers it as a temporary refusal
 * ({@see \DDD\Presentation\Mcp\Dtos\MCPToolResponse::temporaryRefusal()}): the text without the failure prefix, the call
 * marked {@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$wasRefusedTemporarily}. A BadRequestException,
 * so a caller over HTTP gets a 400 with the same text.
 */
class AgentToolCallRefusedTemporarilyException extends BadRequestException
{
}
