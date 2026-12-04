<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HidePropertyOnSystemSerialization;

/**
 * The answer of the gates of one tool call ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::passGatesOfToolCall()}):
 * either the refusal the call's row carries ({@see $refusal}, the same result the call would get inline) or the pass
 * its body runs with ({@see $gatePass}). Exactly one of the two is set.
 *
 * @phpstan-consistent-constructor
 */
class MCPToolGateOutcome extends ValueObject
{
    /** The refusal of a gate (or of the eval and purpose blocks); null when the gates passed */
    public ?ToolResult $refusal = null;

    /** What the gates left for the body; null on a refusal */
    public ?MCPToolGatePass $gatePass = null;

    /** The provenance the gates ran under (in this process only): the body in the same process runs under it */
    #[HidePropertyOnSystemSerialization]
    protected ?AgentToolCallProvenance $agentToolCallProvenance = null;

    public static function refused(ToolResult $refusal): static
    {
        $mCPToolGateOutcome = new static();
        $mCPToolGateOutcome->refusal = $refusal;
        return $mCPToolGateOutcome;
    }

    public static function passed(MCPToolGatePass $mCPToolGatePass): static
    {
        $mCPToolGateOutcome = new static();
        $mCPToolGateOutcome->gatePass = $mCPToolGatePass;
        return $mCPToolGateOutcome;
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }

    public function withProvenance(AgentToolCallProvenance $agentToolCallProvenance): static
    {
        $this->agentToolCallProvenance = $agentToolCallProvenance;
        return $this;
    }

    public function getProvenance(): ?AgentToolCallProvenance
    {
        return $this->agentToolCallProvenance;
    }
}
