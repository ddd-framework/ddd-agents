<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnection;
use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * ONE external account connected to the agent, whatever it can do: a Google consent that grants mail and calendar is
 * one row with two capabilities ({@see AgentConnectionPermission}). Never one row per capability: a refresh token
 * would be stored several times.
 *
 * Two modes ({@see $ownership}):
 * - ACCOUNT_GRANTED (mode 1): an account connected its own mailbox, calendar, contacts or drive; the agent works in it
 *   for that account, in its conversations only, or in those of the space it shares the connection with.
 * - AGENT_OWNED (mode 2): a system connection owned by the host or a space: the agent's own identity (a Slack bot,
 *   its own mailbox) and shared team mailboxes, installed by an account with the system right; never a person's
 *   row. It reaches a space only through a release an account with the system right sets ({@see AgentConnectionRelease}); until then it
 *   is unassigned and used by nobody.
 *
 * A row is bound to the stage that created it ({@see $environment}): a production row copied into a dev database is
 * inert there (no read, no send), and its credentials are encrypted with another stage's key.
 *
 * @property AgentConnections $parent
 * @method AgentConnections getParent()
 * @method static AgentConnectionsService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['accountId'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentSpaceId', 'displayName'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['provider', 'externalAccountId'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnection::class)]
class AgentConnection extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string Mode 1: an account connected its own external account */
    public const string OWNERSHIP_ACCOUNT_GRANTED = 'ACCOUNT_GRANTED';

    /** @var string Mode 2: the agent's own identity (system connection) */
    public const string OWNERSHIP_AGENT_OWNED = 'AGENT_OWNED';

    public const string PROVIDER_GOOGLE = 'GOOGLE';
    public const string PROVIDER_IMAP = 'IMAP';
    public const string PROVIDER_SLACK = 'SLACK';
    public const string PROVIDER_FAKE = 'FAKE';

    /** @var string The consent screen was opened and has not come back yet */
    public const string STATUS_IN_PROGRESS = 'IN_PROGRESS';

    public const string STATUS_CONNECTED = 'CONNECTED';

    /**
     * @var string The grant ran out without a usable refresh (no refresh token stored): the account must connect again.
     * Before 0.25.0 also a refused refresh; such rows read as before.
     */
    public const string STATUS_EXPIRED = 'EXPIRED';

    /**
     * @var string The provider refused the refresh of the grant (OAuth `invalid_grant`, a token Slack calls revoked):
     * the access was taken back at the provider (revoked there, password changed, consent removed). Distinct from
     * {@see STATUS_EXPIRED} and from {@see STATUS_REVOKED} (a disconnect here: credentials deleted, the row ended): the
     * credentials stay, the row is listed, and the account connects again (a reconsent or a new connect continues the
     * row). A transient failure of the refresh (network, 5xx) never sets it. Since 0.25.0.
     */
    public const string STATUS_GRANT_REVOKED = 'GRANT_REVOKED';

    /** @var string Paused by its owner, or by itself after repeated provider errors */
    public const string STATUS_PAUSED = 'PAUSED';

    /** @var string Disconnected: the grant was revoked and the credentials deleted; the audit stays */
    public const string STATUS_REVOKED = 'REVOKED';

    public const string STATUS_ERROR = 'ERROR';

    public const array STATUSES = [
        self::STATUS_IN_PROGRESS, self::STATUS_CONNECTED, self::STATUS_EXPIRED, self::STATUS_PAUSED,
        self::STATUS_REVOKED, self::STATUS_ERROR, self::STATUS_GRANT_REVOKED,
    ];

    /** @var string[] the statuses whose account must connect again before anything is read or sent (reconnect offered) */
    public const array RECONNECT_NEEDED_STATUSES = [self::STATUS_EXPIRED, self::STATUS_GRANT_REVOKED];

    /** @var string the provider refused the renewal of the grant (status GRANT_REVOKED) */
    public const string LAST_ERROR_KIND_GRANT_REVOKED = 'GRANT_REVOKED';

    /** @var string the access ended (status EXPIRED) */
    public const string LAST_ERROR_KIND_EXPIRED = 'EXPIRED';

    /** @var string the row was merged into another connection of the same account on a reconnect */
    public const string LAST_ERROR_KIND_MERGED = 'MERGED';

    /** @var string the provider refused the sign-in or token of the connection */
    public const string LAST_ERROR_KIND_AUTHORIZATION = 'AUTHORIZATION';

    /** @var string the app at the provider lacks a permission (scope) */
    public const string LAST_ERROR_KIND_MISSING_SCOPE = 'MISSING_SCOPE';

    /** @var string the provider asked to wait */
    public const string LAST_ERROR_KIND_RATE_LIMITED = 'RATE_LIMITED';

    /** @var string the provider did not find an item (a message, a file, a channel) */
    public const string LAST_ERROR_KIND_ITEM_NOT_FOUND = 'ITEM_NOT_FOUND';

    /** @var string any other failed provider call */
    public const string LAST_ERROR_KIND_PROVIDER_ERROR = 'PROVIDER_ERROR';

    /** @var string a system connection's secret (an environment variable) is not set in this stage; shown, never stored */
    public const string LAST_ERROR_KIND_SYSTEM_SECRET_MISSING = 'SYSTEM_SECRET_MISSING';

    /** @var string A personal account of its owner: the agent uses it for that person; spaces get nothing unless the owner releases it */
    public const string PURPOSE_PERSONAL = 'PERSONAL';

    /** @var string An account set up for the agent itself: the agent works with it, also for others in a space */
    public const string PURPOSE_AGENT = 'AGENT';

    /** @var string The account of a space or team (a shared mailbox, a bot of the team): its members work with it through the agent */
    public const string PURPOSE_TEAM = 'TEAM';

    public const array PURPOSES = [self::PURPOSE_PERSONAL, self::PURPOSE_AGENT, self::PURPOSE_TEAM];

    /**
     * @var string The marker of a new connection whose person has not chosen the purpose yet: it is not used until they
     * do. Only a connection created since the permissions release carries it; a stored null is a row of before.
     */
    public const string PURPOSE_PENDING = 'PENDING';

    /** @var string[] What the purpose column may hold: a purpose or the pending marker */
    public const array PURPOSE_COLUMN_VALUES = [...self::PURPOSES, self::PURPOSE_PENDING];

    /** @var string The connection's owner approves a step another person asked for */
    public const string APPROVER_OWNER = 'OWNER';

    /** @var string The person who asks the agent approves their own request */
    public const string APPROVER_ASKER = 'ASKER';

    public const array APPROVER_RULES = [self::APPROVER_OWNER, self::APPROVER_ASKER];

    /** @var string mode 1 or mode 2 */
    #[Length(max: 20)]
    #[Choice(choices: [self::OWNERSHIP_ACCOUNT_GRANTED, self::OWNERSHIP_AGENT_OWNED])]
    public string $ownership = self::OWNERSHIP_ACCOUNT_GRANTED;

    /** @var string|null The provider (a key of `AI.agentConnections.adapters.classes`) */
    #[Length(max: 20)]
    public ?string $provider = null;

    /** @var string|null The provider's id of the external account (Google `sub`, Slack team id, mailbox address) */
    #[Length(max: 255)]
    public ?string $externalAccountId = null;

    /**
     * @var string|null The free name its owner gives the connection, unique per agent space ("Team mailbox", "My calendar"); the agent sees
     * and names connections by it. An account or space may hold any number of connections of every provider and
     * both modes: no "one per provider" anywhere, every tool takes a connection reference (id or name).
     */
    #[Length(max: 100)]
    public ?string $displayName = null;

    /**
     * @var AgentConnectionScopeBoundaries|null Boundaries of the scope inside the external account, as a person set
     * them (allowed folders of a drive, labels of a mailbox, calendars). Empty = the whole granted account.
     */
    public ?AgentConnectionScopeBoundaries $scopeBoundaries;

    /** @var string|null The external identity a person recognises: the mailbox address, the workspace name */
    #[Length(max: 255)]
    public ?string $externalAddress = null;

    /** @var int|null Mode 1: the account that owns the connection; mode 2: null */
    public ?int $accountId = null;

    /**
     * @var int|null Mode 2: the owning space, null = the host. Mode 1: unused. Who else may use a connection is never
     * this column: it is the release list ({@see AgentConnectionRelease}), the one mechanism for every capability.
     */
    public ?int $agentSpaceId = null;

    /** @var int|null Who completed the connect (audit only; never an owner of a system connection) */
    public ?int $connectedByAccountId = null;

    #[Length(max: 20)]
    #[Choice(choices: self::STATUSES)]
    public string $status = self::STATUS_IN_PROGRESS;

    /** @var string|null The stage that created the row ({@see AgentConnectionsConfiguration::getCurrentStage()}) */
    #[Length(max: 32)]
    public ?string $environment = null;

    /**
     * @var bool Mode 1 chat: the agent may post as the person. Default off: only the
     * account itself switches it on for its own connection.
     */
    public bool $postAsPersonAllowed = false;

    /** @var string|null The scopes the provider granted, separated by spaces */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $grantedScopes = null;

    /** @var int|null Sends per hour; null = the configured default */
    public ?int $sendsPerHourLimit = null;

    /** @var int|null Sends per day; null = the configured default */
    public ?int $sendsPerDayLimit = null;

    /** @var int|null Sends to one recipient per day; null = the configured default */
    public ?int $sendsPerRecipientPerDayLimit = null;

    /** @var int|null Runs started by one inbound sender per hour; null = the configured default */
    public ?int $inboundRunsPerSenderPerHourLimit = null;

    /** @var int Provider errors in a row; the connection pauses itself at the configured number */
    public int $consecutiveErrorCount = 0;

    /** @var string|null The last provider error, shortened, without secrets */
    #[Length(max: 500)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $lastErrorText = null;

    public ?DateTime $lastErrorAt = null;

    public ?DateTime $lastUsedAt = null;

    /**
     * @var string|null What the account is for, chosen by a person, never inferred ({@see PURPOSES}): PERSONAL, AGENT
     * ("for the agent") or TEAM. {@see PURPOSE_PENDING}: a new connection of a personal sign-in (Google, Microsoft,
     * IMAP) stays unused until its person chooses ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::isPurposeChoicePending()}).
     * Null = a row of before: its purpose follows the ownership (AGENT_OWNED: AGENT, else PERSONAL), exactly as before
     * the column existed; the optional data step only stores that and writes the history. It never replaces
     * {@see $ownership}, which says who owns and manages the row. Since 0.47.0 (additive DDL).
     */
    #[Length(max: 16)]
    #[Choice(choices: self::PURPOSE_COLUMN_VALUES)]
    public ?string $purpose = null;

    /** @var DateTime|null When a person confirmed the purpose; null = "not sorted yet" (a row of before, a prefilled one) */
    public ?DateTime $purposeConfirmedAt = null;

    /** @var int|null Who confirmed the purpose */
    public ?int $purposeConfirmedByAccountId = null;

    /**
     * @var string|null Who approves a step another person asked for in a space ({@see APPROVER_RULES}); null = the
     * default of the purpose (PERSONAL: the owner; AGENT and TEAM: the asker)
     */
    #[Length(max: 16)]
    #[Choice(choices: self::APPROVER_RULES)]
    public ?string $approverRule = null;

    /**
     * @var bool|null "On your explicit request": the owner of a PERSONAL connection may have the agent use it for ONE
     * creating or sending step in a conversation others read, where it is not released. Null = the preset's default of
     * the purpose (PERSONAL: on).
     */
    public ?bool $ownerRequestAllowed = null;

    /** @var string|null The purpose whose preset the profile last took (a set purpose, a reset); deviations are shown against it */
    #[Length(max: 16)]
    public ?string $presetPurpose = null;

    /** @var AgentConnectionPermissions|null The level per capability */
    #[LazyLoad(repoType: LazyLoadRepo::DB)]
    public ?AgentConnectionPermissions $permissions;

    /** @var AgentConnectionReleases|null Who else may use it: the spaces it is released to, each with a maximum level */
    #[LazyLoad(repoType: LazyLoadRepo::DB)]
    public ?AgentConnectionReleases $releases;

    /** @var AgentConnectionAddresses|null What is reachable through it (a mailbox, Slack channels) */
    #[LazyLoad(repoType: LazyLoadRepo::DB)]
    public ?AgentConnectionAddresses $addresses;

    /** The approver rule that holds: the stored one, else the default of the purpose (PERSONAL: the owner) */
    public function getEffectiveApproverRule(?string $purpose): string
    {
        if ($this->approverRule !== null && in_array($this->approverRule, self::APPROVER_RULES, true)) {
            return $this->approverRule;
        }
        return $purpose === self::PURPOSE_PERSONAL || $purpose === null ? self::APPROVER_OWNER : self::APPROVER_ASKER;
    }

    public function isAgentOwned(): bool
    {
        return $this->ownership === self::OWNERSHIP_AGENT_OWNED;
    }

    /** Whether the row was created in `$currentStage`: a row of another stage never reads or sends here */
    public function belongsToStage(string $currentStage): bool
    {
        return $this->environment !== null && $this->environment === $currentStage;
    }

    /**
     * Whether the agent may use the connection now: CONNECTED, and for a system connection its secret is readable in
     * this stage ({@see isSystemSecretUnreadable()}).
     */
    public function isUsable(): bool
    {
        return $this->status === self::STATUS_CONNECTED && !$this->isSystemSecretUnreadable();
    }

    /**
     * Whether this is a system connection (AGENT_OWNED) whose secret, an environment variable, has no value in this
     * stage under the adapter's configured name nor under the name stored when it was made. Cheap: an environment
     * lookup; the credentials row is read only when the configured variable is empty. False for any other connection.
     */
    public function isSystemSecretUnreadable(): bool
    {
        if (!$this->isAgentOwned()) {
            return false;
        }
        /** @var AgentConnectionCredentialSetsService $agentConnectionCredentialSetsService */
        $agentConnectionCredentialSetsService = DDDService::instance()->getService(AgentConnectionCredentialSetsService::class);
        return !$agentConnectionCredentialSetsService->isSystemSecretReadable($this);
    }

    /** Whether the account must connect again: the grant expired or the provider refused its refresh */
    public function needsReconnect(): bool
    {
        return in_array($this->status, self::RECONNECT_NEEDED_STATUSES, true);
    }

    /**
     * The kind of the stored last error, for a screen that shows a translated summary instead of the provider's text
     * (`lastErrorText` stays the detail): by the status first (GRANT_REVOKED, EXPIRED), then by the words of the text
     * (the provider's error codes such as Slack's `missing_scope`, `ratelimited`, `message_not_found`). Null without a
     * stored error.
     *
     * @return string|null one of the LAST_ERROR_KIND_* constants
     */
    public function getLastErrorKind(): ?string
    {
        $lastErrorText = trim((string)($this->lastErrorText ?? ''));
        if ($lastErrorText === '') {
            return null;
        }
        if ($this->status === self::STATUS_GRANT_REVOKED) {
            return self::LAST_ERROR_KIND_GRANT_REVOKED;
        }
        if ($this->status === self::STATUS_EXPIRED) {
            return self::LAST_ERROR_KIND_EXPIRED;
        }
        if (str_starts_with($lastErrorText, 'merged into connection')) {
            return self::LAST_ERROR_KIND_MERGED;
        }
        if (preg_match('/missing_scope|insufficient_scope/i', $lastErrorText) === 1) {
            return self::LAST_ERROR_KIND_MISSING_SCOPE;
        }
        if (preg_match('/ratelimit|rate.limit|too many requests|\b429\b/i', $lastErrorText) === 1) {
            return self::LAST_ERROR_KIND_RATE_LIMITED;
        }
        if (preg_match('/invalid_auth|not_authed|token_revoked|token_expired|account_inactive|invalid_grant|unauthori[sz]ed|\b401\b/i', $lastErrorText) === 1) {
            return self::LAST_ERROR_KIND_AUTHORIZATION;
        }
        if (preg_match('/_not_found\b|not found|\b404\b/i', $lastErrorText) === 1) {
            return self::LAST_ERROR_KIND_ITEM_NOT_FOUND;
        }
        return self::LAST_ERROR_KIND_PROVIDER_ERROR;
    }

    /** The label the agent and the screens show: the given name, else the external identity */
    public function getLabel(): string
    {
        return (string)($this->displayName ?: ($this->externalAddress ?: ($this->provider . ' #' . ($this->id ?? '?'))));
    }

    /** @return string[] values of one boundary kind (FOLDER, LABEL, CALENDAR) */
    public function getScopeBoundaryValues(string $kind): array
    {
        return ($this->scopeBoundaries ?? null)?->getValuesOfKind($kind) ?? [];
    }

    /** @return string[] */
    public function getGrantedScopeList(): array
    {
        $grantedScopeList = [];
        foreach (explode(' ', (string)$this->grantedScopes) as $scope) {
            if ($scope !== '') {
                $grantedScopeList[] = $scope;
            }
        }
        return $grantedScopeList;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
