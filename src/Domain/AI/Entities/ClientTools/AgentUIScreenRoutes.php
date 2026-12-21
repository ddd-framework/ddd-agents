<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ClientTools;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The host's table of screens, read from `AI.agentUI.screenRoutes` ({@see fromConfigRows()}): route pattern, area key,
 * screen name and, for a record screen, the kind of record and the route parameter with its id. A route that matches no
 * row is still reported to the model, as the route itself.
 *
 * @property AgentUIScreenRoute[] $elements
 * @method AgentUIScreenRoute[] getElements()
 * @method AgentUIScreenRoute|null first()
 */
class AgentUIScreenRoutes extends ObjectSet
{
    /**
     * @param mixed $configRows The rows of `AI.agentUI.screenRoutes`, each with `routePattern`, `areaKey`,
     *     `screenName` and optionally `entityKind`, `idParameterName`; a row without the three is left out
     * @return static
     */
    public static function fromConfigRows(mixed $configRows): static
    {
        $agentUIScreenRoutes = new static();
        if (!is_array($configRows)) {
            return $agentUIScreenRoutes;
        }
        foreach ($configRows as $configRow) {
            if (!is_array($configRow)) {
                continue;
            }
            $routePattern = $configRow['routePattern'] ?? null;
            $areaKey = $configRow['areaKey'] ?? null;
            $screenName = $configRow['screenName'] ?? null;
            if (!is_string($routePattern) || $routePattern === '' || !is_string($areaKey) || $areaKey === '' || !is_string($screenName)) {
                continue;
            }
            $entityKind = $configRow['entityKind'] ?? null;
            $idParameterName = $configRow['idParameterName'] ?? null;
            $agentUIScreenRoute = AgentUIScreenRoute::create(
                $routePattern,
                $areaKey,
                $screenName,
                is_string($entityKind) && $entityKind !== '' ? $entityKind : null,
                is_string($idParameterName) && $idParameterName !== '' ? $idParameterName : null
            );
            $agentUIScreenRoutes->add($agentUIScreenRoute);
        }
        return $agentUIScreenRoutes;
    }

    /**
     * @param string $route A route of the client without the base path
     * @return AgentUIScreenRoute|null The row with the longest pattern that matches the route; null for an unlisted route
     */
    public function findRouteMatching(string $route): ?AgentUIScreenRoute
    {
        $longestMatchingRoute = null;
        foreach ($this->getElements() as $agentUIScreenRoute) {
            if (!$agentUIScreenRoute->matchesRoute($route)) {
                continue;
            }
            if ($longestMatchingRoute === null || $agentUIScreenRoute->getSegmentCount() > $longestMatchingRoute->getSegmentCount()) {
                $longestMatchingRoute = $agentUIScreenRoute;
            }
        }
        return $longestMatchingRoute;
    }
}
