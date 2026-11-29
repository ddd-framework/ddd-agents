<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Listeners\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Where the bytes of an upload or a content replacement come from: a step carries only a `contentReference` (its
 * arguments are hashed and stored), and the domain that keeps the bytes opens them right before the write (a drive
 * for `driveBlob/<id>`). Registered by this tag (autoconfigured); the first source that supports a reference opens it,
 * a reference no source supports is refused.
 */
#[AutoconfigureTag(AgentConnectionStepContentSource::TAG)]
interface AgentConnectionStepContentSource
{
    public const string TAG = 'ai.connections.step_content_source';

    public function supportsStepContentReference(string $contentReference): bool;

    /**
     * @throws AgentConnectionRefusedException when the bytes are not released or not readable for that operation
     */
    public function openStepContent(string $contentReference, AgentConnectionOperation $agentConnectionOperation): AgentConnectionStepContent;
}
