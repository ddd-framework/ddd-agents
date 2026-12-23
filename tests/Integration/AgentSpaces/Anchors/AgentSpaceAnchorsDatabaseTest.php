<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceMoveLine;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaces;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemories;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors\DBAgentSpaceAnchorModel;
use DDD\Domain\AI\Repo\DB\AgentSpaces\DBAgentSpace;
use DDD\Domain\AI\Repo\DB\AgentSpaces\DBAgentSpaceModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Conversations\AgentConversationRecallService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Entities\QueryOptions\ExpandDefinitions;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationsGetRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;
use DDD\Tests\Agents\Support\PackageTestEnvironment;
use Symfony\Component\HttpFoundation\Request;

/**
 * The anchored spaces against the database, on both engines: two internal admins (members of the shared audience,
 * neither a reader of every row) and a third account outside the audience.
 *
 * - switched off and without the table nothing is anchored, a start runs at account level;
 * - a start by key finds or creates the shared space (the default of a member) and the personal space of each admin;
 * - the read rights: the shared space and its conversations for the audience, a personal space and its conversations
 *   for the owner alone; update of a conversation stays the owner's in every kind;
 * - a revocation between admission and execution refuses the turn, the drive and the tool body (also an evaluation call
 *   and a call without a conversation), a move after the admission refuses the admitted call;
 * - a move: only the owner's own root conversation, personal → shared only confirmed, never while work runs;
 * - memories never carry account-level content into a shared conversation; the history filter and its counts (root
 *   conversations, the chips SHARED / PERSONAL / ALL agree with the kind filter and the list's total count, also for a
 *   reader of every row);
 * - two first starts at once leave one space; switched on without the table an explicit key is refused.
 */
class AgentSpaceAnchorsDatabaseTest extends DatabaseTestCase
{
    protected const int FIRST_ADMIN_ACCOUNT_ID = 11;

    protected const int SECOND_ADMIN_ACCOUNT_ID = 12;

    protected const int OUTSIDER_ACCOUNT_ID = 13;

    protected const int READER_OF_ALL_ROWS_ACCOUNT_ID = 14;

    protected MemberListAgentSpaceAnchorsService $agentSpaceAnchorsService;

