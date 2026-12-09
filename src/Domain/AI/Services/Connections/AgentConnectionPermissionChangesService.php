<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChanges;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Psr\Log\LogLevel;
use Throwable;

/**
 * The permission history of the connections ({@see AgentConnectionPermissionChange}): one typed entry per change of a
 * purpose, a preset, a level, a release, a main connection, the approver rule or the switch "on your explicit
 * request", per change of the application's ceilings and of the access at the provider; one per step the permissions
 * refused, with the limit that stopped it; one per use of a personal connection on its owner's request. Append-only.
 *
 * Before the DDL of the table nothing is written and the reads answer empty
 * ({@see AgentConnectionPermissionsSchemaService::hasPermissionChangesTable()}): the change itself still happens.
 *
 * @method AgentConnectionPermissionChange|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 */
class AgentConnectionPermissionChangesService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnectionPermissionChange::class;

    /** @var int The entries one read returns at most */
    public const int MAXIMUM_ENTRIES_PER_READ = 200;

    /** @var string The value of a capability that is not released to a space (from/to of a RELEASE entry) */
    public const string VALUE_NOT_RELEASED = AgentConnectionPermission::LEVEL_OFF;

    /** @var string The value of a release that follows the connection's level */
    public const string VALUE_FOLLOWS_CONNECTION = 'FOLLOWS_CONNECTION';

    /** @var string The prefix of the place label of an application ceiling entry: the provider it holds for, or ALL */
    public const string APPLICATION_CEILING_PROVIDER_PREFIX = 'provider:';

    /** A stored release ceiling as the history and the screens name it: FOLLOWS_CONNECTION for "as the connection" */
    public static function describeCeilingValue(string $ceiling): string
    {
        return $ceiling === AgentConnectionRelease::CEILING_AS_CONNECTION ? self::VALUE_FOLLOWS_CONNECTION : $ceiling;
    }

    /** Writes an entry; null when the table is missing (before the DDL) */
    public function recordChange(
        ?AgentConnection $agentConnection,
        string $kind,
        ?string $capability,
        ?int $agentSpaceId,
        ?string $fromValue,
        ?string $toValue,
        string $trigger,
        ?int $changedByAccountId,
        ?string $note = null,
        bool $hasEffect = true,
        ?int $revertsChangeId = null
    ): ?AgentConnectionPermissionChange {
        $permissionChange = AgentConnectionPermissionChange::newInstance();
        $permissionChange->agentConnectionId = $agentConnection !== null && isset($agentConnection->id) ? (int)$agentConnection->id : null;
        $permissionChange->kind = $kind;
        $permissionChange->capability = $capability;
        $permissionChange->agentSpaceId = $agentSpaceId;
        $permissionChange->fromValue = $fromValue !== null ? mb_substr($fromValue, 0, 64) : null;
        $permissionChange->toValue = $toValue !== null ? mb_substr($toValue, 0, 64) : null;
        $permissionChange->trigger = $trigger;
        $permissionChange->changedByAccountId = $changedByAccountId;
        $permissionChange->note = $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null;
        $permissionChange->hasEffect = $hasEffect;
        $permissionChange->revertsChangeId = $revertsChangeId;
        return $this->persist($permissionChange);
    }

    /**
     * A step the permissions refused: the limit that stopped it, the level that held there and the level the step
     * needed. Only the refusals a person can act on are written (level, release, "only for me", ceiling, consent).
     */
    public function recordRefusal(AgentConnectionOperation $agentConnectionOperation, string $limitKind, string $effectiveLevel, string $neededLevel, ?string $placeLabel, ?string $note): ?AgentConnectionPermissionChange
    {
        $permissionChange = AgentConnectionPermissionChange::newInstance();
        $permissionChange->agentConnectionId = (int)$agentConnectionOperation->agentConnection->id;
        $permissionChange->kind = AgentConnectionPermissionChange::KIND_REFUSED;
        $permissionChange->capability = $agentConnectionOperation->capability;
        $permissionChange->agentSpaceId = $agentConnectionOperation->getReach()->agentSpaceId;
        $permissionChange->placeLabel = $placeLabel !== null ? mb_substr($placeLabel, 0, 120) : null;
        $permissionChange->toValue = $effectiveLevel;
        $permissionChange->neededValue = $neededLevel;
        $permissionChange->limitKind = $limitKind;
        $permissionChange->trigger = AgentConnectionPermissionChange::TRIGGER_TOOL_CALL;
        $permissionChange->actingAccountId = $agentConnectionOperation->actingAccountId;
        $permissionChange->operation = $agentConnectionOperation->operation;
        $permissionChange->toolName = $agentConnectionOperation->toolName !== '' ? mb_substr($agentConnectionOperation->toolName, 0, 100) : null;
        $permissionChange->aiConversationId = $agentConnectionOperation->getConversationId();
        $permissionChange->note = $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null;
        return $this->persist($permissionChange);
    }

    /** One step on the owner's explicit request, carried out: the target and how it was confirmed (no content) */
    public function recordOwnerRequestUse(AgentConnectionOperation $agentConnectionOperation, string $target, ?string $placeLabel, string $confirmedHow): ?AgentConnectionPermissionChange
    {
        $permissionChange = AgentConnectionPermissionChange::newInstance();
        $permissionChange->agentConnectionId = (int)$agentConnectionOperation->agentConnection->id;
        $permissionChange->kind = AgentConnectionPermissionChange::KIND_ON_REQUEST;
        $permissionChange->capability = $agentConnectionOperation->capability;
        $permissionChange->agentSpaceId = $agentConnectionOperation->getReach()->agentSpaceId;
        $permissionChange->placeLabel = $placeLabel !== null ? mb_substr($placeLabel, 0, 120) : null;
        $permissionChange->trigger = AgentConnectionPermissionChange::TRIGGER_CHAT;
        $permissionChange->changedByAccountId = $agentConnectionOperation->actingAccountId;
        $permissionChange->actingAccountId = $agentConnectionOperation->actingAccountId;
        $permissionChange->operation = $agentConnectionOperation->operation;
        $permissionChange->toolName = $agentConnectionOperation->toolName !== '' ? mb_substr($agentConnectionOperation->toolName, 0, 100) : null;
        $permissionChange->aiConversationId = $agentConnectionOperation->getConversationId();
        $permissionChange->toValue = $confirmedHow;
        $permissionChange->note = mb_substr(trim($target), 0, 500) ?: null;
        return $this->persist($permissionChange);
    }

    /**
     * Writes an APPLICATION_CEILING entry for every ceiling of the configuration (per capability, for all providers and
     * per provider) that differs from the last one written: the history shows the change of a release. Idempotent; the
     * first call writes the ceilings that limit anything (a ceiling of "no limit" is the start state and needs no entry).
     *
     * @return int how many entries were written
     */
    public function recordApplicationCeilingChanges(): int
    {
        if (!$this->hasTable()) {
            return 0;
        }
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $lastValues = $this->findLastApplicationCeilingValues();
        $written = 0;
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            foreach (['ALL', ...$agentConnectionsConfiguration->getEnabledProviders()] as $providerKey) {
                $ceiling = $agentConnectionsConfiguration->getCapabilityLevelCeiling($capability, $providerKey === 'ALL' ? null : $providerKey);
                $placeLabel = static::APPLICATION_CEILING_PROVIDER_PREFIX . $providerKey;
                $lastValue = $lastValues[$capability . '|' . $placeLabel] ?? AgentConnectionPermission::LEVEL_SEND_BY_RULE;
                if ($lastValue === $ceiling) {
                    continue;
                }
                $permissionChange = AgentConnectionPermissionChange::newInstance();
                $permissionChange->kind = AgentConnectionPermissionChange::KIND_APPLICATION_CEILING;
                $permissionChange->capability = $capability;
                $permissionChange->placeLabel = $placeLabel;
                $permissionChange->fromValue = $lastValue;
                $permissionChange->toValue = $ceiling;
                $permissionChange->trigger = AgentConnectionPermissionChange::TRIGGER_CONFIGURATION;
                $this->persist($permissionChange);
                $written++;
            }
        }
        return $written;
    }

    /** @return array<string, string> "<capability>|provider:<key>" => the last ceiling written */
    protected function findLastApplicationCeilingValues(): array
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionPermissionChanges::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.kind = :kind")->setParameter('kind', AgentConnectionPermissionChange::KIND_APPLICATION_CEILING)
                ->orderBy("$alias.id", 'ASC');
            $lastValues = [];
            foreach ($repository->find($queryBuilder, false)?->getElements() ?? [] as $permissionChange) {
                $lastValues[$permissionChange->capability . '|' . $permissionChange->placeLabel] = (string)$permissionChange->toValue;
            }
            return $lastValues;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The entries of the given connections (and, with `$includeApplicationCeilings`, the application's ceilings),
     * newest first, filtered. `$changedByAccountId`: entries the person changed or the agent acted for them;
     * `$since` inclusive, `$until` exclusive.
     *
     * @param int[] $agentConnectionIds the connections the reader may see; an empty list reads only ceilings
     * @param string[] $kinds empty = every kind
     */
    public function findChanges(
        array $agentConnectionIds,
        bool $includeApplicationCeilings,
        array $kinds = [],
        ?string $capability = null,
        ?int $agentSpaceId = null,
        ?int $changedByAccountId = null,
        bool $includeRefused = true,
        ?DateTime $since = null,
        int $limit = 100,
        int $offset = 0,
        ?DateTime $until = null
    ): AgentConnectionPermissionChanges {
        if (!$this->hasTable() || ($agentConnectionIds === [] && !$includeApplicationCeilings)) {
            return AgentConnectionPermissionChanges::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionPermissionChanges::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $reachConditions = [];
            if ($agentConnectionIds !== []) {
                $reachConditions[] = "$alias.agentConnectionId IN (:agentConnectionIds)";
                $queryBuilder->setParameter('agentConnectionIds', array_values(array_unique(array_map('intval', $agentConnectionIds))));
            }
            if ($includeApplicationCeilings) {
                $reachConditions[] = "($alias.agentConnectionId IS NULL AND $alias.kind = :ceilingKind)";
                $queryBuilder->setParameter('ceilingKind', AgentConnectionPermissionChange::KIND_APPLICATION_CEILING);
            }
            $queryBuilder->andWhere('(' . implode(' OR ', $reachConditions) . ')');
            if ($kinds !== []) {
                $queryBuilder->andWhere("$alias.kind IN (:kinds)")->setParameter('kinds', $kinds);
            }
            if (!$includeRefused) {
                $queryBuilder->andWhere("$alias.kind <> :refusedKind")->setParameter('refusedKind', AgentConnectionPermissionChange::KIND_REFUSED);
            }
            if ($capability !== null && $capability !== '') {
                $queryBuilder->andWhere("$alias.capability = :capability")->setParameter('capability', $capability);
            }
            if ($agentSpaceId !== null) {
                $queryBuilder->andWhere("$alias.agentSpaceId = :agentSpaceId")->setParameter('agentSpaceId', $agentSpaceId);
            }
            if ($changedByAccountId !== null) {
                $queryBuilder->andWhere("($alias.changedByAccountId = :changedByAccountId OR $alias.actingAccountId = :changedByAccountId)")
                    ->setParameter('changedByAccountId', $changedByAccountId);
            }
            if ($since !== null) {
                $queryBuilder->andWhere("$alias.created >= :since")->setParameter('since', $since);
            }
            if ($until !== null) {
                $queryBuilder->andWhere("$alias.created < :until")->setParameter('until', $until);
            }
            $queryBuilder->orderBy("$alias.id", 'DESC')
                ->setFirstResult(max(0, $offset))
                ->setMaxResults(max(1, min(static::MAXIMUM_ENTRIES_PER_READ, $limit)));
            return $repository->find($queryBuilder, false) ?? AgentConnectionPermissionChanges::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** @var int The entries one export holds at most */
    public const int MAXIMUM_ENTRIES_PER_EXPORT = 5000;

    /** @var string[] The columns of the export, in their order */
    public const array EXPORT_COLUMNS = [
        'id', 'created', 'kind', 'connection', 'capability', 'place', 'from', 'to', 'needed', 'limit', 'trigger', 'changedBy', 'actingFor',
        'operation', 'tool', 'note', 'hasEffect', 'revertsChangeId', 'revertedAt',
    ];

    /**
     * The rows of an export: the header ({@see EXPORT_COLUMNS}) and one row per entry, with the names of the
     * connections, accounts and spaces (`$labelsByReference`: "c<id>", "a<id>", "s<id>" => name; the id where none is
     * known). An entry of the application's ceilings names its provider as the place.
     *
     * @param array<string, string> $labelsByReference
     * @return string[][]
     */
    public function buildExportRows(AgentConnectionPermissionChanges $permissionChanges, array $labelsByReference): array
    {
        $rows = [static::EXPORT_COLUMNS];
        foreach ($permissionChanges->getElements() as $permissionChange) {
            $createdTime = isset($permissionChange->changeHistory) ? $permissionChange->changeHistory->createdTime ?? null : null;
            $placeLabel = $permissionChange->placeLabel
                ?? ($permissionChange->agentSpaceId !== null ? ($labelsByReference['s' . $permissionChange->agentSpaceId] ?? ('#' . $permissionChange->agentSpaceId)) : '');
            $rows[] = [
                (string)($permissionChange->id ?? ''),
                $createdTime?->format(DATE_ATOM) ?? '',
                $permissionChange->kind,
                $permissionChange->agentConnectionId !== null ? ($labelsByReference['c' . $permissionChange->agentConnectionId] ?? ('#' . $permissionChange->agentConnectionId)) : '',
                (string)($permissionChange->capability ?? ''),
                $placeLabel,
                (string)($permissionChange->fromValue ?? ''),
                (string)($permissionChange->toValue ?? ''),
                (string)($permissionChange->neededValue ?? ''),
                (string)($permissionChange->limitKind ?? ''),
                $permissionChange->trigger,
                $permissionChange->changedByAccountId !== null ? ($labelsByReference['a' . $permissionChange->changedByAccountId] ?? ('#' . $permissionChange->changedByAccountId)) : '',
                $permissionChange->actingAccountId !== null ? ($labelsByReference['a' . $permissionChange->actingAccountId] ?? ('#' . $permissionChange->actingAccountId)) : '',
                (string)($permissionChange->operation ?? ''),
                (string)($permissionChange->toolName ?? ''),
                (string)($permissionChange->note ?? ''),
                $permissionChange->hasEffect ? 'yes' : 'no',
                (string)($permissionChange->revertsChangeId ?? ''),
                $permissionChange->revertedAt?->format(DATE_ATOM) ?? '',
            ];
        }
        return $rows;
    }

    /**
     * The rows as CSV (comma, double quotes, CRLF, UTF-8 with a byte order mark for spreadsheets). A cell that a
     * spreadsheet would run as a formula (starting with =, +, -, @, a tab or a carriage return) gets a leading quote.
     *
     * @param string[][] $rows
     */
    public static function buildCsv(array $rows): string
    {
        $lines = [];
        foreach ($rows as $row) {
            $cells = [];
            foreach ($row as $cell) {
                $cellText = (string)$cell;
                if ($cellText !== '' && in_array($cellText[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $cellText = "'" . $cellText;
                }
                $cells[] = '"' . str_replace('"', '""', $cellText) . '"';
            }
            $lines[] = implode(',', $cells);
        }
        return "\u{FEFF}" . implode("\r\n", $lines) . "\r\n";
    }

    /** The newest entry of one connection, kind, capability and space (the last level change, the last refusal) */
    public function findLatest(int $agentConnectionId, string $kind, ?string $capability = null, ?int $agentSpaceId = null, ?DateTime $since = null): ?AgentConnectionPermissionChange
    {
        $permissionChanges = $this->findChanges([$agentConnectionId], false, [$kind], $capability, $agentSpaceId, null, true, $since, 1);
        return $permissionChanges->first();
    }

    /** One entry, read without rights (the caller checks that the reader sees its connection) */
    public function findIgnoringRights(int $permissionChangeId): ?AgentConnectionPermissionChange
    {
        if (!$this->hasTable()) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $permissionChange = AgentConnectionPermissionChange::getService()->find($permissionChangeId);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $permissionChange instanceof AgentConnectionPermissionChange ? $permissionChange : null;
    }

    /** Marks an entry reverted (the revert itself is a new entry) */
    public function markReverted(AgentConnectionPermissionChange $permissionChange): void
    {
        $permissionChange->revertedAt = new DateTime();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $permissionChange->updatePartialIgnoringRights('revertedAt');
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    public function hasTable(): bool
    {
        /** @var AgentConnectionPermissionsSchemaService $permissionsSchemaService */
        $permissionsSchemaService = DDDService::instance()->getService(AgentConnectionPermissionsSchemaService::class);
        return $permissionsSchemaService->hasPermissionChangesTable();
    }

    /**
     * Writes the entry; null when the table is missing. The change it describes is already written, so a failed history
     * write never fails it: the failure goes to the issues log (an ERROR with the entry's kind and connection) and the
     * entry is null.
     */
    protected function persist(AgentConnectionPermissionChange $permissionChange): ?AgentConnectionPermissionChange
    {
        if (!$this->hasTable()) {
            return null;
        }
        try {
            $this->insertEntry($permissionChange);
        } catch (Throwable $throwable) {
            $this->logFailedHistoryWrite($throwable, $permissionChange);
            return null;
        }
        return $permissionChange;
    }

    /** The insert of one history entry, without rights */
    protected function insertEntry(AgentConnectionPermissionChange $permissionChange): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $permissionChange->insert();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The issues log entry of a history write that failed: the kind, the connection and the trigger, never values */
    protected function logFailedHistoryWrite(Throwable $throwable, AgentConnectionPermissionChange $permissionChange): void
    {
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        $issuesLogService->logThrowable($throwable, LogLevel::ERROR, [
            'agentConnectionPermissionChange' => ['kind' => $permissionChange->kind, 'agentConnectionId' => $permissionChange->agentConnectionId, 'trigger' => $permissionChange->trigger],
        ], section: PHP_SAPI === 'cli' ? IssuesLogService::LOG_MESSAGE_SECTION_CLI : IssuesLogService::LOG_MESSAGE_SECTION_HTTP);
    }
}
