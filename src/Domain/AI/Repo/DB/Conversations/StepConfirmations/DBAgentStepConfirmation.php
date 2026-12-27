<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingTrait;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepChatCard;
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
 * The step's typed preview ({@see AgentStepConfirmation::$preview}), its approval card in a chat thread
 * ({@see AgentStepConfirmation::$chatCard}, key {@see TARGET_TEXT_CHAT_CARD_KEY}), how it was confirmed
 * ({@see AgentStepConfirmation::$confirmationChannel}, key {@see TARGET_TEXT_CONFIRMATION_KEY}), the row of its tool call
 * ({@see AgentStepConfirmation::$toolCallMessageIndex}, key {@see TARGET_TEXT_TOOL_CALL_ROW_KEY}) and its bundle ({@see AgentStepConfirmation::$bundleStepConfirmationId},
 * `$bundleKey`, `$bundleTurnKey`) have no column of their own: they are stored under the keys
 * {@see TARGET_TEXT_STEP_PREVIEW_KEY} and {@see TARGET_TEXT_STEP_BUNDLE_KEY} of the `targetText` JSON column, beside the
 * target line's text key. A row written before (or without a preview or a bundle) has no such key and reads
 * `preview = null` / no bundle; a step whose target line is a free line (`targetText` null) and that carries a preview
 * or a bundle stores only those keys and reads `targetText = null`. So neither needs a schema change, and code that
 * runs before any DDL never reads a column the table does not have.
 *
 * @method AgentStepConfirmation find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentStepConfirmation update(AgentStepConfirmation &$entity, int $depth = 1)
 * @property DBAgentStepConfirmationModel $ormObject
 */
class DBAgentStepConfirmation extends DBEntity
{
    use PrivateConversationContentMappingTrait;

    /**
     * The read of the row into the entity with the content of a private conversation decoded for the read
     * ({@see PrivateConversationContentMappingTrait}); the model keeps the stored form.
     */
    public function mapToEntity(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $storedValuesByColumn = $this->decodePrivateContentOfOrmInstanceForRead();
        try {
            return $this->mapToEntityWithPlainContent($useEntityRegistryCache, $initiatorClasses);
        } finally {
            $this->restoreStoredContentOfOrmInstance($storedValuesByColumn);
        }
    }

