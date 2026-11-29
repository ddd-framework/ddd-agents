<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections;

use Psr\Http\Message\StreamInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The bytes an upload or a content replacement sends, opened right before the write from the step's
 * `contentReference` ({@see \DDD\Domain\AI\Listeners\Connections\AgentConnectionStepContentSource}): a stream (never
 * the whole file as one string), its exact size and its content type. The step closes the stream when it is done.
 */
#[Exclude]
class AgentConnectionStepContent
{
    public function __construct(
        public StreamInterface $stream,
        public int $sizeBytes,
        public string $contentType
    ) {
    }
}
