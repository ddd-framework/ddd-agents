<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\TeamSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceDescription;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextSchemaService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\AgentSpaces\TeamSpaces\ConfiguredAudienceMemberAgentSpaceAnchorsService;
use DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts\AccountHierarchyAgentAccountRightsService;
use DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts\ApplicationSpacesAgentSpacesService;
use DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts\HostSearchableSpacesAgentConversationRecallService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestEnvironment;

/**
 * Team spaces per customer beside an application's own spaces (`shared.besideApplicationSpaces`), on both engines. The
 * application anchors its spaces on projects; every account belongs to the team space of its customer
 * (`findSharedAudienceKeysOfAccount()`: `customer-a`, `customer-b`); the personal space is switched on per account.
 *
 * - a member uses, starts in and reads only its own customer's team space; a start without a key stays in the
 *   application's space; the keyed lookup reads only the asked keys; the personal space off keeps the team space;
 * - the search, the recall and the reader's filter never open another customer's team space;
 * - a host rule wider than the owner rule (an account hierarchy) never reads a team conversation by id for a
 *   non-member; members, the owner and a reader of every row do;
 * - the working context of a team conversation is checked for the member who writes now;
 * - moves in every direction: only the owner, `confirmSharing` where others read the target, the target checked;
 * - the preview counts the files that stay behind and changes nothing.
 */
class TeamSpacesBesideApplicationSpacesDatabaseTest extends DatabaseTestCase
{
    protected const int FIRST_MEMBER_OF_A_ACCOUNT_ID = 31;

    protected const int SECOND_MEMBER_OF_A_ACCOUNT_ID = 32;

    protected const int MEMBER_OF_B_ACCOUNT_ID = 33;

    protected const int PARENT_ACCOUNT_ID = 34;

    protected const int SUPPORT_ACCOUNT_ID = 35;

    protected const int PROJECT_OF_A_AGENT_SPACE_ID = 71;

    protected const int PROJECT_OF_B_AGENT_SPACE_ID = 72;

    protected ConfiguredAudienceMemberAgentSpaceAnchorsService $agentSpaceAnchorsService;

    protected ApplicationSpacesAgentSpacesService $agentSpacesService;

