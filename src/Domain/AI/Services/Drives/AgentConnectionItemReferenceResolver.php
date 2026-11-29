<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentConnectionItemReference;

/**
 * Optional for an {@see AgentDriveReferenceResolver}: its references name items of a connected drive, so the
 * connection tools (Docs, Sheets, Slides, comments, trash) take the reference `findFiles` answered
 * (`external/<id>`) in place of the provider's item id. The tools still check the item against the roots.
 */
interface AgentConnectionItemReferenceResolver
{
    /** The connection and provider item of the reference; null = not one of this resolver's references */
    public function resolveConnectionItemReference(string $reference, AgentToolCallProvenance $callProvenance): ?AgentConnectionItemReference;
}
