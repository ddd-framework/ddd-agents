<?php

declare(strict_types=1);

/**
 * How often one identical tool call (same tool, same arguments) is tried in a turn (read per key with
 * Config::getSetting() as `AI.toolCallRepeats.<key>`: an application's file at this path sets only the keys it changes;
 * a stage file may change them per stage). The repeat guard's own cap of 3 identical calls is fixed
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentRepeatedToolCallCheck::MAX_REPEATED_TOOL_CALLS}).
 *
 * `maxTemporaryRefusalsPerTurn`: the refusals for now an identical call may meet in one turn (a busy service, a busy
 *   shell, a limit of running work) before the next identical call is refused without running and the model is told
 *   to stop retrying and tell the owner or mark the item blocked
 *   ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentRepeatedToolCallCheck::findMaxTemporaryRefusalsPerTurn()}).
 *   A refusal for now escapes the repeat guard, so this bounds a cause that never heals; at least 1.
 */
return [
    'maxTemporaryRefusalsPerTurn' => 4,
];
