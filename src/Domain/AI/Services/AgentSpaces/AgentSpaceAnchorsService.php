<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchors;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchorsConfiguration;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceChoice;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceChoices;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceChoicesPage;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceDescription;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors\DBAgentSpaceAnchor;
use DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors\DBAgentSpaceAnchorModel;
use DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors\DBAgentSpaceAnchors;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Dialect\SqlDialect;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LogLevel;
use ReflectionException;
use RuntimeException;
use Throwable;

/**
 * THE ANCHORED SPACES: the shared space of an audience (its members read its conversations) and one personal space per
 * account (only its owner works there) — each kind opt-in (`AI.agentSpaceAnchors`, {@see AgentSpaceAnchorsConfiguration})
 * and stored as an {@see AgentSpaceAnchor} next to its {@see AgentSpace}. The one exception to "the package never
 * creates a space": it creates exactly these kinds, on first use, for an application that switched them on. The record
 * kind is reserved (the table carries its columns); this release creates no record space and refuses work in one.
 *
 * - SWITCHED OFF and no table: nothing here reads the table. With the table present (a kind was on once), the anchors
 *   are still read where work runs, so a conversation of an anchored space never works on after its kind was switched
 *   off: work in it is refused, never moved to account level.
 * - SWITCHED ON WITHOUT THE TABLE: no database error. A start without a named space runs at account level as before
 *   (one warning per process and minute); a start or move that names a space answers `403 feature_not_available`; work
 *   in a space of no known kind is judged by the space's own rules ({@see AgentSpacesService::requireAgentSpaceUsableByAccount()}),
 *   which refuse a shared space (it has no account).
 * - WHO MAY USE WHAT (asked fresh at every check, never memoized: a revoked membership stops the next turn, tool call,
 *   schedule firing and background delivery): a shared space — an account whose audience keys
 *   ({@see self::findSharedAudienceKeysOfAccount()}, HOST HOOK; default the configured key for a member of it,
 *   {@see self::isAccountMemberOfSharedAudience()}) hold its key; a personal space — its owner, while
 *   {@see self::isAccountAllowedToUsePersonalSpace()} (HOST HOOK) says yes. The two are independent: an account without
 *   a personal space keeps its shared spaces. A reader
 *   of every row is no exception: another account's personal space is never usable by anyone else. A hook that throws
 *   denies (logged), a row whose anchor does not match its kind or whose kind is unknown or reserved denies.
 * - READING: a shared space's conversations are read by the members ({@see AgentAccountRightsService::applyConversationReadRights()});
 *   a personal space's by its owner. Update and delete of a conversation stay its owner's in every kind.
 * - CACHES (process statics, keyed by the active database scope): whether the table exists (a yes until the scope
 *   changes, a no rechecked after a minute), and the anchors themselves for a minute (an anchor row never changes; it
 *   only goes with its space). No answer about an account is cached.
 *
 * - SEVERAL SHARED SPACES (team spaces, e.g. one per customer): a host answers several audience keys per account in
 *   {@see self::findSharedAudienceKeysOfAccount()}; every key is one shared space, created on its first use. Lookups
 *   are keyed by the account's keys ({@see self::findSharedAgentSpaceIdsOfAudienceKeys()}), never a read of every
 *   shared space. With `shared.besideApplicationSpaces` they run beside the application's own spaces.
 *
 * HOST HOOKS: {@see self::isAccountMemberOfSharedAudience()}, {@see self::findSharedAudienceKeysOfAccount()},
 * {@see self::describeSharedAgentSpaceOfAccount()}, {@see self::isAccountAllowedToUsePersonalSpace()},
 * {@see self::findDefaultAgentSpaceKeyOfAccount()}, {@see self::buildNewPersonalAgentSpace()},
 * {@see self::buildNewSharedAgentSpace()}, {@see self::findExistingAgentSpaceToAdoptAsPersonal()},
 * {@see self::findExistingAgentSpaceToAdoptAsShared()}.
 *
 * @method AgentSpaceAnchor find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentSpaceAnchors findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAgentSpaceAnchor getEntityRepoClassInstance()
 * @method DBAgentSpaceAnchors getEntitySetRepoClassInstance()
 */
class AgentSpaceAnchorsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentSpaceAnchor::class;

    /** @var string The answer while a kind is switched off or its table is missing (HTTP 403) */
    public const string FEATURE_NOT_AVAILABLE_MESSAGE = 'feature_not_available';

    /** @var string The refusal of an account outside the audience of the shared space */
    public const string NOT_A_MEMBER_OF_THE_SHARED_AUDIENCE_MESSAGE = 'This account does not belong to the audience of the shared space.';

    /** @var string The refusal of an account the application gives no personal space */
    public const string NO_PERSONAL_SPACE_FOR_THE_ACCOUNT_MESSAGE = 'This account has no personal space.';

    /** @var string The refusal of a key that names no space of this application */
    public const string UNKNOWN_AGENT_SPACE_KEY_MESSAGE = 'This space does not exist here.';

    /** @var string The refusal of work in a space the conversation's owner may no longer use (the model and the owner read it) */
    public const string SPACE_NO_LONGER_USABLE_MESSAGE = 'This conversation\'s space is no longer available to its owner, so nothing more is done in it. Start a new conversation in a space you may use.';

    /** @var string The refusal of work whose space differs from the conversation's current space (it was moved meanwhile) */
    public const string SPACE_CHANGED_MESSAGE = 'This conversation was moved to another space after this step was started, so the step is not carried out.';

    /** @var string The warning of a kind switched on without its table */
    public const string TABLE_MISSING_WARNING = 'The anchored agent spaces are switched on (AI.agentSpaceAnchors), but the table %s does not exist: starts without a named space run at account level, starts and moves that name a space are refused, until the table is created (app:entity:show-sql AgentSpaceAnchor, or the schema diff).';

    /** @var int How long a missing table is believed before it is checked again */
    public const int MISSING_TABLE_RECHECK_SECONDS = 60;

    /** @var int How long a read anchor is kept (an anchor row never changes) */
    public const int ANCHOR_CACHE_SECONDS = 60;

    /** @var string The group of the shared space in the list */
    public const string GROUP_KEY_SHARED = 'shared';

    /** @var string The group of the personal space in the list */
    public const string GROUP_KEY_PERSONAL = 'personal';

    /** @var int The most choices one page returns */
    public const int MAX_CHOICES_PER_PAGE = 200;

    /** @var int The most audience keys of one account that are used (a longer answer of the hook is cut) */
    public const int MAX_SHARED_AUDIENCE_KEYS_PER_ACCOUNT = 200;

    /** @var int The most audience keys whose space id one process keeps per scope (the cache starts over beyond) */
    public const int MAX_CACHED_SHARED_AUDIENCE_KEYS = 10000;

    /**
     * @var array<string, array{0: bool, 1: int}> active database scope → [whether the table exists, when that was read]
     */
    protected static array $anchorTableChecksByScope = [];

    /**
     * @var array<string, array{0: int, 1: array<int, AgentSpaceAnchor>}> active database scope → [when it was filled,
     * the anchors read by space id]; only found anchors are kept
     */
    protected static array $anchorsByAgentSpaceIdByScope = [];

    /**
     * @var array<string, array{0: int, 1: array<string, int>}> active database scope → [when it was read, the space id
     * of every shared anchor by audience key]
     */
    protected static array $sharedAgentSpaceIdsByScope = [];

    /**
     * @var array<string, array{0: int, 1: array<string, int>}> active database scope → [when it was filled, the space id
     * of a shared anchor by audience key, 0 = none]; filled key by key ({@see self::findSharedAgentSpaceIdsOfAudienceKeys()})
     */
    protected static array $sharedAgentSpaceIdOfAudienceKeyByScope = [];

    // ── Configuration and availability ──────────────────────────────────────────────────────────────────────────

    public function getConfiguration(): AgentSpaceAnchorsConfiguration
    {
        return AgentSpaceAnchorsConfiguration::current();
    }

    /** Whether any kind is switched on (the table may still be missing) */
    public function isAnyKindEnabled(): bool
    {
        return $this->getConfiguration()->isAnyKindEnabled();
    }

    /**
     * Whether the table exists in the active database scope. A yes is kept until the scope changes, a no is read again
     * after {@see self::MISSING_TABLE_RECHECK_SECONDS}; a missing table with a kind switched on is logged then.
     */
    public function isAnchorTableAvailable(): bool
    {
        $scopeCacheKey = static::findScopeCacheKey();
        $anchorTableCheck = static::$anchorTableChecksByScope[$scopeCacheKey] ?? null;
        if ($anchorTableCheck !== null && ($anchorTableCheck[0] || time() - $anchorTableCheck[1] < static::MISSING_TABLE_RECHECK_SECONDS)) {
            return $anchorTableCheck[0];
        }
        try {
            $connection = EntityManagerFactory::getInstance()->getConnection();
            $schemaFunction = EntityManagerFactory::getDialect()->name() === SqlDialect::POSTGRES ? 'current_schema()' : 'DATABASE()';
            $isAvailable = (int)$connection->fetchOne(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = {$schemaFunction} AND table_name = :tableName",
                ['tableName' => DBAgentSpaceAnchorModel::getTableName()]
            ) > 0;
        } catch (Throwable $throwable) {
            if ($this->isAnyKindEnabled()) {
                $this->logWarning($throwable);
            }
            $isAvailable = false;
        }
        static::$anchorTableChecksByScope[$scopeCacheKey] = [$isAvailable, time()];
        if (!$isAvailable && $this->isAnyKindEnabled()) {
            $this->logWarning(new RuntimeException(sprintf(static::TABLE_MISSING_WARNING, DBAgentSpaceAnchorModel::getTableName())));
        }
        return $isAvailable;
    }

    /**
     * Whether an anchored space can exist here: a kind is switched on, or the table exists (rows of a kind switched off
     * stay, and are refused). False = no work check needs to read anything.
     */
    public function isAnchoringInUse(): bool
    {
        return $this->isAnyKindEnabled() || $this->isAnchorTableAvailable();
    }

    /** Forgets every cache of this service (the table check and the anchors) of every scope; tests and a schema change */
    public static function forgetAnchorCaches(): void
    {
        static::$anchorTableChecksByScope = [];
        static::$anchorsByAgentSpaceIdByScope = [];
        static::$sharedAgentSpaceIdsByScope = [];
        static::$sharedAgentSpaceIdOfAudienceKeyByScope = [];
    }

    /** Whether `$kind` is switched on and the table exists */
    public function isKindUsable(string $kind): bool
    {
        return $this->getConfiguration()->isKindEnabled($kind) && $this->isAnchorTableAvailable();
    }

    /** Whether any kind is switched on and the table exists */
    public function areAnchorsUsable(): bool
    {
        return $this->isAnyKindEnabled() && $this->isAnchorTableAvailable();
    }

    /**
     * @throws ForbiddenException `feature_not_available` while `$kind` is switched off or the table is missing
     */
    public function requireKindUsable(string $kind): void
    {
        if (!$this->isKindUsable($kind)) {
            throw new ForbiddenException(static::FEATURE_NOT_AVAILABLE_MESSAGE);
        }
    }

    public function getSharedAudienceKey(): string
    {
        return $this->getConfiguration()->getSharedAudienceKey();
    }

    // ── HOST HOOKS ─────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * HOST HOOK: whether `$account` belongs to the audience `$sharedAudienceKey` (it reads and works in that shared
     * space and reads its conversations). Default: a reader of every agent row
     * ({@see AgentAccountRightsService::isAccountReaderOfAllAgentRows()}). An application whose internal admins are a
     * role or a list answers here; asked at every check, so keep it cheap. An exception denies.
     */
    public function isAccountMemberOfSharedAudience(Account $account, string $sharedAudienceKey): bool
    {
        if (!isset($account->id)) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->isAccountReaderOfAllAgentRows($account);
    }

    /**
     * HOST HOOK: the audience keys of the shared spaces `$account` belongs to — every key is one shared space (a team
     * space, e.g. `customer-42` for each account of customer 42). Default: the configured key
     * (`shared.audienceKey`) when {@see self::isAccountMemberOfSharedAudience()} says yes, else none — a host with one
     * shared space keeps that hook. Asked at every check (keep it cheap); a key that is no valid key
     * ({@see AgentSpaceAnchorsConfiguration::SHARED_AUDIENCE_KEY_PATTERN}) is dropped, an exception denies (no key).
     * The first key is the default space of a start without a key (unless the kind runs beside the application's
     * own spaces).
     *
     * @return string[]
     */
    public function findSharedAudienceKeysOfAccount(Account $account): array
    {
        $sharedAudienceKey = $this->getSharedAudienceKey();
        return $this->isAccountMemberOfSharedAudience($account, $sharedAudienceKey) ? [$sharedAudienceKey] : [];
    }

    /**
     * HOST HOOK: how the shared space of `$sharedAudienceKey` is named for `$account` (the chip, the list, the model's
     * texts): label, icon and group heading. Default: the configured `shared.name` / `shared.icon`. A host with team
     * spaces answers the customer's name. Asked whenever a choice is built; an exception keeps the default (logged).
     */
    public function describeSharedAgentSpaceOfAccount(Account $account, string $sharedAudienceKey): AgentSpaceDescription
    {
        return $this->buildConfiguredSharedAgentSpaceDescription();
    }

    /**
     * HOST HOOK: whether `$account` has a personal space. Default: a member of the configured shared audience. An
     * application that gives every account one answers true. An exception denies. Independent of the shared spaces:
     * an account whose answer is no keeps every shared space of its audience keys.
     */
    public function isAccountAllowedToUsePersonalSpace(Account $account): bool
    {
        return $this->isAccountMemberOfSharedAudience($account, $this->getSharedAudienceKey());
    }

    /**
     * HOST HOOK: the space a start without a named space works in, among the kinds switched on: the shared space of the
     * account's first audience key, else the personal space for an account that has one, else none (account level, as
     * before). With a kind beside the application's own spaces (`personal.besideApplicationSpaces`,
     * `shared.besideApplicationSpaces`) none:
     * a start without a key stays in the application's own space ({@see AgentSpacesService}, the start hook
     * `findAgentSpaceOfStartRequest()` of the chat traits), the personal space only by its key.
     */
    public function findDefaultAgentSpaceKeyOfAccount(Account $account): ?AgentSpaceKey
    {
        $agentSpaceAnchorsConfiguration = $this->getConfiguration();
        if ($agentSpaceAnchorsConfiguration->isAnyKindBesideApplicationSpaces()) {
            return null;
        }
        $sharedAudienceKeys = $this->findSharedAudienceKeysOfMember($account);
        if ($sharedAudienceKeys !== []) {
            return AgentSpaceKey::forShared($sharedAudienceKeys[0]);
        }
        if ($agentSpaceAnchorsConfiguration->isPersonalEnabled() && $this->isAllowedToUsePersonalSpaceOrDenied($account)) {
            return AgentSpaceKey::forPersonal();
        }
        return null;
    }

    /** HOST HOOK: the new personal space of `$account` before it is stored (an application fills its own columns) */
    protected function buildNewPersonalAgentSpace(Account $account): AgentSpace
    {
        $agentSpace = AgentSpace::newInstance();
        $agentSpace->accountId = (int)$account->id;
        return $agentSpace;
    }

    /** HOST HOOK: the new shared space of the audience before it is stored; it belongs to no account */
    protected function buildNewSharedAgentSpace(string $sharedAudienceKey): AgentSpace
    {
        return AgentSpace::newInstance();
    }

    /**
     * HOST HOOK: an existing space of the application that becomes the personal space of `$account` instead of a new
     * one (an application that had such spaces before). Default: none.
     */
    protected function findExistingAgentSpaceToAdoptAsPersonal(Account $account): ?AgentSpace
    {
        return null;
    }

    /** HOST HOOK: an existing space that becomes the shared space of the audience instead of a new one. Default: none. */
    protected function findExistingAgentSpaceToAdoptAsShared(string $sharedAudienceKey): ?AgentSpace
    {
        return null;
    }

    // ── Membership, guarded ─────────────────────────────────────────────────────────────────────────────────────

    /**
     * Whether `$sharedAudienceKey` is among the audience keys of `$account` ({@see self::findSharedAudienceKeysOfAccount()},
     * whose default asks {@see self::isAccountMemberOfSharedAudience()}); an exception of a hook denies and is logged
     */
    public function isMemberOfSharedAudienceOrDenied(Account $account, string $sharedAudienceKey): bool
    {
        return in_array($sharedAudienceKey, $this->findSharedAudienceKeysOfAccountOrDenied($account), true);
    }

    /**
     * {@see self::findSharedAudienceKeysOfAccount()} guarded: valid keys only, each once, at most
     * {@see self::MAX_SHARED_AUDIENCE_KEYS_PER_ACCOUNT}, in the hook's order; none for an account without id or when the
     * hook throws (logged). Asked fresh every time (no memo).
     *
     * @return string[]
     */
    public function findSharedAudienceKeysOfAccountOrDenied(Account $account): array
    {
        if (!isset($account->id)) {
            return [];
        }
        try {
            $answeredKeys = $this->findSharedAudienceKeysOfAccount($account);
        } catch (Throwable $throwable) {
            $this->logWarning($throwable);
            return [];
        }
        $sharedAudienceKeys = [];
        foreach ($answeredKeys as $answeredKey) {
            if (!is_string($answeredKey) || !AgentSpaceAnchorsConfiguration::isValidSharedAudienceKey($answeredKey)) {
                continue;
            }
            $sharedAudienceKeys[$answeredKey] = $answeredKey;
            if (count($sharedAudienceKeys) >= static::MAX_SHARED_AUDIENCE_KEYS_PER_ACCOUNT) {
                break;
            }
        }
        return array_values($sharedAudienceKeys);
    }

    /**
     * {@see self::describeSharedAgentSpaceOfAccount()} for `$account` (null: no account known — the configured
     * description); an exception of the hook keeps the configured description (logged), an empty label too.
     */
    public function describeSharedAgentSpaceOfAccountOrDefault(?Account $account, string $sharedAudienceKey): AgentSpaceDescription
    {
        $configuredDescription = $this->buildConfiguredSharedAgentSpaceDescription();
        if ($account === null || !isset($account->id)) {
            return $configuredDescription;
        }
        try {
            $agentSpaceDescription = $this->describeSharedAgentSpaceOfAccount($account, $sharedAudienceKey);
        } catch (Throwable $throwable) {
            $this->logWarning($throwable);
            return $configuredDescription;
        }
        if (trim($agentSpaceDescription->label) === '') {
            return $configuredDescription;
        }
        $agentSpaceDescription->icon ??= $configuredDescription->icon;
        $agentSpaceDescription->groupLabel ??= $configuredDescription->groupLabel;
        return $agentSpaceDescription;
    }

    /** The configured description of the shared kind: `shared.name`, `shared.icon`, the name as group heading */
    protected function buildConfiguredSharedAgentSpaceDescription(): AgentSpaceDescription
    {
        $agentSpaceAnchorsConfiguration = $this->getConfiguration();
        return AgentSpaceDescription::fromLabelAndIcon(
            $agentSpaceAnchorsConfiguration->getSharedSpaceName(),
            $agentSpaceAnchorsConfiguration->getSharedSpaceIcon(),
            $agentSpaceAnchorsConfiguration->getSharedSpaceName()
        );
    }

    /** {@see self::isAccountAllowedToUsePersonalSpace()}; an exception of the hook denies and is logged */
    public function isAllowedToUsePersonalSpaceOrDenied(Account $account): bool
    {
        if (!isset($account->id)) {
            return false;
        }
        try {
            return $this->isAccountAllowedToUsePersonalSpace($account);
        } catch (Throwable $throwable) {
            $this->logWarning($throwable);
            return false;
        }
    }

    /**
     * The audience keys `$account` belongs to among the shared kind switched on (no database access):
     * {@see self::findSharedAudienceKeysOfAccountOrDenied()} while the shared kind is on, else none.
     *
     * @return string[]
     */
    public function findSharedAudienceKeysOfMember(Account $account): array
    {
        if (!$this->getConfiguration()->isSharedEnabled()) {
            return [];
        }
        return $this->findSharedAudienceKeysOfAccountOrDenied($account);
    }

    /**
     * The shared spaces `$account` reads and works in as a member of their audience; none while the shared kind is off
     * or the table is missing. Keyed by the account's audience keys ({@see self::findSharedAgentSpaceIdsOfAudienceKeys()}):
     * one indexed read of those keys, never every shared space. The read rights of spaces and conversations add these
     * ids.
     *
     * @return int[]
     */
    public function findSharedAgentSpaceIdsOfMember(Account $account): array
    {
        $sharedAudienceKeys = $this->findSharedAudienceKeysOfMember($account);
        if ($sharedAudienceKeys === [] || !$this->isAnchorTableAvailable()) {
            return [];
        }
        return array_values($this->findSharedAgentSpaceIdsOfAudienceKeys($sharedAudienceKeys));
    }

    /**
     * The space ids of the shared anchors of `$sharedAudienceKeys` (keys without a space yet are left out), by audience
     * key in the order of `$sharedAudienceKeys`: an `IN` over the keys (the unique index of `sharedAudienceKey`), past
     * the rights; each answer is kept per database scope for {@see self::ANCHOR_CACHE_SECONDS} (a missing space too; a
     * space created here forgets them). None while the table is missing.
     *
     * @param string[] $sharedAudienceKeys
     * @return array<string, int>
     */
    public function findSharedAgentSpaceIdsOfAudienceKeys(array $sharedAudienceKeys): array
    {
        $validAudienceKeys = [];
        foreach ($sharedAudienceKeys as $sharedAudienceKey) {
            if (is_string($sharedAudienceKey) && AgentSpaceAnchorsConfiguration::isValidSharedAudienceKey($sharedAudienceKey)) {
                $validAudienceKeys[$sharedAudienceKey] = $sharedAudienceKey;
            }
        }
        $sharedAudienceKeys = array_values($validAudienceKeys);
        if ($sharedAudienceKeys === [] || !$this->isAnchorTableAvailable()) {
            return [];
        }
        $scopeCacheKey = static::findScopeCacheKey();
        $cachedSpaceIds = static::$sharedAgentSpaceIdOfAudienceKeyByScope[$scopeCacheKey] ?? null;
        if ($cachedSpaceIds === null || time() - $cachedSpaceIds[0] >= static::ANCHOR_CACHE_SECONDS
            || count($cachedSpaceIds[1]) + count($sharedAudienceKeys) > static::MAX_CACHED_SHARED_AUDIENCE_KEYS) {
            $cachedSpaceIds = [time(), []];
        }
        $missingKeys = [];
        foreach ($sharedAudienceKeys as $sharedAudienceKey) {
            if (!array_key_exists($sharedAudienceKey, $cachedSpaceIds[1])) {
                $missingKeys[] = $sharedAudienceKey;
                $cachedSpaceIds[1][$sharedAudienceKey] = 0;
            }
        }
        if ($missingKeys !== []) {
            $repoClass = $this->getEntitySetRepoClassInstance();
            $alias = $repoClass::getBaseModelAlias();
            $queryBuilder = $repoClass::createQueryBuilder(true);
            $queryBuilder->select("{$alias}.agentSpaceId, {$alias}.sharedAudienceKey")
                ->andWhere("{$alias}.kind = :agentSpaceAnchorSharedKind")
                ->andWhere("{$alias}.sharedAudienceKey IN (:agentSpaceAnchorSharedAudienceKeys)")
                ->setParameter('agentSpaceAnchorSharedKind', AgentSpaceAnchor::KIND_SHARED)
                ->setParameter('agentSpaceAnchorSharedAudienceKeys', $missingKeys);
            foreach ($queryBuilder->getQuery()->getScalarResult() as $row) {
                if (($row['sharedAudienceKey'] ?? null) !== null) {
                    $cachedSpaceIds[1][(string)$row['sharedAudienceKey']] = (int)$row['agentSpaceId'];
                }
            }
        }
        static::$sharedAgentSpaceIdOfAudienceKeyByScope[$scopeCacheKey] = $cachedSpaceIds;
        $sharedAgentSpaceIdsByAudienceKey = [];
        foreach ($sharedAudienceKeys as $sharedAudienceKey) {
            if (($cachedSpaceIds[1][$sharedAudienceKey] ?? 0) > 0) {
                $sharedAgentSpaceIdsByAudienceKey[$sharedAudienceKey] = $cachedSpaceIds[1][$sharedAudienceKey];
            }
        }
        return $sharedAgentSpaceIdsByAudienceKey;
    }

    // ── Lookups ─────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * The anchor of the space `$agentSpaceId`, read past the rights; null when it has none or the table is missing.
     * Read whenever the table exists, also with every kind switched off (the work checks refuse such a space then).
     */
    public function findAnchorOfAgentSpaceId(int $agentSpaceId): ?AgentSpaceAnchor
    {
        if ($agentSpaceId < 1 || !$this->isAnchorTableAvailable()) {
            return null;
        }
        $scopeCacheKey = static::findScopeCacheKey();
        $cachedAnchors = static::$anchorsByAgentSpaceIdByScope[$scopeCacheKey] ?? null;
        if ($cachedAnchors === null || time() - $cachedAnchors[0] >= static::ANCHOR_CACHE_SECONDS) {
            $cachedAnchors = [time(), []];
        }
        if (isset($cachedAnchors[1][$agentSpaceId])) {
            return $cachedAnchors[1][$agentSpaceId];
        }
        $agentSpaceAnchor = $this->findAnchorByColumn('agentSpaceId', $agentSpaceId, false);
        if ($agentSpaceAnchor !== null) {
            $cachedAnchors[1][$agentSpaceId] = $agentSpaceAnchor;
        }
        static::$anchorsByAgentSpaceIdByScope[$scopeCacheKey] = $cachedAnchors;
        return $agentSpaceAnchor;
    }

    /** The anchor of the space `$agentSpaceId` under the caller's read rights (the expand); null without one */
    public function findReadableAnchorOfAgentSpaceId(int $agentSpaceId): ?AgentSpaceAnchor
    {
        if (!$this->areAnchorsUsable()) {
            return null;
        }
        $repoClass = $this->getEntityRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $queryBuilder->andWhere("{$alias}.agentSpaceId = :agentSpaceAnchorAgentSpaceId")
            ->setParameter('agentSpaceAnchorAgentSpaceId', $agentSpaceId);
        $agentSpaceAnchor = $repoClass->find($queryBuilder, false);
        return $agentSpaceAnchor instanceof AgentSpaceAnchor ? $agentSpaceAnchor : null;
    }

    /**
     * Of `$agentSpaceIds`, the personal spaces of an account other than `$accountId` (a PERSONAL anchor whose
     * `personalAccountId` is not `$accountId`); ascending. Read past the rights whenever the table exists, whatever
     * kinds are switched on and with or without `personal.besideApplicationSpaces`: a personal space is personal in
     * every configuration. None when the table is missing (no personal space exists then). The search across
     * conversations and the conversation read rights leave these spaces out for every reader but a reader of every row.
     *
     * @param int[] $agentSpaceIds
     * @return int[]
     */
    public function findPersonalAgentSpaceIdsOfOtherAccountsAmong(array $agentSpaceIds, int $accountId): array
    {
        $normalizedAgentSpaceIds = [];
        foreach ($agentSpaceIds as $agentSpaceId) {
            if ((int)$agentSpaceId > 0) {
                $normalizedAgentSpaceIds[(int)$agentSpaceId] = (int)$agentSpaceId;
            }
        }
        if ($normalizedAgentSpaceIds === [] || !$this->isAnchorTableAvailable()) {
            return [];
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $queryBuilder->select("{$alias}.agentSpaceId")
            ->andWhere("{$alias}.kind = :personalOfOthersKind")
            ->andWhere("{$alias}.agentSpaceId IN (:personalOfOthersAgentSpaceIds)")
            ->andWhere("({$alias}.personalAccountId IS NULL OR {$alias}.personalAccountId <> :personalOfOthersAccountId)")
            ->setParameter('personalOfOthersKind', AgentSpaceAnchor::KIND_PERSONAL)
            ->setParameter('personalOfOthersAgentSpaceIds', array_values($normalizedAgentSpaceIds))
            ->setParameter('personalOfOthersAccountId', $accountId);
        $personalAgentSpaceIds = [];
        foreach ($queryBuilder->getQuery()->getSingleColumnResult() as $agentSpaceId) {
            $personalAgentSpaceIds[(int)$agentSpaceId] = (int)$agentSpaceId;
        }
        sort($personalAgentSpaceIds);
        return $personalAgentSpaceIds;
    }

    /**
     * Of `$agentSpaceIds`, the spaces whose conversations `$accountId` may never find or recall through a space of the
     * search scope: the personal spaces of other accounts ({@see self::findPersonalAgentSpaceIdsOfOtherAccountsAmong()})
     * and the shared spaces whose audience key is not among the account's keys
     * ({@see self::findSharedAudienceKeysOfAccountOrDenied()}, asked fresh; with the shared kind switched off, every
     * shared space). Read past the rights; ascending. None while the table is missing. The one choke point of the search
     * and the recall across spaces ({@see \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations::withoutPersonalAgentSpacesOfOtherAccounts()}).
     *
     * @param int[] $agentSpaceIds
     * @return int[]
     */
    public function findAgentSpaceIdsNotSearchableByAccountIdAmong(array $agentSpaceIds, int $accountId): array
    {
        $notSearchableAgentSpaceIds = [];
        foreach ($this->findPersonalAgentSpaceIdsOfOtherAccountsAmong($agentSpaceIds, $accountId) as $agentSpaceId) {
            $notSearchableAgentSpaceIds[$agentSpaceId] = $agentSpaceId;
        }
        $sharedAudienceKeysByAgentSpaceId = $this->findSharedAudienceKeysOfAgentSpaceIdsAmong($agentSpaceIds);
        if ($sharedAudienceKeysByAgentSpaceId !== []) {
            $account = $accountId > 0 ? $this->findAccountPastRights($accountId) : null;
            $memberAudienceKeys = $account !== null ? $this->findSharedAudienceKeysOfMember($account) : [];
            foreach ($sharedAudienceKeysByAgentSpaceId as $agentSpaceId => $sharedAudienceKey) {
                if (!in_array($sharedAudienceKey, $memberAudienceKeys, true)) {
                    $notSearchableAgentSpaceIds[$agentSpaceId] = $agentSpaceId;
                }
            }
        }
        sort($notSearchableAgentSpaceIds);
        return array_values($notSearchableAgentSpaceIds);
    }

    /**
     * The audience key of every shared anchor among `$agentSpaceIds`, by space id; read past the rights, none while the
     * table is missing.
     *
     * @param int[] $agentSpaceIds
     * @return array<int, string>
     */
    public function findSharedAudienceKeysOfAgentSpaceIdsAmong(array $agentSpaceIds): array
    {
        $normalizedAgentSpaceIds = [];
        foreach ($agentSpaceIds as $agentSpaceId) {
            if ((int)$agentSpaceId > 0) {
                $normalizedAgentSpaceIds[(int)$agentSpaceId] = (int)$agentSpaceId;
            }
        }
        if ($normalizedAgentSpaceIds === [] || !$this->isAnchorTableAvailable()) {
            return [];
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $queryBuilder->select("{$alias}.agentSpaceId, {$alias}.sharedAudienceKey")
            ->andWhere("{$alias}.kind = :sharedAmongKind")
            ->andWhere("{$alias}.agentSpaceId IN (:sharedAmongAgentSpaceIds)")
            ->setParameter('sharedAmongKind', AgentSpaceAnchor::KIND_SHARED)
            ->setParameter('sharedAmongAgentSpaceIds', array_values($normalizedAgentSpaceIds));
        $sharedAudienceKeysByAgentSpaceId = [];
        foreach ($queryBuilder->getQuery()->getScalarResult() as $row) {
            $sharedAudienceKeysByAgentSpaceId[(int)$row['agentSpaceId']] = (string)($row['sharedAudienceKey'] ?? '');
        }
        return $sharedAudienceKeysByAgentSpaceId;
    }

    /** The personal space of `$account`; null when it has none yet or personal spaces cannot be used */
    public function findPersonalAgentSpaceOfAccount(Account $account, bool $useEntityRegistryCache = true): ?AgentSpace
    {
        if (!isset($account->id) || !$this->isKindUsable(AgentSpaceAnchor::KIND_PERSONAL)) {
            return null;
        }
        $agentSpaceAnchor = $this->findAnchorByColumn('personalAccountId', (int)$account->id, $useEntityRegistryCache);
        return $agentSpaceAnchor?->isPersonal() ? $this->findAgentSpaceOfAnchor($agentSpaceAnchor) : null;
    }

    /** The shared space of the audience `$sharedAudienceKey`; null when it does not exist yet or cannot be used */
    public function findSharedAgentSpace(string $sharedAudienceKey, bool $useEntityRegistryCache = true): ?AgentSpace
    {
        if (!$this->isKindUsable(AgentSpaceAnchor::KIND_SHARED)) {
            return null;
        }
        $agentSpaceAnchor = $this->findAnchorByColumn('sharedAudienceKey', $sharedAudienceKey, $useEntityRegistryCache);
        return $agentSpaceAnchor?->isShared() ? $this->findAgentSpaceOfAnchor($agentSpaceAnchor) : null;
    }

    // ── Find or create ──────────────────────────────────────────────────────────────────────────────────────────

    /**
     * The personal space of `$account`, created on its first use (two first uses at once leave one space: the unique
     * key decides, the loser's space is rolled back and the winner's is read).
     *
     * @throws ForbiddenException `feature_not_available`, or the account has no personal space
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findOrCreatePersonalAgentSpace(Account $account): AgentSpace
    {
        $this->requireKindUsable(AgentSpaceAnchor::KIND_PERSONAL);
        if (!$this->isAllowedToUsePersonalSpaceOrDenied($account)) {
            throw new ForbiddenException(static::NO_PERSONAL_SPACE_FOR_THE_ACCOUNT_MESSAGE);
        }
        $personalAgentSpace = $this->findPersonalAgentSpaceOfAccount($account);
        if ($personalAgentSpace !== null) {
            return $personalAgentSpace;
        }
        $agentSpaceAnchor = AgentSpaceAnchor::ofPersonalAccountId((int)$account->id);
        $agentSpace = $this->findExistingAgentSpaceToAdoptAsPersonal($account) ?? $this->buildNewPersonalAgentSpace($account);
        if ($this->storeAnchoredAgentSpace($agentSpaceAnchor, $agentSpace)) {
            return $agentSpace;
        }
        return $this->findPersonalAgentSpaceOfAccount($account, false)
            ?? throw new InternalErrorException('The personal space of account ' . $account->id . ' collided on its unique key, and no stored one can be read.');
    }

    /**
     * The shared space of the audience `$sharedAudienceKey`, created on its first use (the race as for a personal space).
     *
     * @throws ForbiddenException `feature_not_available`
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findOrCreateSharedAgentSpace(string $sharedAudienceKey): AgentSpace
    {
        $this->requireKindUsable(AgentSpaceAnchor::KIND_SHARED);
        $sharedAgentSpace = $this->findSharedAgentSpace($sharedAudienceKey);
        if ($sharedAgentSpace !== null) {
            return $sharedAgentSpace;
        }
        $agentSpaceAnchor = AgentSpaceAnchor::ofSharedAudienceKey($sharedAudienceKey);
        $agentSpace = $this->findExistingAgentSpaceToAdoptAsShared($sharedAudienceKey) ?? $this->buildNewSharedAgentSpace($sharedAudienceKey);
        $isStored = $this->storeAnchoredAgentSpace($agentSpaceAnchor, $agentSpace);
        static::$sharedAgentSpaceIdsByScope = [];
        static::$sharedAgentSpaceIdOfAudienceKeyByScope = [];
        if ($isStored) {
            return $agentSpace;
        }
        return $this->findSharedAgentSpace($sharedAudienceKey, false)
            ?? throw new InternalErrorException('The shared space "' . $sharedAudienceKey . '" collided on its unique key, and no stored one can be read.');
    }

    /**
     * The space `$account` uses for `$agentSpaceKey`, created on its first use. The key is checked on its own, never
     * against a list the client was shown: a shared key must be one of the account's audience keys
     * ({@see self::findSharedAudienceKeysOfAccount()}; the configured key of a non-member answers "not a member", any
     * other key "unknown"); `personal` is always the calling account's own space.
     *
     * @throws ForbiddenException `feature_not_available` (kind off, table missing, record kind), not a member, no personal space, unknown key
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findOrCreateAgentSpaceOfKey(Account $account, AgentSpaceKey $agentSpaceKey): AgentSpace
    {
        $this->requireKindUsable($agentSpaceKey->kind);
        if ($agentSpaceKey->kind === AgentSpaceAnchor::KIND_PERSONAL) {
            return $this->findOrCreatePersonalAgentSpace($account);
        }
        if (!$this->isMemberOfSharedAudienceOrDenied($account, (string)$agentSpaceKey->sharedAudienceKey)) {
            throw new ForbiddenException(
                $agentSpaceKey->sharedAudienceKey === $this->getSharedAudienceKey() ? static::NOT_A_MEMBER_OF_THE_SHARED_AUDIENCE_MESSAGE : static::UNKNOWN_AGENT_SPACE_KEY_MESSAGE
            );
        }
        return $this->findOrCreateSharedAgentSpace((string)$agentSpaceKey->sharedAudienceKey);
    }

    /**
     * The space a NEW conversation of `$account` works in. `$requestedAgentSpaceKey` given: that space or a refusal —
     * never account level instead (a kind switched off or a missing table answers `feature_not_available`). None given:
     * the default ({@see self::findDefaultAgentSpaceKeyOfAccount()}); null (account level, as before) when no kind can
     * be used or the account has no default.
     *
     * @throws ForbiddenException
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAgentSpaceOfStartRequest(Account $account, ?AgentSpaceKey $requestedAgentSpaceKey): ?AgentSpace
    {
        if ($requestedAgentSpaceKey !== null) {
            return $this->findOrCreateAgentSpaceOfKey($account, $requestedAgentSpaceKey);
        }
        if (!$this->areAnchorsUsable()) {
            return null;
        }
        $defaultAgentSpaceKey = $this->findDefaultAgentSpaceKeyOfAccount($account);
        if ($defaultAgentSpaceKey === null || !$this->isKindUsable($defaultAgentSpaceKey->kind)) {
            return null;
        }
        return $this->findOrCreateAgentSpaceOfKey($account, $defaultAgentSpaceKey);
    }

    // ── Usability: the checks of every work path ────────────────────────────────────────────────────────────────

    /**
     * Whether `$account` may use the anchored space `$agentSpace`: true / false for an anchored space, null for a space
     * without an anchor (or while the table is missing) — its own rules decide then. Asked fresh, never cached.
     */
    public function isAnchoredAgentSpaceUsableByAccount(AgentSpace|int $agentSpace, Account $account): ?bool
    {
        $agentSpaceId = $agentSpace instanceof AgentSpace ? (isset($agentSpace->id) ? (int)$agentSpace->id : 0) : $agentSpace;
        $agentSpaceAnchor = $agentSpaceId > 0 ? $this->findAnchorOfAgentSpaceId($agentSpaceId) : null;
        if ($agentSpaceAnchor === null) {
            return null;
        }
        return $this->isAnchorUsableByAccount($agentSpaceAnchor, $account);
    }

    /** Whether `$account` may use the space of `$agentSpaceAnchor` (see the class comment) */
    public function isAnchorUsableByAccount(AgentSpaceAnchor $agentSpaceAnchor, Account $account): bool
    {
        $kind = $agentSpaceAnchor->findKind();
        if ($kind === null || !isset($account->id) || !$this->getConfiguration()->isKindEnabled($kind)) {
            return false;
        }
        if ($kind === AgentSpaceAnchor::KIND_PERSONAL) {
            return (int)$agentSpaceAnchor->personalAccountId === (int)$account->id && $this->isAllowedToUsePersonalSpaceOrDenied($account);
        }
        if ($kind === AgentSpaceAnchor::KIND_SHARED) {
            // the account's keys, asked fresh at every use: a shared space of another audience (another customer's team
            // space) is never usable
            return ($agentSpaceAnchor->sharedAudienceKey ?? '') !== ''
                && $this->isMemberOfSharedAudienceOrDenied($account, (string)$agentSpaceAnchor->sharedAudienceKey);
        }
        return false;
    }

    /**
     * Why no work may run in the space `$agentSpaceId` for its owner `$ownerAccount` NOW (a turn, a tool body, a
     * schedule firing, a background delivery); null = it may. An anchored space is judged by its anchor; a space
     * without one only while a kind is switched on and the table is missing — then by its own rules, which refuse a
     * shared space. An anchored space without a known owner is refused.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findReasonAgainstWorkInAgentSpace(int $agentSpaceId, ?Account $ownerAccount): ?string
    {
        $agentSpaceAnchor = $this->findAnchorOfAgentSpaceId($agentSpaceId);
        if ($agentSpaceAnchor !== null) {
            return $ownerAccount !== null && $this->isAnchorUsableByAccount($agentSpaceAnchor, $ownerAccount) ? null : static::SPACE_NO_LONGER_USABLE_MESSAGE;
        }
        if (!$this->isAnyKindEnabled() || $this->isAnchorTableAvailable()) {
            return null;
        }
        // switched on, table missing: an anchored space cannot be recognised — the space's own rules decide
        $agentSpace = $this->findAgentSpacePastRights($agentSpaceId);
        if ($agentSpace === null || $ownerAccount === null) {
            return static::SPACE_NO_LONGER_USABLE_MESSAGE;
        }
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        try {
            $agentSpacesService->requireAgentSpaceUsableByAccount($agentSpace, $ownerAccount);
        } catch (ForbiddenException) {
            return static::SPACE_NO_LONGER_USABLE_MESSAGE;
        }
        return null;
    }

    /**
     * {@see self::findReasonAgainstWorkInAgentSpace()} for the next turn of `$aIConversation`: its STORED space and its
     * owner, read fresh (a move or a revocation since the conversation was loaded counts). Null at account level.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findReasonAgainstWorkInConversation(AIConversation $aIConversation): ?string
    {
        if (!$this->isAnchoringInUse()) {
            return null;
        }
        if (!isset($aIConversation->id)) {
            $agentSpaceId = $aIConversation->agentSpaceId ?? null;
        } else {
            /** @var AIConversationsService $aIConversationsService */
            $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
            $agentSpaceId = $aIConversationsService->findAgentSpaceIdOfConversationId((int)$aIConversation->id);
        }
        if ($agentSpaceId === null) {
            return null;
        }
        $ownerAccountId = $aIConversation->accountId ?? null;
        return $this->findReasonAgainstWorkInAgentSpace((int)$agentSpaceId, $ownerAccountId !== null ? $this->findAccountPastRights((int)$ownerAccountId) : null);
    }

    /**
     * Why the body of a tool call may not run NOW (every path through the executor: the turn, a parallel child, a
     * background job's worker, an evaluation, a stored step): the call's space must still be the conversation's stored
     * space (else it was moved after the call was admitted), and its owner — the conversation's owner, never the
     * executing administrator; the authenticated account only for a call without a conversation — must still be
     * allowed to work there. Null = it may run; a call without a space runs.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findReasonAgainstToolCall(AgentToolCallProvenance $agentToolCallProvenance): ?string
    {
        if (!$this->isAnchoringInUse()) {
            return null;
        }
        $agentSpaceId = $agentToolCallProvenance->agentSpaceId ?? (isset($agentToolCallProvenance->agentSpace->id) ? (int)$agentToolCallProvenance->agentSpace->id : null);
        $conversationId = $agentToolCallProvenance->conversationId ?? (isset($agentToolCallProvenance->conversation->id) ? (int)$agentToolCallProvenance->conversation->id : null);
        $ownerAccountId = $agentToolCallProvenance->conversationOwnerAccountId ?? ($agentToolCallProvenance->conversation->accountId ?? null);
        if ($conversationId !== null) {
            /** @var AIConversationsService $aIConversationsService */
            $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
            $storedAgentSpaceId = $aIConversationsService->findAgentSpaceIdOfConversationId((int)$conversationId);
            // moved after the call was admitted: only anchored spaces move ({@see AgentSpaceMovesService})
            if ($agentSpaceId !== null && $storedAgentSpaceId !== null && (int)$storedAgentSpaceId !== (int)$agentSpaceId
                && ($this->findAnchorOfAgentSpaceId((int)$storedAgentSpaceId) !== null || $this->findAnchorOfAgentSpaceId((int)$agentSpaceId) !== null)) {
                return static::SPACE_CHANGED_MESSAGE;
            }
            $agentSpaceId ??= $storedAgentSpaceId;
            $ownerAccountId ??= $aIConversationsService->findAccountIdOfConversationId((int)$conversationId);
        }
        if ($agentSpaceId === null) {
            return null;
        }
        if ($ownerAccountId === null && $conversationId === null) {
            $ownerAccountId = AuthService::instance()->getAccount()?->id;
        }
        return $this->findReasonAgainstWorkInAgentSpace((int)$agentSpaceId, $ownerAccountId !== null ? $this->findAccountPastRights((int)$ownerAccountId) : null);
    }

    // ── Reading, naming and listing ─────────────────────────────────────────────────────────────────────────────

    /**
     * Whether others than its owner read the conversations of the space `$agentSpaceId`: false for a personal space,
     * true for a shared space and for every anchor this release does not know (the data-flow rules then keep private
     * content out); null for a space without an anchor (its application's rules decide).
     */
    public function isAnchoredAgentSpaceReadByOthers(int $agentSpaceId): ?bool
    {
        $agentSpaceAnchor = $this->findAnchorOfAgentSpaceId($agentSpaceId);
        if ($agentSpaceAnchor === null) {
            return null;
        }
        return !$agentSpaceAnchor->isPersonal();
    }

    /**
     * Whether `$accountId` belongs to the anchored space `$agentSpaceId` (the owner of a personal space, a member of the
     * audience of a shared one); null for a space without an anchor.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function isAccountIdMemberOfAnchoredAgentSpace(int $accountId, int $agentSpaceId): ?bool
    {
        $agentSpaceAnchor = $this->findAnchorOfAgentSpaceId($agentSpaceId);
        if ($agentSpaceAnchor === null) {
            return null;
        }
        $account = $this->findAccountPastRights($accountId);
        return $account !== null && $this->isAnchorUsableByAccount($agentSpaceAnchor, $account);
    }

    /** The description of the anchored space `$agentSpaceId` (key, kind, label, icon, group); null without an anchor */
    public function findAgentSpaceChoiceOfAgentSpaceId(int $agentSpaceId): ?AgentSpaceChoice
    {
        if (!$this->isAnyKindEnabled()) {
            return null;
        }
        $agentSpaceAnchor = $this->findAnchorOfAgentSpaceId($agentSpaceId);
        return $agentSpaceAnchor !== null ? $this->buildAgentSpaceChoiceOfAnchor($agentSpaceAnchor) : null;
    }

    /** The configured name of the anchored space `$agentSpaceId`; null without an anchor */
    public function findAnchoredAgentSpaceName(int $agentSpaceId): ?string
    {
        return $this->findAgentSpaceChoiceOfAgentSpaceId($agentSpaceId)?->label;
    }

    /**
     * One page of the spaces `$account` may choose, in the order Shared, Personal (then, in a later release, the record
     * kinds): `$search` matches the label (case-insensitive), `$skip` / `$top` cut the matches (top at most
     * {@see self::MAX_CHOICES_PER_PAGE}). The list never creates a space: a space not used yet has no id.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAgentSpaceChoicesPageOfAccount(Account $account, ?string $search = null, int $top = 50, int $skip = 0): AgentSpaceChoicesPage
    {
        $agentSpaceChoicesPage = new AgentSpaceChoicesPage();
        if (!$this->areAnchorsUsable()) {
            return $agentSpaceChoicesPage;
        }
        $agentSpaceChoicesPage->isAvailable = true;
        $defaultAgentSpaceKey = $this->findDefaultAgentSpaceKeyOfAccount($account)?->toString();
        $matchingChoices = [];
        foreach ($this->buildAgentSpaceChoicesOfAccount($account)->getElements() as $agentSpaceChoice) {
            $agentSpaceChoice->isDefault = $agentSpaceChoice->agentSpaceKey === $defaultAgentSpaceKey;
            if ($agentSpaceChoice->isDefault) {
                $agentSpaceChoicesPage->defaultAgentSpaceKey = $defaultAgentSpaceKey;
            }
            $searchText = trim((string)$search);
            if ($searchText === '' || mb_stripos($agentSpaceChoice->label, $searchText) !== false || mb_stripos($agentSpaceChoice->groupLabel, $searchText) !== false) {
                $matchingChoices[] = $agentSpaceChoice;
            }
        }
        $agentSpaceChoicesPage->totalCount = count($matchingChoices);
        foreach (array_slice($matchingChoices, max(0, $skip), max(0, min($top, static::MAX_CHOICES_PER_PAGE))) as $agentSpaceChoice) {
            $agentSpaceChoicesPage->agentSpaceChoices->add($agentSpaceChoice);
        }
        return $agentSpaceChoicesPage;
    }

    /**
     * Every anchor, past the rights (the listing command); none while the table is missing.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAllAgentSpaceAnchors(): AgentSpaceAnchors
    {
        if (!$this->isAnchorTableAvailable()) {
            return AgentSpaceAnchors::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $queryBuilder->orderBy("{$alias}.id", 'ASC');
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpaceAnchors = $repoClass->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpaceAnchors instanceof AgentSpaceAnchors ? $agentSpaceAnchors : AgentSpaceAnchors::newInstance();
    }

    /**
     * The choices of `$account` before search and paging: one shared space per audience key of the account (in the
     * hook's order, each named by {@see self::describeSharedAgentSpaceOfAccount()}), the personal space for an account
     * that has one.
     */
    protected function buildAgentSpaceChoicesOfAccount(Account $account): AgentSpaceChoices
    {
        $agentSpaceChoices = new AgentSpaceChoices();
        $agentSpaceAnchorsConfiguration = $this->getConfiguration();
        $sharedAudienceKeys = $this->findSharedAudienceKeysOfMember($account);
        $sharedAgentSpaceIdsByAudienceKey = $sharedAudienceKeys !== [] ? $this->findSharedAgentSpaceIdsOfAudienceKeys($sharedAudienceKeys) : [];
        foreach ($sharedAudienceKeys as $sharedAudienceKey) {
            $sharedAgentSpaceChoice = $this->buildAgentSpaceChoiceOfAnchorForAccount(AgentSpaceAnchor::ofSharedAudienceKey($sharedAudienceKey), $account);
            $sharedAgentSpaceChoice->agentSpaceId = $sharedAgentSpaceIdsByAudienceKey[$sharedAudienceKey] ?? null;
            $agentSpaceChoices->add($sharedAgentSpaceChoice);
        }
        if ($agentSpaceAnchorsConfiguration->isPersonalEnabled() && $this->isAllowedToUsePersonalSpaceOrDenied($account)) {
            $personalAgentSpaceChoice = $this->buildAgentSpaceChoiceOfAnchorForAccount(AgentSpaceAnchor::ofPersonalAccountId((int)$account->id), $account);
            $personalAgentSpaceChoice->agentSpaceId = $this->findAnchorByColumn('personalAccountId', (int)$account->id, true)?->agentSpaceId;
            $agentSpaceChoices->add($personalAgentSpaceChoice);
        }
        return $agentSpaceChoices;
    }

    /**
     * The choice of an anchor for the authenticated account ({@see self::buildAgentSpaceChoiceOfAnchorForAccount()};
     * without one: the configured label and icon of its kind)
     */
    protected function buildAgentSpaceChoiceOfAnchor(AgentSpaceAnchor $agentSpaceAnchor): AgentSpaceChoice
    {
        $authAccount = AuthService::instance()->getAccount();
        return $this->buildAgentSpaceChoiceOfAnchorForAccount($agentSpaceAnchor, $authAccount instanceof Account ? $authAccount : null);
    }

    /**
     * The choice of an anchor as `$account` reads it: a shared space by {@see self::describeSharedAgentSpaceOfAccount()}
     * (the configured name and icon without an account), a personal space by its configured name and icon; an unknown
     * kind keeps a neutral label
     */
    protected function buildAgentSpaceChoiceOfAnchorForAccount(AgentSpaceAnchor $agentSpaceAnchor, ?Account $account): AgentSpaceChoice
    {
        $agentSpaceAnchorsConfiguration = $this->getConfiguration();
        $agentSpaceChoice = new AgentSpaceChoice();
        $agentSpaceChoice->agentSpaceId = isset($agentSpaceAnchor->agentSpaceId) ? (int)$agentSpaceAnchor->agentSpaceId : null;
        $agentSpaceChoice->agentSpaceKey = $agentSpaceAnchor->findAgentSpaceKey()?->toString() ?? '';
        $agentSpaceChoice->kind = (string)($agentSpaceAnchor->kind ?? AgentSpaceAnchor::KIND_RECORD);
        $agentSpaceChoice->isReadByOthers = !$agentSpaceAnchor->isPersonal();
        if ($agentSpaceAnchor->isShared()) {
            $agentSpaceDescription = $this->describeSharedAgentSpaceOfAccountOrDefault($account, (string)($agentSpaceAnchor->sharedAudienceKey ?? ''));
            $agentSpaceChoice->label = $agentSpaceDescription->label;
            $agentSpaceChoice->icon = $agentSpaceDescription->icon ?? $agentSpaceAnchorsConfiguration->getSharedSpaceIcon();
            $agentSpaceChoice->groupKey = static::GROUP_KEY_SHARED;
            $agentSpaceChoice->groupLabel = $agentSpaceDescription->groupLabel ?? $agentSpaceAnchorsConfiguration->getSharedSpaceName();
        } elseif ($agentSpaceAnchor->isPersonal()) {
            $agentSpaceChoice->label = $agentSpaceAnchorsConfiguration->getPersonalSpaceName();
            $agentSpaceChoice->icon = $agentSpaceAnchorsConfiguration->getPersonalSpaceIcon();
            $agentSpaceChoice->groupKey = static::GROUP_KEY_PERSONAL;
            $agentSpaceChoice->groupLabel = $agentSpaceAnchorsConfiguration->getPersonalSpaceName();
        } else {
            $agentSpaceChoice->label = 'Space #' . ($agentSpaceAnchor->agentSpaceId ?? '?');
            $agentSpaceChoice->groupKey = strtolower((string)($agentSpaceAnchor->recordKind ?? 'record'));
            $agentSpaceChoice->groupLabel = (string)($agentSpaceAnchor->recordKind ?? 'record');
            $agentSpaceChoice->recordKind = $agentSpaceAnchor->recordKind;
            $agentSpaceChoice->recordId = $agentSpaceAnchor->recordId;
        }
        return $agentSpaceChoice;
    }

    // ── Storage ─────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Stores the space (when new) and its anchor in one transaction, with the rights lifted (the caller checked the
     * account). False = the anchor's unique key already exists (another first use won): everything is rolled back.
     *
     * @throws Throwable
     */
    protected function storeAnchoredAgentSpace(AgentSpaceAnchor $agentSpaceAnchor, AgentSpace $agentSpace): bool
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $connection->beginTransaction();
            try {
                if (!isset($agentSpace->id)) {
                    $agentSpace->update();
                }
                $agentSpaceAnchor->agentSpaceId = AgentSpace::getIdOfStoredAgentSpace($agentSpace);
                $agentSpaceAnchor->insert(0);
                $connection->commit();
                return true;
            } catch (UniqueConstraintViolationException) {
                $connection->rollBack();
                return false;
            } catch (Throwable $throwable) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
                throw $throwable;
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** One anchor by a unique column, past the rights */
    protected function findAnchorByColumn(string $columnName, int|string $value, bool $useEntityRegistryCache): ?AgentSpaceAnchor
    {
        $repoClass = $this->getEntityRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $queryBuilder->andWhere("{$alias}.{$columnName} = :agentSpaceAnchorColumnValue")
            ->setParameter('agentSpaceAnchorColumnValue', $value);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpaceAnchor = $repoClass->find($queryBuilder, $useEntityRegistryCache);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpaceAnchor instanceof AgentSpaceAnchor ? $agentSpaceAnchor : null;
    }

    /**
     * The space id of every shared anchor by audience key, kept for {@see self::ANCHOR_CACHE_SECONDS} per scope (a new
     * shared space empties it). Reads EVERY shared anchor: the package's own paths use the keyed
     * {@see self::findSharedAgentSpaceIdsOfAudienceKeys()} instead (thousands of team spaces); kept for a host's code.
     *
     * @return array<string, int>
     */
    protected function findSharedAgentSpaceIdsByAudienceKey(): array
    {
        $scopeCacheKey = static::findScopeCacheKey();
        $cachedSharedAgentSpaceIds = static::$sharedAgentSpaceIdsByScope[$scopeCacheKey] ?? null;
        if ($cachedSharedAgentSpaceIds !== null && time() - $cachedSharedAgentSpaceIds[0] < static::ANCHOR_CACHE_SECONDS) {
            return $cachedSharedAgentSpaceIds[1];
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $queryBuilder->select("{$alias}.agentSpaceId, {$alias}.sharedAudienceKey")
            ->andWhere("{$alias}.kind = :agentSpaceAnchorSharedKind")
            ->setParameter('agentSpaceAnchorSharedKind', AgentSpaceAnchor::KIND_SHARED);
        $sharedAgentSpaceIdsByAudienceKey = [];
        foreach ($queryBuilder->getQuery()->getScalarResult() as $row) {
            if (($row['sharedAudienceKey'] ?? null) !== null) {
                $sharedAgentSpaceIdsByAudienceKey[(string)$row['sharedAudienceKey']] = (int)$row['agentSpaceId'];
            }
        }
        static::$sharedAgentSpaceIdsByScope[$scopeCacheKey] = [time(), $sharedAgentSpaceIdsByAudienceKey];
        return $sharedAgentSpaceIdsByAudienceKey;
    }

    protected function findAgentSpaceOfAnchor(AgentSpaceAnchor $agentSpaceAnchor): ?AgentSpace
    {
        return $this->findAgentSpacePastRights((int)$agentSpaceAnchor->agentSpaceId);
    }

    protected function findAgentSpacePastRights(int $agentSpaceId): ?AgentSpace
    {
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $agentSpacesService->find($agentSpaceId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpace instanceof AgentSpace ? $agentSpace : null;
    }

    protected function findAccountPastRights(int $accountId): ?Account
    {
        $authAccount = AuthService::instance()->getAccount();
        if ($authAccount instanceof Account && isset($authAccount->id) && (int)$authAccount->id === $accountId) {
            return $authAccount;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $account = Account::getService()->find($accountId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $account instanceof Account ? $account : null;
    }

    /** The key of the caches of the active database scope */
    protected static function findScopeCacheKey(): string
    {
        return EntityManagerFactory::getActiveScopeKey() ?? '(no scope)';
    }

    protected function logWarning(Throwable $throwable): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($throwable, LogLevel::WARNING);
        } catch (Throwable) {
            // the warning never stops the request it was raised in
        }
    }
}
