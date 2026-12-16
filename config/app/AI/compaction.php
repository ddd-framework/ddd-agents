<?php

declare(strict_types=1);

/**
 * The finalize compaction of idle conversations (read per key with Config::getSetting() as `AI.compaction.<key>`: an
 * application's file at this path sets only the keys it changes; a stage file may change them per stage).
 *
 * `finalizeMinMessages`: the fewest messages a finalized conversation needs for the completion pass (its compaction
 *   tree for the search within compactions, the episodic memory and the final summary); a shorter one gets only its
 *   summary refreshed. At least 1
 *   ({@see \DDD\Domain\AI\Services\Conversations\AIConversationCompactionService::getFinalizeMinMessages()}). The
 *   completion pass never shortens what the model reads when the conversation is resumed below the compaction
 *   threshold: its nodes are completion-only and the raw rows stay in the context.
 */
return [
    'finalizeMinMessages' => 6,
];
