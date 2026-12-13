<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Diagnostics;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The prompt-cache DIFF of one conversation: for every model call, WHERE its request first differs from
 * the previous call's — the `tools` array, the system content (and its first changed segment), or which wire message —
 * plus the provider's cache credit, the send gap and a CAUSE classification, so the mutations that bust the cache can
 * be counted by class instead of guessed. Every call's light snapshot carries a hash per system segment and one of the
 * tools ({@see RequestSnapshot::$systemSegmentHashes}); the wire-message diff needs the debug payload
 * (`contextRetentionSettings.storeRequestSnapshot`). Pure over the loaded messages (no repo, no model call);
 * a console command of the application renders it.
 *
 * @phpstan-consistent-constructor
 */
class PromptCacheDiffReport extends ValueObject
{
    public const string CAUSE_FIRST_CALL = 'firstCall';
    public const string CAUSE_APPEND = 'append';
    public const string CAUSE_SYSTEM = 'system';
    public const string CAUSE_TOOLS = 'tools';
    public const string CAUSE_OWNER_MESSAGE_REWRITE = 'ownerMessageRewrite';
    public const string CAUSE_RESULT_STUB = 'resultStub';
    public const string CAUSE_ARGUMENT_STUB = 'argumentStub';
    /** A finished bulk call of an earlier turn went on the wire as one line ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolCompactedAfterTurn}) */
    public const string CAUSE_BULK_CALL_COMPACTED = 'bulkCallCompacted';
    public const string CAUSE_HISTORY_REWRITE = 'historyRewrite';
    /** A tool result of the history changed (not by the clearing stub) — on the Messages API it sits in a user message. */
    public const string CAUSE_TOOL_RESULT_REWRITE = 'toolResultRewrite';
    /**
     * A tool result that sent its pictures on the previous call sends fewer (the dropped marker instead): a later
     * picture took its place under the cap, or the bytes could not be produced again (no transient carry, no durable
     * store, a spool on a process-local cache).
     */
    public const string CAUSE_PICTURE_LEFT_WIRE = 'pictureLeftWire';
    /** System and tools unchanged, no payload to diff the wire messages (a call without the debug snapshot). */
    public const string CAUSE_SYSTEM_AND_TOOLS_UNCHANGED = 'systemAndToolsUnchanged';
    /**
     * The top-level tools and the system content unchanged, a new `additional_tools` item appended to the
     * history (an append-only skill load) — the earlier prefix stays cached.
     */
    public const string CAUSE_TOOLS_APPENDED = 'toolsAppended';
    /**
     * The system content and the top-level tools unchanged, the reasoning cut of the carry-over `capped` moved
     * ({@see RequestSnapshot::$previousReasoningCutFromMessageIndex} differs from the previous call's): the steps below
     * the new cut lost their reasoning items, so the history changes at the oldest of them.
     */
    public const string CAUSE_REASONING_CUT_MOVED = 'reasoningCutMoved';

    /** @var array<int, array<string, mixed>> one row per snapshot-bearing model call */
    public array $rows = [];

    public int $calls = 0;
    public int $inputTokens = 0;
    public int $cachedInputTokens = 0;
    public int $zeroCreditCalls = 0;

    /** @var int The prompt-cache tokens the calls wrote, summed */
    public int $cacheWriteTokens = 0;

    /**
     * @var int The tokens calls wrote AGAIN that the call before them had in the cache already (an expired or evicted
     *      prefix: {@see countRewrittenCacheTokens()}), summed
     */
    public int $cacheRewrittenTokens = 0;

    /** @var int The calls that re-wrote cached tokens */
    public int $cacheRewriteCalls = 0;