    /**
     * The write of the entity onto the model with the content of a private conversation encoded
     * ({@see PrivateConversationContentMappingTrait}).
     */
    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        $mapped = $this->mapToRepositoryWithPlainContent($entity, $restrictToPropertyNames);
        if ($mapped) {
            $this->encodePrivateContentOfOrmInstance($entity);
        }
        return $mapped;
    }

    public const string BASE_ENTITY_CLASS = AgentStepConfirmation::class;
    public const string BASE_ORM_MODEL = DBAgentStepConfirmationModel::class;

    /** @var string The key of the `targetText` JSON column that holds the step's preview */
    public const string TARGET_TEXT_STEP_PREVIEW_KEY = 'stepPreview';

    /** @var string The key of the `targetText` JSON column that holds the step's bundle (`headId`, `key`, `turn`) */
    public const string TARGET_TEXT_STEP_BUNDLE_KEY = 'stepBundle';

    /** @var string The key of the `targetText` JSON column that holds the step's approval card in a chat thread */
    public const string TARGET_TEXT_CHAT_CARD_KEY = 'chatCard';

    /**
     * @var string The key of the `targetText` JSON column that holds how the step was confirmed (`channel`,
     *     `ownerMessageIndex`): only a step the owner's typed message confirmed carries it
     */
    public const string TARGET_TEXT_CONFIRMATION_KEY = 'stepConfirmedBy';

    /**
     * @var string The key of the `targetText` JSON column that holds the row of the step's tool call (`index`):
     *     {@see AgentStepConfirmation::$toolCallMessageIndex}; a step stored before has none
     */
    public const string TARGET_TEXT_TOOL_CALL_ROW_KEY = 'stepToolCallRow';

    /** @var string[] The keys of the `targetText` JSON column that are no part of the target line's text key */
    public const array TARGET_TEXT_SIDE_KEYS = [self::TARGET_TEXT_STEP_PREVIEW_KEY, self::TARGET_TEXT_STEP_BUNDLE_KEY, self::TARGET_TEXT_CHAT_CARD_KEY, self::TARGET_TEXT_CONFIRMATION_KEY, self::TARGET_TEXT_TOOL_CALL_ROW_KEY];

    /** @var string[] The entity properties stored in the `targetText` column besides the target line's text key */
    public const array SIDE_PROPERTY_NAMES = ['preview', 'bundleStepConfirmationId', 'bundleKey', 'bundleTurnKey', 'chatCard', 'confirmationChannel', 'confirmingOwnerMessageIndex', 'toolCallMessageIndex'];

    /** @var string The entity property (and model column) the preview and the bundle are stored in */
    protected const string PREVIEW_HOLDING_PROPERTY_NAME = 'targetText';

    /**
     * Reads the preview and the bundle out of the `targetText` column and maps the rest of the column as the target
     * line's text key. Only when the column was loaded: a narrowed select that leaves it out leaves
     * {@see AgentStepConfirmation::$preview} and the bundle unset as well.
     */
    protected function mapToEntityWithPlainContent(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $holdingPropertyName = static::PREVIEW_HOLDING_PROPERTY_NAME;
        if (!isset($this->ormInstance) || !ReflectionClass::isPropertyInitialized($this->ormInstance, $holdingPropertyName)) {
            return parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        }
        $storedTargetText = $this->ormInstance->$holdingPropertyName;
        $storedPreview = static::findStoredPreviewOfTargetText($storedTargetText);
        $storedBundle = static::convertToArray($storedTargetText)[static::TARGET_TEXT_STEP_BUNDLE_KEY] ?? null;
        $storedChatCard = static::convertToArray($storedTargetText)[static::TARGET_TEXT_CHAT_CARD_KEY] ?? null;
        $storedConfirmation = static::convertToArray($storedTargetText)[static::TARGET_TEXT_CONFIRMATION_KEY] ?? null;
        $storedToolCallRow = static::convertToArray($storedTargetText)[static::TARGET_TEXT_TOOL_CALL_ROW_KEY] ?? null;
        $this->ormInstance->$holdingPropertyName = static::removePreviewFromStoredTargetText($storedTargetText);
        try {
            $agentStepConfirmation = parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        } finally {
            $this->ormInstance->$holdingPropertyName = $storedTargetText;
        }
        if ($agentStepConfirmation instanceof AgentStepConfirmation) {
            $agentStepConfirmation->preview = static::buildPreviewFromStoredValue($storedPreview);
            static::applyStoredBundle($agentStepConfirmation, $storedBundle);
            $agentStepConfirmation->chatCard = AgentStepChatCard::fromStoredValue($storedChatCard);
            static::applyStoredConfirmation($agentStepConfirmation, $storedConfirmation);
            static::applyStoredToolCallRow($agentStepConfirmation, $storedToolCallRow);
        }
        return $agentStepConfirmation;
    }

    /**
     * How the step was confirmed, from a stored value; a missing or odd value reads as a click (no channel), as every
     * row written before.
     */
    public static function applyStoredConfirmation(AgentStepConfirmation $agentStepConfirmation, mixed $storedConfirmation): void
    {
        $storedConfirmationValue = is_array($storedConfirmation) ? $storedConfirmation : [];
        $isTyped = ($storedConfirmationValue['channel'] ?? null) === AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED;
        $ownerMessageIndex = $storedConfirmationValue['ownerMessageIndex'] ?? null;
        $agentStepConfirmation->confirmationChannel = $isTyped ? AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED : null;
        $agentStepConfirmation->confirmingOwnerMessageIndex = $isTyped && is_int($ownerMessageIndex) ? $ownerMessageIndex : null;
    }

    /**
     * The stored value of how the step was confirmed (the JSON object under {@see TARGET_TEXT_CONFIRMATION_KEY}); null
     * for a step without a channel (a click, or not confirmed).
     *
     * @return array<string, int|string|null>|null
     */
    protected static function buildStoredConfirmationValue(AgentStepConfirmation $agentStepConfirmation): ?array
    {
        if (!$agentStepConfirmation->isConfirmedByTypedAgreement()) {
            return null;
        }
        return [
            'channel' => AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED,
            'ownerMessageIndex' => ReflectionClass::isPropertyInitialized($agentStepConfirmation, 'confirmingOwnerMessageIndex') ? $agentStepConfirmation->confirmingOwnerMessageIndex : null,
        ];
    }

    /**
     * The row of the step's tool call from a stored value; a missing or odd value reads as unknown (a step stored before).
     */
    public static function applyStoredToolCallRow(AgentStepConfirmation $agentStepConfirmation, mixed $storedToolCallRow): void
    {
        $storedIndex = is_array($storedToolCallRow) ? ($storedToolCallRow['index'] ?? null) : null;
        $agentStepConfirmation->toolCallMessageIndex = is_int($storedIndex) && $storedIndex >= 0 ? $storedIndex : null;
    }

    /**
     * The stored value of the row of the step's tool call (the JSON object under {@see TARGET_TEXT_TOOL_CALL_ROW_KEY});
     * null while it is not known.
     *
     * @return array<string, int>|null
     */
    protected static function buildStoredToolCallRowValue(AgentStepConfirmation $agentStepConfirmation): ?array
    {
        $toolCallMessageIndex = ReflectionClass::isPropertyInitialized($agentStepConfirmation, 'toolCallMessageIndex') ? $agentStepConfirmation->toolCallMessageIndex : null;
        return $toolCallMessageIndex !== null && $toolCallMessageIndex >= 0 ? ['index' => $toolCallMessageIndex] : null;
    }

    /**
     * The bundle of a stored value onto the step; a missing or odd value reads as no bundle (a row written before).
     */
    public static function applyStoredBundle(AgentStepConfirmation $agentStepConfirmation, mixed $storedBundle): void
    {
        $storedBundleValue = is_array($storedBundle) ? $storedBundle : [];
        $bundleKey = $storedBundleValue['key'] ?? null;
        $headId = $storedBundleValue['headId'] ?? null;
        $turnKey = $storedBundleValue['turn'] ?? null;
        $agentStepConfirmation->bundleKey = is_string($bundleKey) && $bundleKey !== '' ? $bundleKey : null;
        $agentStepConfirmation->bundleStepConfirmationId = $agentStepConfirmation->bundleKey !== null && is_numeric($headId) && (int)$headId > 0 ? (int)$headId : null;
        $agentStepConfirmation->bundleTurnKey = $agentStepConfirmation->bundleKey !== null && (is_string($turnKey) || is_int($turnKey)) ? (string)$turnKey : null;
    }

    /**
     * The stored value of the step's bundle (the JSON object under {@see TARGET_TEXT_STEP_BUNDLE_KEY}); null for a step
     * without a bundle key.
     *
     * @return array<string, int|string|null>|null
     */
    protected static function buildStoredBundleValue(AgentStepConfirmation $agentStepConfirmation): ?array
    {
        $bundleKey = ReflectionClass::isPropertyInitialized($agentStepConfirmation, 'bundleKey') ? $agentStepConfirmation->bundleKey : null;
        if ($bundleKey === null || $bundleKey === '') {
            return null;
        }
        return [
            'key' => $bundleKey,
            'headId' => ReflectionClass::isPropertyInitialized($agentStepConfirmation, 'bundleStepConfirmationId') ? $agentStepConfirmation->bundleStepConfirmationId : null,
            'turn' => ReflectionClass::isPropertyInitialized($agentStepConfirmation, 'bundleTurnKey') ? $agentStepConfirmation->bundleTurnKey : null,
        ];
    }

    /**
     * Writes the preview and the bundle into the `targetText` column. A partial write of `preview` or of a bundle
     * property writes the `targetText` column (the one that holds them); a partial write of `targetText` keeps the
     * preview and the bundle the entity carries. A preview or bundle written while `targetText` was not loaded is merged
     * into the stored column ({@see findStoredTargetTextOfRow()}): the stored target line's key (and a stored side key
     * the entity does not carry) stays.
     */
    protected function mapToRepositoryWithPlainContent(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        if ($restrictToPropertyNames !== null && array_intersect(static::SIDE_PROPERTY_NAMES, $restrictToPropertyNames) !== []) {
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
        $storedBundleValue = static::buildStoredBundleValue($entity);
        $chatCard = ReflectionClass::isPropertyInitialized($entity, 'chatCard') ? $entity->chatCard : null;
        $storedConfirmationValue = static::buildStoredConfirmationValue($entity);
        $storedToolCallRowValue = static::buildStoredToolCallRowValue($entity);
        if (!$targetTextInitialized && $preview === null && $storedBundleValue === null && $chatCard === null && $storedConfirmationValue === null
            && $storedToolCallRowValue === null
        ) {
            // nothing of the column is known here: the column is not written, its stored value stays
            return $mapped;
        }
        if ($targetTextInitialized) {
            // the loaded column: the side keys come from the entity alone
            $targetTextColumnValue = $entity->$holdingPropertyName !== null ? (static::convertToArray($entity->$holdingPropertyName->mapToRepository()) ?? []) : [];
            foreach (static::TARGET_TEXT_SIDE_KEYS as $sideKey) {
                unset($targetTextColumnValue[$sideKey]);
            }
        } else {
            // a side value written while the target line was not loaded: merged into the stored column, so its target
            // line's key and a stored side value the entity does not carry stay (a new row has none)
            $targetTextColumnValue = (isset($entity->id) ? static::convertToArray($this->findStoredTargetTextOfRow($entity->id)) : null) ?? [];
        }
        if ($preview !== null) {
            $targetTextColumnValue[static::TARGET_TEXT_STEP_PREVIEW_KEY] = static::convertToArray($preview->mapToRepository());
        }
        if ($storedBundleValue !== null) {
            $targetTextColumnValue[static::TARGET_TEXT_STEP_BUNDLE_KEY] = $storedBundleValue;
        }
        if ($chatCard !== null) {
            $targetTextColumnValue[static::TARGET_TEXT_CHAT_CARD_KEY] = $chatCard->toStoredValue();
        }
        if ($storedConfirmationValue !== null) {
            $targetTextColumnValue[static::TARGET_TEXT_CONFIRMATION_KEY] = $storedConfirmationValue;
        }
        if ($storedToolCallRowValue !== null) {
            $targetTextColumnValue[static::TARGET_TEXT_TOOL_CALL_ROW_KEY] = $storedToolCallRowValue;
        }
        $this->ormInstance->$holdingPropertyName = $targetTextColumnValue === [] ? null : $targetTextColumnValue;
        return $mapped;
    }

    /**
     * A partial write of `preview` or of a bundle property writes the column that holds it (`targetText`), merged as in
     * {@see mapToRepository()}.
     */
    public function updatePartialIgnoringRights(DefaultObject &$entity, string ...$propertyNames): ?int
    {
        if (array_intersect(static::SIDE_PROPERTY_NAMES, $propertyNames) !== [] && !in_array(static::PREVIEW_HOLDING_PROPERTY_NAME, $propertyNames, true)) {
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
     * The stored `targetText` value without the preview and the bundle key; null when nothing else is left.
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
        foreach (static::TARGET_TEXT_SIDE_KEYS as $sideKey) {
            unset($targetTextValue[$sideKey]);
        }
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
