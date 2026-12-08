<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Models\CustomerSelection\AgentCustomerSelectableModel;
use DDD\Domain\AI\Entities\Models\CustomerSelection\AgentCustomerSelectableModels;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The model switch the owner asks the agent for in words ("nimm Opus"): the tool `switchConversationModel`
 * ({@see \DDD\Presentation\Mcp\Client\Agents\AgentModelMCPPackage}) resolves the name or its short form against the
 * model picker list and stores it as the conversation's model, like the picker of the chat
 * (`AIConversation::$aiModelNameOverride`). The model of a run is fixed when the run starts (its wire format and the
 * skill loading depend on it): the switch applies from the next turn.
 *
 * Host hook {@see mayAccountSwitchConversationModel()}: who may switch; refuses by default (a model changes what a
 * conversation costs), like the picker route's access hook.
 */
class AgentConversationModelSwitchesService extends Service
{
    /** HOST HOOK. Whether the account may switch the model of its conversations. Default: nobody. */
    public function mayAccountSwitchConversationModel(?Account $account): bool
    {
        return false;
    }

    public function mayAuthenticatedAccountSwitchConversationModel(): bool
    {
        return $this->mayAccountSwitchConversationModel(AuthService::instance()->getAccount());
    }

    public function getSelectableModels(): AgentCustomerSelectableModels
    {
        /** @var AIConversationModelCallsService $aIConversationModelCallsService */
        $aIConversationModelCallsService = DDDService::instance()->getService(AIConversationModelCallsService::class);
        return $aIConversationModelCallsService->getCustomerSelectableAgentModels();
    }

    /**
     * The picker model a name means: its exact name or display name, else the one model whose name or display name
     * holds the asked words ("Opus", "sol", "gpt-6 luna"), case and dashes ignored. Null for none or several.
     */
    public static function resolveSelectableModel(AgentCustomerSelectableModels $selectableModels, string $askedName): ?AgentCustomerSelectableModel
    {
        $askedKey = static::normaliseModelName($askedName);
        if ($askedKey === '') {
            return null;
        }
        foreach ($selectableModels->getElements() as $selectableModel) {
            if (static::normaliseModelName($selectableModel->name) === $askedKey || static::normaliseModelName($selectableModel->displayName) === $askedKey) {
                return $selectableModel;
            }
        }
        $askedWords = explode(' ', $askedKey);
        $matches = [];
        foreach ($selectableModels->getElements() as $selectableModel) {
            $modelWords = array_merge(explode(' ', static::normaliseModelName($selectableModel->name)), explode(' ', static::normaliseModelName($selectableModel->displayName)));
            if (array_diff($askedWords, $modelWords) === []) {
                $matches[$selectableModel->name] = $selectableModel;
            }
        }
        return count($matches) === 1 ? array_values($matches)[0] : null;
    }

    /** Lower case, separators (`-`, `_`, `/`, `.` between letters) as spaces, single spaces */
    public static function normaliseModelName(string $modelName): string
    {
        $lowerName = mb_strtolower(trim($modelName));
        $spacedName = (string)preg_replace('/[\s_\/:-]+/u', ' ', $lowerName);
        return trim((string)preg_replace('/\s+/u', ' ', $spacedName));
    }

    /** Stores the model as the conversation's model (from its next turn on); false when it already was */
    public function switchConversationModel(AIConversation $conversation, AgentCustomerSelectableModel $selectableModel): bool
    {
        if (($conversation->aiModelNameOverride ?? null) === $selectableModel->name) {
            return false;
        }
        $conversation->aiModelNameOverride = $selectableModel->name;
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $aIConversationsService->persistAiModelNameOverride($conversation);
        return true;
    }
}