    protected AccountHierarchyAgentAccountRightsService $agentAccountRightsService;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The fixture application requires a column of its own on every space, which a team or personal space created by the package does not carry: its own builder hooks would fill it.');
        }
        AgentSpaceAnchorsService::forgetAnchorCaches();
        $this->getAgentWorkingContextSchemaService()->forgetProbedSchema();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.besideApplicationSpaces', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.besideApplicationSpaces', true);
        // no group by default: the owner rule; a test makes it an account hierarchy
        $this->agentAccountRightsService = new AccountHierarchyAgentAccountRightsService();
        $this->replaceService(AgentAccountRightsService::class, $this->agentAccountRightsService);
        $this->agentSpaceAnchorsService = new ConfiguredAudienceMemberAgentSpaceAnchorsService();
        $this->agentSpaceAnchorsService->audienceKeysByAccountId = [
            self::FIRST_MEMBER_OF_A_ACCOUNT_ID => ['customer-a'],
            self::SECOND_MEMBER_OF_A_ACCOUNT_ID => ['customer-a'],
            self::MEMBER_OF_B_ACCOUNT_ID => ['customer-b'],
        ];
        // the personal space: the second member of A has none (the default asks this list)
        $this->agentSpaceAnchorsService->memberAccountIds = [self::FIRST_MEMBER_OF_A_ACCOUNT_ID, self::MEMBER_OF_B_ACCOUNT_ID];
        $this->agentSpaceAnchorsService->descriptionsByAudienceKey = [
            'customer-a' => AgentSpaceDescription::fromLabelAndIcon('Team A', 'users', 'Teams'),
            'customer-b' => AgentSpaceDescription::fromLabelAndIcon('Team B', 'users', 'Teams'),
        ];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);
        $this->agentSpacesService = new ApplicationSpacesAgentSpacesService();
        $this->agentSpacesService->memberAccountIdsByAgentSpaceId = [
            self::PROJECT_OF_A_AGENT_SPACE_ID => [self::FIRST_MEMBER_OF_A_ACCOUNT_ID, self::SECOND_MEMBER_OF_A_ACCOUNT_ID],
            self::PROJECT_OF_B_AGENT_SPACE_ID => [self::MEMBER_OF_B_ACCOUNT_ID],
        ];
        $this->replaceService(AgentSpacesService::class, $this->agentSpacesService);
        foreach ([self::FIRST_MEMBER_OF_A_ACCOUNT_ID, self::SECOND_MEMBER_OF_A_ACCOUNT_ID, self::MEMBER_OF_B_ACCOUNT_ID, self::PARENT_ACCOUNT_ID, self::SUPPORT_ACCOUNT_ID] as $accountId) {
            $this->insertRow(DBAccountModel::getTableName(), ['id' => $accountId, 'email' => "account$accountId@example.test"]);
        }
        $this->insertAgentSpaceRow(['id' => self::PROJECT_OF_A_AGENT_SPACE_ID, 'accountId' => self::FIRST_MEMBER_OF_A_ACCOUNT_ID]);
        $this->insertAgentSpaceRow(['id' => self::PROJECT_OF_B_AGENT_SPACE_ID, 'accountId' => self::MEMBER_OF_B_ACCOUNT_ID]);
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
        $this->getAgentWorkingContextSchemaService()->forgetProbedSchema();
    }

    public function testAMemberUsesOnlyItsOwnCustomersTeamSpaceAndAStartWithoutAKeyStaysInTheApplicationsSpace(): void
    {
        [$teamOfAAgentSpaceId, $teamOfBAgentSpaceId] = $this->createTeamSpaces();
        $firstMemberOfA = $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        self::assertNull($this->agentSpaceAnchorsService->findDefaultAgentSpaceKeyOfAccount($firstMemberOfA), 'no anchored default beside the application\'s spaces');
        self::assertNull($this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstMemberOfA, null), 'the application\'s own start decides');
        self::assertSame($teamOfAAgentSpaceId, (int)$this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstMemberOfA, AgentSpaceKey::forShared('customer-a'))?->id);
        try {
            $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($firstMemberOfA, AgentSpaceKey::forShared('customer-b'));
            self::fail('another customer\'s team space is no key of this member');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentSpaceAnchorsService::UNKNOWN_AGENT_SPACE_KEY_MESSAGE, $forbiddenException->getMessage());
        }
        self::assertFalse($this->agentSpaceAnchorsService->isAnchoredAgentSpaceUsableByAccount($teamOfBAgentSpaceId, $firstMemberOfA));
        try {
            $this->agentSpacesService->requireAgentSpaceUsableByAccount($this->findAgentSpacePastRights($teamOfBAgentSpaceId), $firstMemberOfA);
            self::fail('nor used through the space rules');
        } catch (ForbiddenException) {
        }
        $this->insertConversationWithMessage(801, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $teamOfAAgentSpaceId);
        $this->insertConversationWithMessage(802, self::MEMBER_OF_B_ACCOUNT_ID, $teamOfBAgentSpaceId);
        $this->insertConversationWithMessage(803, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $teamOfBAgentSpaceId);
        self::assertNull($this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(801)));
        self::assertSame(AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE, $this->agentSpaceAnchorsService->findReasonAgainstWorkInConversation($this->buildConversation(803)), 'work in another customer\'s team space is refused');

        // the keyed lookup: only the asked keys, one indexed read
        self::assertSame(['customer-a' => $teamOfAAgentSpaceId], $this->agentSpaceAnchorsService->findSharedAgentSpaceIdsOfAudienceKeys(['customer-a', 'customer-z', 'bad key!']));
        self::assertSame([$teamOfAAgentSpaceId], $this->agentSpaceAnchorsService->findSharedAgentSpaceIdsOfMember($firstMemberOfA));

        // the list: the team space by its description, the personal space
        $agentSpaceChoicesPage = $this->agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($firstMemberOfA);
        $choiceRows = [];
        foreach ($agentSpaceChoicesPage->agentSpaceChoices->getElements() as $agentSpaceChoice) {
            $choiceRows[] = [$agentSpaceChoice->agentSpaceKey, $agentSpaceChoice->label, $agentSpaceChoice->groupLabel, $agentSpaceChoice->agentSpaceId];
        }
        self::assertSame([['shared:customer-a', 'Team A', 'Teams', $teamOfAAgentSpaceId], ['personal', 'Personal space', 'Personal space', null]], $choiceRows);
        self::assertNull($agentSpaceChoicesPage->defaultAgentSpaceKey);

        // the personal space off for one account: its team space stays
        $secondMemberOfA = $this->authenticateAsAccount(self::SECOND_MEMBER_OF_A_ACCOUNT_ID);
        self::assertSame(1, $this->agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($secondMemberOfA)->totalCount, 'the team space only');
        self::assertSame($teamOfAAgentSpaceId, (int)$this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($secondMemberOfA, AgentSpaceKey::forShared('customer-a'))?->id);
        try {
            $this->agentSpaceAnchorsService->findAgentSpaceOfStartRequest($secondMemberOfA, AgentSpaceKey::forPersonal());
            self::fail('no personal space for this account');
        } catch (ForbiddenException $forbiddenException) {
            self::assertSame(AgentSpaceAnchorsService::NO_PERSONAL_SPACE_FOR_THE_ACCOUNT_MESSAGE, $forbiddenException->getMessage());
        }

        // the read rights: the colleague of A reads A's team conversation, never B's
        self::assertSame([801], $this->findConversationIdsUnderRights());
        $this->authenticateAsAccount(self::MEMBER_OF_B_ACCOUNT_ID);
        self::assertSame([802, 803], $this->findConversationIdsUnderRights(), 'B reads every conversation of its team space, none of A\'s');
    }

    public function testTheSearchAndTheRecallOpenATeamSpaceToItsMembersOnly(): void
    {
        [$teamOfAAgentSpaceId, $teamOfBAgentSpaceId] = $this->createTeamSpaces();
        $this->insertConversationWithMessage(811, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $teamOfAAgentSpaceId, [], 'a bicycle tour of team a');
        $this->insertConversationWithMessage(812, self::MEMBER_OF_B_ACCOUNT_ID, $teamOfBAgentSpaceId, [], 'a bicycle repair of team b');
        // a host hook that lists every team space for everyone
        $agentConversationRecallService = new HostSearchableSpacesAgentConversationRecallService();
        $agentConversationRecallService->searchableAgentSpaceIds = [$teamOfAAgentSpaceId, $teamOfBAgentSpaceId];
        foreach ([true, false] as $agentSpaceAuthorizesReading) {
            $settingLabel = 'agentSpaceAuthorizesReading ' . ($agentSpaceAuthorizesReading ? 'on' : 'off');
            Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, $agentSpaceAuthorizesReading);
            $secondMemberOfA = $this->authenticateAsAccount(self::SECOND_MEMBER_OF_A_ACCOUNT_ID);
            self::assertSame([$teamOfAAgentSpaceId], DBAIConversations::withoutPersonalAgentSpacesOfOtherAccounts([$teamOfAAgentSpaceId, $teamOfBAgentSpaceId], self::SECOND_MEMBER_OF_A_ACCOUNT_ID), $settingLabel);
            self::assertSame([811], $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope([811, 812], $secondMemberOfA), "$settingLabel: the reader's filter");
            self::assertSame([811], $this->findRecallListedConversationIds($agentConversationRecallService, $secondMemberOfA), "$settingLabel: the recall candidates");
            $memberOfB = $this->authenticateAsAccount(self::MEMBER_OF_B_ACCOUNT_ID);
            self::assertSame([812], $this->findRecallListedConversationIds($agentConversationRecallService, $memberOfB), $settingLabel);
        }
        // a revoked membership closes the team space at the next search
        $this->agentSpaceAnchorsService->audienceKeysByAccountId[self::SECOND_MEMBER_OF_A_ACCOUNT_ID] = [];
        self::assertSame([], DBAIConversations::withoutPersonalAgentSpacesOfOtherAccounts([$teamOfAAgentSpaceId, $teamOfBAgentSpaceId], self::SECOND_MEMBER_OF_A_ACCOUNT_ID));
    }

    public function testTheWorkingContextOfATeamConversationIsCheckedForTheMemberWhoWrites(): void
    {
        [$teamOfAAgentSpaceId] = $this->createTeamSpaces();
        $this->insertConversationWithMessage(821, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $teamOfAAgentSpaceId);
        $agentWorkingContextsService = $this->getAgentWorkingContextsService();
        $firstMemberOfA = $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        self::assertTrue($agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(821), $firstMemberOfA, self::PROJECT_OF_A_AGENT_SPACE_ID)->isAvailable());
        try {
            $agentWorkingContextsService->changeWorkingContextOfConversation($this->buildConversation(821), $firstMemberOfA, self::PROJECT_OF_B_AGENT_SPACE_ID);
            self::fail('a project the owner may not use');
        } catch (ForbiddenException) {
        }
        $tailText = (string)$agentWorkingContextsService->buildWorkingContextTailText($this->buildConversation(821));
        self::assertStringContainsString('shared space', $tailText);
        self::assertStringContainsString('project:' . self::PROJECT_OF_A_AGENT_SPACE_ID, $tailText);

        // the colleague writes: its own access counts
        $this->authenticateAsAccount(self::SECOND_MEMBER_OF_A_ACCOUNT_ID);
        self::assertTrue($agentWorkingContextsService->findWorkingContextOfConversationId(821)->isAvailable());
        $this->agentSpacesService->memberAccountIdsByAgentSpaceId[self::PROJECT_OF_A_AGENT_SPACE_ID] = [self::FIRST_MEMBER_OF_A_ACCOUNT_ID];
        self::assertTrue($agentWorkingContextsService->findWorkingContextOfConversationId(821)->isUnavailable(), 'the colleague left the project');
        $tailText = (string)$agentWorkingContextsService->buildWorkingContextTailText($this->buildConversation(821));
        self::assertStringContainsString('not available', $tailText);
        self::assertStringNotContainsString('project:' . self::PROJECT_OF_A_AGENT_SPACE_ID, $tailText, 'the model never reads its name');
        $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        self::assertTrue($agentWorkingContextsService->findWorkingContextOfConversationId(821)->isAvailable(), 'the owner still may');

        // a writer outside the team: never available
        $this->authenticateAsAccount(self::MEMBER_OF_B_ACCOUNT_ID);
        self::assertTrue($agentWorkingContextsService->findWorkingContextOfConversationId(821)->isUnavailable());
        // the owner leaves the team
        $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        $this->agentSpaceAnchorsService->audienceKeysByAccountId[self::FIRST_MEMBER_OF_A_ACCOUNT_ID] = [];
        self::assertTrue($agentWorkingContextsService->findWorkingContextOfConversationId(821)->isUnavailable());
    }

    public function testMovesInEveryDirectionAreTheOwnersConfirmedAndCheckTheirTarget(): void
    {
        [$teamOfAAgentSpaceId] = $this->createTeamSpaces();
        $firstMemberOfA = $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        $personalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($firstMemberOfA)->id;
        $agentSpaceMovesService = $this->getAgentSpaceMovesService();
        $teamOfAKey = AgentSpaceKey::forShared('customer-a');
        $this->insertConversationWithMessage(831, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $personalAgentSpaceId);
        $this->insertConversationWithMessage(832, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, self::PROJECT_OF_A_AGENT_SPACE_ID);
        $this->insertConversationWithMessage(833, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $teamOfAAgentSpaceId);
        $this->insertConversationWithMessage(834, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $personalAgentSpaceId);
        $this->insertConversationWithMessage(835, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $teamOfAAgentSpaceId);

        // personal → team: confirmed only
        self::assertSame(AgentSpaceMovesService::SHARING_NOT_CONFIRMED_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(831), $firstMemberOfA, $teamOfAKey));
        $agentSpaceMovesService->moveConversationToAgentSpace($this->buildConversation(831), $firstMemberOfA, $teamOfAKey, true, false);
        self::assertSame($teamOfAAgentSpaceId, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 831)['agentSpaceId']);

        // project → team: confirmed only, the project becomes the working context
        self::assertSame(AgentSpaceMovesService::SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(832), $firstMemberOfA, $teamOfAKey));
        $agentSpaceMovesService->moveConversationToAgentSpace($this->buildConversation(832), $firstMemberOfA, $teamOfAKey, true, false);
        $storedRow = $this->findStoredRow(DBAIConversationModel::getTableName(), 832);
        self::assertSame([$teamOfAAgentSpaceId, self::PROJECT_OF_A_AGENT_SPACE_ID], [(int)$storedRow['agentSpaceId'], (int)$storedRow['workingContextAgentSpaceId']]);

        // team → project: the owner only, a project it may use, confirmed; the working context is cleared
        $this->getAgentWorkingContextsService()->changeWorkingContextOfConversation($this->buildConversation(833), $firstMemberOfA, self::PROJECT_OF_A_AGENT_SPACE_ID);
        $secondMemberOfA = $this->authenticateAsAccount(self::SECOND_MEMBER_OF_A_ACCOUNT_ID);
        self::assertSame(AgentSpaceMovesService::NOT_OWN_ROOT_CONVERSATION_MESSAGE, $agentSpaceMovesService->findReasonAgainstMoveToApplicationAgentSpace($this->buildConversation(833), $secondMemberOfA, self::PROJECT_OF_A_AGENT_SPACE_ID, true));
        $firstMemberOfA = $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        self::assertSame(AgentSpaceMovesService::APPLICATION_SPACE_NOT_USABLE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMoveToApplicationAgentSpace($this->buildConversation(833), $firstMemberOfA, self::PROJECT_OF_B_AGENT_SPACE_ID, true));
        self::assertSame(AgentSpaceMovesService::APPLICATION_SPACE_NOT_USABLE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMoveToApplicationAgentSpace($this->buildConversation(833), $firstMemberOfA, $personalAgentSpaceId, true), 'an anchored space is no application space');
        self::assertSame(AgentSpaceMovesService::SHARING_INTO_APPLICATION_SPACE_NOT_CONFIRMED_MESSAGE, $agentSpaceMovesService->findReasonAgainstMoveToApplicationAgentSpace($this->buildConversation(833), $firstMemberOfA, self::PROJECT_OF_A_AGENT_SPACE_ID));
        try {
            $agentSpaceMovesService->moveConversationToApplicationAgentSpace($this->buildConversation(833), $firstMemberOfA, self::PROJECT_OF_A_AGENT_SPACE_ID, false, false);
            self::fail('nothing moves silently');
        } catch (BadRequestException) {
        }
        $agentSpaceMovesService->moveConversationToApplicationAgentSpace($this->buildConversation(833), $firstMemberOfA, self::PROJECT_OF_A_AGENT_SPACE_ID, true, false);
        $storedRow = $this->findStoredRow(DBAIConversationModel::getTableName(), 833);
        self::assertSame(self::PROJECT_OF_A_AGENT_SPACE_ID, (int)$storedRow['agentSpaceId']);
        self::assertNull($storedRow['workingContextAgentSpaceId'], 'no working context in an application space');
        self::assertSame(AgentSpaceMovesService::NOT_IN_OWN_ANCHORED_SPACE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMoveToApplicationAgentSpace($this->buildConversation(833), $firstMemberOfA, self::PROJECT_OF_B_AGENT_SPACE_ID, true), 'project → project never');

        // personal → project, confirmed
        $agentSpaceMovesService->moveConversationToApplicationAgentSpace($this->buildConversation(834), $firstMemberOfA, self::PROJECT_OF_A_AGENT_SPACE_ID, true, false);
        self::assertSame(self::PROJECT_OF_A_AGENT_SPACE_ID, (int)$this->findStoredRow(DBAIConversationModel::getTableName(), 834)['agentSpaceId']);

        // team → another customer's team: never; team → a second team of the owner: confirmed; team → personal: allowed
        self::assertSame(AgentSpaceAnchorsService::NOT_A_MEMBER_OF_THE_SHARED_AUDIENCE_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(835), $firstMemberOfA, AgentSpaceKey::forShared('customer-b'), true));
        $this->agentSpaceAnchorsService->audienceKeysByAccountId[self::FIRST_MEMBER_OF_A_ACCOUNT_ID] = ['customer-a', 'customer-c'];
        self::assertSame(AgentSpaceMovesService::SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE, $agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(835), $firstMemberOfA, AgentSpaceKey::forShared('customer-c')));
        self::assertNull($agentSpaceMovesService->findReasonAgainstMove($this->buildConversation(835), $firstMemberOfA, AgentSpaceKey::forPersonal()));
    }

    public function testThePreviewCountsWhatStaysBehindAndChangesNothing(): void
    {
        [$teamOfAAgentSpaceId] = $this->createTeamSpaces();
        $firstMemberOfA = $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        $personalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($firstMemberOfA)->id;
        $attachedFilesText = "Look at these\n\n```widget\n" . json_encode(['type' => 'AttachedFiles', 'files' => [
            ['reference' => 'drive/1', 'name' => 'a.pdf', 'isImage' => false],
            ['reference' => 'drive/2', 'name' => 'b.pdf', 'isImage' => false],
        ]], JSON_UNESCAPED_SLASHES) . "\n```\n";
        $this->insertConversationWithMessage(841, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $personalAgentSpaceId, [], $attachedFilesText);
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => 8411,
            'aiConversationId' => 841,
            'indexInConversation' => 1,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_AGENT,
            'message' => "Here is the report\n\n```widget\n" . json_encode(['type' => 'DriveFiles', 'store' => 'clouddrive', 'references' => ['drive/3']], JSON_UNESCAPED_SLASHES) . "\n```\n",
            'created' => '2026-12-01 08:01:00',
        ]);
        $agentSpaceMovePreviewsService = new StubbedFilesAgentSpaceMovePreviewsService();
        $agentSpaceMovePreviewsService->readableReferencesByHydrationKey = [
            $personalAgentSpaceId => ['drive/1', 'drive/2', 'drive/3'],
            $teamOfAAgentSpaceId => ['drive/1'],
        ];
        $rowBefore = $this->findStoredRow(DBAIConversationModel::getTableName(), 841);

        $agentSpaceMovePreview = $agentSpaceMovePreviewsService->buildMovePreview($this->buildConversation(841), $firstMemberOfA, AgentSpaceKey::forShared('customer-a'), null);
        self::assertNull($agentSpaceMovePreview->reasonAgainstMove);
        self::assertTrue($agentSpaceMovePreview->isSharingConfirmationRequired);
        self::assertTrue($agentSpaceMovePreview->isTargetReadByOthers);
        self::assertSame($teamOfAAgentSpaceId, $agentSpaceMovePreview->targetAgentSpaceId);
        self::assertSame(2, $agentSpaceMovePreview->fileReferencesStayingBehindCount, 'drive/2 and drive/3 are not shown in the team space');
        self::assertTrue($agentSpaceMovePreview->isFileCountComplete);
        self::assertSame([], $agentSpaceMovePreview->connectionNamesNotUsableInTarget, 'connections are off here');
        self::assertTrue($agentSpaceMovePreview->sourceSpaceMemoriesStayBehind);

        $agentSpaceMovePreviewsService->failingHydrationKey = $teamOfAAgentSpaceId;
        $failedPreview = $agentSpaceMovePreviewsService->buildMovePreview($this->buildConversation(841), $firstMemberOfA, AgentSpaceKey::forShared('customer-a'), null);
        self::assertSame([3, false], [$failedPreview->fileReferencesStayingBehindCount, $failedPreview->isFileCountComplete], 'a failing store counts its files as staying behind');

        $refusedPreview = $agentSpaceMovePreviewsService->buildMovePreview($this->buildConversation(841), $firstMemberOfA, AgentSpaceKey::forShared('customer-b'), null);
        self::assertSame(AgentSpaceAnchorsService::NOT_A_MEMBER_OF_THE_SHARED_AUDIENCE_MESSAGE, $refusedPreview->reasonAgainstMove);
        self::assertSame([0, null], [$refusedPreview->fileReferencesStayingBehindCount, $refusedPreview->targetAgentSpaceId], 'nothing of a refused target is read');

        $applicationPreview = $agentSpaceMovePreviewsService->buildMovePreview($this->buildConversation(841), $firstMemberOfA, null, self::PROJECT_OF_A_AGENT_SPACE_ID);
        self::assertTrue($applicationPreview->isSharingConfirmationRequired);
        self::assertSame(3, $applicationPreview->fileReferencesStayingBehindCount, 'the project shows none of them');
        self::assertSame($rowBefore, $this->findStoredRow(DBAIConversationModel::getTableName(), 841), 'the preview changes nothing');
    }

    public function testAnAccountHierarchyNeverReadsATeamConversationOfASpaceTheReaderIsNoMemberOf(): void
    {
        // the parent account reads the rows of every account of its group, and is a member of no team space
        $this->agentAccountRightsService->groupAccountIds = [self::PARENT_ACCOUNT_ID, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, self::MEMBER_OF_B_ACCOUNT_ID];
        $this->agentAccountRightsService->readerOfAllRowsAccountIds = [self::SUPPORT_ACCOUNT_ID];
        [$teamOfAAgentSpaceId, $teamOfBAgentSpaceId] = $this->createTeamSpaces();
        $this->insertConversationWithMessage(851, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $teamOfAAgentSpaceId);
        $this->insertConversationWithMessage(852, self::MEMBER_OF_B_ACCOUNT_ID, $teamOfBAgentSpaceId);
        $this->insertConversationWithMessage(853, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, self::PROJECT_OF_A_AGENT_SPACE_ID);
        $this->insertConversationWithMessage(854, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, null);

        $parentAccount = $this->authenticateAsAccount(self::PARENT_ACCOUNT_ID);
        self::assertSame([853, 854], $this->findConversationIdsUnderRights(), 'the hierarchy reads the group\'s rows outside the team spaces only');
        self::assertSame([8530, 8540], $this->findMessageIdsUnderRights(), 'and their transcripts');
        self::assertNull($this->findConversationByIdUnderRights(851), 'no team conversation by id');
        self::assertSame([853, 854], $this->getDBAIConversations()->findIdsOfConversationsReadableByAccountAmong([851, 852, 853, 854], $parentAccount), 'the reader path');
        self::assertSame([853, 854], $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope([851, 852, 853, 854], $parentAccount), 'the reader\'s filter of the search');

        // a member of the group that is also a member of team A reads team A, never team B
        $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        self::assertSame([851, 853, 854], $this->findConversationIdsUnderRights());
        // a member of team A outside the group reads team A's conversation
        $this->authenticateAsAccount(self::SECOND_MEMBER_OF_A_ACCOUNT_ID);
        self::assertSame([851], $this->findConversationIdsUnderRights());
        self::assertSame([8510], $this->findMessageIdsUnderRights());
        // a reader of every row reads all
        $this->authenticateAsAccount(self::SUPPORT_ACCOUNT_ID);
        self::assertSame([851, 852, 853, 854], $this->findConversationIdsUnderRights());

        // the owner keeps its own conversation after leaving the audience; the hierarchy still reads none of team A
        $this->agentSpaceAnchorsService->audienceKeysByAccountId[self::FIRST_MEMBER_OF_A_ACCOUNT_ID] = [];
        $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        self::assertSame([851, 853, 854], $this->findConversationIdsUnderRights(), 'its own conversation by id, nothing of team B');
        // a membership granted later opens the team space at the next read (asked fresh)
        $this->agentSpaceAnchorsService->audienceKeysByAccountId[self::PARENT_ACCOUNT_ID] = ['customer-a'];
        $this->authenticateAsAccount(self::PARENT_ACCOUNT_ID);
        self::assertSame([851, 853, 854], $this->findConversationIdsUnderRights());
        // the shared kind switched off: no member anywhere, the hierarchy reads no team conversation
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', false);
        self::assertSame([853, 854], $this->findConversationIdsUnderRights());
    }

    public function testWithTheConfiguredAudienceAloneMembersReadTheSharedConversationsAsBefore(): void
    {
        $this->agentAccountRightsService->groupAccountIds = [self::PARENT_ACCOUNT_ID, self::FIRST_MEMBER_OF_A_ACCOUNT_ID];
        // the package's default keys hook: the configured key for the members of the configured audience
        $this->agentSpaceAnchorsService->audienceKeysByAccountId = null;
        $this->agentSpaceAnchorsService->memberAccountIds = [self::FIRST_MEMBER_OF_A_ACCOUNT_ID, self::SECOND_MEMBER_OF_A_ACCOUNT_ID];
        $firstMember = $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        $sharedAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreateAgentSpaceOfKey(
            $firstMember,
            AgentSpaceKey::forShared($this->agentSpaceAnchorsService->getSharedAudienceKey())
        )->id;
        $this->insertConversationWithMessage(861, self::FIRST_MEMBER_OF_A_ACCOUNT_ID, $sharedAgentSpaceId);

        self::assertSame([861], $this->findConversationIdsUnderRights(), 'the owner');
        $this->authenticateAsAccount(self::SECOND_MEMBER_OF_A_ACCOUNT_ID);
        self::assertSame([861], $this->findConversationIdsUnderRights(), 'a member');
        self::assertSame([8610], $this->findMessageIdsUnderRights());
        $this->authenticateAsAccount(self::PARENT_ACCOUNT_ID);
        self::assertSame([], $this->findConversationIdsUnderRights(), 'the hierarchy outside the audience');
    }

    /** @return int[] the ids of the team spaces of customer A and B, created by a member of each */
    protected function createTeamSpaces(): array
    {
        $firstMemberOfA = $this->authenticateAsAccount(self::FIRST_MEMBER_OF_A_ACCOUNT_ID);
        $teamOfAAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreateAgentSpaceOfKey($firstMemberOfA, AgentSpaceKey::forShared('customer-a'))->id;
        $memberOfB = $this->authenticateAsAccount(self::MEMBER_OF_B_ACCOUNT_ID);
        $teamOfBAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreateAgentSpaceOfKey($memberOfB, AgentSpaceKey::forShared('customer-b'))->id;
        return [$teamOfAAgentSpaceId, $teamOfBAgentSpaceId];
    }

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

    /** @return int[] */
    protected function findRecallListedConversationIds(HostSearchableSpacesAgentConversationRecallService $agentConversationRecallService, Account $account): array
    {
        $conversationIds = [];
        foreach ($agentConversationRecallService->searchConversations($account, null, '', null, null, null, 20)->rows->getElements() as $agentConversationRecallRow) {
            $conversationIds[] = $agentConversationRecallRow->conversationId;
        }
        sort($conversationIds);
        return $conversationIds;
    }

    /** @return int[] */
    protected function findConversationIdsUnderRights(): array
    {
        $queryBuilder = DBAIConversation::createQueryBuilder(true);
        DBAIConversation::applyReadRightsQuery($queryBuilder);
        $alias = DBAIConversation::getBaseModelAlias();
        return $this->selectIds($queryBuilder, $alias);
    }

    /** @return int[] */
    protected function findMessageIdsUnderRights(): array
    {
        $queryBuilder = DBAIConversationMessage::createQueryBuilder(true);
        DBAIConversationMessage::applyReadRightsQuery($queryBuilder);
        return $this->selectIds($queryBuilder, DBAIConversationMessage::getBaseModelAlias());
    }

    protected function findConversationByIdUnderRights(int $conversationId): ?AIConversation
    {
        $aIConversation = AIConversation::getService()->find($conversationId, false);
        return $aIConversation instanceof AIConversation ? $aIConversation : null;
    }

    protected function getDBAIConversations(): DBAIConversations
    {
        /** @var DBAIConversations $dBAIConversations */
        $dBAIConversations = AIConversation::getService()->getEntitySetRepoClassInstance();
        return $dBAIConversations;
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

    protected function findAgentSpacePastRights(int $agentSpaceId): AgentSpace
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $this->agentSpacesService->find($agentSpaceId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        self::assertInstanceOf(AgentSpace::class, $agentSpace);
        return $agentSpace;
    }

    protected function authenticateAsAccount(int $accountId): Account
    {
        $role = Role::newInstance();
        $role->setName('USER');
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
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

    protected function getAgentSpaceMovesService(): AgentSpaceMovesService
    {
        /** @var AgentSpaceMovesService $agentSpaceMovesService */
        $agentSpaceMovesService = DDDService::instance()->getService(AgentSpaceMovesService::class);
        return $agentSpaceMovesService;
    }

    protected function getSemanticSearchService(): SemanticSearchService
    {
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        return $semanticSearchService;
    }
}
