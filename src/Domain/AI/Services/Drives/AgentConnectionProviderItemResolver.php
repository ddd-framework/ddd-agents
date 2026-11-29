<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentConnectionItemReferences;

/**
 * Optional for an {@see AgentDriveReferenceResolver}: finds which connected drives of the call know a bare provider
 * item id (a Google file id a tool answered), so a connection tool resolves it without `connection` when only one
 * connection holds it.
 */
interface AgentConnectionProviderItemResolver
{
    /** The known items with this provider id in the spaces the call reaches, each with its reference (`external/<id>`); empty = none known */
    public function findConnectionItemsOfProviderItem(string $providerItemId, AgentToolCallProvenance $callProvenance): AgentConnectionItemReferences;
}
