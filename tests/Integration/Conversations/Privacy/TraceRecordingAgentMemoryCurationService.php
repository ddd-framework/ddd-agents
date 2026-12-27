<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryCurationService;

/** The memory curation recording every trace line it writes (the developer trace is off in tests). */
class TraceRecordingAgentMemoryCurationService extends AgentMemoryCurationService
{
    /** @var string[] Every trace line: the event and its context as JSON */
    public array $traceLines = [];

    protected function aiTrace(string $event, array $context = []): void
    {
        $this->traceLines[] = $event . ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The context of the first trace line of `$event`, as JSON; null when none was written */
    public function findContextOfEvent(string $event): ?string
    {
        foreach ($this->traceLines as $traceLine) {
            if (str_starts_with($traceLine, $event . ' ')) {
                return substr($traceLine, strlen($event) + 1);
            }
        }
        return null;
    }
}
