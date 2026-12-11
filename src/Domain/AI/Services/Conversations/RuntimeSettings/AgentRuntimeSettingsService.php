<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReasoningEffortDecision;
use DDD\Domain\AI\Entities\Conversations\Compaction\CompactionModelLimits;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSetting;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChange;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChanges;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettings;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues;
use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSetting;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettingChangeModel;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettingModel;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettings;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Base\Repo\DB\Dialect\SqlDialect;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The agent's runtime settings: the values an operator changes for every NEW conversation of one environment without
 * a release ({@see AgentRuntimeSetting}, one row per environment), their change record
 * ({@see AgentRuntimeSettingChange}) and the stamp on a conversation that is being created
 * ({@see self::applyToNewConversation()}).
 *
 * WHERE THE VALUES ACT. Only at conversation creation: the values are stamped on the new row and no turn reads the
 * table. A running conversation keeps what it was created with, a delegation child takes its parent's stamp.
 *
 * FAIL-SAFE. The tables are optional. A missing table, an empty row or a read that fails means "no runtime settings":
 * the conversation is created exactly as without this service. The table is looked up in the database catalog before
 * it is read, so a missing table never fails a statement inside the caller's transaction. A failure is logged once
 * per process.
 *
 * CACHE. The values for new conversations are kept per process and in the process cache group for
 * {@see self::SETTINGS_CACHE_SECONDS}; a change reaches another process within that time.
 *
 * @method AgentRuntimeSetting|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentRuntimeSettings|null findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAgentRuntimeSetting getEntityRepoClassInstance()
 * @method DBAgentRuntimeSettings getEntitySetRepoClassInstance()
 */
class AgentRuntimeSettingsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentRuntimeSetting::class;

    /** @var int How long the values for new conversations are kept before the table is read again */
    public const int SETTINGS_CACHE_SECONDS = 30;

    /** @var int How long a "table missing" answer is kept in a process before the catalog is asked again */
    public const int MISSING_TABLE_RECHECK_SECONDS = 60;

    /** @var string The prefix of the cache key of one environment's values */
    public const string SETTINGS_CACHE_KEY_PREFIX = 'agentRuntimeSettingsValues_';

    /** @var array<string, AgentRuntimeSettingsValues|null> The values for new conversations per environment (in the active database scope, {@see buildEnvironmentMemoKey()}); null = none */
    protected static array $valuesForNewConversationsByEnvironment = [];

    /** @var array<string, int> When the values of an environment were last read (unix seconds) */
    protected static array $valuesReadAtByEnvironment = [];

    /** @var bool|null Whether the settings table exists, per process; null = not asked yet */
    protected static ?bool $settingsTableAvailable = null;

    /** @var int When {@see $settingsTableAvailable} was last asked (unix seconds) */
    protected static int $settingsTableCheckedAt = 0;

    /** @var bool Whether a failed read of the settings was already logged in this process */
    protected static bool $failedReadWasLogged = false;

    /**
     * The stored values of an environment, read from the table (not from the cache) with the rights lifted: the
     * caller has checked who asks. Empty values for an environment without a row or an application without the table.
     *
     * @param string|null $environment null = the current environment
     * @return AgentRuntimeSettingsValues
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    public function findSettings(?string $environment = null): AgentRuntimeSettingsValues
    {
        $environment ??= AIConversationsService::currentEnvironment();
        if (!$this->isSettingsTableAvailable()) {
            return new AgentRuntimeSettingsValues();
        }
        return $this->findSettingOfEnvironment($environment)?->buildValues() ?? new AgentRuntimeSettingsValues();
    }

    /**
     * Stores the values of an environment and records every changed setting. All settings are taken, the empty ones
     * included: an empty value puts a setting back to its default. Nothing is written when no value differs. The
     * caller has checked who asks; the write is a system write.
     *
     * @param AgentRuntimeSettingsValues $agentRuntimeSettingsValues
     * @param Account|null $changedByAccount the account recorded with the changes
     * @param string|null $environment null = the current environment
     * @return AgentRuntimeSettingsValues the stored values
     * @throws BadRequestException when a value is not allowed, or the application has not created the settings table
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     * @throws Throwable when the write fails; nothing is stored then
     */
    public function updateSettings(AgentRuntimeSettingsValues $agentRuntimeSettingsValues, ?Account $changedByAccount, ?string $environment = null): AgentRuntimeSettingsValues
    {
        $environment ??= AIConversationsService::currentEnvironment();
        if (!$this->isSettingsTableAvailable()) {
            throw new BadRequestException('The runtime settings cannot be stored: this installation has no runtime settings table.');
        }
        $this->validateValues($agentRuntimeSettingsValues);

        $agentRuntimeSetting = $this->findSettingOfEnvironment($environment);
        $valuesBefore = $agentRuntimeSetting?->buildValues() ?? new AgentRuntimeSettingsValues();
        $agentRuntimeSettingChanges = AgentRuntimeSettingChanges::newInstance();
        foreach (AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            if ($valuesBefore->$settingPropertyName === $agentRuntimeSettingsValues->$settingPropertyName) {
                continue;
            }
            $agentRuntimeSettingChange = AgentRuntimeSettingChange::forChangedSetting(
                $environment,
                $settingPropertyName,
                $valuesBefore->getValueAsText($settingPropertyName),
                $agentRuntimeSettingsValues->getValueAsText($settingPropertyName),
                $changedByAccount?->id
            );
            $agentRuntimeSettingChanges->add($agentRuntimeSettingChange);
        }
        if ($agentRuntimeSettingChanges->count() === 0) {
            return $valuesBefore;
        }
        if ($agentRuntimeSetting === null) {
            $agentRuntimeSetting = AgentRuntimeSetting::newInstance();
            $agentRuntimeSetting->environment = $environment;
        }
        $agentRuntimeSetting->applyValues($agentRuntimeSettingsValues);

        $connection = EntityManagerFactory::getInstance()->getConnection();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $connection->beginTransaction();
        try {
            $agentRuntimeSetting->update(0);
            if ($this->isTableAvailable(DBAgentRuntimeSettingChangeModel::getTableName())) {
                foreach ($agentRuntimeSettingChanges->getElements() as $agentRuntimeSettingChange) {
                    $agentRuntimeSettingChange->update(0);
                }
            }
            $connection->commit();
        } catch (Throwable $writeError) {
            $connection->rollBack();
            throw $writeError;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $this->forgetValuesForNewConversations($environment);
        return $agentRuntimeSetting->buildValues();
    }

    /**
     * The newest recorded changes of an environment's settings, the newest first, read with the rights lifted: the
     * caller has checked who asks. Empty for an application without the change table.
     *
     * @param string|null $environment null = the current environment
     * @param int $limit
     * @return AgentRuntimeSettingChanges
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    public function findRecentChanges(?string $environment = null, int $limit = 20): AgentRuntimeSettingChanges
    {
        $environment ??= AIConversationsService::currentEnvironment();
        if (!$this->isTableAvailable(DBAgentRuntimeSettingChangeModel::getTableName())) {
            return AgentRuntimeSettingChanges::newInstance();
        }
        /** @var AgentRuntimeSettingChangesService $agentRuntimeSettingChangesService */
        $agentRuntimeSettingChangesService = DDDService::instance()->getService(AgentRuntimeSettingChangesService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $agentRuntimeSettingChangesService->findNewestChangesOfEnvironment($environment, $limit);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Stamps the environment's runtime settings on a conversation that is being created. Called where every
     * conversation row is created ({@see AIConversationsService::update()}), and once more at the end of a driven
     * start, which replaces run settings after the row was stored; a second call changes nothing that is already
     * there.
     *
     * - Only values that are set are stamped; without any the conversation is left untouched.
     * - A value the conversation already holds is kept: a model picked for the start, a compaction trigger a purpose
     *   or an operator set, a switch of the run settings that is not null.
     * - A conversation of a delegation tree below its root never reads the settings: it applies the stamp it took
     *   from its parent ({@see AIConversation::inheritDelegationScopeFrom()}), and keeps its parent's model.
     * - A stored conversation gets the changed columns written; a new one is written by its creator.
     * Never throws: a failure is logged and the conversation is created without runtime settings.
     *
     * @param AIConversation $conversation
     * @return void
     */
    public function applyToNewConversation(AIConversation $conversation): void
    {
        try {
            $isBelowTheRootOfATree = ($conversation->rootConversationId ?? null) !== null || ($conversation->delegatedFromMessageId ?? null) !== null;
            $agentRuntimeSettingsValues = AgentRuntimeSettingsValues::findStampOfConversation($conversation);
            if ($agentRuntimeSettingsValues === null && !$isBelowTheRootOfATree) {
                $agentRuntimeSettingsValues = $this->findValuesForNewConversations();
            }
            if ($agentRuntimeSettingsValues === null || $agentRuntimeSettingsValues->isEmpty()) {
                return;
            }
            // a supervisor's conversation runs on the model its own settings name
            $appliesDefaultModel = !$isBelowTheRootOfATree && ($conversation->supervisedConversationId ?? null) === null;
            $changedPropertyNames = $agentRuntimeSettingsValues->applyToConversation($conversation, $appliesDefaultModel);
            if (in_array('compactionSettings', $changedPropertyNames, true)) {
                $this->clampStampedCompactionTriggerToModelWindow($conversation);
            }
            if ($changedPropertyNames !== [] && isset($conversation->id)) {
                $conversation->updatePartialIgnoringRights(...$changedPropertyNames);
            }
        } catch (Throwable $stampError) {
            $this->logFailedReadOnce('the stamp on a new conversation', $stampError);
        }
    }

    /**
     * The model a new conversation of the current environment runs on when none is picked for it; null without one.
     * For a caller that needs the model before the conversation exists (the check of the wire settings of a start).
     *
     * @return string|null
     */
    public function findDefaultModelNameForNewConversations(): ?string
    {
        return $this->findValuesForNewConversations()?->defaultModelName;
    }

    /**
     * The values a new conversation of the current environment is stamped with, from the process memo, the process
     * cache group or the table; null without any. Never throws ({@see self::logFailedReadOnce()}).
     *
     * @return AgentRuntimeSettingsValues|null
     */
    public function findValuesForNewConversations(): ?AgentRuntimeSettingsValues
    {
        $environment = AIConversationsService::currentEnvironment();
        $environmentMemoKey = static::buildEnvironmentMemoKey($environment);
        $now = time();
        if (array_key_exists($environmentMemoKey, static::$valuesForNewConversationsByEnvironment)
            && $now - (static::$valuesReadAtByEnvironment[$environmentMemoKey] ?? 0) < static::SETTINGS_CACHE_SECONDS) {
            return static::$valuesForNewConversationsByEnvironment[$environmentMemoKey];
        }
        $agentRuntimeSettingsValues = null;
        try {
            $agentRuntimeSettingsValues = $this->readValuesThroughProcessCache($environment);
        } catch (Throwable $readError) {
            $this->logFailedReadOnce('the read of the settings', $readError);
        }
        static::$valuesForNewConversationsByEnvironment[$environmentMemoKey] = $agentRuntimeSettingsValues;
        static::$valuesReadAtByEnvironment[$environmentMemoKey] = $now;
        return $agentRuntimeSettingsValues;
    }

    /**
     * The key of one environment's values in the process memo: the environment, in the active database scope
     * ({@see AgentDatabaseScopeCacheKeys}; the environment alone without one)
     */
    public static function buildEnvironmentMemoKey(string $environment): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey($environment);
    }

    /**
     * The key of one environment's row in the process cache group, in the active database scope
     * ({@see AgentDatabaseScopeCacheKeys}; unchanged without one)
     */
    public static function buildSettingsCacheKey(string $environment): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey(static::SETTINGS_CACHE_KEY_PREFIX . $environment);
    }

    /**
     * What applies to a new conversation where a setting is empty: the configured agent model, the efforts its catalog
     * entry declares, the compaction threshold of that model, no stored request payloads, and whether any decision
     * site is switched on by the configuration. A value that cannot be resolved stays null.
     *
     * @return AgentRuntimeSettingsValues
     */
    public function buildEffectiveDefaults(): AgentRuntimeSettingsValues
    {
        $effectiveDefaults = new AgentRuntimeSettingsValues();
        $effectiveDefaults->storeRequestSnapshot = false;
        $effectiveDefaults->reasoningEffortCeiling = AgentReasoningEffortDecision::DEFAULT_CEILING;
        try {
            $effectiveDefaults->decisionModelEnabled = $this->isAnyDecisionSiteSwitchedOn(AgentDecisionModelSettings::current());
            $aiModel = ArgusAIAgentConversation::newInstance()->getAIModel();
            $effectiveDefaults->defaultModelName = $aiModel?->name ?? null;
            $effectiveDefaults->compactionTriggerTokens = CompactionModelLimits::forModel($aiModel)->effectiveContextTokens;
            $agenticUseCase = $aiModel?->agenticUseCase ?? null;
            $effectiveDefaults->defaultReasoningEffort = AgentDecisionModelSettings::canonicalReasoningEffort($agenticUseCase?->reasoningEffort ?? null);
            if ($agenticUseCase !== null && property_exists($agenticUseCase, 'maxReasoningEffort')) {
                $effectiveDefaults->reasoningEffortCeiling = AgentDecisionModelSettings::canonicalReasoningEffort($agenticUseCase->maxReasoningEffort ?? null)
                    ?? AgentReasoningEffortDecision::DEFAULT_CEILING;
            }
        } catch (Throwable $defaultsError) {
            $this->logFailedReadOnce('the effective defaults', $defaultsError);
        }
        return $effectiveDefaults;
    }

    /**
     * The model names an operator may choose as the default model: the agent-eligible models of the model catalog,
     * the best first.
     *
     * @return string[]
     */
    public function findSelectableModelNames(): array
    {
        /** @var AIModelsService $aiModelsService */
        $aiModelsService = DDDService::instance()->getService(AIModelsService::class);
        $selectableModelNames = [];
        foreach ($aiModelsService->getAgentEligibleModels()->getElements() as $agentEligibleModel) {
            $selectableModelNames[] = $agentEligibleModel->name;
        }
        return $selectableModelNames;
    }

    /**
     * Whether the settings table exists in the connected database (MariaDB or PostgreSQL). A yes is kept for the life
     * of the process; a no is asked again after {@see self::MISSING_TABLE_RECHECK_SECONDS}.
     *
     * @return bool
     * @throws \Doctrine\DBAL\Exception
     */
    public function isSettingsTableAvailable(): bool
    {
        if (static::$settingsTableAvailable === true
            || (static::$settingsTableAvailable === false && time() - static::$settingsTableCheckedAt < static::MISSING_TABLE_RECHECK_SECONDS)) {
            return static::$settingsTableAvailable;
        }
        static::$settingsTableAvailable = $this->isTableAvailable(DBAgentRuntimeSettingModel::getTableName());
        static::$settingsTableCheckedAt = time();
        return static::$settingsTableAvailable;
    }

    /**
     * Forgets what this process and the process cache group keep of the settings (after a change, and in tests).
     *
     * @param string|null $environment null = every environment of the process memo, and the table check
     * @return void
     */
    public function forgetValuesForNewConversations(?string $environment = null): void
    {
        if ($environment === null) {
            static::$valuesForNewConversationsByEnvironment = [];
            static::$valuesReadAtByEnvironment = [];
            static::$settingsTableAvailable = null;
            static::$settingsTableCheckedAt = 0;
            static::$failedReadWasLogged = false;
            return;
        }
        $environmentMemoKey = static::buildEnvironmentMemoKey($environment);
        unset(static::$valuesForNewConversationsByEnvironment[$environmentMemoKey], static::$valuesReadAtByEnvironment[$environmentMemoKey]);
        try {
            Cache::instance(Cache::CACHE_GROUP_APC)->delete(static::buildSettingsCacheKey($environment));
        } catch (Throwable $cacheError) {
            $this->logFailedReadOnce('the process cache group', $cacheError);
        }
    }

    /**
     * Refuses values an operator may not store.
     *
     * @param AgentRuntimeSettingsValues $agentRuntimeSettingsValues
     * @return void
     * @throws BadRequestException
     */
    public function validateValues(AgentRuntimeSettingsValues $agentRuntimeSettingsValues): void
    {
        if ($agentRuntimeSettingsValues->defaultModelName !== null
            && !in_array($agentRuntimeSettingsValues->defaultModelName, $this->findSelectableModelNames(), true)) {
            throw new BadRequestException("The model `{$agentRuntimeSettingsValues->defaultModelName}` is not one of the models the agent may run on.");
        }
        foreach (['defaultReasoningEffort', 'reasoningEffortCeiling'] as $effortPropertyName) {
            $effort = $agentRuntimeSettingsValues->$effortPropertyName;
            if ($effort !== null && !in_array($effort, AgentDecisionModelSettings::REASONING_EFFORTS, true)) {
                throw new BadRequestException(
                    "`{$effortPropertyName}` must be one of " . implode(', ', AgentDecisionModelSettings::REASONING_EFFORTS) . ", or empty."
                );
            }
        }
        if ($agentRuntimeSettingsValues->defaultReasoningEffort !== null && $agentRuntimeSettingsValues->reasoningEffortCeiling !== null
            && AgentDecisionModelSettings::reasoningEffortRank($agentRuntimeSettingsValues->defaultReasoningEffort)
                > AgentDecisionModelSettings::reasoningEffortRank($agentRuntimeSettingsValues->reasoningEffortCeiling)) {
            throw new BadRequestException('The default effort must not be above the effort ceiling.');
        }
        $compactionTriggerTokens = $agentRuntimeSettingsValues->compactionTriggerTokens;
        if ($compactionTriggerTokens !== null
            && ($compactionTriggerTokens < AgentRuntimeSettingsValues::MIN_COMPACTION_TRIGGER_TOKENS || $compactionTriggerTokens > AgentRuntimeSettingsValues::MAX_COMPACTION_TRIGGER_TOKENS)) {
            throw new BadRequestException(
                '`compactionTriggerTokens` must be between ' . AgentRuntimeSettingsValues::MIN_COMPACTION_TRIGGER_TOKENS
                . ' and ' . AgentRuntimeSettingsValues::MAX_COMPACTION_TRIGGER_TOKENS . ', or empty.'
            );
        }
    }

    /**
     * The values of `$environment` from the process cache group, else from the table (and then put into the group).
     *
     * @param string $environment
     * @return AgentRuntimeSettingsValues|null null without a row, with an empty row or without the table
     * @throws \Doctrine\DBAL\Exception
     */
    protected function readValuesThroughProcessCache(string $environment): ?AgentRuntimeSettingsValues
    {
        $cacheKey = static::buildSettingsCacheKey($environment);
        $cache = null;
        try {
            $cache = Cache::instance(Cache::CACHE_GROUP_APC);
            $cachedRow = $cache->get($cacheKey);
            if (is_array($cachedRow)) {
                return $this->buildValuesFromRow($cachedRow);
            }
        } catch (Throwable $cacheError) {
            // without the cache group the table is read once per process and cache period
            $this->logFailedReadOnce('the process cache group', $cacheError);
            $cache = null;
        }
        $storedRow = $this->readStoredRow($environment) ?? [];
        try {
            $cache?->set($cacheKey, $storedRow, static::SETTINGS_CACHE_SECONDS);
        } catch (Throwable $cacheError) {
            $this->logFailedReadOnce('the process cache group', $cacheError);
        }
        return $this->buildValuesFromRow($storedRow);
    }

    /**
     * The stored row of `$environment` as the database returns it: a plain read without rights (the stamp is a system
     * read) and without the entity cache.
     *
     * @param string $environment
     * @return array<string, mixed>|null null without a row or without the table
     * @throws \Doctrine\DBAL\Exception
     */
    protected function readStoredRow(string $environment): ?array
    {
        if (!$this->isSettingsTableAvailable()) {
            return null;
        }
        $columnList = implode(', ', array_map(static fn (string $settingPropertyName): string => "`{$settingPropertyName}`", AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES));
        $storedRow = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            "SELECT {$columnList} FROM `" . DBAgentRuntimeSettingModel::getTableName() . '` WHERE `environment` = :environment',
            ['environment' => $environment]
        );
        return $storedRow === false ? null : $storedRow;
    }

    /**
     * The values of a stored row.
     *
     * @param array<string, mixed> $storedRow column values as the database returns them
     * @return AgentRuntimeSettingsValues|null null for a row without any value
     */
    protected function buildValuesFromRow(array $storedRow): ?AgentRuntimeSettingsValues
    {
        $agentRuntimeSettingsValues = new AgentRuntimeSettingsValues();
        foreach (['defaultModelName', 'defaultReasoningEffort', 'reasoningEffortCeiling'] as $textPropertyName) {
            $textValue = $storedRow[$textPropertyName] ?? null;
            $agentRuntimeSettingsValues->$textPropertyName = ($textValue === null || $textValue === '') ? null : (string)$textValue;
        }
        $compactionTriggerTokens = $storedRow['compactionTriggerTokens'] ?? null;
        $agentRuntimeSettingsValues->compactionTriggerTokens = $compactionTriggerTokens === null ? null : (int)$compactionTriggerTokens;
        foreach (['storeRequestSnapshot', 'decisionModelEnabled'] as $switchPropertyName) {
            $switchValue = $storedRow[$switchPropertyName] ?? null;
            $agentRuntimeSettingsValues->$switchPropertyName = $switchValue === null ? null : filter_var($switchValue, FILTER_VALIDATE_BOOLEAN);
        }
        return $agentRuntimeSettingsValues->isEmpty() ? null : $agentRuntimeSettingsValues;
    }

    /**
     * The settings row of `$environment`, read with the rights lifted.
     *
     * @param string $environment
     * @return AgentRuntimeSetting|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findSettingOfEnvironment(string $environment): ?AgentRuntimeSetting
    {
        $repoClass = $this->getEntityRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.environment = :environment")
            ->setParameter('environment', $environment)
            ->setMaxResults(1);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $repoClass->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Lowers a compaction trigger the stamp just set to what the conversation's model can carry.
     *
     * @param AIConversation $conversation
     * @return void
     */
    protected function clampStampedCompactionTriggerToModelWindow(AIConversation $conversation): void
    {
        $triggerTokens = $conversation->compactionSettings->triggerTokens ?? null;
        if ($triggerTokens === null) {
            return;
        }
        $conversation->compactionSettings->triggerTokens = $conversation->findCompactionModelLimits()->clampContextBudget($triggerTokens);
    }

    /**
     * Whether the configuration switches any decision site on or to shadow.
     *
     * @param AgentDecisionModelSettings $agentDecisionModelSettings
     * @return bool
     */
    protected function isAnyDecisionSiteSwitchedOn(AgentDecisionModelSettings $agentDecisionModelSettings): bool
    {
        foreach ($agentDecisionModelSettings->siteModesSummary() as $siteMode) {
            if ($siteMode !== AgentDecisionModelSettings::MODE_OFF) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether `$tableName` exists in the connected database, asked of the database catalog (a statement that cannot
     * fail on a missing table).
     *
     * @param string $tableName
     * @return bool
     * @throws \Doctrine\DBAL\Exception
     */
    protected function isTableAvailable(string $tableName): bool
    {
        $schemaFunction = EntityManagerFactory::getDialect()->name() === SqlDialect::POSTGRES ? 'current_schema()' : 'DATABASE()';
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = {$schemaFunction} AND table_name = :tableName",
            ['tableName' => $tableName]
        ) > 0;
    }

    /**
     * Logs a failure of the runtime settings once per process: the settings are optional, and a broken read must not
     * write one line per created conversation.
     *
     * @param string $what what failed
     * @param Throwable $error
     * @return void
     */
    protected function logFailedReadOnce(string $what, Throwable $error): void
    {
        if (static::$failedReadWasLogged) {
            return;
        }
        static::$failedReadWasLogged = true;
        DDDService::instance()->getLogger()->warning(
            "AgentRuntimeSettingsService: {$what} failed, new conversations are created without runtime settings: " . $error->getMessage()
        );
    }
}
