<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * Marks an #[MCPTool] method that fans out by itself: its result starts tool runs of its own (the pictures of
 * `generateImageSet`, one wave, one wake at its end). Such a tool is called directly, never as the tool run of a
 * `delegate` call: a tool run starts no tool runs, so the fan-out would be lost. The `delegate` spawn refuses such a
 * tool run with the text "call `<tool>` yourself, directly, not through delegate"
 * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRefusal::forToolThatStartsToolRunsOfItsOwn()});
 * read by tool name ({@see MCPToolAttributeCatalog}).
 *
 *   #[MCPTool, MCPToolStartsToolRunsOfItsOwn('one picture set, one wake at its end')]
 *   public function generateImageSet(AgentImageSetGenerateRequestDto $requestDto, AgentToolCallProvenance $callProvenance): MCPToolResponse {}
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class MCPToolStartsToolRunsOfItsOwn
{
    public function __construct(public string $reason = '')
    {
    }
}