    protected AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble $agentAccountRightsService;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The fixture application anchors its spaces on its own entity, with its own read rights: an application of that kind keeps the anchored spaces switched off.');
        }
        AgentSpaceAnchorsService::forgetAnchorCaches();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
        // no admin reads every row, until a test names its readers
        $this->agentAccountRightsService = new AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble();
        $this->replaceService(AgentAccountRightsService::class, $this->agentAccountRightsService);
        $this->agentSpaceAnchorsService = new MemberListAgentSpaceAnchorsService();
        $this->agentSpaceAnchorsService->memberAccountIds = [self::FIRST_ADMIN_ACCOUNT_ID, self::SECOND_ADMIN_ACCOUNT_ID];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);
        foreach ([self::FIRST_ADMIN_ACCOUNT_ID, self::SECOND_ADMIN_ACCOUNT_ID, self::OUTSIDER_ACCOUNT_ID] as $accountId) {
            $this->insertRow(DBAccountModel::getTableName(), ['id' => $accountId, 'email' => "account$accountId@example.test"]);
        }
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
        $this->forgetExpandDefinitions();
    }

    /** The expand definitions are kept per class and process; a test that switches `expandOnParentElements` reads them anew. */
    protected function forgetExpandDefinitions(): void
    {
        (fn () => static::$expandDefinitionsForClass = [])->bindTo(null, ExpandDefinitions::class)();
    }

    public function testSwitchedOffWithoutTheTableNothingIsAnchoredAndAStartRunsAtAccountLevel(): void
    {
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', false);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', false);
        $this->dropAnchorTable();
        $this->insertAgentSpaceRow(['id' => 31, 'accountId' => self::FIRST_ADMIN_ACCOUNT_ID]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 391, 'accountId' => self::FIRST_ADMIN_ACCOUNT_ID, 'agentSpaceId' => 31]);

        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        self::assertFalse($this->agentSpaceAnchorsService->isAnchoringInUse());
        self::assertNull($this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstAdmin, null));
        self::assertSame([], $this->agentSpaceAnchorsService->findSharedAgentSpaceIdsOfMember($firstAdmin));
        self::assertFalse($this->agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($firstAdmin)->isAvailable, 'no chip');
        self::assertInstanceOf(AgentSpace::class, $this->getAgentSpacesService()->find(31, false), 'the own space is read as before');
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(391)));
        try {
            $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstAdmin, AgentSpaceKey::forPersonal());
            self::fail('an explicit key is refused, never run at account level');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentSpaceAnchorsService::FEATURE_NOT_AVAILABLE_MESSAGE, $forbiddenException->getMessage());
        }
    }

    public function testAStartByKeyCreatesTheSharedSpaceOnceAndAPersonalSpacePerAdmin(): void
    {
        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        $sharedAgentSpace = $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstAdmin, null);
        self::assertInstanceOf(AgentSpace::class, $sharedAgentSpace, 'the default of a member is the shared space');
        self::assertNull($sharedAgentSpace->accountId ?? null, 'the shared space belongs to no account');
        $firstPersonalAgentSpace = $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstAdmin, AgentSpaceKey::forPersonal());
        self::assertSame(self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpace?->accountId);

        $secondAdmin = $this->authenticateAsAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        $sharedAgentSpaceKey = AgentSpaceKey::forShared($this->agentSpaceAnchorsService->getSharedAudienceKey());
        self::assertSame((int)$sharedAgentSpace->id, (int)$this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($secondAdmin, $sharedAgentSpaceKey)?->id, 'one shared space');
        $secondPersonalAgentSpace = $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($secondAdmin, AgentSpaceKey::forPersonal());
        self::assertNotSame((int)$firstPersonalAgentSpace->id, (int)$secondPersonalAgentSpace?->id, 'a personal space per account');

        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        self::assertSame((int)$firstPersonalAgentSpace->id, (int)$this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstAdmin, AgentSpaceKey::forPersonal())?->id, 'found again, not created again');
        self::assertSame(3, $this->countRows(DBAgentSpaceModel::getTableName()));
        self::assertSame(3, $this->countRows(DBAgentSpaceAnchorModel::getTableName()));

        $agentSpaceChoicesPage = $this->agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($firstAdmin);
        self::assertTrue($agentSpaceChoicesPage->isAvailable);
        self::assertSame(2, $agentSpaceChoicesPage->totalCount, 'the shared and the own personal space');
        self::assertSame($sharedAgentSpaceKey->toString(), $agentSpaceChoicesPage->defaultAgentSpaceKey);
        self::assertSame(1, $this->agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($firstAdmin, 'personal')->totalCount, 'the search narrows the list');
        self::assertCount(1, $this->agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($firstAdmin, null, 1, 1)->agentSpaceChoices->getElements(), 'top and skip page it');
    }

    public function testAnAccountOutsideTheAudienceStartsInNoAnchoredSpace(): void
    {
        $outsider = $this->authenticateAsAccount(self::OUTSIDER_ACCOUNT_ID);
        self::assertNull($this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($outsider, null), 'its default: as before (account level)');
        foreach ([AgentSpaceKey::forShared($this->agentSpaceAnchorsService->getSharedAudienceKey()), AgentSpaceKey::forPersonal(), AgentSpaceKey::forShared('OTHER_AUDIENCE')] as $agentSpaceKey) {
            try {
                $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($outsider, $agentSpaceKey);
                self::fail('an account outside the audience is refused: ' . $agentSpaceKey->toString());
            } catch (ForbiddenException|BadRequestException) {
            }
        }
        self::assertSame(0, $this->countRows(DBAgentSpaceModel::getTableName()));
    }

    public function testTheSharedSpaceIsTheAudiencesAndAPersonalSpaceItsOwnersAlone(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId, $secondPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $agentSpacesService = $this->getAgentSpacesService();

        $secondAdmin = $this->authenticateAsAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        self::assertNotNull($this->findAgentSpaceUnderRights($sharedAgentSpaceId), 'a member reads the shared space');
        self::assertNull($this->findAgentSpaceUnderRights($firstPersonalAgentSpaceId), 'another admin does not read a personal space');
        self::assertEqualsCanonicalizing([$sharedAgentSpaceId, $secondPersonalAgentSpaceId], $this->findAgentSpaceIdsUnderRights(false));
        self::assertSame([$secondPersonalAgentSpaceId], $this->findAgentSpaceIdsUnderRights(true), 'a member never changes the shared space');
        self::assertSame(AgentSpaceAnchor::KIND_SHARED, $this->findAgentSpaceUnderRights($sharedAgentSpaceId)?->agentSpaceChoice?->kind, 'the expand');
        $agentSpacesService->requireAgentSpaceUsableByAccount($this->findAgentSpacePastRights($sharedAgentSpaceId), $secondAdmin);
        try {
            $agentSpacesService->requireAgentSpaceUsableByAccount($this->findAgentSpacePastRights($firstPersonalAgentSpaceId), $secondAdmin);
            self::fail('another admin may not use a personal space');
        } catch (ForbiddenException) {
        }
        self::assertNull($this->agentSpaceAnchorsService->findReadableAnchorOfAgentSpaceId($firstPersonalAgentSpaceId), 'nor read its anchor');

        $outsider = $this->authenticateAsAccount(self::OUTSIDER_ACCOUNT_ID);
        self::assertSame([], $this->findAgentSpaceIdsUnderRights(false), 'an account outside the audience reads no anchored space');
        self::assertNull($this->agentSpaceAnchorsService->findReadableAnchorOfAgentSpaceId($sharedAgentSpaceId));
        try {
            $agentSpacesService->requireAgentSpaceUsableByAccount($this->findAgentSpacePastRights($sharedAgentSpaceId), $outsider);
            self::fail('an account outside the audience may not use the shared space');
        } catch (ForbiddenException) {
        }

        $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        self::assertSame(AgentSpaceAnchor::KIND_PERSONAL, $this->findAgentSpaceUnderRights($firstPersonalAgentSpaceId)?->agentSpaceChoice?->kind);
    }

    public function testMembersReadTheConversationsOfTheSharedSpaceButOnlyTheOwnerChangesThem(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(401, self::FIRST_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(402, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $this->insertConversationWithMessage(403, self::FIRST_ADMIN_ACCOUNT_ID, null);

        $this->authenticateAsAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        self::assertSame([401], $this->findConversationIdsUnderRights(false), 'a member reads a colleague\'s shared conversation only');
        self::assertSame([4010], $this->findMessageIdsUnderRights(false), 'and its transcript');
        self::assertSame([], $this->findConversationIdsUnderRights(true), 'but never changes or deletes it');
        self::assertSame([], $this->findMessageIdsUnderRights(true));

        $this->authenticateAsAccount(self::OUTSIDER_ACCOUNT_ID);
        self::assertSame([], $this->findConversationIdsUnderRights(false), 'an account outside the audience reads none');
        self::assertSame([], $this->findMessageIdsUnderRights(false));

        $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        self::assertSame([401, 402, 403], $this->findConversationIdsUnderRights(false));
        self::assertSame([401, 402, 403], $this->findConversationIdsUnderRights(true), 'the owner changes its own in every kind');

        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', false);
        $this->authenticateAsAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        self::assertSame([], $this->findConversationIdsUnderRights(false), 'the shared kind switched off: the owner rule alone');
    }

    public function testTheHistoryFilterAndItsCountsFollowTheReadRights(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId, $secondPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(421, self::FIRST_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(422, self::SECOND_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(423, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $this->insertConversationWithMessage(424, self::SECOND_ADMIN_ACCOUNT_ID, $secondPersonalAgentSpaceId);
        $this->insertConversationWithMessage(425, self::SECOND_ADMIN_ACCOUNT_ID, null);
        $aIConversationsService = $this->getAIConversationsService();

        $this->authenticateAsAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        self::assertSame([421, 422], $this->findIdsOfHistory($aIConversationsService, null, AgentSpaceAnchor::KIND_SHARED));
        self::assertSame([424, 425], $this->findIdsOfHistory($aIConversationsService, null, AgentSpaceAnchor::KIND_PERSONAL), 'the own personal and the own account-level conversation, never a colleague\'s');
        self::assertSame([], $this->findIdsOfHistory($aIConversationsService, $firstPersonalAgentSpaceId, null), 'a foreign space id finds nothing');
        self::assertSame([], $this->findIdsOfHistory($aIConversationsService, null, AgentSpaceAnchor::KIND_RECORD), 'the reserved record kind has no rows yet');
        self::assertSame([421, 422, 424, 425], $this->findIdsOfHistory($aIConversationsService, null, null));

        $countsByAgentSpaceId = [];
        foreach ($aIConversationsService->countVisibleToCustomerByAgentSpace()->getElements() as $agentSpaceConversationCount) {
            $countsByAgentSpaceId[(string)($agentSpaceConversationCount->agentSpaceId ?? 'account')] = [$agentSpaceConversationCount->kind, $agentSpaceConversationCount->count];
        }
        ksort($countsByAgentSpaceId);
        $expectedCounts = [(string)$sharedAgentSpaceId => [AgentSpaceAnchor::KIND_SHARED, 2], (string)$secondPersonalAgentSpaceId => [AgentSpaceAnchor::KIND_PERSONAL, 1], 'account' => [null, 1]];
        ksort($expectedCounts);
        self::assertSame($expectedCounts, $countsByAgentSpaceId, 'one grouped query under the read rights');
    }

    public function testTheHistoryChipsCountRootConversationsAndAgreeWithTheKindFilterAndTheTotalCount(): void
    {
        $this->agentAccountRightsService->readerOfAllRowsAccountIds = [self::READER_OF_ALL_ROWS_ACCOUNT_ID];
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::READER_OF_ALL_ROWS_ACCOUNT_ID, 'email' => 'account' . self::READER_OF_ALL_ROWS_ACCOUNT_ID . '@example.test']);
        $this->agentSpaceAnchorsService->memberAccountIds = [self::FIRST_ADMIN_ACCOUNT_ID, self::SECOND_ADMIN_ACCOUNT_ID, self::READER_OF_ALL_ROWS_ACCOUNT_ID];
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId, $secondPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(501, self::FIRST_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(502, self::SECOND_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(503, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $this->insertConversationWithMessage(504, self::SECOND_ADMIN_ACCOUNT_ID, $secondPersonalAgentSpaceId);
        $this->insertConversationWithMessage(505, self::FIRST_ADMIN_ACCOUNT_ID, null);
        $this->insertConversationWithMessage(506, self::SECOND_ADMIN_ACCOUNT_ID, null);
        $this->insertConversationWithMessage(507, self::OUTSIDER_ACCOUNT_ID, null);
        $this->insertConversationWithMessage(508, self::READER_OF_ALL_ROWS_ACCOUNT_ID, null);
        // the delegation sub-conversations of 501, 503 and 505: part of their root's tree, never a row of the history
        foreach ([511 => [501, $sharedAgentSpaceId], 512 => [503, $firstPersonalAgentSpaceId], 513 => [505, null]] as $childConversationId => [$rootConversationId, $agentSpaceId]) {
            $this->insertRow(DBAIConversationModel::getTableName(), [
                'id' => $childConversationId,
                'accountId' => self::FIRST_ADMIN_ACCOUNT_ID,
                'agentSpaceId' => $agentSpaceId,
                'rootConversationId' => $rootConversationId,
                'delegatedFromMessageId' => $rootConversationId * 10,
            ]);
        }
        $aIConversationsService = $this->getAIConversationsService();
        $historyKinds = [AgentSpaceAnchor::KIND_SHARED, AgentSpaceAnchor::KIND_PERSONAL, AgentSpaceConversationsFilter::KIND_ALL];

        $expectedHistoryByAccountId = [
            self::FIRST_ADMIN_ACCOUNT_ID => [[501, 502], [503, 505], [501, 502, 503, 505]],
            self::SECOND_ADMIN_ACCOUNT_ID => [[501, 502], [504, 506], [501, 502, 504, 506]],
            // reads every row, yet its personal chip holds its OWN conversations only
            self::READER_OF_ALL_ROWS_ACCOUNT_ID => [[501, 502], [508], [501, 502, 508]],
            self::OUTSIDER_ACCOUNT_ID => [[], [507], [507]],
        ];
        foreach ($expectedHistoryByAccountId as $accountId => $expectedIdsByKind) {
            $this->authenticateAsAccount($accountId);
            $agentSpaceKindConversationCounts = $aIConversationsService->countVisibleToCustomerByAgentSpaceKind();
            $countsByKind = [$agentSpaceKindConversationCounts->shared, $agentSpaceKindConversationCounts->personal, $agentSpaceKindConversationCounts->all];
            foreach ($historyKinds as $kindIndex => $historyKind) {
                self::assertSame($expectedIdsByKind[$kindIndex], $this->findIdsOfHistory($aIConversationsService, null, $historyKind), "account $accountId, $historyKind: the list");
                self::assertSame(count($expectedIdsByKind[$kindIndex]), $countsByKind[$kindIndex], "account $accountId, $historyKind: the chip counts the list");
                $agentSpaceConversationsFilter = new AgentSpaceConversationsFilter();
                $agentSpaceConversationsFilter->kind = $historyKind;
                self::assertSame($countsByKind[$kindIndex], $aIConversationsService->countVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter), "account $accountId, $historyKind: the total count");
            }
            self::assertSame($countsByKind[0] + $countsByKind[1], $countsByKind[2], 'the two chips never overlap');
        }

        $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        $agentSpaceConversationsFilter = new AgentSpaceConversationsFilter();
        $agentSpaceConversationsFilter->kind = AgentSpaceAnchor::KIND_PERSONAL;
        $agentSpaceConversationsFilter->includeDelegatedConversations = true;
        self::assertSame([503, 505, 512, 513], $this->findIdsOf($aIConversationsService->findAllVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter)), 'the sub-conversations only on request');
        self::assertSame(4, $aIConversationsService->countVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter));
        self::assertSame(['' => 1, $sharedAgentSpaceId => 2, $firstPersonalAgentSpaceId => 1], $this->findCountsByAgentSpaceId($aIConversationsService), 'per space: root conversations only');

        $this->authenticateAsAccount(self::READER_OF_ALL_ROWS_ACCOUNT_ID);
        self::assertSame([501, 502, 503, 504, 505, 506, 507, 508], $this->findIdsOfHistory($aIConversationsService, null, null), 'no kind: every root conversation the reader may read');
        self::assertSame(
            ['' => 1, $sharedAgentSpaceId => 2, $firstPersonalAgentSpaceId => 1, $secondPersonalAgentSpaceId => 1],
            $this->findCountsByAgentSpaceId($aIConversationsService),
            'the account-level row counts the reader\'s own conversations without a space, not everyone\'s'
        );

        // the list route: the request's own `filters` on top, `totalCount` of the filter without a page, the chips
        // the route writes the request's options on the class defaults: kept apart from the other tests
        AIConversations::setDefaultQueryOptionsSnapshot();
        try {
            $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
            foreach ([[AgentSpaceAnchor::KIND_SHARED, 2], [AgentSpaceAnchor::KIND_PERSONAL, 2], [AgentSpaceConversationsFilter::KIND_ALL, 4]] as [$historyKind, $expectedTotalCount]) {
                $requestDto = new AIConversationsGetRequestDto();
                $requestDto->setPropertiesFromRequest(Request::create('/listAllConversations', 'GET', [
                    'agentSpaceKind' => $historyKind,
                    'filters' => 'rootConversationId eq null',
                    'orderBy' => 'id desc',
                    'top' => 1,
                    'includeCountsByAgentSpaceKind' => 'true',
                ]));
                $wireResponse = json_decode((string)(new SharedConversationWritesFixtureController())->listAllConversations($requestDto, $aIConversationsService)->getContent(), true, 512, JSON_THROW_ON_ERROR);
                self::assertCount(1, $wireResponse['aiConversations']['elements'], "$historyKind: one page of one");
                self::assertSame($expectedTotalCount, $wireResponse['totalCount'], "$historyKind: the total count ignores the page");
                self::assertSame(['shared' => 2, 'personal' => 2, 'all' => 4], array_intersect_key($wireResponse['countsByAgentSpaceKind'], ['shared' => 0, 'personal' => 0, 'all' => 0]));
            }

            // a host filter of the request applies to the list, its total and every count alike
            foreach ([[AgentSpaceAnchor::KIND_SHARED, 1], [AgentSpaceAnchor::KIND_PERSONAL, 1], [AgentSpaceConversationsFilter::KIND_ALL, 2]] as [$historyKind, $expectedTotalCount]) {
                $requestDto = new AIConversationsGetRequestDto();
                $requestDto->setPropertiesFromRequest(Request::create('/listAllConversations', 'GET', [
                    'agentSpaceKind' => $historyKind,
                    'filters' => "accountId eq '" . self::FIRST_ADMIN_ACCOUNT_ID . "' and id ni ['505']",
                    'top' => 50,
                    'includeCountsByAgentSpaceKind' => 'true',
                    'includeCountsByAgentSpace' => 'true',
                ]));
                $wireResponse = json_decode((string)(new SharedConversationWritesFixtureController())->listAllConversations($requestDto, $aIConversationsService)->getContent(), true, 512, JSON_THROW_ON_ERROR);
                self::assertCount($expectedTotalCount, $wireResponse['aiConversations']['elements'], "$historyKind under the host filter: the list");
                self::assertSame($expectedTotalCount, $wireResponse['totalCount'], "$historyKind under the host filter: the total");
                self::assertSame(['shared' => 1, 'personal' => 1, 'all' => 2], array_intersect_key($wireResponse['countsByAgentSpaceKind'], ['shared' => 0, 'personal' => 0, 'all' => 0]), 'the chips under the host filter');
                $countsByAgentSpaceId = [];
                foreach ($wireResponse['countsByAgentSpace']['elements'] ?? $wireResponse['countsByAgentSpace'] as $wireCount) {
                    $countsByAgentSpaceId[(string)($wireCount['agentSpaceId'] ?? 'account')] = $wireCount['count'];
                }
                ksort($countsByAgentSpaceId);
                $expectedCountsByAgentSpaceId = [(string)$sharedAgentSpaceId => 1, (string)$firstPersonalAgentSpaceId => 1];
                ksort($expectedCountsByAgentSpaceId);
                self::assertSame($expectedCountsByAgentSpaceId, $countsByAgentSpaceId, 'the counts per space under the host filter');
            }
        } finally {
            AIConversations::restoreDefaultQueryOptionsSnapshot();
        }
    }

    public function testTheConversationsListExpandsEachRowsSpaceWithItsChoice(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(426, self::SECOND_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(427, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $this->insertConversationWithMessage(428, self::FIRST_ADMIN_ACCOUNT_ID, null);
        $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        // the space is the conversation's parent: a request expands it only where the application allows the expand
        // of parent relations (the framework's default refuses it with 400)
        Config::overrideSettingForTest('Base.QueryOptions.expandOnParentElements', true);
        $this->forgetExpandDefinitions();

        $requestDto = new AIConversationsGetRequestDto();
        $requestDto->setPropertiesFromRequest(Request::create('/listAllConversations', 'GET', ['expand' => 'agentSpace(expand=agentSpaceChoice)']));
        $responseDto = (new SharedConversationWritesFixtureController())->listAllConversations($requestDto, $this->getAIConversationsService());

        $agentSpacesByConversationId = [];
        foreach (json_decode((string)$responseDto->getContent(), true, 512, JSON_THROW_ON_ERROR)['aiConversations']['elements'] as $wireConversation) {
            $agentSpacesByConversationId[(int)$wireConversation['id']] = $wireConversation['agentSpace'] ?? null;
        }
        ksort($agentSpacesByConversationId);
        self::assertSame([426, 427, 428], array_keys($agentSpacesByConversationId), 'the colleague\'s shared, the own personal and the account-level conversation');
        self::assertNull($agentSpacesByConversationId[428], 'account level has no space');

        $sharedAgentSpaceChoice = $agentSpacesByConversationId[426]['agentSpaceChoice'] ?? null;
        self::assertIsArray($sharedAgentSpaceChoice, 'the nested expand loads the choice of the shared space');
        self::assertSame(AgentSpaceKey::forShared($this->agentSpaceAnchorsService->getSharedAudienceKey())->toString(), $sharedAgentSpaceChoice['agentSpaceKey']);
        self::assertSame(AgentSpaceAnchor::KIND_SHARED, $sharedAgentSpaceChoice['kind']);
        self::assertSame($this->agentSpaceAnchorsService->getConfiguration()->getSharedSpaceName(), $sharedAgentSpaceChoice['label']);
        self::assertSame($this->agentSpaceAnchorsService->getConfiguration()->getSharedSpaceIcon(), $sharedAgentSpaceChoice['icon'] ?? null);

        $personalAgentSpaceChoice = $agentSpacesByConversationId[427]['agentSpaceChoice'] ?? null;
        self::assertIsArray($personalAgentSpaceChoice, 'and of the personal space');
        self::assertSame(AgentSpaceAnchor::KIND_PERSONAL, $personalAgentSpaceChoice['kind']);
        self::assertSame($this->agentSpaceAnchorsService->getConfiguration()->getPersonalSpaceName(), $personalAgentSpaceChoice['label']);
        self::assertSame($this->agentSpaceAnchorsService->getConfiguration()->getPersonalSpaceIcon(), $personalAgentSpaceChoice['icon'] ?? null);
    }

    public function testARevocationBetweenAdmissionAndExecutionRefusesTheTurnTheDriveAndTheToolBody(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(431, self::FIRST_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(432, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $sharedConversation = $this->buildConversation(431);
        $toolCallProvenance = $this->buildToolCallProvenance(431, $sharedAgentSpaceId, self::FIRST_ADMIN_ACCOUNT_ID);
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($sharedConversation), 'admitted');
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstToolCall($toolCallProvenance));

        $this->agentSpaceAnchorsService->memberAccountIds = [self::SECOND_ADMIN_ACCOUNT_ID];
        self::assertSame(AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE, $this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($sharedConversation), 'the next turn');
        self::assertSame(AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE, $this->agentSpaceAnchorsService->findReasonAgainstToolCall($toolCallProvenance), 'the admitted tool body (a background worker, a stored step)');
        $evalProvenance = AgentToolCallProvenance::forEvalHarness($this->findAgentSpacePastRights($sharedAgentSpaceId), $sharedConversation);
        self::assertNotNull($this->agentSpaceAnchorsService->findReasonAgainstToolCall($evalProvenance), 'an evaluation call with the server-resolved space');
        $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        try {
            $this->getAIConversationsService()->findConversationToDrive(false, 431, null, null);
            self::fail('the drive of the conversation is refused, never continued at account level');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE, $forbiddenException->getMessage());
        }
        self::assertSame(AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE, $this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(432)), 'the personal space follows its own rule — by default a member\'s, so revoked too');
        $this->agentSpaceAnchorsService->memberAccountIds = [self::FIRST_ADMIN_ACCOUNT_ID, self::SECOND_ADMIN_ACCOUNT_ID];
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($sharedConversation), 'given back: asked fresh, no memo outlives a change');
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(432)));

        $this->authenticateAsAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        $directCallProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent($this->findAgentSpacePastRights($firstPersonalAgentSpaceId));
        self::assertSame(AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE, $this->agentSpaceAnchorsService->findReasonAgainstToolCall($directCallProvenance), 'an MCP call without a conversation: the authenticated account, never another\'s personal space');

        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', false);
        self::assertSame(AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE, $this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(432)), 'a kind switched off with the table present refuses its spaces');
    }

    public function testACallAdmittedBeforeAMoveIsRefusedAfterIt(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(441, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $toolCallProvenance = $this->buildToolCallProvenance(441, $firstPersonalAgentSpaceId, self::FIRST_ADMIN_ACCOUNT_ID);
        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);

        $this->getAgentSpaceMovesService()->moveConversationToAgentSpace($this->buildConversation(441), $firstAdmin, AgentSpaceKey::forShared($this->agentSpaceAnchorsService->getSharedAudienceKey()), true, false);

        self::assertSame($sharedAgentSpaceId, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 441)['agentSpaceId']);
        self::assertSame(AgentSpaceAnchorsService::SPACE_CHANGED_MESSAGE, $this->agentSpaceAnchorsService->findReasonAgainstToolCall($toolCallProvenance), 'the personal call never runs in the shared space');
    }

    public function testTheOwnerMovesItsConversationBetweenItsSpacesAndNothingElseMoves(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId, $secondPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(451, self::FIRST_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(452, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $this->insertConversationWithMessage(453, self::FIRST_ADMIN_ACCOUNT_ID, $secondPersonalAgentSpaceId);
        $agentSpaceMovesService = $this->getAgentSpaceMovesService();
        $sharedKey = AgentSpaceKey::forShared($this->agentSpaceAnchorsService->getSharedAudienceKey());
        $personalKey = AgentSpaceKey::forPersonal();

        $secondAdmin = $this->authenticateAsAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        self::assertSame(AgentSpaceMovesService::NOT_OWN_ROOT_CONVERSATION_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(451), $secondAdmin, $personalKey, false), 'a colleague\'s conversation never moves');
        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        self::assertSame(AgentSpaceMovesService::SHARING_NOT_CONFIRMED_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(452), $firstAdmin, $sharedKey, false), 'personal → shared only confirmed');
        self::assertSame(AgentSpaceMovesService::ALREADY_IN_TARGET_SPACE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(452), $firstAdmin, $personalKey, false));
        self::assertSame(AgentSpaceMovesService::NOT_IN_OWN_ANCHORED_SPACE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(453), $firstAdmin, $sharedKey, true), 'a conversation in another\'s personal space never moves');
        try {
            $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(451), $firstAdmin, AgentSpaceKey::forRecord('Order', 7), false);
            self::fail('a record space is no target in this release');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentSpaceAnchorsService::FEATURE_NOT_AVAILABLE_MESSAGE, $forbiddenException->getMessage());
        }

        $rowBefore = $this->findStoredRow(DBAIConversationModel::getTableName(), 451);
        $movedConversation = $agentSpaceMovesService->moveConversationToAgentSpace($this->buildConversation(451), $firstAdmin, $personalKey, false, false);
        self::assertSame($firstPersonalAgentSpaceId, (int)$movedConversation->agentSpaceId);
        $rowAfter = $this->findStoredRow(DBAIConversationModel::getTableName(), 451);
        self::assertSame($firstPersonalAgentSpaceId, (int)$rowAfter['agentSpaceId']);
        unset($rowBefore['agentSpaceId'], $rowAfter['agentSpaceId'], $rowBefore['runState'], $rowAfter['runState'], $rowBefore['runToken'], $rowAfter['runToken'], $rowBefore['runClaimedAt'], $rowAfter['runClaimedAt'], $rowBefore['updated'], $rowAfter['updated'], $rowBefore['runHeartbeatAt'], $rowAfter['runHeartbeatAt'], $rowBefore['agentWorkingState'], $rowAfter['agentWorkingState'], $rowBefore['environment'], $rowAfter['environment']);
        self::assertSame($rowBefore, $rowAfter, 'the move writes the space column (under its own run claim) and nothing else');
        self::assertSame('IDLE', $this->findStoredRow(DBAIConversationModel::getTableName(), 451)['runState'], 'the claim is released');

        try {
            $agentSpaceMovesService->moveConversationToAgentSpace($this->buildConversation(452), $firstAdmin, $sharedKey, false, false);
            self::fail('a refused move answers with its reason');
        } catch (BadRequestException $badRequestException) {
            self::assertSame(AgentSpaceMovesService::SHARING_NOT_CONFIRMED_MESSAGE, $badRequestException->getMessage());
        }
    }

    public function testAMoveLeavesATimelineLineThePersonReadsAndTheModelNever(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(471, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        $agentSpaceAnchorsService = $this->agentSpaceAnchorsService;
        $personalSpaceName = (string)$agentSpaceAnchorsService->findAnchoredAgentSpaceName($firstPersonalAgentSpaceId);
        $sharedSpaceName = (string)$agentSpaceAnchorsService->findAnchoredAgentSpaceName($sharedAgentSpaceId);

        $this->getAgentSpaceMovesService()->moveConversationToAgentSpace(
            $this->buildConversation(471),
            $firstAdmin,
            AgentSpaceKey::forShared($agentSpaceAnchorsService->getSharedAudienceKey()),
            true,
            false
        );

        $storedRows = $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT * FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageModel::getTableName())
            . ' WHERE ' . $this->getSqlDialect()->quote('aiConversationId') . ' = ? ORDER BY ' . $this->getSqlDialect()->quote('indexInConversation'),
            [471]
        );
        self::assertCount(2, $storedRows, 'the question and the move\'s line; no signal without a driven turn');
        $timelineLineRow = $storedRows[1];
        self::assertSame(1, (int)$timelineLineRow['indexInConversation'], 'after the conversation\'s last row');
        self::assertSame(AIConversationMessage::MESSAGE_TOOL_MESSAGE, $timelineLineRow['messageType'], 'a row the model never reads');
        self::assertSame(AIConversationMessage::ROLE_ASSISTANT, $timelineLineRow['role']);
        self::assertSame(AIConversationMessage::AUTHOR_TOOL, $timelineLineRow['authorType']);
        self::assertSame('platform:' . AgentSpaceMovesService::MOVED_TIMELINE_LINE_REASON, $timelineLineRow['signalSource']);
        self::assertNotSame('', $personalSpaceName);
        self::assertSame(
            sprintf(AgentSpaceMovesService::MOVED_TIMELINE_LINE_TEXT, json_encode($personalSpaceName, JSON_UNESCAPED_UNICODE), json_encode($sharedSpaceName, JSON_UNESCAPED_UNICODE)),
            AgentSpaceMoveLine::removeDataBlockFromTimelineLineText($timelineLineRow['message']),
            'names both spaces'
        );
        $agentSpaceMoveLine = AgentSpaceMoveLine::fromTimelineLineText($timelineLineRow['message']);
        self::assertNotNull($agentSpaceMoveLine, 'the text carries both spaces as a data block');
        self::assertSame(AgentSpaceAnchor::KIND_PERSONAL, $agentSpaceMoveLine->fromSpace->kind);
        self::assertSame($firstPersonalAgentSpaceId, $agentSpaceMoveLine->fromSpace->agentSpaceId);
        self::assertSame($firstPersonalAgentSpaceId, $agentSpaceMoveLine->fromSpace->agentSpaceKey, 'the key a client reads the name by');
        self::assertSame($personalSpaceName, $agentSpaceMoveLine->fromSpace->name);
        self::assertSame(AgentSpaceAnchor::KIND_SHARED, $agentSpaceMoveLine->toSpace->kind);
        self::assertSame($sharedAgentSpaceId, $agentSpaceMoveLine->toSpace->agentSpaceId);
        self::assertSame($sharedSpaceName, $agentSpaceMoveLine->toSpace->name);
        self::assertSame($sharedAgentSpaceId, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 471)['agentSpaceId']);
    }

    public function testAMoveIsRefusedWhileWorkOfTheConversationStillRuns(): void
    {
        [, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(461, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId, ['runState' => 'RUNNING']);
        $this->insertConversationWithMessage(462, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId, ['agentTurnOwedAt' => '2026-12-01 10:00:00']);
        $this->insertConversationWithMessage(463, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 464, 'accountId' => self::FIRST_ADMIN_ACCOUNT_ID, 'agentSpaceId' => $firstPersonalAgentSpaceId, 'rootConversationId' => 463, 'delegatedFromMessageId' => 4630, 'runState' => 'RUNNING']);
        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        $sharedKey = AgentSpaceKey::forShared($this->agentSpaceAnchorsService->getSharedAudienceKey());

        foreach ([461 => 'a running turn', 462 => 'an owed turn', 463 => 'a running sub-agent'] as $conversationId => $runningWork) {
            try {
                $this->getAgentSpaceMovesService()->moveConversationToAgentSpace($this->buildConversation($conversationId), $firstAdmin, $sharedKey, true, false);
                self::fail('refused while ' . $runningWork);
            } catch (ConflictException) {
            }
            self::assertSame($firstPersonalAgentSpaceId, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), $conversationId)['agentSpaceId'], $runningWork . ': nothing moved');
        }
        self::assertSame('RUNNING', $this->findStoredRow(DBAIConversationModel::getTableName(), 461)['runState'], 'the running claim is left alone');
    }

    public function testMemoriesNeverCarryAccountLevelContentIntoASharedConversation(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $agentMemories = AgentMemories::newInstance();
        foreach ([[1, null], [2, $sharedAgentSpaceId], [3, $firstPersonalAgentSpaceId]] as [$memoryId, $agentSpaceId]) {
            $agentMemory = AgentMemory::newInstance();
            $agentMemory->id = $memoryId;
            $agentMemory->accountId = self::FIRST_ADMIN_ACCOUNT_ID;
            $agentMemory->agentSpaceId = $agentSpaceId;
            $agentMemories->add($agentMemory);
        }
        $agentMemoriesService = $this->getAgentMemoriesService();

        self::assertSame([2], $this->findMemoryIds($agentMemoriesService->keepOnlyMemoriesFitForConversationSpaceId($agentMemories, $sharedAgentSpaceId)), 'personal → shared: only the shared space\'s own');
        self::assertSame([1, 2, 3], $this->findMemoryIds($agentMemoriesService->keepOnlyMemoriesFitForConversationSpaceId($agentMemories, $firstPersonalAgentSpaceId)), 'into a personal conversation: its owner reads them all');
        self::assertSame([1, 2, 3], $this->findMemoryIds($agentMemoriesService->keepOnlyMemoriesFitForConversationSpaceId($agentMemories, null)), 'account level as before');
    }

    public function testTheAudienceRuleOfConnectionsAndRecallKnowsTheTwoKinds(): void
    {
        [$sharedAgentSpaceId, $firstPersonalAgentSpaceId] = $this->createAnchoredSpaces();
        $this->insertConversationWithMessage(471, self::FIRST_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId);
        $this->insertConversationWithMessage(472, self::FIRST_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId);
        $agentConnectionsService = new AgentConnectionsService();
        $agentConnection = AgentConnection::newInstance();
        self::assertTrue($agentConnectionsService->isConversationReadByOthers(471, $agentConnection));
        self::assertFalse($agentConnectionsService->isConversationReadByOthers(472, $agentConnection));
        self::assertTrue($agentConnectionsService->isAccountMemberOfAgentSpace(self::SECOND_ADMIN_ACCOUNT_ID, $sharedAgentSpaceId));
        self::assertFalse($agentConnectionsService->isAccountMemberOfAgentSpace(self::OUTSIDER_ACCOUNT_ID, $sharedAgentSpaceId));
        self::assertFalse($agentConnectionsService->isAccountMemberOfAgentSpace(self::SECOND_ADMIN_ACCOUNT_ID, $firstPersonalAgentSpaceId));
        self::assertSame('Admin team', $agentConnectionsService->describeAgentSpace($sharedAgentSpaceId));
        self::assertFalse((new AgentConversationRecallService())->isConversationReadByOthers($this->buildConversation(472)));
        self::assertTrue((new AgentConversationRecallService())->isConversationReadByOthers($this->buildConversation(471)));
    }

    public function testTwoFirstStartsAtOnceLeaveOnePersonalSpace(): void
    {
        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        $storedAgentSpace = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($firstAdmin);
        $this->agentSpaceAnchorsService->missNextPersonalLookup = true;

        $agentSpaceOfTheSecondStart = $this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($firstAdmin);

        self::assertSame((int)$storedAgentSpace->id, (int)$agentSpaceOfTheSecondStart->id, 'the loser reads the winner\'s space');
        self::assertSame(1, $this->countRows(DBAgentSpaceModel::getTableName()), 'the loser\'s space was rolled back');
    }

    public function testSwitchedOnWithoutTheTableAnExplicitKeyIsRefusedAndLegacySpacesStay(): void
    {
        $this->insertAgentSpaceRow(['id' => 32, 'accountId' => self::FIRST_ADMIN_ACCOUNT_ID]);
        $this->insertConversationWithMessage(481, self::FIRST_ADMIN_ACCOUNT_ID, 32);
        $this->insertConversationWithMessage(482, self::FIRST_ADMIN_ACCOUNT_ID, null);
        $this->dropAnchorTable();

        $firstAdmin = $this->authenticateAsAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        self::assertFalse($this->agentSpaceAnchorsService->areAnchorsUsable());
        self::assertNull($this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstAdmin, null), 'a start without a key runs at account level');
        try {
            $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstAdmin, AgentSpaceKey::forPersonal());
            self::fail('an explicit key is refused');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentSpaceAnchorsService::FEATURE_NOT_AVAILABLE_MESSAGE, $forbiddenException->getMessage());
        }
        self::assertSame([32], $this->findAgentSpaceIdsUnderRights(false), 'the spaces are read without the shared rule');
        self::assertNull($this->findAgentSpaceUnderRights(32)?->agentSpaceChoice);
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(481)), 'the own legacy space keeps working');
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(482)), 'account level keeps working');
        self::assertTrue((new AgentConnectionsService())->isConversationReadByOthers(481, AgentConnection::newInstance()), 'fail closed');
        try {
            $this->getAgentSpaceMovesService()->moveConversationToAgentSpace($this->buildConversation(481), $firstAdmin, AgentSpaceKey::forPersonal(), false, false);
            self::fail('a move is refused');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentSpaceAnchorsService::FEATURE_NOT_AVAILABLE_MESSAGE, $forbiddenException->getMessage());
        }
        $agentSpaceConversationsFilter = new AgentSpaceConversationsFilter();
        $agentSpaceConversationsFilter->kind = AgentSpaceAnchor::KIND_SHARED;
        self::assertSame([], $this->getAIConversationsService()->findAllVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter)->getElements(), 'a kind filter without the table finds nothing');
    }

    /** @return int[] the shared space, the first admin's and the second admin's personal space */
    protected function createAnchoredSpaces(): array
    {
        $firstAdmin = $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        $secondAdmin = $this->buildAccount(self::SECOND_ADMIN_ACCOUNT_ID);
        return [
            (int)$this->agentSpaceAnchorsService->findOrCreateSharedAgentSpace($this->agentSpaceAnchorsService->getSharedAudienceKey())->id,
            (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($firstAdmin)->id,
            (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($secondAdmin)->id,
        ];
    }

    /** @param array<string, mixed> $extraColumns */
    protected function insertConversationWithMessage(int $conversationId, int $accountId, ?int $agentSpaceId, array $extraColumns = []): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => $conversationId, 'accountId' => $accountId, 'agentSpaceId' => $agentSpaceId] + $extraColumns);
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $conversationId * 10,
            'aiConversationId' => $conversationId,
            'indexInConversation' => 0,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_USER,
            'message' => 'a question',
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

    protected function buildToolCallProvenance(int $conversationId, int $agentSpaceId, int $ownerAccountId): AgentToolCallProvenance
    {
        $agentToolCallProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $agentToolCallProvenance->conversationId = $conversationId;
        $agentToolCallProvenance->agentSpaceId = $agentSpaceId;
        $agentToolCallProvenance->conversationOwnerAccountId = $ownerAccountId;
        return $agentToolCallProvenance;
    }

    /** @return int[] */
    protected function findIdsOfHistory(AIConversationsService $aIConversationsService, ?int $agentSpaceId, ?string $kind): array
    {
        $agentSpaceConversationsFilter = new AgentSpaceConversationsFilter();
        $agentSpaceConversationsFilter->agentSpaceId = $agentSpaceId;
        $agentSpaceConversationsFilter->kind = $kind;
        $conversationIds = [];
        foreach ($aIConversationsService->findAllVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter)->getElements() as $aIConversation) {
            $conversationIds[] = (int)$aIConversation->id;
        }
        sort($conversationIds);
        return $conversationIds;
    }

    /** @return int[] */
    protected function findIdsOf(AIConversations $aIConversations): array
    {
        $conversationIds = [];
        foreach ($aIConversations->getElements() as $aIConversation) {
            $conversationIds[] = (int)$aIConversation->id;
        }
        sort($conversationIds);
        return $conversationIds;
    }

    /** @return array<int|string, int> space id ('' = account level) => count, sorted by key */
    protected function findCountsByAgentSpaceId(AIConversationsService $aIConversationsService): array
    {
        $countsByAgentSpaceId = $aIConversationsService->getEntitySetRepoClassInstance()->countVisibleToCustomerByAgentSpaceId();
        ksort($countsByAgentSpaceId);
        return $countsByAgentSpaceId;
    }

    /** @return int[] the conversation ids the authenticated account reads (or, `$forWrite`, changes) through the rights */
    protected function findConversationIdsUnderRights(bool $forWrite): array
    {
        $queryBuilder = DBAIConversation::createQueryBuilder(true);
        $forWrite ? DBAIConversation::applyUpdateRightsQuery($queryBuilder) : DBAIConversation::applyReadRightsQuery($queryBuilder);
        return $this->selectIds($queryBuilder, DBAIConversation::getBaseModelAlias());
    }

    /** @return int[] the message ids the authenticated account reads (or, `$forWrite`, changes) through the rights */
    protected function findMessageIdsUnderRights(bool $forWrite): array
    {
        $queryBuilder = DBAIConversationMessage::createQueryBuilder(true);
        $forWrite ? DBAIConversationMessage::applyUpdateRightsQuery($queryBuilder) : DBAIConversationMessage::applyReadRightsQuery($queryBuilder);
        return $this->selectIds($queryBuilder, DBAIConversationMessage::getBaseModelAlias());
    }

    /** @return int[] */
    protected function findAgentSpaceIdsUnderRights(bool $forWrite): array
    {
        $queryBuilder = DBAgentSpace::createQueryBuilder(true);
        $forWrite ? DBAgentSpace::applyUpdateRightsQuery($queryBuilder) : DBAgentSpace::applyReadRightsQuery($queryBuilder);
        return $this->selectIds($queryBuilder, DBAgentSpace::getBaseModelAlias());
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

    /** @return int[] */
    protected function findMemoryIds(AgentMemories $agentMemories): array
    {
        $memoryIds = [];
        foreach ($agentMemories->getElements() as $agentMemory) {
            $memoryIds[] = (int)$agentMemory->id;
        }
        sort($memoryIds);
        return $memoryIds;
    }

    protected function findAgentSpaceUnderRights(int $agentSpaceId): ?AgentSpace
    {
        $agentSpace = $this->getAgentSpacesService()->find($agentSpaceId, false);
        return $agentSpace instanceof AgentSpace ? $agentSpace : null;
    }

    protected function findAgentSpacePastRights(int $agentSpaceId): AgentSpace
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $this->getAgentSpacesService()->find($agentSpaceId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        self::assertInstanceOf(AgentSpace::class, $agentSpace);
        return $agentSpace;
    }

    protected function countRows(string $tableName): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote($tableName));
    }

    protected function dropAnchorTable(): void
    {
        $this->getDatabaseConnection()->executeStatement('DROP TABLE ' . $this->getSqlDialect()->quote(DBAgentSpaceAnchorModel::getTableName()));
        PackageTestDatabaseSchema::recreateOnNextUse();
        AgentSpaceAnchorsService::forgetAnchorCaches();
    }

    /** Makes the account `$accountId` the authenticated one, without the admin role. */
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

    protected function getAgentSpacesService(): AgentSpacesService
    {
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        return $agentSpacesService;
    }

    protected function getAIConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }

    protected function getAgentMemoriesService(): AgentMemoriesService
    {
        /** @var AgentMemoriesService $agentMemoriesService */
        $agentMemoriesService = DDDService::instance()->getService(AgentMemoriesService::class);
        return $agentMemoriesService;
    }

    protected function getAgentSpaceMovesService(): AgentSpaceMovesService
    {
        /** @var AgentSpaceMovesService $agentSpaceMovesService */
        $agentSpaceMovesService = DDDService::instance()->getService(AgentSpaceMovesService::class);
        return $agentSpaceMovesService;
    }
}
