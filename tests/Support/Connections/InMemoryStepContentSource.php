<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent;
use DDD\Domain\AI\Listeners\Connections\AgentConnectionStepContentSource;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/** The bytes of `testBlob/<name>` references, held in memory; a reference that is not released is refused */
class InMemoryStepContentSource implements AgentConnectionStepContentSource
{
    public const string REFERENCE_PREFIX = 'testBlob/';

    /** @var array<string, string> reference => bytes */
    public array $contentByReference = [];

    /** @var string[] references that exist but are not released */
    public array $blockedReferences = [];

    /** @var string[] the references opened, oldest first */
    public array $openedReferences = [];

    /** @var StreamInterface[] the streams handed out */
    public array $openedStreams = [];

    public function supportsStepContentReference(string $contentReference): bool
    {
        return str_starts_with($contentReference, self::REFERENCE_PREFIX);
    }

    public function openStepContent(string $contentReference, AgentConnectionOperation $agentConnectionOperation): AgentConnectionStepContent
    {
        if (in_array($contentReference, $this->blockedReferences, true) || !isset($this->contentByReference[$contentReference])) {
            throw new AgentConnectionRefusedException("The content $contentReference is not released.");
        }
        $this->openedReferences[] = $contentReference;
        $stream = Utils::streamFor($this->contentByReference[$contentReference]);
        $this->openedStreams[] = $stream;
        return new AgentConnectionStepContent($stream, strlen($this->contentByReference[$contentReference]), 'text/plain');
    }
}
