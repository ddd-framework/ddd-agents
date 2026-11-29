<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\FileChanges;

use DDD\Infrastructure\ObjectStorage\BasicObjectStorage;
use RuntimeException;

/** An object store in memory; it can refuse every write. */
class InMemoryDiffObjectStorage implements BasicObjectStorage
{
    /** @var string[] the contents by key */
    public array $objects = [];

    /** @var string[] the content types by key */
    public array $contentTypes = [];

    public bool $refusesWrites = false;

    public function putObject(string $key, string $content, ?string $contentType = null): void
    {
        if ($this->refusesWrites) {
            throw new RuntimeException('the store is not reachable');
        }
        $this->objects[$key] = $content;
        $this->contentTypes[$key] = (string)$contentType;
    }

    public function getObjectContent(string $key): ?string
    {
        return $this->objects[$key] ?? null;
    }

    public function deleteObject(string $key): void
    {
        unset($this->objects[$key], $this->contentTypes[$key]);
    }

    public function objectExists(string $key): bool
    {
        return isset($this->objects[$key]);
    }
}
