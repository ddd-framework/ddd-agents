<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadOutcome;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecision;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The outcome of an APPLIED skill preload, written once at the end of the turn it was applied for: whether the turn
 * called a tool of a preloaded skill (`used`) or not (`unused`). The row is the `preloadOutcome` turn event that
 * `app:agent:decision-stats` counts ("Preload outcomes (on)"); a shadow decision, a skipped preload or a turn without
 * an owner initiator writes nothing. Fail-open: a failure is traced and never reaches the loop.
 */
class AgentPreloadOutcomeRecorderService extends Service
{
    use AITraceLogTrait;

    /** @var string A tool of a preloaded skill was called in the turn */
    public const string OUTCOME_USED = 'used';

    /** @var string No tool of a preloaded skill was called in the turn */
    public const string OUTCOME_UNUSED = 'unused';

    /** @var string The subject of the row: one per turn */
    public const string SUBJECT_TURN = 'turn';

    /**
     * Records the preload outcome of the conversation's current turn (call it at the end of the turn).
     *
     * @param AIConversation $conversation
     * @param string|null $runToken
     * @return void
     */
    public function recordPreloadOutcomeOfCurrentTurn(AIConversation $conversation, ?string $runToken = null): void
    {
        try {
            if (!isset($conversation->id) || !isset($conversation->messages)) {
                return;
            }
            $decision = $conversation->getAgentWorkingState()?->skillPreloadDecision ?? null;
            if (!$decision instanceof AgentSkillPreloadDecision) {
                return;
            }
            $currentTurn = $conversation->messages->buildCurrentTurn();
            $initiatorIndex = $currentTurn->getInitiatorMessage()?->indexInConversation ?? null;
            if ($initiatorIndex === null) {
                return;
            }
            $calledToolNames = [];
            foreach ($currentTurn->getRows() as $message) {
                $toolName = isset($message->toolCall) ? ($message->toolCall->name ?? null) : null;
                if ($toolName !== null) {
                    $calledToolNames[] = $toolName;
                }
            }
            $preloadOutcome = $this->buildPreloadOutcome($decision, (int)$initiatorIndex, $conversation->messages->getNewestLoadedCapabilities(), $calledToolNames);
            if ($preloadOutcome === null) {
                return;
            }
            /** @var AIConversationTurnEventsService $aIConversationTurnEventsService */
            $aIConversationTurnEventsService = DDDService::instance()->getService(AIConversationTurnEventsService::class);
            $aIConversationTurnEventsService->recordEventOfConversation(
                $conversation,
                AIConversationTurnEvent::KIND_PRELOAD_OUTCOME,
                AgentDecisionModelSettings::SITE_SKILL_PRELOAD,
                (int)$initiatorIndex,
                static::SUBJECT_TURN,
                null,
                $preloadOutcome->toEventPayload(),
                $runToken,
                null,
                $decision->arm
            );
        } catch (Throwable $recordError) {
            $this->aiTrace('turn.preloadOutcome.recordFailed', ['conversationId' => $conversation->id ?? null, 'message' => $recordError->getMessage()]);
        }
    }

    /**
     * The outcome of the turn's preload; null when the decision was not applied for this turn's initiator. The preloaded
     * skills are the admitted ones of the last pass and the root a follow-up pass was unlocked by.
     *
     * @param AgentSkillPreloadDecision $decision the turn's preload decision (working state)
     * @param int $initiatorIndex the index of the turn's initiator
     * @param LoadedCapabilities|null $loadedCapabilities the newest loaded capabilities of the conversation
     * @param string[] $calledToolNames the names of the tools the turn called
     * @return AgentSkillPreloadOutcome|null
     */
    public function buildPreloadOutcome(AgentSkillPreloadDecision $decision, int $initiatorIndex, ?LoadedCapabilities $loadedCapabilities, array $calledToolNames): ?AgentSkillPreloadOutcome
    {
        if (!$decision->isAppliedPreloadForOwnerMessage($initiatorIndex)) {
            return null;
        }
        // the working state holds the decision of the LAST pass: a follow-up pass that abstained admitted nothing
        // itself, its root (admitted by pass 1) is named as unlockedByRootSkillName
        $preloadedSkillNames = array_values(array_unique(array_filter(
            [...$decision->admittedSkillNames, $decision->unlockedByRootSkillName, $decision->admittedSkillNames === [] ? $decision->pickedSkillName : null],
            'is_string'
        )));
        if ($preloadedSkillNames === []) {
            return null;
        }
        $toolNamesOfPreloadedSkills = [];
        foreach ($loadedCapabilities?->getElements() ?? [] as $loadedCapability) {
            if ($loadedCapability->type === LoadedCapability::TYPE_TOOL && array_intersect($loadedCapability->parentSkillNames, $preloadedSkillNames) !== []) {
                $toolNamesOfPreloadedSkills[] = $loadedCapability->name;
            }
        }
        $usedToolNames = array_values(array_unique(array_intersect($calledToolNames, $toolNamesOfPreloadedSkills)));
        $preloadOutcome = new AgentSkillPreloadOutcome();
        $preloadOutcome->outcome = $usedToolNames !== [] ? static::OUTCOME_USED : static::OUTCOME_UNUSED;
        $preloadOutcome->preloadedSkillNames = $preloadedSkillNames;
        $preloadOutcome->usedToolNames = $usedToolNames;
        $preloadOutcome->calledToolCount = count($calledToolNames);
        $preloadOutcome->pass = $decision->pass;
        return $preloadOutcome;
    }
}
