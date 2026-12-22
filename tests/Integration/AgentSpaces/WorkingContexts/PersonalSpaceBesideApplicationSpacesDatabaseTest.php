<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\AgentSpaces\WorkingContexts\AgentWorkingContext;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextSchemaService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Conversations\AgentConversationRecallService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\MathEntities\Vector;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentMemoryRememberRequestDto;
use DDD\Tests\Agents\Integration\AgentSpaces\Anchors\MemberListAgentSpaceAnchorsService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;
use DDD\Tests\Agents\Integration\Conversations\Search\SemanticSearchServiceWithFixedEmbeddingAndPruningRerank;
use DDD\Tests\Agents\Support\PackageTestEnvironment;
use ReflectionMethod;

/**
 * The personal space beside an application's own spaces (`personal.besideApplicationSpaces`) and the WORKING CONTEXT of
 * a personal conversation, on both engines. The application anchors its spaces on projects: who may use a project's
 * space is its member list ({@see ApplicationSpacesAgentSpacesService}, the application's space-access hook).
 *
 * - the personal kind is usable beside the application's spaces, a start without a key stays in the application's
 *   space (no anchored default);
 * - a working context set at the start or by the route makes the application's tools default to it, the package's
 *   tools (memories) keep the personal space; the model reads one line naming the project;
 * - a revoked membership leaves no default and tells the model the context is unavailable (fail closed);
 * - memories, recall and connections follow the personal space; another account never reads a personal conversation,
 *   even under a wider application rule; a reader of every row does;
 * - a host's searchable-spaces hook that lists another account's personal space opens nothing of it: the search, the
 *   recall candidates and the read by id leave it out (whether the space authorizes reading or not, with or without
 *   the switch); the own personal space stays searchable, a reader of every row reads it;
 * - a conversation of a project moves into the personal space (the project becomes its working context), never back;
 * - before the column exists every read and write works and no conversation has a working context.
 */
class PersonalSpaceBesideApplicationSpacesDatabaseTest extends DatabaseTestCase
{
    protected const int OWNER_ACCOUNT_ID = 21;

    protected const int COLLEAGUE_ACCOUNT_ID = 22;

    protected const int READER_OF_ALL_ROWS_ACCOUNT_ID = 23;

    protected const int PROJECT_AGENT_SPACE_ID = 61;

    protected const int OTHER_PROJECT_AGENT_SPACE_ID = 62;

    protected MemberListAgentSpaceAnchorsService $agentSpaceAnchorsService;

    protected ApplicationSpacesAgentSpacesService $agentSpacesService;

