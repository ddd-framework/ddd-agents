<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections\LockCache;

/** A provider read that answers its call number, so a test sees whether an answer came from the provider or the cache */
class CountingProviderReader
{
    public int $calls = 0;

    public function searchMails(string $query): string
    {
        $this->calls++;
        return "answer {$this->calls} for {$query}";
    }
}
