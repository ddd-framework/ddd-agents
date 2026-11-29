<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\ClientTools\AgentClientPresence;
use DDD\Domain\AI\Entities\ClientTools\AgentClientPresences;
use DDD\Domain\AI\Entities\ClientTools\AgentUIScreen;
use DDD\Domain\AI\Entities\Conversations\Agent\StateDelivery\AgentStateDeltaTexts;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\ClientTools\AgentUIStateNotesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentDecisionFactsService;
use DDD\Tests\Agents\Domain\AI\Services\ClientTools\AgentUIStateNotesServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\ClientTools\FixedPresencesServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\ClientTools\FixedScreenCatalogServiceDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * The open screen as a fact of the skill-preload question ({@see AgentDecisionFactsService::FACT_OPEN_SCREEN}): the
 * decision model reads "zeig mir hier nur die offenen Tickets" together with the screen the user has open, described
 * exactly as the `[SIGNAL:ui]` note describes it ({@see AgentUIStateNotesService::describeScreenOfUIState()}). No
 * fresh client, a client in the background or a failing read leave the fact out.
 */
class AgentOpenScreenDecisionFactTest extends UnitTestCase
{
    public const string TICKET_LIST_DESCRIPTION = 'area Support Center (support-tickets) · view list · no unsaved changes';

    public function testAFreshVisibleClientGivesTheOpenScreenFact(): void
    {
        $agentDecisionFacts = $this->buildFactsService($this->buildPresence(time(), true))->collectSkillPreloadFacts($this->buildConversation());

        self::assertSame(
            [AgentDecisionFactsService::FACT_OPEN_SCREEN => AgentDecisionFactsService::OPEN_SCREEN_FACT_LEAD . ' ' . static::TICKET_LIST_DESCRIPTION . '. ' . AgentDecisionFactsService::OPEN_SCREEN_FACT_MEANING],
            $agentDecisionFacts->valuesByFactName
        );
    }

    public function testTheFactIsTheScreenNoteWithoutItsLeadAndReadingHints(): void
    {
        $agentClientPresence = $this->buildPresence(time(), true);
        $agentUIStateNotesService = $this->buildNotesService($agentClientPresence);
        $conversation = $this->buildConversation();

        self::assertSame(static::TICKET_LIST_DESCRIPTION, $agentUIStateNotesService->buildOpenScreenDescriptionOfConversation($conversation));
        self::assertSame(
            AgentUIStateNotesService::SCREEN_NOTE_LEAD . ' ' . static::TICKET_LIST_DESCRIPTION . '. Values on it can be unsaved; read them with getCurrentScreen, stored values with the data tools. ' . AgentStateDeltaTexts::BACKGROUND_SUFFIX,
            $agentUIStateNotesService->buildUINoteOfConversation($conversation)
        );
    }

    public function testNoFreshClientOrABackgroundClientGivesNoFact(): void
    {
        $conversation = $this->buildConversation();
        $stalePresence = $this->buildPresence(time() - AgentClientPresence::FRESH_FOR_SECONDS - 60, true);
        $backgroundPresence = $this->buildPresence(time(), false);

        self::assertSame([], $this->buildFactsService($stalePresence)->collectSkillPreloadFacts($conversation)->valuesByFactName);
        self::assertSame(AgentUIStateNotesService::NO_CLIENT_NOTE, $this->buildNotesService($stalePresence)->buildUINoteOfConversation($conversation));
        self::assertSame([], $this->buildFactsService($backgroundPresence)->collectSkillPreloadFacts($conversation)->valuesByFactName);
        self::assertSame(AgentUIStateNotesService::BACKGROUND_NOTE, $this->buildNotesService($backgroundPresence)->buildUINoteOfConversation($conversation));
    }

    public function testAClientWithoutAUIStateOrAConversationWithoutIdGivesNoFact(): void
    {
        $presenceWithoutUIState = $this->buildPresence(time(), true);
        $presenceWithoutUIState->uiStateJson = null;
        /** @var AIConversation $conversationWithoutId */
        $conversationWithoutId = (new ReflectionClass(AIConversation::class))->newInstanceWithoutConstructor();

        self::assertSame([], $this->buildFactsService($presenceWithoutUIState)->collectSkillPreloadFacts($this->buildConversation())->valuesByFactName);
        self::assertNull($this->buildNotesService($presenceWithoutUIState)->buildUINoteOfConversation($this->buildConversation()));
        self::assertSame([], $this->buildFactsService($this->buildPresence(time(), true))->collectSkillPreloadFacts($conversationWithoutId)->valuesByFactName);
    }

    public function testAFailingReadLeavesTheFactOut(): void
    {
        $agentUIStateNotesService = $this->buildNotesService($this->buildPresence(time(), true));
        $agentUIStateNotesService->failsToRead = true;

        self::assertSame([], (new AgentDecisionFactsServiceDouble($agentUIStateNotesService))->collectSkillPreloadFacts($this->buildConversation())->valuesByFactName);
    }

    protected function buildFactsService(AgentClientPresence $agentClientPresence): AgentDecisionFactsServiceDouble
    {
        return new AgentDecisionFactsServiceDouble($this->buildNotesService($agentClientPresence));
    }

    protected function buildNotesService(AgentClientPresence $agentClientPresence): AgentUIStateNotesServiceDouble
    {
        $agentClientPresences = new AgentClientPresences();
        $agentClientPresences->add($agentClientPresence);
        $agentUIScreen = new AgentUIScreen();
        $agentUIScreen->areaKey = 'support-tickets';
        $agentUIScreen->areaLabel = 'Support Center';
        return new AgentUIStateNotesServiceDouble(new FixedPresencesServiceDouble($agentClientPresences), new FixedScreenCatalogServiceDouble($agentUIScreen));
    }

    protected function buildPresence(int $lastSeenAt, bool $visible): AgentClientPresence
    {
        $agentClientPresence = new AgentClientPresence();
        $agentClientPresence->conversationId = 4711;
        $agentClientPresence->accountId = 7;
        $agentClientPresence->clientId = 'client-of-the-test-0001';
        $agentClientPresence->lastSeenAt = $lastSeenAt;
        $agentClientPresence->visible = $visible;
        $agentClientPresence->uiStateJson = '{"routePath":"/support-tickets","view":"list"}';
        return $agentClientPresence;
    }

    protected function buildConversation(): AIConversation
    {
        /** @var AIConversation $conversation */
        $conversation = (new ReflectionClass(AIConversation::class))->newInstanceWithoutConstructor();
        $conversation->id = 4711;
        return $conversation;
    }
}
