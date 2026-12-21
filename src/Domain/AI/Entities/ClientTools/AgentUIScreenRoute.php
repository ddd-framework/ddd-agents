<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ClientTools;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One row of the host's table of screens (`AI.agentUI.screenRoutes`, {@see AgentUIScreenRoutes}): a route pattern of
 * the client (written without the base path) and what the screen is: the area key the agent window's screen targets use
 * (`listScreens`, `openScreen`), its name as the navigation calls it, and for a record screen the kind of record it
 * shows and the route parameter that carries the record's id.
 *
 * A pattern is a list of path segments; a segment in braces (`{orderId}`) is a route parameter and matches a numeric id
 * only, so `/orders/create` is never read as the order "create". A pattern matches a route that starts with its segments;
 * what follows is the tab (or sub page) of the screen.
 */
class AgentUIScreenRoute extends ValueObject
{
    /** @var int The most digits of a record id in a route */
    public const int MAX_ID_DIGITS = 18;

    /** @var string The route pattern, e.g. `/orders/{orderId}` */
    public string $routePattern = '';

    /** @var string The key of the screen as the agent window's screen targets name it, e.g. `order` */
    public string $areaKey = '';

    /** @var string The name of the screen as the navigation names it, in English, e.g. `Order` */
    public string $screenName = '';

    /** @var string|null The kind of record the screen shows (a key of `AI.agentUI.screenRecordEntityClasses`); null for a list screen */
    public ?string $entityKind = null;

    /** @var string|null The route parameter that carries the id of the record; null for a list screen */
    public ?string $idParameterName = null;

    /**
     * @param string $routePattern
     * @param string $areaKey
     * @param string $screenName
     * @param string|null $entityKind
     * @param string|null $idParameterName
     * @return static
     */
    public static function create(string $routePattern, string $areaKey, string $screenName, ?string $entityKind = null, ?string $idParameterName = null): static
    {
        $agentUIScreenRoute = new static();
        $agentUIScreenRoute->routePattern = $routePattern;
        $agentUIScreenRoute->areaKey = $areaKey;
        $agentUIScreenRoute->screenName = $screenName;
        $agentUIScreenRoute->entityKind = $entityKind;
        $agentUIScreenRoute->idParameterName = $idParameterName;
        return $agentUIScreenRoute;
    }

    /**
     * @return bool Whether the screen shows one record (a route parameter carries its id)
     */
    public function hasRecordIdParameter(): bool
    {
        return $this->idParameterName !== null && $this->idParameterName !== '';
    }

    /**
     * @return bool Whether the screen shows one record of a kind the server can describe
     */
    public function isRecordScreen(): bool
    {
        return $this->entityKind !== null && $this->entityKind !== '' && $this->hasRecordIdParameter();
    }

    /**
     * @param string $route A route of the client without the base path, e.g. `/orders/12/items`
     * @return bool Whether the route starts with the segments of this pattern
     */
    public function matchesRoute(string $route): bool
    {
        $routeSegments = static::splitIntoSegments($route);
        $patternSegments = static::splitIntoSegments($this->routePattern);
        if ($patternSegments === [] || count($routeSegments) < count($patternSegments)) {
            return false;
        }
        foreach ($patternSegments as $segmentIndex => $patternSegment) {
            $routeSegment = $routeSegments[$segmentIndex];
            if (static::isParameterSegment($patternSegment)) {
                if (!static::isRecordIdSegment($routeSegment)) {
                    return false;
                }
                continue;
            }
            if ($patternSegment !== $routeSegment) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param string $route A route this pattern matches
     * @return int|null The id of the record the route names; null for a list screen or a route the pattern does not match
     */
    public function findEntityIdInRoute(string $route): ?int
    {
        if (!$this->hasRecordIdParameter() || !$this->matchesRoute($route)) {
            return null;
        }
        $routeSegments = static::splitIntoSegments($route);
        foreach (static::splitIntoSegments($this->routePattern) as $segmentIndex => $patternSegment) {
            if ($patternSegment === '{' . $this->idParameterName . '}') {
                return (int)$routeSegments[$segmentIndex];
            }
        }
        return null;
    }

    /**
     * @param string $route A route this pattern matches
     * @return string|null What follows the pattern in the route (`items`, `items/create`); null when nothing follows
     */
    public function findTabInRoute(string $route): ?string
    {
        if (!$this->matchesRoute($route)) {
            return null;
        }
        $tabSegments = array_slice(static::splitIntoSegments($route), count(static::splitIntoSegments($this->routePattern)));
        return $tabSegments === [] ? null : implode('/', $tabSegments);
    }

    /**
     * @return int How many segments the pattern has (the table asks the longest matching pattern first)
     */
    public function getSegmentCount(): int
    {
        return count(static::splitIntoSegments($this->routePattern));
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->routePattern);
    }

    /**
     * @param string $route
     * @return string[] The non-empty path segments
     */
    protected static function splitIntoSegments(string $route): array
    {
        $segments = [];
        foreach (explode('/', $route) as $segment) {
            if ($segment !== '') {
                $segments[] = $segment;
            }
        }
        return $segments;
    }

    protected static function isParameterSegment(string $patternSegment): bool
    {
        return str_starts_with($patternSegment, '{') && str_ends_with($patternSegment, '}');
    }

    protected static function isRecordIdSegment(string $routeSegment): bool
    {
        return preg_match('/^[1-9][0-9]{0,' . (static::MAX_ID_DIGITS - 1) . '}$/', $routeSegment) === 1;
    }
}
