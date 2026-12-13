<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Delegation;

/**
 * A set of model-less tool runs that ONE worker message runs side by side
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService}): the items one call of the parent
 * started and that report their ends in one line each (the sub-agent records with `reportsRunEndInOneLine`, e.g. the
 * pictures of `generateImageSet`). Named by the parent conversation and the producing call's id.
 *
 * Process state of the set run, never serialized or persisted, and therefore not a DDD value object.
 */
class AgentToolRunSet
{
    public function __construct(
        /** @var int The conversation that holds the set's `delegate` rows */
        public int $parentConversationId,
        /** @var string The id of the tool call that started the set (the records' `requestedByToolCallId`) */
        public string $producingToolCallId,
        /** @var string The tool every item runs (e.g. `generateImages`) */
        public string $itemToolName = ''
    ) {
    }

    /** The key of the set in this process (one run per set and process) */
    public function buildKey(): string
    {
        return $this->parentConversationId . ':' . $this->producingToolCallId;
    }
}