    /**
     * The tokens a call wrote again that the call before it had in the cache: what the previous call read plus what it
     * wrote is the prefix that should still be cached; what this call reads short of it and writes instead is re-written
     * (at most what it wrote). 0 for the first call. A re-write after a long gap is an expired cache entry.
     */
    public static function countRewrittenCacheTokens(?int $previousCachedInputTokens, ?int $previousCacheWriteTokens, int $cachedInputTokens, int $cacheWriteTokens): int
    {
        if ($previousCachedInputTokens === null || $cacheWriteTokens <= 0) {
            return 0;
        }
        $previouslyCachedPrefixTokens = $previousCachedInputTokens + (int)$previousCacheWriteTokens;
        return max(0, min($cacheWriteTokens, $previouslyCachedPrefixTokens - $cachedInputTokens));
    }
    /** @var array<string, int> cause → number of calls whose first diff has that cause */
    public array $callsByCause = [];
    /** @var array<string, int> cause → cached tokens credited on those calls */
    public array $cachedByCause = [];
    /** @var array<string, int> cause → input tokens of those calls */
    public array $inputByCause = [];

    /** @var array<string, int> state-epoch start cause (`AgentStateEpoch::CAUSE_*`) → number of calls that started an epoch */
    public array $stateEpochStartsByCause = [];

    /** @var array<string, int> state-note kind → number of notes the calls delivered */
    public array $stateNotesByKind = [];

    /** The characters of every state note the calls delivered (each note is sent once, then cached). */
    public int $stateNoteChars = 0;

    /** The thinking blocks the provider dropped from the requests of the calls on the Messages API. */
    public int $droppedThinkingBlocks = 0;

    /** @var int|null The median wire build time (ms) of the calls that sent tool-result pictures */
    public ?int $wireBuildMsP50WithImages = null;

    /** @var int|null The 95th percentile wire build time (ms) of the calls that sent tool-result pictures */
    public ?int $wireBuildMsP95WithImages = null;

    /** @var int|null The median wire build time (ms) of the calls without pictures */
    public ?int $wireBuildMsP50WithoutImages = null;

    /** @var int|null The 95th percentile wire build time (ms) of the calls without pictures */
    public ?int $wireBuildMsP95WithoutImages = null;

    /** @var int Pictures the picture store found in L1 (process cache), all calls */
    public int $toolCallImageProcessCacheHits = 0;

    /** @var int Pictures the picture store found in L2 (shared cache), all calls */
    public int $toolCallImageSharedCacheHits = 0;

    /** @var int Pictures the picture store found in L3 (object store), all calls */
    public int $toolCallImageObjectStoreHits = 0;

    /** @var int Pictures the picture store found nowhere, all calls */
    public int $toolCallImageMisses = 0;

    /** @var int[] the wire build times of the calls with pictures — the input of the percentiles, never serialized */
    protected array $wireBuildMsOfCallsWithImages = [];

    /** @var int[] the wire build times of the calls without pictures */
    protected array $wireBuildMsOfCallsWithoutImages = [];

    /** Cache hit share over every call, 0–100. */
    public function hitPercent(): int
    {
        return $this->inputTokens > 0 ? (int)round(100 * $this->cachedInputTokens / $this->inputTokens) : 0;
    }

