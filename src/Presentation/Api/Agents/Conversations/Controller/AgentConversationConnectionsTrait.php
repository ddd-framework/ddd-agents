<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\Connections\AIConversationConnectionsGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\Connections\AIConversationConnectionsGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;

/**
 * The live read of the `ConnectionStatus` widget: the connections its block names, as the viewer reaches them in the
 * conversation's space (status, levels per capability, the lower-level note, the last error, whether the viewer may
 * manage them). Its own trait, like every route a package update adds: an application mounts it in the controller of
 * its chat; without it the widget shows the block's facts only (no live state).
 */
trait AgentConversationConnectionsTrait
{
    use AgentConversationControllerHooksTrait;

    /**
     * The connections a ConnectionStatus widget names, read live for the signed-in viewer of the conversation. A
     * connection the viewer does not reach in the conversation's space is left out.
     *
     * @throws ForbiddenException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     */
    #[Get('/{aiConversationId}/connections', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Connections')]
    public function getConversationConnections(
        AIConversationConnectionsGetRequestDto $requestDto,
        AgentConnectionsService $agentConnectionsService,
        AIConversationsService $aiConversationsService
    ): AIConversationConnectionsGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $aiConversationsService->throwErrors = true;
        $aiConversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        $viewerAccountId = AuthService::instance()->getAccount()?->id;
        if ($viewerAccountId === null) {
            throw new ForbiddenException('Only a signed-in reader of the conversation reads its connections.');
        }
        $agentConnectionReach = AgentConnectionReach::inSpace(isset($aiConversation->agentSpaceId) ? $aiConversation->agentSpaceId : null);
        $agentConnectionReach->aIConversationId = (int)$aiConversation->id;
        $responseDto = new AIConversationConnectionsGetResponseDto();
        $responseDto->connections = $agentConnectionsService->buildStatusViews($requestDto->getConnectionIdList(), (int)$viewerAccountId, $agentConnectionReach);
        return $responseDto;
    }
}
