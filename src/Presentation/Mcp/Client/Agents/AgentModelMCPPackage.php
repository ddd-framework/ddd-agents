<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchContinuationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadRepliesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentTurnUntrustedReadsService;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentConversationModelSwitchRequestDto;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;

/**
 * The model of the conversation, switched in words: `switchConversationModel` takes a name or its short form from the
 * model picker list and stores it for the following turns ({@see AgentConversationModelSwitchesService}). Offered only
 * to accounts that may pick the model, decided per account on every read of the binding
 * ({@see isAvailableToAuthenticatedAccount()}); which model answers is told to everyone by
 * {@see AgentModelInfoMCPPackage}.
 */
class AgentModelMCPPackage extends MCPPackage
{
    public static ?string $name = 'agent.model';

    public static ?string $description = 'Switch the language model of this conversation when the owner explicitly asks for another model.';

    /** The host hook {@see AgentConversationModelSwitchesService::mayAccountSwitchConversationModel()} for the signed-in account */
    public static function isAvailableToAuthenticatedAccount(): bool
    {
        /** @var AgentConversationModelSwitchesService $agentConversationModelSwitchesService */
        $agentConversationModelSwitchesService = DDDService::instance()->getService(AgentConversationModelSwitchesService::class);
        return $agentConversationModelSwitchesService->mayAuthenticatedAccountSwitchConversationModel();
    }

    /**
     * Switches the model of THIS conversation to the one the owner named. Only when the owner explicitly asks for
     * another model ("nimm Opus", "switch to Sol"); never on your own. The switch applies to the next run: pass the rest
     * of the request in `restOfRequest` ("stell dich auf Opus und baue eine Präsentation" → restOfRequest "baue eine
     * Präsentation"); it then runs right after this answer on the new model. Do not start that work in this answer:
     * answer only with one short line that you switch.
     *
     * @example {"modelName": "Opus", "restOfRequest": "Baue eine Präsentation für den Kunden xy"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolSummary('Switch this conversation to another model of the picker list (name or short form such as Opus, Sol, Luna) when the owner explicitly asks.')]
    public function switchConversationModel(
        AgentConversationModelSwitchRequestDto $requestDto,
        AgentToolCallProvenance $callProvenance
    ): MCPToolResponse {
        /** @var AgentConversationModelSwitchesService $agentConversationModelSwitchesService */
        $agentConversationModelSwitchesService = DDDService::instance()->getService(AgentConversationModelSwitchesService::class);
        if (!$agentConversationModelSwitchesService->mayAuthenticatedAccountSwitchConversationModel()) {
            return MCPToolResponse::error('This account may not switch the model.');
        }
        $selectableModels = $agentConversationModelSwitchesService->getSelectableModels();
        $selectableModel = AgentConversationModelSwitchesService::resolveSelectableModel($selectableModels, $requestDto->modelName);
        if ($selectableModel === null) {
            $offeredNames = [];
            foreach ($selectableModels->getElements() as $offeredModel) {
                $offeredNames[] = $offeredModel->displayName;
            }
            return MCPToolResponse::error(sprintf('No single model of the picker list is called "%s". Offered: %s.', mb_substr($requestDto->modelName, 0, 60), implode(', ', $offeredNames)));
        }
        $conversation = $callProvenance->conversation ?? null;
        if (!$conversation instanceof AIConversation || !isset($conversation->id)) {
            return MCPToolResponse::error('The model can only be switched inside a conversation.');
        }
        // the root conversation of a delegated sub-task is the one the owner talks to
        $rootConversation = $this->findRootConversation($conversation, $callProvenance);
        $changed = $agentConversationModelSwitchesService->switchConversationModel($rootConversation, $selectableModel);
        $restOfRequest = trim((string)($requestDto->restOfRequest ?? ''));
        if ($restOfRequest !== '') {
            $mcpToolResponse = new MCPToolResponse([]);
            if ($this->scheduleContinuationOfOwnerRequest($callProvenance, $rootConversation, $selectableModel->displayName, $restOfRequest)) {
                $mcpToolResponse->addTextContent(sprintf('Switched to %s. The rest of the request runs right after this answer on %s. Answer now with ONE short line that you switch and start; do not do the work in this answer.', $selectableModel->displayName, $selectableModel->displayName));
                return $mcpToolResponse;
            }
            $mcpToolResponse->addTextContent(sprintf(
                'Switched to %s; it answers from the next message on. The rest of the request was NOT scheduled to run on its own. Answer now with ONE short line that you switched and ask the owner to send the rest again; do not do the work in this answer.',
                $selectableModel->displayName
            ));
            return $mcpToolResponse;
        }
        $mcpToolResponse = new MCPToolResponse([]);
        $mcpToolResponse->addTextContent($changed
            ? sprintf('Switched to %s. It answers from the next message on; this answer still comes from the current model.', $selectableModel->displayName)
            : sprintf('This conversation already runs on %s.', $selectableModel->displayName));
        return $mcpToolResponse;
    }

    /**
     * Schedules the rest of the request on the new model; false when it is not scheduled: the turn read what third
     * parties wrote (a chat message read along, an untrusted tool result — the rest could be dictated by them, never the
     * owner's order), or no shared cache keeps a continuation.
     */
    protected function scheduleContinuationOfOwnerRequest(AgentToolCallProvenance $callProvenance, AIConversation $rootConversation, string $modelDisplayName, string $restOfRequest): bool
    {
        /** @var AgentTurnUntrustedReadsService $agentTurnUntrustedReadsService */
        $agentTurnUntrustedReadsService = DDDService::instance()->getService(AgentTurnUntrustedReadsService::class);
        if ($agentTurnUntrustedReadsService->hasUntrustedReadInTurnOfCall($callProvenance)) {
            return false;
        }
        /** @var AgentConnectionThreadRepliesService $agentConnectionThreadRepliesService */
        $agentConnectionThreadRepliesService = DDDService::instance()->getService(AgentConnectionThreadRepliesService::class);
        /** @var AgentConversationModelSwitchContinuationsService $continuationsService */
        $continuationsService = DDDService::instance()->getService(AgentConversationModelSwitchContinuationsService::class);
        return $continuationsService->scheduleContinuation(
            (int)$rootConversation->id,
            $modelDisplayName,
            $restOfRequest,
            $agentConnectionThreadRepliesService->findThreadIdsOwingAnswer((int)$rootConversation->id)
        );
    }

    protected function findRootConversation(AIConversation $conversation, AgentToolCallProvenance $callProvenance): AIConversation
    {
        $rootConversationId = $callProvenance->rootConversationId;
        if ($rootConversationId === null || $rootConversationId === (int)$conversation->id) {
            return $conversation;
        }
        $rootConversation = AIConversation::getService()->find($rootConversationId, false);
        return $rootConversation instanceof AIConversation ? $rootConversation : $conversation;
    }
}
