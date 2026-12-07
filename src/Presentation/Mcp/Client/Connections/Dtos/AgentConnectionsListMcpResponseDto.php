<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of `listConnections`: the connections usable here, each with the recipients a send through it may reach
 * (`recipients`). Facts only: how to pass a `lowerLevelNote` on and how to draft for a refused recipient is the
 * platform note ({@see buildPlatformNoteForModel()}) — inside the screened result it reads as an instruction aimed at
 * an AI.
 */
class AgentConnectionsListMcpResponseDto extends RestResponseDto implements MCPToolResponsePlatformNoteProvider
{
    /** The platform note beside a connection whose `lowerLevelNote` is set. */
    public const string LOWER_LEVEL_NOTE_GUIDANCE_LINE = 'A `lowerLevelNote` names why a level is lower here and what helps: tell the owner exactly that, in their words. Never say that someone has to switch the access on. A step the owner asks for at a level that is OFF or too low here: call its tool anyway; it does nothing and says why. Point to a button only when the refusal says one is shown (only the connection\'s owner gets one); anyone else asks the connection\'s owner.';

    /** The platform note beside a connection whose `recipients` is not "any address" (a stage allow-list, an eval run). */
    public const string STAGE_RECIPIENTS_GUIDANCE_LINE = 'Each connection\'s `recipients` holds for that connection only. A recipient it does not name: prepare a draft anyway, name the refused recipients in the same message and leave them out.';

    /** @var AgentConnectionSummaryDto[] Every connection usable here, of every provider and mode */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $connections = [];

    public function buildPlatformNoteForModel(): ?string
    {
        $noteLines = [];
        foreach ($this->connections as $agentConnectionSummaryDto) {
            if ($agentConnectionSummaryDto->lowerLevelNote !== null) {
                $noteLines[] = self::LOWER_LEVEL_NOTE_GUIDANCE_LINE;
                break;
            }
        }
        foreach ($this->connections as $agentConnectionSummaryDto) {
            if ($agentConnectionSummaryDto->recipients !== null && $agentConnectionSummaryDto->recipients !== AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS) {
                $noteLines[] = self::STAGE_RECIPIENTS_GUIDANCE_LINE;
                break;
            }
        }
        return $noteLines !== [] ? implode("\n", $noteLines) : null;
    }
}
