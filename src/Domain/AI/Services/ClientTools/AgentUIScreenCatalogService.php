<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\ClientTools;

use DDD\Domain\AI\Entities\ClientTools\AgentUIScreen;
use DDD\Domain\AI\Entities\ClientTools\AgentUIScreenRecord;
use DDD\Domain\AI\Entities\ClientTools\AgentUIScreenRoutes;
use DDD\Domain\AI\Entities\ClientTools\AgentUIState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\Service;

/**
 * The port of `Agent.UI` for the application's screen catalog on the server: which area a reported route is, and how
 * the record on it is described under the caller's rights. The state note the model reads names only what this
 * service returns ({@see AgentUIStateNotesService}).
 *
 * The catalog is the host's table of screens (`AI.agentUI.screenRoutes`, {@see getScreenRoutes()}) and its record kinds
 * (`AI.agentUI.screenRecordEntityClasses`: kind => entity class). A route that matches a row is its area (key and
 * name); on a record screen the record is read through its entity's service with the caller's rights and described by
 * its display name ({@see findDisplayNameOfRecordEntity()}: `name`, else `title`). A route no row matches, and every
 * route while the table is empty, is answered with the route itself as the area and no record. An application with
 * another catalog puts a same-path subclass under its own root namespace. The client side of the catalog
 * (`listScreens`, `openScreen`) is the application's client adapter.
 */
class AgentUIScreenCatalogService extends Service
{
    /** @var string[] The properties a record's display name is read from, in this order */
    public const array DISPLAY_NAME_PROPERTIES = ['name', 'title', 'displayName'];

    /**
     * The screen of `$agentUIState` for the conversation's account; null when the route is no valid route path (the
     * note then names no area).
     *
     * @param AgentUIState $agentUIState
     * @param AIConversation $conversation
     * @return AgentUIScreen|null
     */
    public function describeScreen(AgentUIState $agentUIState, AIConversation $conversation): ?AgentUIScreen
    {
        if (!AgentUIState::isValidRoutePath($agentUIState->routePath)) {
            return null;
        }
        $routePath = (string)$agentUIState->routePath;
        $agentUIScreen = new AgentUIScreen();
        $agentUIScreenRoute = $this->getScreenRoutes()->findRouteMatching($routePath);
        if ($agentUIScreenRoute === null) {
            $agentUIScreen->areaKey = $routePath;
            return $agentUIScreen;
        }
        $agentUIScreen->areaKey = $agentUIScreenRoute->areaKey;
        $agentUIScreen->areaLabel = $agentUIScreenRoute->screenName !== '' ? $agentUIScreenRoute->screenName : null;
        $entityId = $agentUIScreenRoute->findEntityIdInRoute($routePath);
        if (!$agentUIScreenRoute->isRecordScreen() || $entityId === null) {
            return $agentUIScreen;
        }
        $agentUIScreenRecord = $this->describeRecord((string)$agentUIScreenRoute->entityKind, $entityId);
        if (!$agentUIScreenRecord->isFound) {
            return $agentUIScreen;
        }
        $agentUIScreen->recordKind = $agentUIScreenRecord->entityKind;
        $agentUIScreen->recordId = (string)$agentUIScreenRecord->entityId;
        $agentUIScreen->recordDescription = $agentUIScreenRecord->buildMarkedDisplayName();
        return $agentUIScreen;
    }

    /**
     * @return AgentUIScreenRoutes The host's table of screens (`AI.agentUI.screenRoutes`); empty by default
     */
    public function getScreenRoutes(): AgentUIScreenRoutes
    {
        return AgentUIScreenRoutes::fromConfigRows(Config::getSetting('AI.agentUI.screenRoutes'));
    }

    /**
     * @param string $entityKind
     * @return class-string<Entity>|null The entity class of a record kind (`AI.agentUI.screenRecordEntityClasses`)
     */
    public function findEntityClassOfRecordKind(string $entityKind): ?string
    {
        $entityClassesByKind = Config::getSetting('AI.agentUI.screenRecordEntityClasses');
        $entityClass = is_array($entityClassesByKind) ? ($entityClassesByKind[$entityKind] ?? null) : null;
        return is_string($entityClass) && is_subclass_of($entityClass, Entity::class) ? $entityClass : null;
    }

    /**
     * The one-line card of a record, read with the rights of the authenticated account. It never refuses: a kind
     * without an entity class, a record that does not exist and a record the account may not read all answer "not
     * found".
     *
     * @param string $entityKind
     * @param int $entityId
     * @return AgentUIScreenRecord
     */
    public function describeRecord(string $entityKind, int $entityId): AgentUIScreenRecord
    {
        $entityClass = $this->findEntityClassOfRecordKind($entityKind);
        if ($entityClass === null || $entityId <= 0) {
            return AgentUIScreenRecord::notFound($entityKind, $entityId);
        }
        $recordEntity = $this->findRecordEntity($entityClass, $entityId);
        if ($recordEntity === null) {
            return AgentUIScreenRecord::notFound($entityKind, $entityId);
        }
        return AgentUIScreenRecord::found($entityKind, $entityId, $this->findDisplayNameOfRecordEntity($recordEntity));
    }

    /**
     * The record behind a card, read through the service of its entity with the read rights of the authenticated
     * account. The lookup answers null on a miss for this one call, whatever a caller left on the shared service.
     *
     * @param class-string<Entity> $entityClass
     * @param int $entityId
     * @return Entity|null null when the record does not exist or the account may not read it
     */
    protected function findRecordEntity(string $entityClass, int $entityId): ?Entity
    {
        $entitiesService = $entityClass::getService();
        if (!$entitiesService instanceof EntitiesService) {
            return null;
        }
        $throwErrorsBefore = $entitiesService->disableThrowErrors();
        try {
            $recordEntity = $entitiesService->find($entityId);
        } finally {
            $entitiesService->restoreThrowErrors($throwErrorsBefore);
        }
        return $recordEntity instanceof Entity ? $recordEntity : null;
    }

    /**
     * @param Entity $recordEntity
     * @return string|null The name a person knows the record by: the first text of {@see self::DISPLAY_NAME_PROPERTIES};
     *     null for a record without one. Override point of a host with other names.
     */
    protected function findDisplayNameOfRecordEntity(Entity $recordEntity): ?string
    {
        foreach (static::DISPLAY_NAME_PROPERTIES as $propertyName) {
            if (property_exists($recordEntity, $propertyName) && isset($recordEntity->$propertyName) && is_string($recordEntity->$propertyName) && trim($recordEntity->$propertyName) !== '') {
                return $recordEntity->$propertyName;
            }
        }
        return null;
    }
}
