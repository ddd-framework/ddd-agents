<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of `listConnections`: the connections usable here and, outside production, the recipients that receive
 * anything. Facts only: how to pass a `lowerLevelNote` on and how to draft for a refused recipient is the platform
 * note ({@see buildPlatformNoteForModel()}) — inside the screened result it reads as an instruction aimed at an AI.
 */
class AgentConnectionsListMcpResponseDto extends RestResponseDto implements MCPToolResponsePlatformNoteProvider
{
    /** The platform note beside a connection whose `lowerLevelNote` is set. */
    public const string LOWER_LEVEL_NOTE_GUIDANCE_LINE = 'A `lowerLevelNote` names why a level is lower here and what helps: tell the owner exactly that, in their words. Never say that someone has to switch the access on. A step the owner asks for at a level that is OFF or too low here: call its tool anyway; it does nothing and says why. Point to a button only when the refusal says one is shown (only the connection\'s owner gets one); anyone else asks the connection\'s owner.';

    /** The platform note beside the stage's recipients outside production. */
    public const string STAGE_RECIPIENTS_GUIDANCE_LINE = 'Outside production prepare a draft anyway: name the refused recipients in the same message and leave them out.';

    /** @var AgentConnectionSummaryDto[] Every connection usable here, of every provider and mode */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $connections = [];

    /**
     * @var string|null Outside production: only these recipients receive anything that is sent (mail, invitations,
     *     chat posts); every other address is refused even with the level. Null in production.
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $stageRecipientNote = null;

    public function buildPlatformNoteForModel(): ?string
    {
        $noteLines = [];
        foreach ($this->connections as $agentConnectionSummaryDto) {
            if ($agentConnectionSummaryDto->lowerLevelNote !== null) {
                $noteLines[] = self::LOWER_LEVEL_NOTE_GUIDANCE_LINE;
                break;
            }
        }
        if ($this->stageRecipientNote !== null) {
            $noteLines[] = self::STAGE_RECIPIENTS_GUIDANCE_LINE;
        }
        return $noteLines !== [] ? implode("\n", $noteLines) : null;
    }
}
