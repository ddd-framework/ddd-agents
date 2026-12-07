<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Reflection\ReflectionClass;
use DDD\Infrastructure\Services\AuthService;

/**
 * The step confirmations of an account's conversations.
 *
 * The step's typed preview ({@see AgentStepConfirmation::$preview}) has no column of its own: it is stored under the key
 * {@see TARGET_TEXT_STEP_PREVIEW_KEY} of the `targetText` JSON column, beside the target line's text key. A row written
 * before (or without a preview) has no such key and reads `preview = null`; a step whose target line is a free line
 * (`targetText` null) and that carries a preview stores only that key and reads `targetText = null`.
 *
 * @method AgentStepConfirmation find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentStepConfirmation update(AgentStepConfirmation &$entity, int $depth = 1)
 * @property DBAgentStepConfirmationModel $ormObject
 */
class DBAgentStepConfirmation extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AgentStepConfirmation::class;
    public const string BASE_ORM_MODEL = DBAgentStepConfirmationModel::class;

    /** @var string The key of the `targetText` JSON column that holds the step's preview */
    public const string TARGET_TEXT_STEP_PREVIEW_KEY = 'stepPreview';

    /** @var string The entity property (and model column) the preview is stored in */
    protected const string PREVIEW_HOLDING_PROPERTY_NAME = 'targetText';

    /**
     * Reads the preview out of the `targetText` column and maps the rest of the column as the target line's text key.
     * Only when the column was loaded: a narrowed select that leaves it out leaves {@see AgentStepConfirmation::$preview}
     * unset as well.
     */
    public function mapToEntity(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $holdingPropertyName = static::PREVIEW_HOLDING_PROPERTY_NAME;
        if (!isset($this->ormInstance) || !ReflectionClass::isPropertyInitialized($this->ormInstance, $holdingPropertyName)) {
            return parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        }
        $storedTargetText = $this->ormInstance->$holdingPropertyName;
        $storedPreview = static::findStoredPreviewOfTargetText($storedTargetText);
        $this->ormInstance->$holdingPropertyName = static::removePreviewFromStoredTargetText($storedTargetText);
        try {
            $agentStepConfirmation = parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        } finally {
            $this->ormInstance->$holdingPropertyName = $storedTargetText;
        }
        if ($agentStepConfirmation instanceof AgentStepConfirmation) {
            $agentStepConfirmation->preview = static::buildPreviewFromStoredValue($storedPreview);
        }
        return $agentStepConfirmation;
    }

    /**
     * Writes the preview into the `targetText` column. A partial write of `preview` writes the `targetText` column (the
     * one that holds it); a partial write of `targetText` keeps the preview the entity carries. A preview written while
     * `targetText` was not loaded is merged into the stored column ({@see findStoredTargetTextOfRow()}): the stored
     * target line's key stays.
     */
    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        if ($restrictToPropertyNames !== null && in_array('preview', $restrictToPropertyNames, true)) {
            $restrictToPropertyNames[] = static::PREVIEW_HOLDING_PROPERTY_NAME;
        }
        $mapped = parent::mapToRepository($entity, $restrictToPropertyNames);
        if (!$mapped || !$entity instanceof AgentStepConfirmation) {
            return $mapped;
        }
        if ($restrictToPropertyNames !== null && !in_array(static::PREVIEW_HOLDING_PROPERTY_NAME, $restrictToPropertyNames, true)) {
            return $mapped;
        }
        $holdingPropertyName = static::PREVIEW_HOLDING_PROPERTY_NAME;
        $targetTextInitialized = ReflectionClass::isPropertyInitialized($entity, $holdingPropertyName);
        $preview = ReflectionClass::isPropertyInitialized($entity, 'preview') ? $entity->preview : null;
        if (!$targetTextInitialized && $preview === null) {
            // neither is known here: the column is not written, its stored value (preview included) stays
            return $mapped;
        }
        $targetTextColumnValue = match (true) {
            $targetTextInitialized && $entity->$holdingPropertyName !== null => static::convertToArray($entity->$holdingPropertyName->mapToRepository()),
            $targetTextInitialized => [],
            // a preview written while the target line was not loaded: merged into the stored column, so its target
            // line's key stays (a new row has none)
            default => static::removePreviewFromStoredTargetText(isset($entity->id) ? $this->findStoredTargetTextOfRow($entity->id) : null),
        } ?? [];
        unset($targetTextColumnValue[static::TARGET_TEXT_STEP_PREVIEW_KEY]);
        if ($preview !== null) {
            $targetTextColumnValue[static::TARGET_TEXT_STEP_PREVIEW_KEY] = static::convertToArray($preview->mapToRepository());
        }
        $this->ormInstance->$holdingPropertyName = $targetTextColumnValue === [] ? null : $targetTextColumnValue;
        return $mapped;
    }

    /**
     * A partial write of `preview` writes the column that holds it (`targetText`), merged as in {@see mapToRepository()}.
     */
    public function updatePartialIgnoringRights(DefaultObject &$entity, string ...$propertyNames): ?int
    {
        if (in_array('preview', $propertyNames, true) && !in_array(static::PREVIEW_HOLDING_PROPERTY_NAME, $propertyNames, true)) {
            $propertyNames[] = static::PREVIEW_HOLDING_PROPERTY_NAME;
        }
        return parent::updatePartialIgnoringRights($entity, ...$propertyNames);
    }

    /**
     * The `targetText` column of the stored row `$id` as the model holds it (an array or a JSON string); null for a row
     * that is not stored or has no value.
     */
    protected function findStoredTargetTextOfRow(int|string $id): mixed
    {
        $alias = static::getBaseModelAlias();
        $queryBuilder = static::createQueryBuilder(true);
        $queryBuilder->select("$alias." . static::PREVIEW_HOLDING_PROPERTY_NAME . ' AS storedTargetText')
            ->where("$alias.id = :storedRowId")
            ->setParameter('storedRowId', $id)
            ->setMaxResults(1);
        $storedRow = $queryBuilder->getQuery()->getOneOrNullResult();
        return is_array($storedRow) ? ($storedRow['storedTargetText'] ?? null) : null;
    }

    /**
     * The stored `targetText` value without the preview key; null when nothing else is left.
     *
     * @param mixed $storedTargetText The column's value as the model holds it (an array, or a JSON string)
     * @return array<string, mixed>|null
     */
    public static function removePreviewFromStoredTargetText(mixed $storedTargetText): ?array
    {
        $targetTextValue = static::convertToArray($storedTargetText);
        if ($targetTextValue === null) {
            return null;
        }
        unset($targetTextValue[static::TARGET_TEXT_STEP_PREVIEW_KEY]);
        return $targetTextValue === [] ? null : $targetTextValue;
    }

    /**
     * The stored preview of a `targetText` value; null without the key.
     *
     * @param mixed $storedTargetText The column's value as the model holds it (an array, or a JSON string)
     */
    public static function findStoredPreviewOfTargetText(mixed $storedTargetText): mixed
    {
        return static::convertToArray($storedTargetText)[static::TARGET_TEXT_STEP_PREVIEW_KEY] ?? null;
    }

    /** The preview of a stored value; null for no value or one without a kind. */
    public static function buildPreviewFromStoredValue(mixed $storedPreview): ?AgentStepPreview
    {
        $storedPreviewValue = static::convertToArray($storedPreview);
        if ($storedPreviewValue === null || !is_string($storedPreviewValue['kind'] ?? null) || $storedPreviewValue['kind'] === '') {
            return null;
        }
        $agentStepPreview = AgentStepPreview::newInstance();
        $agentStepPreview->mapFromRepository($storedPreviewValue);
        return $agentStepPreview;
    }

    /**
     * @param mixed $value An array, an object or a JSON string
     * @return array<string, mixed>|null
     */
    protected static function convertToArray(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $value = json_decode($value, true);
        } elseif (is_object($value)) {
            $value = json_decode((string)json_encode($value), true);
        }
        return is_array($value) ? $value : null;
    }

    /**
     * Read only by the account that owns the row (the conversation's owner); the package's service reads and writes with
     * the rights restrictions switched off after its own check.
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $account = AuthService::instance()->getAccount();
        $alias = static::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.accountId = :rightsAccountId")->setParameter('rightsAccountId', (int)($account->id ?? 0));
        return true;
    }

    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyReadRightsQuery($queryBuilder);
    }

    public static function applyDeleteRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyReadRightsQuery($queryBuilder);
    }

    /** New rows come only from the package's service (rights switched off); with rights on nothing is created */
    public static function applyCreateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $queryBuilder->andWhere('1 = 0');
        return true;
    }
}
