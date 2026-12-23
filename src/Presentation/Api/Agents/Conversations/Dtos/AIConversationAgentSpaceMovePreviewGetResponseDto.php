<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceMovePreview;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * What a move of the conversation into the target space would leave behind
 * ({@see \DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceMovePreview}); nothing was changed.
 */
class AIConversationAgentSpaceMovePreviewGetResponseDto extends RestResponseDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $aiConversationId;

    /** @var string|null The key of the target when it is an anchored space */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $targetAgentSpaceKey = null;

    /** @var int|null The id of the target space; null while an anchored target is not created yet */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $targetAgentSpaceId = null;

    /** @var string|null Why the move is not possible; null = it is (after the confirmation when one is required) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $reasonAgainstMove = null;

    /** @var bool Whether the move needs `confirmSharing` (others will read the whole conversation) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isSharingConfirmationRequired = false;

    /** @var bool Whether others than the owner read the conversation in the target space */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isTargetReadByOthers = false;

    /** @var int The files the conversation names that the target space does not show (they stay behind) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $fileReferencesStayingBehindCount = 0;

    /** @var bool False when a file store could not answer (its files are counted as staying behind) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isFileCountComplete = true;

    /** @var string[] The names of the connections the conversation can use now that the target space does not reach */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $connectionNamesNotUsableInTarget = [];

    /** @var bool Whether memories of the source space stay behind (memories never move) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $sourceSpaceMemoriesStayBehind = false;

    public static function fromAgentSpaceMovePreview(AgentSpaceMovePreview $agentSpaceMovePreview): static
    {
        $responseDto = new static();
        $responseDto->aiConversationId = $agentSpaceMovePreview->aiConversationId;
        $responseDto->targetAgentSpaceKey = $agentSpaceMovePreview->targetAgentSpaceKey;
        $responseDto->targetAgentSpaceId = $agentSpaceMovePreview->targetAgentSpaceId;
        $responseDto->reasonAgainstMove = $agentSpaceMovePreview->reasonAgainstMove;
        $responseDto->isSharingConfirmationRequired = $agentSpaceMovePreview->isSharingConfirmationRequired;
        $responseDto->isTargetReadByOthers = $agentSpaceMovePreview->isTargetReadByOthers;
        $responseDto->fileReferencesStayingBehindCount = $agentSpaceMovePreview->fileReferencesStayingBehindCount;
        $responseDto->isFileCountComplete = $agentSpaceMovePreview->isFileCountComplete;
        $responseDto->connectionNamesNotUsableInTarget = $agentSpaceMovePreview->connectionNamesNotUsableInTarget;
        $responseDto->sourceSpaceMemoriesStayBehind = $agentSpaceMovePreview->sourceSpaceMemoriesStayBehind;
        return $responseDto;
    }
}
