<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * A page of {@see AgentConnectionDriveItem}; `nextPageToken` continues it.
 *
 * @property AgentConnectionDriveItem[] $elements
 * @method AgentConnectionDriveItem[] getElements()
 * @method AgentConnectionDriveItem|null first()
 */
class AgentConnectionDriveItems extends ObjectSet
{
    public ?string $nextPageToken = null;

    /**
     * @var bool The search ended at its deadline before the provider was searched to the end
     *     ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService::setSearchDeadlineHr()}):
     *     `nextPageToken` goes on behind the last item checked
     */
    public bool $isCutByDeadline = false;

    /**
     * @var string[] Per item of a search inside the roots, in order: the continuation that starts the search AT that
     *     item ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService::searchInsideRoots()}).
     *     A caller that stops working through the items (its own deadline) continues there instead of behind the last.
     */
    public array $continuationTokensBeforeItems = [];
}