    /** The report over a conversation's messages (chronological). */
    public static function fromMessages(AIConversationMessages $messages): static
    {
        $report = new static();
        $previousSnapshot = null;
        $previousRegions = null;
        $previousCachedInputTokens = null;
        $previousCacheWriteTokens = null;
        foreach ($messages->getElements() as $message) {
            $snapshot = isset($message->requestSnapshot) ? $message->requestSnapshot : null;
            if ($snapshot === null) {
                continue;
            }
            $report->addWireBuildAndPictureStoreFigures($snapshot);
            $currentRegions = self::regionsOfSnapshot($snapshot);
            if ($currentRegions === null && $snapshot->systemSegmentHashes === null) {
                continue;
            }
            $sentAt = $snapshot->sentAt ?? null;
            $previousSentAt = $previousSnapshot?->sentAt;
            $rawResponse = json_decode((string)($snapshot->rawResponseJson ?? ''), true);
            $provider = is_array($rawResponse) ? ($rawResponse['provider'] ?? null) : null;
            $row = [
                'index' => $message->indexInConversation ?? null,
                'inputTokens' => (int)($message->inputTokens ?? 0),
                'cachedInputTokens' => (int)($message->cachedInputTokens ?? 0),
                'cacheWriteTokens' => (int)($message->cacheWriteTokens ?? 0),
                'provider' => is_string($provider) ? $provider : null,
                'gapSeconds' => ($sentAt !== null && $previousSentAt !== null) ? max(0, $sentAt->getTimestamp() - $previousSentAt->getTimestamp()) : null,
                'toolsChanged' => false,
                'toolsAppended' => false,
                'systemChanged' => false,
                'firstChangedSystemSegment' => null,
                'firstDiff' => null,
                'cause' => self::CAUSE_FIRST_CALL,
                // the state epoch of the call, the cause when it started one, and the notes it delivered
                'stateEpochStartIndex' => $snapshot->stateEpochStartIndex,
                'stateEpochCause' => $snapshot->stateEpochCause,
                'stateNoteKinds' => array_values(array_map(static fn (array $stateDelta): string => (string)($stateDelta['kind'] ?? '?'), $snapshot->stateDeltas ?? [])),
                // the Messages API: the thinking tokens of the answer and the thinking blocks the provider dropped from
                // the request (null on another wire API)
                'thinkingTokens' => $snapshot->wireApi === RunSettings::AGENT_WIRE_API_MESSAGES ? $snapshot->wireReasoningTokens : null,
                'droppedThinkingBlocks' => $snapshot->wireApi === RunSettings::AGENT_WIRE_API_MESSAGES ? $snapshot->countDroppedThinkingBlocks() : null,
            ];
            $report->droppedThinkingBlocks += (int)$row['droppedThinkingBlocks'];
            $row['rewrittenTokens'] = self::countRewrittenCacheTokens($previousCachedInputTokens, $previousCacheWriteTokens, $row['cachedInputTokens'], $row['cacheWriteTokens']);
            $previousCachedInputTokens = $row['cachedInputTokens'];
            $previousCacheWriteTokens = $row['cacheWriteTokens'];
            $report->cacheWriteTokens += $row['cacheWriteTokens'];
            if ($row['rewrittenTokens'] > 0) {
                $report->cacheRewrittenTokens += $row['rewrittenTokens'];
                $report->cacheRewriteCalls++;
            }
            if ($previousSnapshot !== null) {
                $row['firstChangedSystemSegment'] = self::firstChangedSystemSegment($previousSnapshot->systemSegmentHashes, $snapshot->systemSegmentHashes);
                $row['toolsChanged'] = $previousSnapshot->toolsHash !== null && $snapshot->toolsHash !== null
                    ? $previousSnapshot->toolsHash !== $snapshot->toolsHash
                    : ($previousRegions !== null && $currentRegions !== null && $previousRegions->tools !== $currentRegions->tools);
                $row['systemChanged'] = $previousSnapshot->systemSegmentHashes !== null && $snapshot->systemSegmentHashes !== null
                    ? $previousSnapshot->systemSegmentHashes !== $snapshot->systemSegmentHashes
                    : ($previousRegions !== null && $currentRegions !== null && $previousRegions->system !== $currentRegions->system);
                if ($previousRegions !== null && $currentRegions !== null) {
                    $firstMessageDifference = self::firstMessageDiff($previousRegions->messages, $currentRegions->messages);
                    if ($firstMessageDifference !== null) {
                        $firstMessageDifference->rowIndex = self::findRowIndexOfDifference(
                            $previousRegions->messages[$firstMessageDifference->position] ?? null,
                            $currentRegions->messages[$firstMessageDifference->position] ?? null,
                            $messages
                        );
                    }
                    $row['firstDiff'] = $firstMessageDifference?->toReportArray();
                    $row['cause'] = self::classify($row['systemChanged'], $row['toolsChanged'], $firstMessageDifference);
                } else {
                    $row['cause'] = $row['systemChanged']
                        ? self::CAUSE_SYSTEM
                        : ($row['toolsChanged'] ? self::CAUSE_TOOLS : self::CAUSE_SYSTEM_AND_TOOLS_UNCHANGED);
                }
                // an appended `additional_tools` item with the system content and the top-level tools
                // unchanged. The first wire difference of the call after a load is usually a CHANGE, not an append: the
                // previous call's input ended on the volatile tail where this call has the load's items
                // — a generic history rewrite there is the append; a named stub or owner rewrite keeps its cause.
                $row['toolsAppended'] = $snapshot->appendedToolsHash !== null && $snapshot->appendedToolsHash !== $previousSnapshot->appendedToolsHash;
                if ($row['toolsAppended'] && !$row['systemChanged'] && !$row['toolsChanged']
                    && in_array($row['cause'], [self::CAUSE_APPEND, self::CAUSE_SYSTEM_AND_TOOLS_UNCHANGED, self::CAUSE_HISTORY_REWRITE], true)
                ) {
                    $row['cause'] = self::CAUSE_TOOLS_APPENDED;
                }
                // a moved reasoning cut names itself instead of the generic causes (without a payload: system and tools
                // unchanged; with one: a history rewrite at the assistant entry of the oldest cut step)
                if ($previousSnapshot->previousReasoningCutFromMessageIndex !== null && $snapshot->previousReasoningCutFromMessageIndex !== null
                    && $previousSnapshot->previousReasoningCutFromMessageIndex !== $snapshot->previousReasoningCutFromMessageIndex
                    && in_array($row['cause'], [self::CAUSE_SYSTEM_AND_TOOLS_UNCHANGED, self::CAUSE_HISTORY_REWRITE], true)
                ) {
                    $row['cause'] = self::CAUSE_REASONING_CUT_MOVED;
                }
            }
            $report->rows[] = $row;
            $report->calls++;
            $report->inputTokens += $row['inputTokens'];
            $report->cachedInputTokens += $row['cachedInputTokens'];
            if ($row['cachedInputTokens'] === 0) {
                $report->zeroCreditCalls++;
            }
            $report->callsByCause[$row['cause']] = ($report->callsByCause[$row['cause']] ?? 0) + 1;
            $report->cachedByCause[$row['cause']] = ($report->cachedByCause[$row['cause']] ?? 0) + $row['cachedInputTokens'];
            $report->inputByCause[$row['cause']] = ($report->inputByCause[$row['cause']] ?? 0) + $row['inputTokens'];
            if ($snapshot->stateEpochCause !== null) {
                $report->stateEpochStartsByCause[$snapshot->stateEpochCause] = ($report->stateEpochStartsByCause[$snapshot->stateEpochCause] ?? 0) + 1;
            }
            foreach ($snapshot->stateDeltas ?? [] as $stateDelta) {
                $stateNoteKind = (string)($stateDelta['kind'] ?? '?');
                $report->stateNotesByKind[$stateNoteKind] = ($report->stateNotesByKind[$stateNoteKind] ?? 0) + 1;
                $report->stateNoteChars += mb_strlen((string)($stateDelta['text'] ?? ''));
            }
            $previousSnapshot = $snapshot;
            $previousRegions = $currentRegions;
        }
        $report->wireBuildMsP50WithImages = self::percentileOf($report->wireBuildMsOfCallsWithImages, 50);
        $report->wireBuildMsP95WithImages = self::percentileOf($report->wireBuildMsOfCallsWithImages, 95);
        $report->wireBuildMsP50WithoutImages = self::percentileOf($report->wireBuildMsOfCallsWithoutImages, 50);
        $report->wireBuildMsP95WithoutImages = self::percentileOf($report->wireBuildMsOfCallsWithoutImages, 95);
        return $report;
    }