    protected AccountHierarchyAgentAccountRightsService $agentAccountRightsService;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The fixture application requires a column of its own on every space, which a personal space created by the package does not carry: its own hook buildNewPersonalAgentSpace() would fill it.');
        }
        AgentSpaceAnchorsService::forgetAnchorCaches();
        $this->getAgentWorkingContextSchemaService()->forgetProbedSchema();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', false);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.besideApplicationSpaces', true);
        $this->agentAccountRightsService = new AccountHierarchyAgentAccountRightsService();
        $this->replaceService(AgentAccountRightsService::class, $this->agentAccountRightsService);
        $this->agentSpaceAnchorsService = new MemberListAgentSpaceAnchorsService();
        $this->agentSpaceAnchorsService->memberAccountIds = [self::OWNER_ACCOUNT_ID, self::COLLEAGUE_ACCOUNT_ID];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);
        $this->agentSpacesService = new ApplicationSpacesAgentSpacesService();
        $this->agentSpacesService->memberAccountIdsByAgentSpaceId = [
            self::PROJECT_AGENT_SPACE_ID => [self::OWNER_ACCOUNT_ID, self::COLLEAGUE_ACCOUNT_ID],
            self::OTHER_PROJECT_AGENT_SPACE_ID => [self::COLLEAGUE_ACCOUNT_ID],
        ];
        $this->replaceService(AgentSpacesService::class, $this->agentSpacesService);
        foreach ([self::OWNER_ACCOUNT_ID, self::COLLEAGUE_ACCOUNT_ID, self::READER_OF_ALL_ROWS_ACCOUNT_ID] as $accountId) {
            $this->insertRow(DBAccountModel::getTableName(), ['id' => $accountId, 'email' => "account$accountId@example.test"]);
        }
        // the application's own spaces: the account that created the project reads its row, its members use it (the
        // application's hook decides, also against the row's account)
        $this->insertAgentSpaceRow(['id' => self::PROJECT_AGENT_SPACE_ID, 'accountId' => self::OWNER_ACCOUNT_ID]);
        $this->insertAgentSpaceRow(['id' => self::OTHER_PROJECT_AGENT_SPACE_ID, 'accountId' => self::COLLEAGUE_ACCOUNT_ID]);
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
        $this->getAgentWorkingContextSchemaService()->forgetProbedSchema();
    }

    public function testThePersonalKindRunsBesideTheApplicationsSpacesAndAStartWithoutAKeyStaysInTheApplicationsSpace(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        self::assertNull($this->agentSpaceAnchorsService->findDefaultAgentSpaceKeyOfAccount($owner), 'no anchored default');
        self::assertNull($this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($owner, null), 'the application\'s own start hook decides');
        $agentSpaceChoicesPage = $this->agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($owner);
        self::assertTrue($agentSpaceChoicesPage->isAvailable);
        self::assertSame(1, $agentSpaceChoicesPage->totalCount, 'the personal space only (shared stays off)');
        self::assertNull($agentSpaceChoicesPage->defaultAgentSpaceKey);
        $personalAgentSpace = $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($owner, AgentSpaceKey::forPersonal());
        self::assertSame(self::OWNER_ACCOUNT_ID, $personalAgentSpace?->accountId);

        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.besideApplicationSpaces', false);
        self::assertSame(AgentSpaceKey::forPersonal()->toString(), $this->agentSpaceAnchorsService->findDefaultAgentSpaceKeyOfAccount($owner)?->toString(), 'without the switch: the personal default as before');
    }

    public function testAWorkingContextMakesTheApplicationsToolsDefaultToItAndThePackagesToolsKeepThePersonalSpace(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $personalAgentSpace = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($owner);
        $this->insertConversationWithMessage(601, self::OWNER_ACCOUNT_ID, (int)$personalAgentSpace->id);
        $agentWorkingContextsService = $this->getAgentWorkingContextsService();

        $agentWorkingContext = $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(601), $owner, self::PROJECT_AGENT_SPACE_ID);
        self::assertTrue($agentWorkingContext->isAvailable());
        self::assertSame(self::PROJECT_AGENT_SPACE_ID, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 601)['workingContextAgentSpaceId']);
        self::assertSame((int)$personalAgentSpace->id, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 601)['agentSpaceId'], 'the conversation stays in the personal space');

        $agentToolCallProvenance = $this->buildToolCallProvenance(601, $personalAgentSpace);
        $applicationToolSpace = $agentWorkingContextsService->findAgentSpaceFillingToolArgumentsOfCall([ProjectNoteCreateRequestDto::class], $agentToolCallProvenance);
        self::assertSame(self::PROJECT_AGENT_SPACE_ID, (int)$applicationToolSpace?->id, 'the application\'s tool defaults to the working context');
        $filledArguments = $this->agentSpacesService->applyAgentSpaceDefaultsToToolArgumentsOfCall(['text' => 'a note'], [ProjectNoteCreateRequestDto::class], $applicationToolSpace);
        self::assertSame(self::PROJECT_AGENT_SPACE_ID, $filledArguments[AgentSpacesService::TOOL_ARGUMENT_AGENT_SPACE_ID]);
        self::assertSame(self::PROJECT_AGENT_SPACE_ID, (int)$this->agentSpacesService->findAgentSpaceOfToolCall($filledArguments, $agentToolCallProvenance)?->id, 'the call targets the project, checked by the application\'s hook');

        $memoryToolSpace = $agentWorkingContextsService->findAgentSpaceFillingToolArgumentsOfCall([AgentMemoryRememberRequestDto::class], $agentToolCallProvenance);
        self::assertSame((int)$personalAgentSpace->id, (int)$memoryToolSpace?->id, 'memories stay in the personal space');

        $workingContextTailText = (string)$agentWorkingContextsService->buildWorkingContextTailText($this->buildConversation(601));
        self::assertStringStartsWith(AgentWorkingContextsService::WORKING_CONTEXT_SIGNAL_PREFIX, $workingContextTailText);
        self::assertStringContainsString('project:' . self::PROJECT_AGENT_SPACE_ID, $workingContextTailText, 'the model reads the project\'s label');

        $agentWorkingContext = $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(601), $owner, null);
        self::assertSame(AgentWorkingContext::STATUS_NONE, $agentWorkingContext->status, 'cleared');
        self::assertNull($agentWorkingContextsService->buildWorkingContextTailText($this->buildConversation(601)));
        self::assertSame((int)$personalAgentSpace->id, (int)$agentWorkingContextsService->findAgentSpaceFillingToolArgumentsOfCall([ProjectNoteCreateRequestDto::class], $agentToolCallProvenance)?->id);
    }

    public function testARevokedAccessLeavesNoDefaultAndTellsTheModelTheContextIsUnavailable(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $personalAgentSpace = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($owner);
        $this->insertConversationWithMessage(611, self::OWNER_ACCOUNT_ID, (int)$personalAgentSpace->id, ['workingContextAgentSpaceId' => self::PROJECT_AGENT_SPACE_ID]);
        $agentWorkingContextsService = $this->getAgentWorkingContextsService();
        self::assertTrue($agentWorkingContextsService->findWorkingContextOfConversationId(611)->isAvailable());

        // the owner leaves the project: the next use checks again
        $this->agentSpacesService->memberAccountIdsByAgentSpaceId[self::PROJECT_AGENT_SPACE_ID] = [self::COLLEAGUE_ACCOUNT_ID];
        $agentWorkingContext = $agentWorkingContextsService->findWorkingContextOfConversationId(611);
        self::assertTrue($agentWorkingContext->isUnavailable());
        self::assertNull($agentWorkingContext->agentSpace);
        $agentToolCallProvenance = $this->buildToolCallProvenance(611, $personalAgentSpace);
        self::assertSame((int)$personalAgentSpace->id, (int)$agentWorkingContextsService->findAgentSpaceFillingToolArgumentsOfCall([ProjectNoteCreateRequestDto::class], $agentToolCallProvenance)?->id, 'no default from the revoked context');
        $workingContextTailText = (string)$agentWorkingContextsService->buildWorkingContextTailText($this->buildConversation(611));
        self::assertStringContainsString('not available', $workingContextTailText);
        self::assertStringNotContainsString('project:' . self::PROJECT_AGENT_SPACE_ID, $workingContextTailText, 'the unavailable context is not named');
        try {
            $this->agentSpacesService->findAgentSpaceOfToolCall([AgentSpacesService::TOOL_ARGUMENT_AGENT_SPACE_ID => self::PROJECT_AGENT_SPACE_ID], $agentToolCallProvenance);
            self::fail('a call that still names the project is refused by the application\'s hook');
        } catch (ForbiddenException) {
        }
        try {
            $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(611), $owner, self::OTHER_PROJECT_AGENT_SPACE_ID);
            self::fail('a project the owner may not use is refused as working context');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentWorkingContextsService::WORKING_CONTEXT_NOT_USABLE_MESSAGE, $forbiddenException->getMessage());
        }
        // a context in a conversation that is no longer personal (or the switch off) is no context
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.besideApplicationSpaces', false);
        self::assertSame(AgentWorkingContext::STATUS_NONE, $agentWorkingContextsService->findWorkingContextOfConversationId(611)->status);
    }

    public function testMemoriesRecallConnectionsAndReadRightsFollowThePersonalSpace(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $personalAgentSpace = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($owner);
        $this->insertConversationWithMessage(621, self::OWNER_ACCOUNT_ID, (int)$personalAgentSpace->id, ['workingContextAgentSpaceId' => self::PROJECT_AGENT_SPACE_ID]);
        $this->insertConversationWithMessage(622, self::OWNER_ACCOUNT_ID, self::PROJECT_AGENT_SPACE_ID);
        $personalConversation = $this->buildConversation(621);
        $projectConversation = $this->buildConversation(622);

        /** @var AgentConversationRecallService $agentConversationRecallService */
        $agentConversationRecallService = DDDService::instance()->getService(AgentConversationRecallService::class);
        self::assertFalse($agentConversationRecallService->isConversationReadByOthers($personalConversation), 'recall: the owner alone reads it');
        self::assertTrue($agentConversationRecallService->isConversationReadByOthers($projectConversation), 'a project conversation: fail closed');
        $agentConnectionsService = new AgentConnectionsService();
        self::assertFalse($agentConnectionsService->isConversationReadByOthers(621, AgentConnection::newInstance()), 'connections: the owner\'s own access counts');
        self::assertTrue($agentConnectionsService->isConversationReadByOthers(622, AgentConnection::newInstance()), 'in a project the owner is offered ContinueInPersonalSpace');

        // the application's rule lets the colleague read the owner's rows (one group)
        $this->agentAccountRightsService->groupAccountIds = [self::OWNER_ACCOUNT_ID, self::COLLEAGUE_ACCOUNT_ID];
        $this->authenticateAsAccount(self::COLLEAGUE_ACCOUNT_ID);
        self::assertSame([622], $this->findConversationIdsUnderRights(), 'never another account\'s personal conversation');
        self::assertSame([6220], $this->findMessageIdsUnderRights(), 'nor its transcript');
        $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        self::assertSame([621, 622], $this->findConversationIdsUnderRights());
        $this->agentAccountRightsService->readerOfAllRowsAccountIds = [self::READER_OF_ALL_ROWS_ACCOUNT_ID];
        $this->authenticateAsAccount(self::READER_OF_ALL_ROWS_ACCOUNT_ID);
        self::assertSame([621, 622], $this->findConversationIdsUnderRights(), 'a reader of every row reads it, as today');
    }

    public function testAHostsSearchableSpacesNeverOpenThePersonalSpaceOfAnotherAccount(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $ownerPersonalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($owner)->id;
        $colleague = $this->authenticateAsAccount(self::COLLEAGUE_ACCOUNT_ID);
        $colleaguePersonalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($colleague)->id;
        $this->insertConversationWithMessage(671, self::OWNER_ACCOUNT_ID, $ownerPersonalAgentSpaceId, [], 'a bicycle tour of the owner');
        $this->insertConversationWithMessage(672, self::COLLEAGUE_ACCOUNT_ID, $colleaguePersonalAgentSpaceId, [], 'a bicycle repair of the colleague');
        $this->insertConversationWithMessage(673, self::OWNER_ACCOUNT_ID, self::PROJECT_AGENT_SPACE_ID, [], 'a bicycle shop of the project');
        // the application's rule: one group reads each other's rows; its hook lists every space of the group, the
        // personal spaces included
        $this->agentAccountRightsService->groupAccountIds = [self::OWNER_ACCOUNT_ID, self::COLLEAGUE_ACCOUNT_ID];
        $this->agentAccountRightsService->readerOfAllRowsAccountIds = [self::READER_OF_ALL_ROWS_ACCOUNT_ID];
        $agentConversationRecallService = new HostSearchableSpacesAgentConversationRecallService();
        $agentConversationRecallService->searchableAgentSpaceIds = [$ownerPersonalAgentSpaceId, $colleaguePersonalAgentSpaceId, self::PROJECT_AGENT_SPACE_ID];

        foreach ([true, false] as $agentSpaceAuthorizesReading) {
            $settingLabel = 'agentSpaceAuthorizesReading ' . ($agentSpaceAuthorizesReading ? 'on' : 'off');
            Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, $agentSpaceAuthorizesReading);

            $colleague = $this->authenticateAsAccount(self::COLLEAGUE_ACCOUNT_ID);
            self::assertSame([672, 673], $this->findRecallListedConversationIds($agentConversationRecallService, $colleague), "$settingLabel: the recall candidates leave the owner's personal space out");
            self::assertSame([672, 673], $this->findConversationIdsOfSearchHits($colleague, $agentConversationRecallService->searchableAgentSpaceIds), "$settingLabel: the search across conversations too");
            self::assertSame([672, 673], $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope([671, 672, 673], $colleague), "$settingLabel: and the reader's filter");
            self::assertNull($this->findConversationOfSearch($agentConversationRecallService, 671, $colleague), "$settingLabel: no read by id in the search scope");
            self::assertInstanceOf(AIConversation::class, $this->findConversationOfSearch($agentConversationRecallService, 673, $colleague), "$settingLabel: the project's conversation stays readable");
            try {
                $agentConversationRecallService->readConversation(null, 671, 0, 10);
                self::fail("$settingLabel: the recall never reads another account's personal conversation");
            } catch (NotFoundException) {
            }

            $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
            self::assertSame([671, 673], $this->findRecallListedConversationIds($agentConversationRecallService, $owner), "$settingLabel: the own personal space stays searchable");
            self::assertSame([671, 673], $this->findConversationIdsOfSearchHits($owner, $agentConversationRecallService->searchableAgentSpaceIds), $settingLabel);

            $readerOfAllRows = $this->authenticateAsAccount(self::READER_OF_ALL_ROWS_ACCOUNT_ID);
            self::assertSame([671, 672, 673], $this->findRecallListedConversationIds($agentConversationRecallService, $readerOfAllRows), "$settingLabel: a reader of every row as before");
            self::assertSame([671, 672, 673], $this->findConversationIdsOfSearchHits($readerOfAllRows, $agentConversationRecallService->searchableAgentSpaceIds), $settingLabel);
            self::assertInstanceOf(AIConversation::class, $this->findConversationOfSearch($agentConversationRecallService, 671, $readerOfAllRows), $settingLabel);
        }

        // the scope of the queries itself (the row rights lifted, as the search lifts them): the space never enters it
        $colleague = $this->authenticateAsAccount(self::COLLEAGUE_ACCOUNT_ID);
        self::assertSame(
            [$colleaguePersonalAgentSpaceId, self::PROJECT_AGENT_SPACE_ID],
            DBAIConversations::withoutPersonalAgentSpacesOfOtherAccounts([$ownerPersonalAgentSpaceId, $colleaguePersonalAgentSpaceId, self::PROJECT_AGENT_SPACE_ID], self::COLLEAGUE_ACCOUNT_ID)
        );
        /** @var DBAIConversations $conversationsRepository */
        $conversationsRepository = AIConversations::getRepoClassInstance();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            self::assertNull($conversationsRepository->findConversationInSearchScope(671, self::COLLEAGUE_ACCOUNT_ID, $agentConversationRecallService->searchableAgentSpaceIds));
            self::assertSame(673, (int)$conversationsRepository->findConversationInSearchScope(673, self::COLLEAGUE_ACCOUNT_ID, $agentConversationRecallService->searchableAgentSpaceIds)?->id);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }

        // a personal space is personal in every configuration: also without the switch
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.besideApplicationSpaces', false);
        $colleague = $this->authenticateAsAccount(self::COLLEAGUE_ACCOUNT_ID);
        self::assertSame([672, 673], $this->findRecallListedConversationIds($agentConversationRecallService, $colleague), 'without besideApplicationSpaces');
        self::assertSame([672, 673], $this->findConversationIdsUnderRights(), 'the entity read rights without besideApplicationSpaces');
    }

    /** @return int[] the conversations the recall lists for `$account` (no query: the candidates), ascending */
    protected function findRecallListedConversationIds(AgentConversationRecallService $agentConversationRecallService, Account $account): array
    {
        $conversationIds = [];
        foreach ($agentConversationRecallService->searchConversations($account, null, '', null, null, null, 20)->rows->getElements() as $agentConversationRecallRow) {
            $conversationIds[] = $agentConversationRecallRow->conversationId;
        }
        sort($conversationIds);
        return $conversationIds;
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return int[] the conversations of the hits of a search across conversations for "bicycle", distinct, ascending
     */
    protected function findConversationIdsOfSearchHits(Account $account, array $searchableAgentSpaceIds): array
    {
        $semanticSearchService = new SemanticSearchServiceWithFixedEmbeddingAndPruningRerank();
        $semanticSearchService->queryVectorValues = array_replace(array_fill(0, Vector::DIMENSION_OPENAI_EMBEDDING_SMALL, 0.0), [1.0]);
        $semanticSearchService->candidatesKeptByTheRerank = 50;
        $conversationIds = [];
        foreach ($semanticSearchService->searchAcrossConversations($account, 'bicycle', 20, 0, $searchableAgentSpaceIds) as $semanticSearchHit) {
            $conversationIds[(int)$semanticSearchHit->conversationId] = (int)$semanticSearchHit->conversationId;
        }
        sort($conversationIds);
        return $conversationIds;
    }

    protected function findConversationOfSearch(AgentConversationRecallService $agentConversationRecallService, int $conversationId, Account $account): ?AIConversation
    {
        $conversationRead = new ReflectionMethod($agentConversationRecallService, 'findConversationOfSearch');
        $searchableSpacesOfAccount = new ReflectionMethod($agentConversationRecallService, 'findSearchableAgentSpaceIdsOfActingAccount');
        return $conversationRead->invoke($agentConversationRecallService, $conversationId, $account, $searchableSpacesOfAccount->invoke($agentConversationRecallService, $account));
    }

    protected function getSemanticSearchService(): SemanticSearchService
    {
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        return $semanticSearchService;
    }

    public function testAProjectConversationMovesIntoThePersonalSpaceAndNothingMovesBack(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $personalAgentSpace = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($owner);
        $this->insertConversationWithMessage(631, self::OWNER_ACCOUNT_ID, self::PROJECT_AGENT_SPACE_ID);
        $this->insertConversationWithMessage(632, self::OWNER_ACCOUNT_ID, (int)$personalAgentSpace->id);
        $agentWorkingContextsService = $this->getAgentWorkingContextsService();
        $agentSpaceMovesService = $this->getAgentSpaceMovesService();

        // the start of ContinueInPersonalSpace: a new personal conversation with the project as working context
        self::assertSame(self::PROJECT_AGENT_SPACE_ID, (int)$agentWorkingContextsService->requireWorkingContextAgentSpaceForConversationSpace($personalAgentSpace, $owner, self::PROJECT_AGENT_SPACE_ID)->id);

        $movedConversation = $agentSpaceMovesService->moveConversationToAgentSpace($this->buildConversation(631), $owner, AgentSpaceKey::forPersonal(), false, false);
        self::assertSame((int)$personalAgentSpace->id, (int)$movedConversation->agentSpaceId);
        $storedRow = $this->findStoredRow(DBAIConversationModel::getTableName(), 631);
        self::assertSame((int)$personalAgentSpace->id, (int)$storedRow['agentSpaceId']);
        self::assertSame(self::PROJECT_AGENT_SPACE_ID, (int)$storedRow['workingContextAgentSpaceId'], 'the project it came from is its working context');

        // nothing moves from the personal space into a project: a move names only anchored kinds, the context moves nothing
        self::assertSame(AgentSpaceMovesService::ALREADY_IN_TARGET_SPACE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(632), $owner, AgentSpaceKey::forPersonal()));
        try {
            $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(632), $owner, AgentSpaceKey::forShared('INTERNAL_ADMINS'));
            self::fail('the shared kind stays off');
        } catch (ForbiddenException) {
        }
        $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(632), $owner, self::PROJECT_AGENT_SPACE_ID);
        self::assertSame((int)$personalAgentSpace->id, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 632)['agentSpaceId'], 'the context never moves the conversation');
        try {
            $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(631), $owner, self::PROJECT_AGENT_SPACE_ID);
        } catch (BadRequestException $badRequestException) {
            self::fail('the moved conversation is personal now: ' . $badRequestException->getMessage());
        }
        $this->insertConversationWithMessage(633, self::OWNER_ACCOUNT_ID, self::PROJECT_AGENT_SPACE_ID);
        try {
            $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(633), $owner, self::PROJECT_AGENT_SPACE_ID);
            self::fail('a project conversation carries no working context');
        } catch (BadRequestException $badRequestException) {
            self::assertSame(AgentWorkingContextsService::NOT_IN_PERSONAL_SPACE_MESSAGE, $badRequestException->getMessage());
        }
        try {
            $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(632), $owner, (int)$personalAgentSpace->id);
            self::fail('an anchored space is no working context');
        } catch (BadRequestException $badRequestException) {
            self::assertSame(AgentWorkingContextsService::ANCHORED_SPACE_NOT_A_WORKING_CONTEXT_MESSAGE, $badRequestException->getMessage());
        }
        $colleague = $this->authenticateAsAccount(self::COLLEAGUE_ACCOUNT_ID);
        try {
            $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(632), $colleague, self::PROJECT_AGENT_SPACE_ID);
            self::fail('only the owner sets the working context');
        } catch (BadRequestException $badRequestException) {
            self::assertSame(AgentWorkingContextsService::NOT_OWN_ROOT_CONVERSATION_MESSAGE, $badRequestException->getMessage());
        }
        // without the switch a project conversation never moves
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.besideApplicationSpaces', false);
        self::assertSame(AgentSpaceMovesService::NOT_IN_OWN_ANCHORED_SPACE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(633), $this->buildAccount(self::OWNER_ACCOUNT_ID), AgentSpaceKey::forPersonal()));
    }

    public function testAStartInThePersonalSpaceStoresTheContextItHeldOnItsNewConversationOnly(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $personalAgentSpace = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($owner);
        $agentWorkingContextsService = $this->getAgentWorkingContextsService();
        try {
            $agentWorkingContextsService->requireWorkingContextAgentSpaceForConversationSpace(null, $owner, self::PROJECT_AGENT_SPACE_ID);
            self::fail('a start at account level carries no working context');
        } catch (BadRequestException $badRequestException) {
            self::assertSame(AgentWorkingContextsService::NOT_IN_PERSONAL_SPACE_MESSAGE, $badRequestException->getMessage());
        }
        $agentWorkingContextsService->requireWorkingContextAgentSpaceForConversationSpace($personalAgentSpace, $owner, self::PROJECT_AGENT_SPACE_ID);
        $this->insertConversationWithMessage(651, self::OWNER_ACCOUNT_ID, (int)$personalAgentSpace->id);
        $this->insertConversationWithMessage(652, self::OWNER_ACCOUNT_ID, (int)$personalAgentSpace->id);
        $heldBefore = $agentWorkingContextsService->holdWorkingContextForNextNewConversation(self::PROJECT_AGENT_SPACE_ID);
        try {
            $agentWorkingContextsService->writeHeldWorkingContextOfNewConversation($this->buildConversation(651));
            $agentWorkingContextsService->writeHeldWorkingContextOfNewConversation($this->buildConversation(652));
        } finally {
            $agentWorkingContextsService->restoreHeldWorkingContext($heldBefore);
        }
        self::assertSame(self::PROJECT_AGENT_SPACE_ID, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 651)['workingContextAgentSpaceId']);
        self::assertNull($this->findStoredRow(DBAIConversationModel::getTableName(), 652)['workingContextAgentSpaceId'], 'one creation takes it');
        self::assertTrue($agentWorkingContextsService->findWorkingContextOfConversationId(651)->isAvailable());
    }

    public function testRowsWithoutAWorkingContextAndASchemaWithoutTheColumnBehaveAsBefore(): void
    {
        $owner = $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $personalAgentSpace = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($owner);
        $this->insertConversationWithMessage(641, self::OWNER_ACCOUNT_ID, (int)$personalAgentSpace->id);
        $agentWorkingContextsService = $this->getAgentWorkingContextsService();
        self::assertSame(AgentWorkingContext::STATUS_NONE, $agentWorkingContextsService->findWorkingContextOfConversationId(641)->status, 'an old row: no context');
        self::assertSame((int)$personalAgentSpace->id, (int)$agentWorkingContextsService->findAgentSpaceFillingToolArgumentsOfCall([ProjectNoteCreateRequestDto::class], $this->buildToolCallProvenance(641, $personalAgentSpace))?->id);

        $this->dropWorkingContextColumn();
        try {
            $aIConversation = $this->getAIConversationsService()->find(641, false);
            self::assertInstanceOf(AIConversation::class, $aIConversation, 'a read before the DDL works');
            self::assertNull($aIConversation->workingContextAgentSpaceId);
            $aIConversation->entryPointKey = 'written.before.the.ddl';
            $aIConversation->updatePartialIgnoringRights('entryPointKey');
            $aIConversation->update();
            self::assertSame('written.before.the.ddl', $this->findStoredRow(DBAIConversationModel::getTableName(), 641)['entryPointKey'], 'a write before the DDL works');
            self::assertSame(1, count($this->getAIConversationsService()->getEntitySetRepoClassInstance()->find(null, false)?->getElements() ?? []), 'a list before the DDL works');
            self::assertFalse($agentWorkingContextsService->isWorkingContextFeatureUsable());
            self::assertSame(AgentWorkingContext::STATUS_NONE, $agentWorkingContextsService->findWorkingContextOfConversationId(641)->status);
            self::assertNull($agentWorkingContextsService->buildWorkingContextTailText($this->buildConversation(641)));
            try {
                $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(641), $owner, self::PROJECT_AGENT_SPACE_ID);
                self::fail('a write before the DDL answers 409');
            } catch (ConflictException $conflictException) {
                self::assertSame(AgentWorkingContextsService::COLUMN_MISSING_MESSAGE, $conflictException->getMessage());
            }
        } finally {
            PackageTestDatabaseSchema::recreateOnNextUse();
            $this->getAgentWorkingContextSchemaService()->forgetProbedSchema();
        }
    }

    protected function dropWorkingContextColumn(): void
    {
        $sqlDialect = $this->getSqlDialect();
        $this->getDatabaseConnection()->executeStatement(
            'ALTER TABLE ' . $sqlDialect->quote(DBAIConversationModel::getTableName()) . ' DROP COLUMN ' . $sqlDialect->quote('workingContextAgentSpaceId')
        );
        $this->getAgentWorkingContextSchemaService()->forgetProbedSchema();
        DoctrineEntityRegistry::clear();
    }

    /** @param array<string, mixed> $extraColumns */
    protected function insertConversationWithMessage(int $conversationId, int $accountId, ?int $agentSpaceId, array $extraColumns = [], string $messageText = 'a question'): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => $conversationId, 'accountId' => $accountId, 'agentSpaceId' => $agentSpaceId] + $extraColumns);
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $conversationId * 10,
            'aiConversationId' => $conversationId,
            'indexInConversation' => 0,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'message' => $messageText,
            'created' => '2026-12-01 08:00:00',
        ]);
    }

    protected function buildConversation(int $conversationId): AIConversation
    {
        $storedRow = $this->findStoredRow(DBAIConversationModel::getTableName(), $conversationId);
        $aIConversation = AIConversation::newInstance();
        $aIConversation->id = $conversationId;
        $aIConversation->accountId = (int)$storedRow['accountId'];
        $aIConversation->agentSpaceId = $storedRow['agentSpaceId'] !== null ? (int)$storedRow['agentSpaceId'] : null;
        $aIConversation->rootConversationId = $storedRow['rootConversationId'] !== null ? (int)$storedRow['rootConversationId'] : null;
        return $aIConversation;
    }

    protected function buildToolCallProvenance(int $conversationId, AgentSpace $agentSpace): AgentToolCallProvenance
    {
        $agentToolCallProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent($agentSpace);
        $agentToolCallProvenance->conversationId = $conversationId;
        $agentToolCallProvenance->agentSpaceId = (int)$agentSpace->id;
        $agentToolCallProvenance->conversationOwnerAccountId = self::OWNER_ACCOUNT_ID;
        return $agentToolCallProvenance;
    }

    /** @return int[] */
    protected function findConversationIdsUnderRights(): array
    {
        $queryBuilder = DBAIConversation::createQueryBuilder(true);
        DBAIConversation::applyReadRightsQuery($queryBuilder);
        return $this->selectIds($queryBuilder, DBAIConversation::getBaseModelAlias());
    }

    /** @return int[] */
    protected function findMessageIdsUnderRights(): array
    {
        $queryBuilder = DBAIConversationMessage::createQueryBuilder(true);
        DBAIConversationMessage::applyReadRightsQuery($queryBuilder);
        return $this->selectIds($queryBuilder, DBAIConversationMessage::getBaseModelAlias());
    }

    /** @return int[] */
    protected function selectIds(DoctrineQueryBuilder $queryBuilder, string $alias): array
    {
        $queryBuilder->select("{$alias}.id AS selectedId")->orderBy("{$alias}.id");
        $selectedIds = [];
        foreach ($queryBuilder->getQuery()->getScalarResult() as $row) {
            $selectedIds[] = (int)$row['selectedId'];
        }
        return $selectedIds;
    }

    protected function authenticateAsAccount(int $accountId): Account
    {
        $account = $this->buildAccount($accountId);
        AuthService::instance()->setAccount($account);
        return $account;
    }

    protected function buildAccount(int $accountId): Account
    {
        $role = Role::newInstance();
        $role->setName('USER');
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = $accountId;
        $account->roles = $roles;
        return $account;
    }

    protected function getAgentWorkingContextsService(): AgentWorkingContextsService
    {
        /** @var AgentWorkingContextsService $agentWorkingContextsService */
        $agentWorkingContextsService = DDDService::instance()->getService(AgentWorkingContextsService::class);
        return $agentWorkingContextsService;
    }

    protected function getAgentWorkingContextSchemaService(): AgentWorkingContextSchemaService
    {
        /** @var AgentWorkingContextSchemaService $agentWorkingContextSchemaService */
        $agentWorkingContextSchemaService = DDDService::instance()->getService(AgentWorkingContextSchemaService::class);
        return $agentWorkingContextSchemaService;
    }

    protected function getAIConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }

    protected function getAgentSpaceMovesService(): AgentSpaceMovesService
    {
        /** @var AgentSpaceMovesService $agentSpaceMovesService */
        $agentSpaceMovesService = DDDService::instance()->getService(AgentSpaceMovesService::class);
        return $agentSpaceMovesService;
    }
}
