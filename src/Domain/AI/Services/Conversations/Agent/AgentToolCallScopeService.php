<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Infrastructure\Services\Service;

/**
 * The agent tool call that runs in this process right now, for code a tool reaches only through a port that carries
 * no call context — a {@see \DDD\Domain\Common\Services\Files\FileSource} asked by Core's `FileSourcesService` or by a
 * drive store's import. The executor enters the call before the tool body and leaves it after
 * ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::runToolBodyWithGatePass()}); a nested call restores the
 * outer one. Outside a tool call (an admin route, a console command) there is none, and a reader that needs one must
 * fail closed (the mail attachment source finds no file then).
 *
 * A reader may keep objects for the rest of the running call ({@see rememberForToolCall()}, e.g. bytes it read for
 * the facts and reads again for the copy); entering or leaving a call drops them, so nothing outlives its call.
 */
class AgentToolCallScopeService extends Service
{
    protected ?AgentToolCallProvenance $runningToolCallProvenance = null;

    /** @var array<string, object> What readers keep for the running call, by their key */
    protected array $rememberedObjectsByKey = [];

    /**
     * Marks `$agentToolCallProvenance` as the running call; returns the call that ran before (pass it to
     * {@see leaveToolCall()} in a `finally`).
     */
    public function enterToolCall(AgentToolCallProvenance $agentToolCallProvenance): ?AgentToolCallProvenance
    {
        $outerToolCallProvenance = $this->runningToolCallProvenance;
        $this->runningToolCallProvenance = $agentToolCallProvenance;
        $this->rememberedObjectsByKey = [];
        return $outerToolCallProvenance;
    }

    /** Ends the running call and restores the outer one `enterToolCall()` returned */
    public function leaveToolCall(?AgentToolCallProvenance $outerToolCallProvenance): void
    {
        $this->runningToolCallProvenance = $outerToolCallProvenance;
        $this->rememberedObjectsByKey = [];
    }

    /** The provenance of the agent tool call running now; null outside a tool call */
    public function findRunningToolCallProvenance(): ?AgentToolCallProvenance
    {
        return $this->runningToolCallProvenance;
    }

    /**
     * Keeps `$rememberedObject` under `$key` until the running call ends; outside a call nothing is kept. At most
     * `$maximumEntriesOfPrefix` objects whose keys start with `$keyPrefix` are kept (the oldest goes first).
     */
    public function rememberForToolCall(string $key, object $rememberedObject, string $keyPrefix = '', int $maximumEntriesOfPrefix = PHP_INT_MAX): void
    {
        if ($this->runningToolCallProvenance === null) {
            return;
        }
        unset($this->rememberedObjectsByKey[$key]);
        $this->rememberedObjectsByKey[$key] = $rememberedObject;
        $keysOfPrefix = [];
        foreach (array_keys($this->rememberedObjectsByKey) as $rememberedKey) {
            if (str_starts_with((string)$rememberedKey, $keyPrefix)) {
                $keysOfPrefix[] = (string)$rememberedKey;
            }
        }
        while (count($keysOfPrefix) > $maximumEntriesOfPrefix) {
            unset($this->rememberedObjectsByKey[array_shift($keysOfPrefix)]);
        }
    }

    /** What {@see rememberForToolCall()} kept under `$key` in the running call; null otherwise */
    public function findRememberedForToolCall(string $key): ?object
    {
        return $this->rememberedObjectsByKey[$key] ?? null;
    }
}
