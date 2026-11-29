<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionFacts;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\ClientTools\AgentUIStateNotesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * Facts about the space the decision questions read beside the conversation (e.g. whether a result exists) —
 * the application's knowledge, contributed by name. The default contributes one fact of the module: the screen the
 * user has open ({@see FACT_OPEN_SCREEN}), when the application binds `Agent.UI` and a fresh, visible client reported
 * it; without it "zeig mir hier nur die offenen Tickets" reads like a question about ticket data. An application puts
 * a same-path subclass under its own root namespace and adds its facts to the parent's; the core resolves this
 * service only through `DDDService::instance()->getService(AgentDecisionFactsService::class)`.
 */
class AgentDecisionFactsService extends Service
{
    /** @var string The fact of the screen the user has open now */
    public const string FACT_OPEN_SCREEN = 'openScreen';

    /** @var string The words before the screen's description in the fact */
    public const string OPEN_SCREEN_FACT_LEAD = 'The screen the user has open in this app now:';

    /** @var string What the fact means for the request, after the screen's description */
    public const string OPEN_SCREEN_FACT_MEANING = '"here", "this", "hier", "dieses" and "the list I have open" in the request refer to this screen; a wish to change, filter, sort, open or click something on it is a wish about the screen, a question about stored data is not.';

    /**
     * The facts of the skill-preload question for `$conversation`. A fact the application cannot resolve is left out.
     *
     * @param AIConversation $conversation
     * @return AgentDecisionFacts
     */
    public function collectSkillPreloadFacts(AIConversation $conversation): AgentDecisionFacts
    {
        $agentDecisionFacts = new AgentDecisionFacts();
        $openScreenDescription = $this->findOpenScreenDescription($conversation);
        if ($openScreenDescription !== null) {
            $agentDecisionFacts->valuesByFactName[static::FACT_OPEN_SCREEN] = $this->buildOpenScreenFact($openScreenDescription);
        }
        return $agentDecisionFacts;
    }

    /**
     * The value of the open-screen fact for a screen's description
     * ({@see AgentUIStateNotesService::describeScreenOfUIState()}). Public for the probe of the decision model, which
     * states a fixture's screen exactly as a turn does.
     */
    public function buildOpenScreenFact(string $openScreenDescription): string
    {
        return static::OPEN_SCREEN_FACT_LEAD . ' ' . $openScreenDescription . '. ' . static::OPEN_SCREEN_FACT_MEANING;
    }

    /**
     * The open screen's description, null when the conversation has no UI, no fresh visible client or the read
     * fails: a fact the module cannot resolve is absent, like every other one.
     */
    protected function findOpenScreenDescription(AIConversation $conversation): ?string
    {
        try {
            return $this->getAgentUIStateNotesService()->buildOpenScreenDescriptionOfConversation($conversation);
        } catch (Throwable $readError) {
            DDDService::instance()->getLogger()->warning('[AgentDecisionFacts] the open screen could not be read', ['reason' => $readError::class . ': ' . mb_substr($readError->getMessage(), 0, 200)]);
            return null;
        }
    }

    protected function getAgentUIStateNotesService(): AgentUIStateNotesService
    {
        /** @var AgentUIStateNotesService $agentUIStateNotesService */
        $agentUIStateNotesService = DDDService::instance()->getService(AgentUIStateNotesService::class);
        return $agentUIStateNotesService;
    }
}