    /**
     * Adds a call's wire build time (`loopStepOverheadMs.wire`) to the times with or without pictures and its picture
     * store counts to the report's sums.
     */
    protected function addWireBuildAndPictureStoreFigures(RequestSnapshot $snapshot): void
    {
        $wireBuildMs = $snapshot->loopStepOverheadMs['wire'] ?? null;
        if (is_int($wireBuildMs)) {
            if (($snapshot->toolResultImagesOnWire ?? 0) > 0) {
                $this->wireBuildMsOfCallsWithImages[] = $wireBuildMs;
            } else {
                $this->wireBuildMsOfCallsWithoutImages[] = $wireBuildMs;
            }
        }
        $this->toolCallImageProcessCacheHits += (int)$snapshot->toolCallImageProcessCacheHits;
        $this->toolCallImageSharedCacheHits += (int)$snapshot->toolCallImageSharedCacheHits;
        $this->toolCallImageObjectStoreHits += (int)$snapshot->toolCallImageObjectStoreHits;
        $this->toolCallImageMisses += (int)$snapshot->toolCallImageMisses;
    }

    /**
     * The nearest-rank percentile of a list of times; null for an empty list.
     *
     * @param int[] $values
     */
    public static function percentileOf(array $values, int $percentile): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $rank = (int)ceil($percentile / 100 * count($values));
        return $values[max(0, min(count($values) - 1, $rank - 1))];
    }

    /**
     * The segment type of the first system segment whose hash differs between two calls (`LOADED_SKILLS`), or of the
     * first one only one of them has; null when they are equal or a call has no hashes.
     *
     * @param string[]|null $previousSystemSegmentHashes
     * @param string[]|null $currentSystemSegmentHashes
     */
    protected static function firstChangedSystemSegment(?array $previousSystemSegmentHashes, ?array $currentSystemSegmentHashes): ?string
    {
        if ($previousSystemSegmentHashes === null || $currentSystemSegmentHashes === null) {
            return null;
        }
        $count = max(count($previousSystemSegmentHashes), count($currentSystemSegmentHashes));
        for ($position = 0; $position < $count; $position++) {
            $previousSegmentHash = $previousSystemSegmentHashes[$position] ?? null;
            $currentSegmentHash = $currentSystemSegmentHashes[$position] ?? null;
            if ($previousSegmentHash !== $currentSegmentHash) {
                return strstr((string)($currentSegmentHash ?? $previousSegmentHash), ':', true) ?: null;
            }
        }
        return null;
    }

    /**
     * The regions of a snapshot's debug payload; null when the call stored none.
     *
     * @param RequestSnapshot $snapshot
     * @return PromptCacheRequestRegions|null
     */
    protected static function regionsOfSnapshot(RequestSnapshot $snapshot): ?PromptCacheRequestRegions
    {
        $sentPayloadJson = $snapshot->sentPayloadJson ?? null;
        if ($sentPayloadJson === null || $sentPayloadJson === '') {
            return null;
        }
        $decoded = json_decode($sentPayloadJson, true);
        $body = is_array($decoded) ? ($decoded['body'] ?? $decoded) : [];
        return self::regionsOf(is_array($body) ? $body : []);
    }

    /**
     * The three cache regions of a sent body: the tools array (as JSON), the system content, the wire messages after it.
     * The system content and every message are compared by their TEXT: a content-parts array of text parts reads as
     * the joined text and a `prompt_cache_breakpoint` marker is dropped — the breakpoint moves to the newest stable
     * message on every call, so the message that carried it last time is not a change.
     *
     * @param array<string, mixed> $body
     * @return PromptCacheRequestRegions
     */
    protected static function regionsOf(array $body): PromptCacheRequestRegions
    {
        // a Responses body carries `input` items — the first `developer` message is the system content
        $wireMessages = is_array($body['messages'] ?? null) ? array_values($body['messages']) : (is_array($body['input'] ?? null) ? array_values($body['input']) : []);
        $system = '';
        $tools = $body['tools'] ?? [];
        if (array_key_exists('system', $body)) {
            // a Messages body: the system content is a top-level key, a `role: "system"` message is part of the history,
            // and a tool declared with `defer_loading` was appended by a skill load (no change of the tool set)
            $systemContent = self::normaliseContent($body['system']);
            $system = is_string($systemContent) ? $systemContent : (string)json_encode($systemContent);
            $tools = is_array($tools) ? RequestSnapshot::withoutDeferredTools($tools) : $tools;
        } elseif ($wireMessages !== [] && in_array($wireMessages[0]['role'] ?? null, ['system', 'developer'], true)) {
            $systemContent = self::normaliseContent($wireMessages[0]['content'] ?? '');
            $system = is_string($systemContent) ? $systemContent : (string)json_encode($systemContent);
            array_shift($wireMessages);
        }
        foreach ($wireMessages as $position => $wireMessage) {
            if (is_array($wireMessage) && array_key_exists('content', $wireMessage)) {
                $wireMessages[$position]['content'] = self::normaliseContent($wireMessage['content']);
            }
            if (is_array($wireMessage) && is_array($wireMessage['output'] ?? null)) {
                $wireMessages[$position]['output'] = self::normaliseContent($wireMessage['output']);
            }
        }
        return PromptCacheRequestRegions::forToolsSystemAndMessages(
            (string)json_encode($tools, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $system,
            $wireMessages
        );
    }

    /** A message content without its cache markers: text parts only → the joined text; other parts keep their shape. */
    protected static function normaliseContent(mixed $content): mixed
    {
        if (!is_array($content)) {
            return $content;
        }
        $contentText = '';
        $isTextOnly = true;
        foreach ($content as $partPosition => $contentPart) {
            if (!is_array($contentPart)) {
                $isTextOnly = false;
                continue;
            }
            unset($content[$partPosition]['prompt_cache_breakpoint'], $content[$partPosition]['cache_control']);
            if (in_array($contentPart['type'] ?? null, ['text', 'input_text', 'output_text'], true)) {
                $contentText .= (string)($contentPart['text'] ?? '');
            } else {
                $isTextOnly = false;
            }
        }
        return $isTextOnly ? $contentText : $content;
    }

    /**
     * The first wire message that differs between two calls: its position, role, whether it is an APPEND (the previous
     * call had no message there) or a CHANGE of an existing one, and a short head of the new content.
     *
     * @param list<array<string, mixed>> $previous
     * @param list<array<string, mixed>> $current
     * @return PromptCacheMessageDifference|null null = identical up to the previous length
     */
    protected static function firstMessageDiff(array $previous, array $current): ?PromptCacheMessageDifference
    {
        $count = max(count($previous), count($current));
        for ($position = 0; $position < $count; $position++) {
            $before = $previous[$position] ?? null;
            $after = $current[$position] ?? null;
            if ($before === $after) {
                continue;
            }
            $subject = $after ?? $before ?? [];
            $content = $subject['content'] ?? ($subject['output'] ?? ($subject['tool_calls'][0]['function']['name'] ?? ($subject['name'] ?? '')));
            $head = is_string($content) ? $content : self::buildPartsHead($content);
            $previousPictureCount = $before !== null ? self::countPictures($before) : 0;
            $currentPictureCount = $after !== null ? self::countPictures($after) : 0;
            return PromptCacheMessageDifference::forPosition(
                $position,
                // a Responses item without a role (function_call / function_call_output) reads as its type
                (string)($subject['role'] ?? ($subject['type'] ?? '?')),
                $before === null
                    ? PromptCacheMessageDifference::KIND_APPEND
                    : ($after === null ? PromptCacheMessageDifference::KIND_REMOVED : PromptCacheMessageDifference::KIND_CHANGE),
                mb_substr(preg_replace('/\s+/', ' ', $head) ?? $head, 0, 80),
                self::holdsAToolResult($subject),
                $before !== null && $after !== null && $currentPictureCount < $previousPictureCount
            );
        }
        return null;
    }

    /**
     * The row the first differing part of a wire message renders: within a message of parts (on the Messages API one
     * message holds many rows' blocks) the first part that differs, else the whole message; the row is the one of the
     * tool call whose id the part holds (`tool_use`, `tool_result`, a Chat call or result, a Responses item) or the
     * signal row whose `[SIGNAL:<source>] <text>` it holds. Null when no row can be named.
     *
     * @param array<string, mixed>|null $previousMessage
     * @param array<string, mixed>|null $currentMessage
     */
    public static function findRowIndexOfDifference(?array $previousMessage, ?array $currentMessage, AIConversationMessages $messages): ?int
    {
        $subject = $currentMessage ?? $previousMessage;
        if ($subject === null) {
            return null;
        }
        $previousParts = is_array($previousMessage['content'] ?? null) ? array_values($previousMessage['content']) : null;
        $currentParts = is_array($currentMessage['content'] ?? null) ? array_values($currentMessage['content']) : null;
        if ($currentParts !== null) {
            foreach ($currentParts as $partPosition => $currentPart) {
                if ($previousParts !== null && ($previousParts[$partPosition] ?? null) === $currentPart) {
                    continue;
                }
                $subject = is_array($currentPart) ? $currentPart : ['text' => (string)$currentPart];
                break;
            }
        }
        $toolCallIds = self::collectToolCallIds($subject);
        $signalText = is_string($subject['content'] ?? null) ? $subject['content'] : (is_string($subject['text'] ?? null) ? $subject['text'] : null);
        $rowIndex = null;
        foreach ($messages->getElements() as $message) {
            $messageIndex = $message->indexInConversation ?? null;
            if ($messageIndex === null) {
                continue;
            }
            $toolCallId = isset($message->toolCall) ? (string)($message->toolCall->toolCallId ?? '') : '';
            $matches = ($toolCallId !== '' && in_array($toolCallId, $toolCallIds, true))
                || ($toolCallIds === [] && $signalText !== null && ($message->messageType ?? null) === AIConversationMessage::MESSAGE_SIGNAL
                    && str_contains($signalText, '[SIGNAL:' . ($message->signalSource ?? 'UNKNOWN') . '] ' . ($message->message ?? '')));
            if ($matches && ($rowIndex === null || $messageIndex < $rowIndex)) {
                $rowIndex = $messageIndex;
            }
        }
        return $rowIndex;
    }

    /**
     * The tool call ids a wire message or part holds, on any of the three wires.
     *
     * @param array<string, mixed> $wirePart
     * @return string[]
     */
    protected static function collectToolCallIds(array $wirePart): array
    {
        $toolCallIds = [];
        foreach (['tool_call_id', 'tool_use_id', 'call_id'] as $idKey) {
            if (is_string($wirePart[$idKey] ?? null)) {
                $toolCallIds[] = $wirePart[$idKey];
            }
        }
        if (($wirePart['type'] ?? null) === 'tool_use' && is_string($wirePart['id'] ?? null)) {
            $toolCallIds[] = $wirePart['id'];
        }
        foreach ((array)($wirePart['tool_calls'] ?? []) as $chatToolCall) {
            if (is_array($chatToolCall) && is_string($chatToolCall['id'] ?? null)) {
                $toolCallIds[] = $chatToolCall['id'];
            }
        }
        foreach (is_array($wirePart['content'] ?? null) ? $wirePart['content'] : [] as $innerPart) {
            if (is_array($innerPart)) {
                $toolCallIds = [...$toolCallIds, ...self::collectToolCallIds($innerPart)];
            }
        }
        return array_values(array_unique($toolCallIds));
    }

    /** The number of picture parts in one wire message (Chat `image_url`, Messages `image`, Responses `input_image`). */
    protected static function countPictures(mixed $wireMessage): int
    {
        if (!is_array($wireMessage)) {
            return 0;
        }
        $pictureCount = in_array($wireMessage['type'] ?? null, ['image', 'image_url', 'input_image'], true) ? 1 : 0;
        foreach ($wireMessage as $innerValue) {
            $pictureCount += self::countPictures($innerValue);
        }
        return $pictureCount;
    }

    /** Whether one wire message holds a tool result, on any of the three wires. */
    protected static function holdsAToolResult(array $wireMessage): bool
    {
        if (($wireMessage['role'] ?? null) === 'tool' || ($wireMessage['type'] ?? null) === 'function_call_output') {
            return true;
        }
        foreach (is_array($wireMessage['content'] ?? null) ? $wireMessage['content'] : [] as $contentPart) {
            if (is_array($contentPart) && ($contentPart['type'] ?? null) === 'tool_result') {
                return true;
            }
        }
        return false;
    }

    /**
     * The CAUSE of a call's first difference — the class the cache measurements count.
     *
     * @param bool $systemChanged
     * @param bool $toolsChanged
     * @param PromptCacheMessageDifference|null $firstMessageDifference
     * @return string
     */
    protected static function classify(bool $systemChanged, bool $toolsChanged, ?PromptCacheMessageDifference $firstMessageDifference): string
    {
        if ($systemChanged) {
            return self::CAUSE_SYSTEM;
        }
        if ($firstMessageDifference === null) {
            return $toolsChanged ? self::CAUSE_TOOLS : self::CAUSE_APPEND;
        }
        if ($firstMessageDifference->isAppend()) {
            return $toolsChanged ? self::CAUSE_TOOLS : self::CAUSE_APPEND;
        }
        $head = $firstMessageDifference->head;
        if ($firstMessageDifference->picturesLeftTheWire) {
            return self::CAUSE_PICTURE_LEFT_WIRE;
        }
        if ((in_array($firstMessageDifference->role, ['assistant', 'function_call'], true) && str_contains($head, '"compacted":true'))
            || (in_array($firstMessageDifference->role, ['tool', 'function_call_output'], true) && str_contains($head, ', an earlier turn: '))
        ) {
            return self::CAUSE_BULK_CALL_COMPACTED;
        }
        if (in_array($firstMessageDifference->role, ['tool', 'function_call_output'], true) && str_starts_with($head, '[earlier tool result cleared')) {
            return self::CAUSE_RESULT_STUB;
        }
        if ($firstMessageDifference->changesAToolResult) {
            return str_contains($head, '[earlier tool result cleared') ? self::CAUSE_RESULT_STUB : self::CAUSE_TOOL_RESULT_REWRITE;
        }
        if (in_array($firstMessageDifference->role, ['assistant', 'function_call'], true) && str_contains($head, '"superseded"')) {
            return self::CAUSE_ARGUMENT_STUB;
        }
        if ($firstMessageDifference->role === 'user' && !str_starts_with($head, '[SIGNAL')) {
            return self::CAUSE_OWNER_MESSAGE_REWRITE;
        }
        return $toolsChanged ? self::CAUSE_TOOLS : self::CAUSE_HISTORY_REWRITE;
    }

    /**
     * The head text of a parts content (a Responses `input_text` array, also every tool result): the joined part texts,
     * so a stubbed result still reads `[earlier tool result cleared…`; JSON only for parts without text.
     */
    public static function buildPartsHead(mixed $content): string
    {
        $partTexts = [];
        foreach (is_array($content) ? $content : [] as $contentPart) {
            if (is_array($contentPart) && isset($contentPart['text'])) {
                $partTexts[] = (string)$contentPart['text'];
            }
        }
        return $partTexts !== [] ? implode(' ', $partTexts) : (string)json_encode($content, JSON_UNESCAPED_UNICODE);
    }
}
