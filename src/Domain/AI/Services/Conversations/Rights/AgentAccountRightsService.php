<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Rights;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\Base\Entities\QueryOptions\ExpandOptions;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The read rights of the agent's tables, by account: the ONE rule every core DB repo's `applyReadRightsQuery()` calls
 * (each repo keeps its own `if (!self::$applyRightsRestrictions) return false;` first). A row is readable when its
 * account (the row's own `accountId`, or that of its conversation) is the authenticated account; an admin with access
 * to all resources reads everything; nobody authenticated reads nothing.
 *
 * An application with account hierarchies (resellers, parent and child accounts) puts a same-path subclass under its own
 * root namespace and overrides {@see applyNonAdminAccountCondition()}; the repos resolve this service only through
 * `DDDService::instance()->getService(AgentAccountRightsService::class)`.
 *
 * WHO READS EVERY ROW is the module's own predicate, {@see isAccountReaderOfAllAgentRows()}: by default the framework's
 * {@see Account::isAdminWithAccessToAllResources()}, which says yes for the admin role of ANY account. An application
 * whose scoped users (partner or reseller accounts) hold that role overrides the predicate, so the "admin reads all"
 * rules of the module stop at those accounts. Every such rule asks it: the account read rights of the conversation
 * tables, the admin-only rows (turn-event snapshots), the agent spaces and the use of a space, the mandates, the
 * message embeddings, the evaluation rows, the message context of a customer-hidden conversation, the raw tool errors of
 * the MCP route and the admin audience of the tool executor. Each table has a predicate of its own that delegates to it
 * ({@see isAccountReaderOfAllAgentSpaces()}, {@see isAccountReaderOfAllAgentMandates()},
 * {@see isAccountReaderOfAllMessageEmbeddings()}, {@see isAccountReaderOfAllAgentMemories()}, {@see isAccountReaderOfAllEvaluationRows()},
 * {@see isAccountReaderOfAllTurnEventSnapshots()}, {@see isAccountReaderOfAllWriteToolCalls()}), so an application
 * can narrow one table alone.
 *
 * The rights methods return true whenever they added a condition or decided "all rows" for a reader of every row — the
 * expand merge of the DDD rights system merges the conditions only on true.
 */
class AgentAccountRightsService extends Service
{
    /**
     * The read rights of a conversation row and of its transcript (messages): {@see applyAccountReadRights()}, OR the
     * conversation works in a shared space of an audience the account belongs to
     * ({@see AgentSpaceAnchorsService::findSharedAgentSpaceIdsOfMember()}) — its members read the conversations of that
     * space. Without such a space (the shared kind off, or no member) exactly {@see applyAccountReadRights()}. A
     * conversation of a shared space is never read by a non-member through a wider owner rule
     * ({@see applySharedAgentSpacesOfNonMembersExclusion()}), one of another account's personal space never
     * ({@see applyPersonalAgentSpacesOfOtherAccountsExclusion()}). Only
     * reads: update and delete keep the owner rule. An application whose {@see applyNonAdminAccountCondition()} joins
     * further tables gets the owner rule alone here (fail closed) and adds the shared spaces in an override of this
     * method. For the authenticated account: delegates to {@see applyConversationReadRightsOfReader()}.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param string|null $conversationRelation null = the row is the conversation, else the relation to it
     * @return bool always true (a condition, or "all rows" for a reader of every row)
     */
    public function applyConversationReadRights(DoctrineQueryBuilder &$queryBuilder, string $baseModelAlias, ?string $conversationRelation = null): bool
    {
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount instanceof Account) {
            return $this->applyAccountReadRights($queryBuilder, $baseModelAlias, $conversationRelation);
        }
        $isRuleApplied = $this->applyConversationReadRightsOfReader($queryBuilder, $baseModelAlias, $authAccount, $conversationRelation);
        // once more after the reader's rule: a host's override of that rule never widens past it (no-op when applied)
        $this->applyPersonalAgentSpacesOfOtherAccountsExclusion($queryBuilder, $baseModelAlias, $authAccount, $conversationRelation);
        $this->applySharedAgentSpacesOfNonMembersExclusion($queryBuilder, $baseModelAlias, $authAccount, $conversationRelation);
        return $isRuleApplied;
    }

    /**
     * A conversation of ANOTHER account's personal space is never read, whatever the application's read rule adds (an
     * account hierarchy, the members of a space) — only its owner and a reader of every row
     * ({@see isAccountReaderOfAllAgentRows()}) read it. Part of {@see applyConversationReadRightsOfReader()}, applied
     * again by every caller of the module after the reader's rule (the entity read rights
     * {@see applyConversationReadRights()}, the reader's rule of the search across conversations
     * {@see \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations::buildConditionOfConversationsReadableByReader()}
     * and {@see \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations::findIdsOfConversationsReadableByAccountAmong()}),
     * so a host's override of the rule cannot widen it; a second call on the same query and alias adds nothing.
     *
     * A space is personal by its PERSONAL anchor, in every configuration (with or without
     * `personal.besideApplicationSpaces`, also with the personal kind switched off: its rows stay personal). Nothing
     * while the anchor table is missing (no personal space exists then). A conversation without a space keeps its rule.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param Account $readerAccount the account whose rights apply
     * @param string|null $conversationRelation null = the row is the conversation, else the relation to it
     * @return bool whether the condition is on the query (added now or before)
     */
    public function applyPersonalAgentSpacesOfOtherAccountsExclusion(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount,
        ?string $conversationRelation = null
    ): bool {
        if (!isset($readerAccount->id) || $this->isAccountReaderOfAllAgentRows($readerAccount)) {
            return false;
        }
        return $this->addPersonalAgentSpacesOfOtherAccountsCondition($queryBuilder, $baseModelAlias, $readerAccount, $conversationRelation);
    }

    /**
     * The condition of {@see applyPersonalAgentSpacesOfOtherAccountsExclusion()} without its exception for a reader of
     * every row: the caller decides who passes (the conversation rules by {@see isAccountReaderOfAllAgentRows()}, the
     * memory rule {@see applyAgentMemoryReadRights()} by {@see isAccountReaderOfAllAgentMemories()}). A second call on
     * the same query and alias adds nothing.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param Account $readerAccount the account whose rights apply (with an id)
     * @param string|null $conversationRelation null = the row carries `agentSpaceId`, else the relation to the conversation
     * @return bool whether the condition is on the query (added now or before)
     */
    protected function addPersonalAgentSpacesOfOtherAccountsCondition(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount,
        ?string $conversationRelation = null
    ): bool {
        if (!isset($readerAccount->id)) {
            return false;
        }
        $anchorAlias = "{$baseModelAlias}_personal_anchor_rights";
        $whereCondition = $queryBuilder->getDQLPart('where');
        if ($whereCondition !== null && str_contains((string)$whereCondition, " $anchorAlias WHERE ")) {
            return true;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        if (!$agentSpaceAnchorsService->isAnchorTableAvailable()) {
            return false;
        }
        $agentSpaceIdExpression = "$baseModelAlias.agentSpaceId";
        if ($conversationRelation !== null) {
            $conversationPersonalRightsAlias = "{$baseModelAlias}_{$conversationRelation}_personal_rights";
            $queryBuilder->leftJoin("$baseModelAlias.$conversationRelation", $conversationPersonalRightsAlias);
            $agentSpaceIdExpression = "$conversationPersonalRightsAlias.agentSpaceId";
        }
        $anchorModelClass = AgentSpaceAnchor::getRepoClassInstance()::BASE_ORM_MODEL;
        $queryBuilder->andWhere(
            "($agentSpaceIdExpression IS NULL OR $agentSpaceIdExpression NOT IN (SELECT $anchorAlias.agentSpaceId FROM $anchorModelClass $anchorAlias"
            . " WHERE $anchorAlias.kind = :rights_personal_anchor_kind AND $anchorAlias.personalAccountId <> :rights_personal_anchor_reader_id))"
        )
            ->setParameter('rights_personal_anchor_kind', AgentSpaceAnchor::KIND_PERSONAL)
            ->setParameter('rights_personal_anchor_reader_id', (int)$readerAccount->id);
        return true;
    }

    /**
     * A conversation of a SHARED space (a team space) is read only by the members of its audience, by its own account
     * (the owner keeps reading its own conversation by id after leaving the audience — no work, search or recall there)
     * and by a reader of every row ({@see isAccountReaderOfAllAgentRows()}) — whatever the application's read rule adds
     * (an account hierarchy whose {@see applyNonAdminAccountCondition()} reads the rows of other accounts). The
     * counterpart of {@see applyPersonalAgentSpacesOfOtherAccountsExclusion()}, applied in the same places (part of
     * {@see applyConversationReadRightsOfReader()}, again after it in {@see applyConversationReadRights()} and on the
     * reader paths of {@see \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations}), so a host's override of the rule
     * cannot widen it; a second call on the same query and alias adds nothing.
     *
     * The audience keys of the reader are asked fresh through the host hook
     * ({@see AgentSpaceAnchorsService::findSharedAudienceKeysOfMember()}): with the shared kind switched off or an
     * exception of the hook the reader is a member of none (fail closed, like the search). Nothing while the anchor
     * table is missing (no shared space exists then). A conversation without a space, or in a space without a SHARED
     * anchor, keeps its rule. The owner exception compares the row's account with the reader's id itself, never through
     * the application's account condition.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param Account $readerAccount the account whose rights apply
     * @param string|null $conversationRelation null = the row is the conversation, else the relation to it
     * @return bool whether the condition is on the query (added now or before)
     */
    public function applySharedAgentSpacesOfNonMembersExclusion(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount,
        ?string $conversationRelation = null
    ): bool {
        if (!isset($readerAccount->id) || $this->isAccountReaderOfAllAgentRows($readerAccount)) {
            return false;
        }
        $anchorAlias = "{$baseModelAlias}_shared_anchor_rights";
        $whereCondition = $queryBuilder->getDQLPart('where');
        if ($whereCondition !== null && str_contains((string)$whereCondition, " $anchorAlias WHERE ")) {
            return true;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        if (!$agentSpaceAnchorsService->isAnchorTableAvailable()) {
            return false;
        }
        $agentSpaceIdExpression = "$baseModelAlias.agentSpaceId";
        $accountIdExpression = "$baseModelAlias.accountId";
        if ($conversationRelation !== null) {
            $conversationSharedRightsAlias = "{$baseModelAlias}_{$conversationRelation}_shared_rights";
            $queryBuilder->leftJoin("$baseModelAlias.$conversationRelation", $conversationSharedRightsAlias);
            $agentSpaceIdExpression = "$conversationSharedRightsAlias.agentSpaceId";
            $accountIdExpression = "$conversationSharedRightsAlias.accountId";
        }
        $memberAudienceKeys = $this->findSharedAudienceKeysOfReader($readerAccount);
        $anchorModelClass = AgentSpaceAnchor::getRepoClassInstance()::BASE_ORM_MODEL;
        $nonMemberAnchorCondition = "$anchorAlias.kind = :rights_shared_anchor_kind";
        if ($memberAudienceKeys !== []) {
            $nonMemberAnchorCondition .= " AND $anchorAlias.sharedAudienceKey NOT IN (:rights_shared_anchor_member_keys)";
            $queryBuilder->setParameter('rights_shared_anchor_member_keys', $memberAudienceKeys);
        }
        $queryBuilder->andWhere(
            "($agentSpaceIdExpression IS NULL OR $accountIdExpression = :rights_shared_anchor_reader_id"
            . " OR $agentSpaceIdExpression NOT IN (SELECT $anchorAlias.agentSpaceId FROM $anchorModelClass $anchorAlias WHERE $nonMemberAnchorCondition))"
        )
            ->setParameter('rights_shared_anchor_kind', AgentSpaceAnchor::KIND_SHARED)
            ->setParameter('rights_shared_anchor_reader_id', (int)$readerAccount->id);
        return true;
    }

    /**
     * The audience keys `$readerAccount` is a member of for {@see applySharedAgentSpacesOfNonMembersExclusion()}: asked
     * fresh through the host hook ({@see AgentSpaceAnchorsService::findSharedAudienceKeysOfMember()}; none while the
     * shared kind is off or the hook throws).
     *
     * @param Account $readerAccount
     * @return string[]
     */
    protected function findSharedAudienceKeysOfReader(Account $readerAccount): array
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService->findSharedAudienceKeysOfMember($readerAccount);
    }

    /**
     * {@see applyConversationReadRights()} for the reader `$readerAccount` instead of the authenticated account: the
     * rights of the account a turn or a tool call acts for (a worker has no request, and its authenticated account
     * need not be the reader), e.g. the search across the spaces of other accounts where the space does not authorize
     * the read ({@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::findIdsOfConversationsReadableInSearchScope()}).
     * {@see applyConversationReadRights()} delegates here with the authenticated account, so a host that customises the
     * conversation read rule overrides THIS method and its rule holds on both paths. The rule is
     * {@see applyConversationReadRuleOfReader()} AND {@see applyPersonalAgentSpacesOfOtherAccountsExclusion()} AND
     * {@see applySharedAgentSpacesOfNonMembersExclusion()}; the module applies both exclusions again after a host's
     * override.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param Account $readerAccount the account whose rights apply
     * @param string|null $conversationRelation null = the row is the conversation, else the relation to it
     * @return bool always true (a condition, or "all rows" for a reader of every row)
     */
    public function applyConversationReadRightsOfReader(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount,
        ?string $conversationRelation = null
    ): bool {
        $isRuleApplied = $this->applyConversationReadRuleOfReader($queryBuilder, $baseModelAlias, $readerAccount, $conversationRelation);
        $this->applyPersonalAgentSpacesOfOtherAccountsExclusion($queryBuilder, $baseModelAlias, $readerAccount, $conversationRelation);
        $this->applySharedAgentSpacesOfNonMembersExclusion($queryBuilder, $baseModelAlias, $readerAccount, $conversationRelation);
        return $isRuleApplied;
    }

    /**
     * The read rule of {@see applyConversationReadRightsOfReader()} without the exclusion of the personal spaces of
     * other accounts: the owner rule ({@see applyOwnerRuleOfConversationReadRights()}), OR a shared space of an
     * audience the reader belongs to.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param Account $readerAccount the account whose rights apply
     * @param string|null $conversationRelation null = the row is the conversation, else the relation to it
     * @return bool always true (a condition, or "all rows" for a reader of every row)
     */
    protected function applyConversationReadRuleOfReader(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount,
        ?string $conversationRelation = null
    ): bool {
        if ($this->isAccountReaderOfAllAgentRows($readerAccount)) {
            return $this->applyOwnerRuleOfConversationReadRights($queryBuilder, $baseModelAlias, $readerAccount, $conversationRelation);
        }
        $sharedAgentSpaceIds = $this->findSharedAgentSpaceIdsReadableByAccount($readerAccount);
        if ($sharedAgentSpaceIds === []) {
            return $this->applyOwnerRuleOfConversationReadRights($queryBuilder, $baseModelAlias, $readerAccount, $conversationRelation);
        }
        $accountIdExpression = $this->joinAccountIdExpression($queryBuilder, $baseModelAlias, $conversationRelation, 'accountId');
        $agentSpaceIdExpression = $conversationRelation === null
            ? "$baseModelAlias.agentSpaceId"
            : "{$baseModelAlias}_{$conversationRelation}_rights.agentSpaceId";
        $accountConditionQueryBuilder = new DoctrineQueryBuilder($queryBuilder->getEntityManager());
        $this->applyNonAdminAccountCondition($accountConditionQueryBuilder, $readerAccount, $accountIdExpression);
        $accountCondition = $accountConditionQueryBuilder->getDQLPart('where');
        if ($accountCondition === null || $accountConditionQueryBuilder->getDQLPart('join') !== []) {
            $this->applyNonAdminAccountCondition($queryBuilder, $readerAccount, $accountIdExpression);
            return true;
        }
        foreach ($accountConditionQueryBuilder->getParameters() as $accountConditionParameter) {
            $queryBuilder->setParameter($accountConditionParameter->getName(), $accountConditionParameter->getValue(), $accountConditionParameter->getType());
        }
        $queryBuilder->andWhere("(({$accountCondition}) OR {$agentSpaceIdExpression} IN (:rights_shared_agent_space_ids))")
            ->setParameter('rights_shared_agent_space_ids', $sharedAgentSpaceIds);
        return true;
    }

    /**
     * The owner rule inside {@see applyConversationReadRightsOfReader()}: {@see applyAccountReadRights()} when the
     * reader is the authenticated account (so a host's override of that method keeps applying there, as before), else
     * {@see applyAccountReadRightsOfReader()}.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param Account $readerAccount
     * @param string|null $conversationRelation
     * @return bool
     */
    protected function applyOwnerRuleOfConversationReadRights(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount,
        ?string $conversationRelation
    ): bool {
        $authAccount = AuthService::instance()->getAccount();
        if ($authAccount instanceof Account && isset($authAccount->id, $readerAccount->id) && (int)$authAccount->id === (int)$readerAccount->id) {
            return $this->applyAccountReadRights($queryBuilder, $baseModelAlias, $conversationRelation);
        }
        return $this->applyAccountReadRightsOfReader($queryBuilder, $baseModelAlias, $readerAccount, $conversationRelation);
    }

    /**
     * The shared spaces whose conversations `$account` reads as a member of their audience.
     *
     * @param Account $account
     * @return int[]
     */
    protected function findSharedAgentSpaceIdsReadableByAccount(Account $account): array
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService->findSharedAgentSpaceIdsOfMember($account);
    }

    /**
     * Restricts `$queryBuilder` to the rows the authenticated account may read.
     *
     * - no authenticated account → no row (`<alias>.id is null`);
     * - {@see isAccountReaderOfAllAgentRows()} → every row, no condition and no join;
     * - otherwise → {@see applyNonAdminAccountCondition()} on the account id of the row: `<alias>.<accountIdProperty>`
     *   when `$conversationRelation` is null (conversations, schedules), else the `accountId` of the related
     *   conversation, joined as `<alias>_<conversationRelation>_rights` (only in this branch).
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias the repo's base model alias
     * @param string|null $conversationRelation the model relation to the owning conversation (e.g. `aiConversation`); null = the row carries the account id itself
     * @param string $accountIdProperty the account id property of the row (used when `$conversationRelation` is null)
     * @return bool always true (conditions were added, or the admin reads every row)
     */
    public function applyAccountReadRights(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        ?string $conversationRelation = null,
        string $accountIdProperty = 'accountId'
    ): bool {
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount instanceof Account) {
            $queryBuilder->andWhere("$baseModelAlias.id is null");
            return true;
        }
        return $this->applyAccountReadRightsOfReader($queryBuilder, $baseModelAlias, $authAccount, $conversationRelation, $accountIdProperty);
    }

    /**
     * {@see applyAccountReadRights()} for the reader `$readerAccount` instead of the authenticated account:
     * {@see isAccountReaderOfAllAgentRows()} → every row; otherwise {@see applyNonAdminAccountCondition()} on the row's
     * account id. {@see applyAccountReadRights()} delegates here with the authenticated account, so a host that
     * customises the owner rule overrides THIS method and its rule holds on both paths.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias the repo's base model alias
     * @param Account $readerAccount the account whose rights apply
     * @param string|null $conversationRelation the model relation to the owning conversation; null = the row carries the account id itself
     * @param string $accountIdProperty the account id property of the row (used when `$conversationRelation` is null)
     * @return bool always true (conditions were added, or the reader reads every row)
     */
    public function applyAccountReadRightsOfReader(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount,
        ?string $conversationRelation = null,
        string $accountIdProperty = 'accountId'
    ): bool {
        if ($this->isAccountReaderOfAllAgentRows($readerAccount)) {
            return true;
        }
        $accountIdExpression = $this->joinAccountIdExpression($queryBuilder, $baseModelAlias, $conversationRelation, $accountIdProperty);
        $this->applyNonAdminAccountCondition($queryBuilder, $readerAccount, $accountIdExpression);
        return true;
    }

    /**
     * Restricts `$queryBuilder` to the readers of every turn-event snapshot ({@see isAccountReaderOfAllTurnEventSnapshots()}):
     * such a reader reads every row, anyone else none.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @return bool always true
     */
    public function applyAdminOnlyReadRights(DoctrineQueryBuilder &$queryBuilder, string $baseModelAlias): bool
    {
        $authAccount = AuthService::instance()->getAccount();
        if ($authAccount instanceof Account && $this->isAccountReaderOfAllTurnEventSnapshots($authAccount)) {
            return true;
        }
        $queryBuilder->andWhere("$baseModelAlias.id is null");
        return true;
    }

    /**
     * The read rights of a memory row ({@see \DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory}) for the
     * authenticated account. A memory follows its scope, never only its `accountId`:
     *
     * - a memory of the account level (no space): {@see applyNonAdminAccountCondition()} on its `accountId` — the owner
     *   (and an application's account hierarchy) reads it, as before;
     * - a memory of a space: readable by whoever may read the space — the read rights of the space repository
     *   ({@see \DDD\Domain\AI\Repo\DB\AgentSpaces\DBAgentSpace::applyReadRightsQuery()}, an application's override of
     *   it included) embedded as a subquery, so the members of a shared space read each other's memories of that space
     *   and an application that decides its spaces by an entity of its own decides its space memories the same way. The
     *   row's `accountId` says who stated the memory and decides nothing here; it may be empty. Fail closed: a space
     *   rule that adds no condition opens every space only to a reader of every space
     *   ({@see isAccountReaderOfAllAgentSpaces()}); anyone else then reads the memories of its own spaces and of the
     *   shared spaces of its audiences ({@see buildAgentSpaceMemoryConditionOfAuthenticatedAccount()});
     * - never a memory of another account's personal space (the condition of
     *   {@see applyPersonalAgentSpacesOfOtherAccountsExclusion()}, skipped only by {@see isAccountReaderOfAllAgentMemories()})
     *   and never one of a shared space whose audience the reader does not belong to, its author included
     *   ({@see applyAgentMemorySharedAgentSpacesOfNonMembersExclusion()}), whatever an application's rules add;
     * - a reader of every memory ({@see isAccountReaderOfAllAgentMemories()}) reads every row; nobody authenticated
     *   reads none.
     *
     * An application whose {@see applyNonAdminAccountCondition()} joins further tables gets that condition on every
     * row here (a space memory then also needs it) — the narrower rule, never a wider one; it overrides this method to
     * open its space memories.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias the base model alias of the memory repository
     * @return bool always true (a condition, or "all rows" for a reader of every memory)
     */
    public function applyAgentMemoryReadRights(DoctrineQueryBuilder &$queryBuilder, string $baseModelAlias): bool
    {
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount instanceof Account) {
            $queryBuilder->andWhere("$baseModelAlias.id is null");
            return true;
        }
        if ($this->isAccountReaderOfAllAgentMemories($authAccount)) {
            return true;
        }
        $agentSpaceIdExpression = "$baseModelAlias.agentSpaceId";
        $agentSpaceMemoryCondition = $this->buildAgentSpaceMemoryConditionOfAuthenticatedAccount($queryBuilder, $baseModelAlias, $authAccount);

        $accountConditionQueryBuilder = new DoctrineQueryBuilder($queryBuilder->getEntityManager());
        $this->applyNonAdminAccountCondition($accountConditionQueryBuilder, $authAccount, "$baseModelAlias.accountId");
        $accountCondition = $accountConditionQueryBuilder->getDQLPart('where');
        if ($accountCondition === null || $accountConditionQueryBuilder->getDQLPart('join') !== []) {
            // the application's account condition needs joins of its own: it holds for every row (never wider)
            $this->applyNonAdminAccountCondition($queryBuilder, $authAccount, "$baseModelAlias.accountId");
            $queryBuilder->andWhere("($agentSpaceIdExpression IS NULL OR $agentSpaceMemoryCondition)");
        } else {
            foreach ($accountConditionQueryBuilder->getParameters() as $accountConditionParameter) {
                $queryBuilder->setParameter($accountConditionParameter->getName(), $accountConditionParameter->getValue(), $accountConditionParameter->getType());
            }
            $queryBuilder->andWhere("(($agentSpaceIdExpression IS NULL AND ({$accountCondition})) OR $agentSpaceMemoryCondition)");
        }
        // by the memory predicate (passed above), not by the predicate of every row: narrowing it restores the exclusion
        $this->addPersonalAgentSpacesOfOtherAccountsCondition($queryBuilder, $baseModelAlias, $authAccount);
        $this->applyAgentMemorySharedAgentSpacesOfNonMembersExclusion($queryBuilder, $baseModelAlias, $authAccount);
        return true;
    }

    /**
     * The DQL condition "the memory's space may be read" of {@see applyAgentMemoryReadRights()}, fail closed:
     *
     * - the space repository's read rule yields a condition ({@see buildDqlOfAgentSpaceIdsReadableByAuthenticatedAccount()},
     *   whatever the rule returns): the memory's space is one of the spaces it selects;
     * - no usable condition and the reader reads every space ({@see isAccountReaderOfAllAgentSpaces()}): every space;
     * - no usable condition otherwise: only the spaces the reader may use without a rule of the application — its own
     *   (`accountId` of the space) and the shared spaces of its audiences
     *   ({@see buildDqlOfAgentSpaceIdsUsableByReaderWithoutSpaceRule()}), never every space.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias the base model alias of the memory repository
     * @param Account $readerAccount the authenticated account
     * @return string
     */
    protected function buildAgentSpaceMemoryConditionOfAuthenticatedAccount(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount
    ): string {
        $agentSpaceIdExpression = "$baseModelAlias.agentSpaceId";
        $readableAgentSpaceIdsDql = $this->buildDqlOfAgentSpaceIdsReadableByAuthenticatedAccount($queryBuilder, "{$baseModelAlias}_agentSpace_memory_rights");
        if ($readableAgentSpaceIdsDql !== null) {
            return "$agentSpaceIdExpression IN ($readableAgentSpaceIdsDql)";
        }
        if ($this->isAccountReaderOfAllAgentSpaces($readerAccount)) {
            return "$agentSpaceIdExpression IS NOT NULL";
        }
        return $this->buildDqlOfAgentSpaceIdsUsableByReaderWithoutSpaceRule($queryBuilder, $agentSpaceIdExpression, "{$baseModelAlias}_agentSpace_memory_owner_rights", $readerAccount);
    }

    /**
     * The fallback of {@see buildAgentSpaceMemoryConditionOfAuthenticatedAccount()}: `$agentSpaceIdExpression` is a
     * space the reader owns (`accountId` of the space model the application's repository names) or a shared space of
     * one of its audiences ({@see findSharedAgentSpaceIdsReadableByAccount()}). A space without an account (an
     * application that anchors its spaces on an entity of its own) passes only through the application's space rule.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $agentSpaceIdExpression
     * @param string $subqueryAlias the alias of the space model inside the subquery (unique in `$queryBuilder`)
     * @param Account $readerAccount
     * @return string
     */
    protected function buildDqlOfAgentSpaceIdsUsableByReaderWithoutSpaceRule(
        DoctrineQueryBuilder &$queryBuilder,
        string $agentSpaceIdExpression,
        string $subqueryAlias,
        Account $readerAccount
    ): string {
        $agentSpaceModelClass = AgentSpace::getRepoClassInstance()::BASE_ORM_MODEL;
        $queryBuilder->setParameter('rights_memory_agent_space_owner_id', (int)($readerAccount->id ?? 0));
        $condition = "$agentSpaceIdExpression IN (SELECT $subqueryAlias.id FROM $agentSpaceModelClass $subqueryAlias"
            . " WHERE $subqueryAlias.accountId = :rights_memory_agent_space_owner_id)";
        $sharedAgentSpaceIds = isset($readerAccount->id) ? $this->findSharedAgentSpaceIdsReadableByAccount($readerAccount) : [];
        if ($sharedAgentSpaceIds !== []) {
            $queryBuilder->setParameter('rights_memory_agent_space_shared_ids', array_map('intval', $sharedAgentSpaceIds));
            $condition = "($condition OR $agentSpaceIdExpression IN (:rights_memory_agent_space_shared_ids))";
        }
        return $condition;
    }

    /**
     * The memories of a SHARED space are read only by the members of its audience (asked fresh through the host hook,
     * {@see findSharedAudienceKeysOfReader()}) and by a reader of every memory — unlike a conversation, not by the
     * author after leaving the audience: a memory belongs to the space, its `accountId` only records who stated it.
     * Nothing while the anchor table is missing; a memory without a space, or of a space without a SHARED anchor, keeps
     * its rule. A second call on the same query and alias adds nothing.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param Account $readerAccount
     * @return bool whether the condition is on the query (added now or before)
     */
    protected function applyAgentMemorySharedAgentSpacesOfNonMembersExclusion(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        Account $readerAccount
    ): bool {
        if (!isset($readerAccount->id) || $this->isAccountReaderOfAllAgentMemories($readerAccount)) {
            return false;
        }
        $anchorAlias = "{$baseModelAlias}_memory_shared_anchor_rights";
        $whereCondition = $queryBuilder->getDQLPart('where');
        if ($whereCondition !== null && str_contains((string)$whereCondition, " $anchorAlias WHERE ")) {
            return true;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        if (!$agentSpaceAnchorsService->isAnchorTableAvailable()) {
            return false;
        }
        $memberAudienceKeys = $this->findSharedAudienceKeysOfReader($readerAccount);
        $anchorModelClass = AgentSpaceAnchor::getRepoClassInstance()::BASE_ORM_MODEL;
        $nonMemberAnchorCondition = "$anchorAlias.kind = :rights_memory_shared_anchor_kind";
        if ($memberAudienceKeys !== []) {
            $nonMemberAnchorCondition .= " AND $anchorAlias.sharedAudienceKey NOT IN (:rights_memory_shared_anchor_member_keys)";
            $queryBuilder->setParameter('rights_memory_shared_anchor_member_keys', $memberAudienceKeys);
        }
        $queryBuilder->andWhere(
            "($baseModelAlias.agentSpaceId IS NULL"
            . " OR $baseModelAlias.agentSpaceId NOT IN (SELECT $anchorAlias.agentSpaceId FROM $anchorModelClass $anchorAlias WHERE $nonMemberAnchorCondition))"
        )->setParameter('rights_memory_shared_anchor_kind', AgentSpaceAnchor::KIND_SHARED);
        return true;
    }

    /**
     * The DQL of a subquery that selects the ids of the spaces the authenticated account may read, built from the read
     * rights of the space repository (the application's repository and its override included): its conditions and
     * joins, with the repository's alias renamed to `$subqueryAlias` and its parameters set on `$queryBuilder` under
     * names prefixed with `<subqueryAlias>_` ({@see buildSubqueryDqlWithParametersMovedToQuery()}: a parameter named
     * after the alias, a positional one and one named like a parameter of the outer query all keep their own value). The
     * conditions count whatever the rule returns: a rule that adds conditions and returns false still restricts. Null
     * when the rule adds no condition — NOT "every space": the caller decides that fail closed
     * ({@see buildAgentSpaceMemoryConditionOfAuthenticatedAccount()}).
     *
     * @param DoctrineQueryBuilder $queryBuilder the query the subquery goes into
     * @param string $subqueryAlias the alias of the space model inside the subquery (unique in `$queryBuilder`)
     * @return string|null
     */
    protected function buildDqlOfAgentSpaceIdsReadableByAuthenticatedAccount(DoctrineQueryBuilder &$queryBuilder, string $subqueryAlias): ?string
    {
        $agentSpaceRepoClass = AgentSpace::getRepoClassInstance();
        $agentSpaceAlias = $agentSpaceRepoClass::getBaseModelAlias();
        $agentSpaceQueryBuilder = $agentSpaceRepoClass::createQueryBuilder(true);
        $this->applyReadRightsOfAgentSpaceRepository($agentSpaceQueryBuilder);
        $agentSpaceWhere = $agentSpaceQueryBuilder->getDQLPart('where');
        $agentSpaceFromParts = $agentSpaceQueryBuilder->getDQLPart('from');
        if ($agentSpaceWhere === null || empty($agentSpaceFromParts)) {
            return null;
        }
        $agentSpaceQueryBuilder->select("$agentSpaceAlias.id")->resetDQLPart('orderBy');
        return $this->buildSubqueryDqlWithParametersMovedToQuery(
            $agentSpaceQueryBuilder,
            $queryBuilder,
            "{$subqueryAlias}_",
            $agentSpaceAlias,
            $subqueryAlias
        );
    }

    /**
     * The DQL of `$subqueryBuilder` for a subquery inside `$queryBuilder`, its parameters moved onto `$queryBuilder`:
     *
     * - every parameter of the subquery, named or positional (`:name`, `?1`), is renamed to `<prefix><name>` in the DQL
     *   and set on `$queryBuilder` under that name, so it never collides with a parameter of the outer query nor with
     *   another subquery of it (give each subquery its own prefix);
     * - with `$renamedAlias`, that alias is renamed to `$aliasReplacement` by the rule of
     *   {@see ExpandOptions::getRightsBaseAliasPattern()} (the alias and the aliases derived from it);
     * - one pass over the DQL: a placeholder is renamed as a whole and never read as the alias (a parameter named
     *   `<alias>_ownAccountId` keeps matching the name it is set under), and string literals stay as they are.
     *
     * @param DoctrineQueryBuilder $subqueryBuilder the query embedded as a subquery (its DQL and parameters are read)
     * @param DoctrineQueryBuilder $queryBuilder the query the subquery goes into (receives the parameters)
     * @param string $parameterNamePrefix the prefix of the moved parameters, unique per subquery in `$queryBuilder`
     * @param string|null $renamedAlias an alias of the subquery to rename, null = none
     * @param string|null $aliasReplacement the new name of `$renamedAlias`
     * @return string
     */
    public function buildSubqueryDqlWithParametersMovedToQuery(
        DoctrineQueryBuilder $subqueryBuilder,
        DoctrineQueryBuilder $queryBuilder,
        string $parameterNamePrefix,
        ?string $renamedAlias = null,
        ?string $aliasReplacement = null
    ): string {
        $movedParameterNamesByName = [];
        foreach ($subqueryBuilder->getParameters() as $subqueryParameter) {
            $parameterName = (string)$subqueryParameter->getName();
            $movedParameterName = $parameterNamePrefix . $parameterName;
            $movedParameterNamesByName[$parameterName] = $movedParameterName;
            $queryBuilder->setParameter($movedParameterName, $subqueryParameter->getValue(), $subqueryParameter->getType());
        }
        $tokenPatterns = [
            "'(?:[^']|'')*'",
            ':(?<named>[A-Za-z_][A-Za-z0-9_]*)',
            '\\?(?<positional>[0-9]+)(?![0-9])',
        ];
        if ($renamedAlias !== null && $aliasReplacement !== null) {
            $aliasPattern = ExpandOptions::getRightsBaseAliasPattern($renamedAlias);
            if (!preg_match('/^\/(.*)\/$/s', $aliasPattern, $aliasPatternParts)) {
                throw new \LogicException("Unexpected form of the rights alias pattern: $aliasPattern");
            }
            $tokenPatterns[] = '(?<alias>' . $aliasPatternParts[1] . ')';
        }
        $subqueryDql = $subqueryBuilder->getDQL();
        preg_match_all('/' . implode('|', $tokenPatterns) . '/', $subqueryDql, $tokenMatches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        $embeddableDql = '';
        $copiedUpToOffset = 0;
        foreach ($tokenMatches as $tokenMatch) {
            [$tokenText, $tokenOffset] = $tokenMatch[0];
            $embeddableDql .= substr($subqueryDql, $copiedUpToOffset, $tokenOffset - $copiedUpToOffset);
            $parameterName = $tokenMatch['named'][0] ?? $tokenMatch['positional'][0] ?? null;
            if ($parameterName !== null) {
                $embeddableDql .= isset($movedParameterNamesByName[$parameterName]) ? ':' . $movedParameterNamesByName[$parameterName] : $tokenText;
            } elseif (($tokenMatch['alias'][0] ?? null) !== null) {
                $embeddableDql .= (string)$aliasReplacement;
            } else {
                $embeddableDql .= $tokenText;
            }
            $copiedUpToOffset = $tokenOffset + strlen($tokenText);
        }
        return $embeddableDql . substr($subqueryDql, $copiedUpToOffset);
    }

    /**
     * Applies the read rights of the space repository (the application's repository and its override included) to
     * `$agentSpaceQueryBuilder`, for {@see buildDqlOfAgentSpaceIdsReadableByAuthenticatedAccount()}.
     *
     * @param DoctrineQueryBuilder $agentSpaceQueryBuilder a query builder of the space repository
     * @return bool what the rule returned (the caller reads the conditions, not this value)
     */
    protected function applyReadRightsOfAgentSpaceRepository(DoctrineQueryBuilder &$agentSpaceQueryBuilder): bool
    {
        $agentSpaceRepoClass = AgentSpace::getRepoClassInstance();
        return $agentSpaceRepoClass::applyReadRightsQuery($agentSpaceQueryBuilder);
    }

    /**
     * The DQL expression of the row's account id; joins the owning conversation as `<alias>_<relation>_rights` when the
     * account id sits on it.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param string|null $conversationRelation
     * @param string $accountIdProperty
     * @return string e.g. `m_aiConversation_rights.accountId`
     */
    protected function joinAccountIdExpression(
        DoctrineQueryBuilder &$queryBuilder,
        string $baseModelAlias,
        ?string $conversationRelation,
        string $accountIdProperty
    ): string {
        if ($conversationRelation === null) {
            return "$baseModelAlias.$accountIdProperty";
        }
        $conversationRightsAlias = "{$baseModelAlias}_{$conversationRelation}_rights";
        $queryBuilder->leftJoin("$baseModelAlias.$conversationRelation", $conversationRightsAlias);
        return "$conversationRightsAlias.accountId";
    }

    /**
     * The condition for an authenticated account that is no admin: the row's account is the authenticated account
     * (parameter `rights_user_id`). An application's subclass adds its hierarchy branches here.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param Account $authAccount
     * @param string $accountIdExpression the DQL expression of the row's account id
     * @return void
     */
    protected function applyNonAdminAccountCondition(DoctrineQueryBuilder &$queryBuilder, Account $authAccount, string $accountIdExpression): void
    {
        $queryBuilder
            ->andWhere("$accountIdExpression = :rights_user_id")
            ->setParameter('rights_user_id', $authAccount->id);
    }

    /**
     * Whether `$account` reads every row of the agent's tables (support, debugging, the admin audience). The default is
     * the framework's {@see Account::isAdminWithAccessToAllResources()}; an application whose scoped accounts hold the
     * admin role narrows it here. Every "reads all" rule of the module asks this predicate or a per-table one below.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllAgentRows(Account $account): bool
    {
        return $account->isAdminWithAccessToAllResources();
    }

    /**
     * {@see isAccountReaderOfAllAgentRows()} for the authenticated account; false without one.
     *
     * @return bool
     */
    public function isAuthenticatedAccountReaderOfAllAgentRows(): bool
    {
        $authAccount = AuthService::instance()->getAccount();
        return $authAccount instanceof Account && $this->isAccountReaderOfAllAgentRows($authAccount);
    }

    /**
     * Whether `$account` reads every agent space and may store rows for any space. Default: {@see isAccountReaderOfAllAgentRows()}.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllAgentSpaces(Account $account): bool
    {
        return $this->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * Whether `$account` reads every mandate. Default: {@see isAccountReaderOfAllAgentRows()}.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllAgentMandates(Account $account): bool
    {
        return $this->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * Whether `$account` reads every message embedding. Default: {@see isAccountReaderOfAllAgentRows()}.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllMessageEmbeddings(Account $account): bool
    {
        return $this->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * Whether `$account` reads every memory ({@see applyAgentMemoryReadRights()}). Default: {@see isAccountReaderOfAllAgentRows()}.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllAgentMemories(Account $account): bool
    {
        return $this->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * Whether `$account` reads the evaluation rows (suite runs and their cases); nobody else reads any.
     * Default: {@see isAccountReaderOfAllAgentRows()}.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllEvaluationRows(Account $account): bool
    {
        return $this->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * Whether `$account` reads every row of the write tool-call audit (`AgentWriteToolCalls`), not only the calls of its
     * own conversations. Default (since 3.6.2): a superadmin only (role {@see Role::SUPERADMIN}) — narrower than
     * {@see isAccountReaderOfAllAgentRows()}, which also admits an admin with access to all resources: the audit holds
     * the arguments of every writing call. An application that wants its other admins to read the whole audit answers
     * yes for them here.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllWriteToolCalls(Account $account): bool
    {
        return isset($account->roles) && $account->roles->hasRoles(Role::SUPERADMIN);
    }

    /**
     * Whether `$account` reads the turn-event snapshots; nobody else reads any. Default: {@see isAccountReaderOfAllAgentRows()}.
     *
     * @param Account $account
     * @return bool
     */
    public function isAccountReaderOfAllTurnEventSnapshots(Account $account): bool
    {
        return $this->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * Whether `$account` reads the chronicle entries of one area ({@see \DDD\Domain\AI\Entities\Chronicles\ChronicleNode::AREA_OVERALL}
     * or an area of the host). Default: {@see isAccountReaderOfAllAgentRows()} for every area. An application that
     * lets a team read its own area (the service desk the support area) answers per area here; the overall entry tells
     * every area, so it stays with the readers of all of them.
     *
     * @param Account $account
     * @param string $area
     * @return bool
     */
    public function isAccountReaderOfChronicleArea(Account $account, string $area): bool
    {
        return $this->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * Whether `$account` sees the work of EVERY account on one record — the facts of the worked rows (which run, when,
     * changed or held), never a conversation's content
     * ({@see \DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService::findWorkOnSubject()}). The
     * caller has read the record under its own rights. Default: no — a reader sees the work of its own conversations
     * (and a reader of every agent row, {@see isAccountReaderOfAllAgentRows()}, every row anyway). An application
     * whose team reads the record's history (the service desk on a case) says yes here for those accounts and classes.
     *
     * @param Account $account
     * @param AIConversationSubject $aIConversationSubject
     * @return bool
     */
    public function isAccountReaderOfWorkOnSubject(Account $account, AIConversationSubject $aIConversationSubject): bool
    {
        return false;
    }
}
