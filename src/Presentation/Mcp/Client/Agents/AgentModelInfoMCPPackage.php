<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolReturnsTrustedContent;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;

/**
 * Which language model answers in this conversation: `getConversationModel` reads the model of the running turn (the
 * model of the message that called the tool) and the model a switch set for the next turns
 * ({@see AgentConversationModelSwitchesService}). It names the model only (the picker list's display name, else the
 * catalog name), never a key, an endpoint or a provider setting. Offered to everyone who talks to the agent, also where
 * nobody may switch; switching stays with {@see AgentModelMCPPackage}. Its answer is the platform's own sentence around a
 * model name of the host's catalog ({@see MCPToolReturnsTrustedContent}): never screened as an injection.
 */
class AgentModelInfoMCPPackage extends MCPPackage
{
    public static ?string $name = 'agent.model.info';

    public static ?string $description = 'Tell which language model answers in this conversation.';

    /**
     * Returns the language model that writes THIS answer and, when a switch is pending, the model that answers from the
     * next message on. Call it whenever someone asks which model you are or run on; answer with exactly these names,
     * never with a guess.
     *
     * @example {}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolReturnsTrustedContent('the platform\'s own sentence around a model name of the host\'s catalog')]
    #[MCPToolSummary('Tell which language model answers in this conversation (now and after a pending switch).')]
    public function getConversationModel(AgentToolCallProvenance $callProvenance): MCPToolResponse
    {
        $currentModelName = $callProvenance->toolCallOriginMessage?->aiModelName ?? null;
        $conversation = $callProvenance->conversation ?? null;
        $rootConversation = $conversation instanceof AIConversation ? $this->findRootConversation($conversation, $callProvenance) : null;
        $nextModelName = $rootConversation?->aiModelNameOverride ?? null;

        $mcpToolResponse = new MCPToolResponse([]);
        if ($currentModelName === null || $currentModelName === '') {
            $mcpToolResponse->addTextContent('The model of this answer is not recorded. Say that you cannot tell the exact model right now; never guess a name.');
            return $mcpToolResponse;
        }
        $currentDisplayName = $this->describeModelName($currentModelName);
        if ($nextModelName !== null && $nextModelName !== '' && $nextModelName !== $currentModelName) {
            $mcpToolResponse->addTextContent(sprintf(
                'This answer comes from %s. From the next message on, %s answers (switched in this conversation). Name exactly these models.',
                $currentDisplayName,
                $this->describeModelName($nextModelName)
            ));
            return $mcpToolResponse;
        }
        $mcpToolResponse->addTextContent(sprintf('This conversation runs on %s. Name exactly this model.', $currentDisplayName));
        return $mcpToolResponse;
    }

    /**
     * The display name of the model on the picker list, else its catalog name as stored on the message.
     *
     * @param string $modelName the catalog name of the model
     * @return string the name to tell
     */
    protected function describeModelName(string $modelName): string
    {
        /** @var AgentConversationModelSwitchesService $agentConversationModelSwitchesService */
        $agentConversationModelSwitchesService = DDDService::instance()->getService(AgentConversationModelSwitchesService::class);
        foreach ($agentConversationModelSwitchesService->getSelectableModels()->getElements() as $selectableModel) {
            if ($selectableModel->name === $modelName) {
                return $selectableModel->displayName;
            }
        }
        return $modelName;
    }

    /**
     * The conversation the owner talks to: the root of a delegated sub-task, else the conversation of the call. A
     * switch is stored on the root ({@see AgentModelMCPPackage::switchConversationModel()}).
     */
    protected function findRootConversation(AIConversation $conversation, AgentToolCallProvenance $callProvenance): AIConversation
    {
        $rootConversationId = $callProvenance->rootConversationId;
        if ($rootConversationId === null || $rootConversationId === (int)($conversation->id ?? 0)) {
            return $conversation;
        }
        $rootConversation = AIConversation::getService()->find($rootConversationId, false);
        return $rootConversation instanceof AIConversation ? $rootConversation : $conversation;
    }
}
