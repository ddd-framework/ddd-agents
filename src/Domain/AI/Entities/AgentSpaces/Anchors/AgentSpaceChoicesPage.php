<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One page of the spaces an account may choose ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService::findAgentSpaceChoicesPageOfAccount()}):
 * the choices after search, skip and top, how many matched in all, the account's default space, and whether the
 * anchored spaces can be used here at all.
 */
class AgentSpaceChoicesPage extends ValueObject
{
    /** @var AgentSpaceChoices The choices of the page, grouped in the order Shared, Personal, then (later) record kinds */
    public AgentSpaceChoices $agentSpaceChoices;

    /** @var int How many choices matched the search before skip and top */
    public int $totalCount = 0;

    /** @var string|null The key of the account's default space for a start without a named space; null = account level */
    public ?string $defaultAgentSpaceKey = null;

    /** @var bool Whether any kind is switched on and its table exists; false = the list is empty and starts run as before */
    public bool $isAvailable = false;

    public function __construct()
    {
        $this->agentSpaceChoices = new AgentSpaceChoices();
        parent::__construct();
    }
}
