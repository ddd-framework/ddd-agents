<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls;

use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentCallToolDelivery;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCalls;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The text of one model response without the tool calls the model echoed into it. A model sometimes writes a call as
 * visible text — `{"name":"<tool>","arguments":{…}}`, bare or in a fenced block, often followed by its own
 * commentary — and makes the same call for real in the same response. The loop stores the text without such an echo
 * ({@see \DDD\Domain\AI\Services\Conversations\AIConversationAgentService::appendTurn()}); pure, no repository contact.
 *
 * What counts as an echo: a JSON object in the text whose keys are `name` and either `arguments` (the form of
 * `call_tool`, Chat Completions and Responses) or `input` (the form of the Messages API), optionally with `type`, `id`
 * or `call_id`; the arguments are an object or a JSON string holding one; a `call_tool` echo stands for the call it
 * wraps. No other key shape is read (`tool`, `function`, `parameters` are no wire form of the package). A JSON object
 * nested inside another object is never a candidate.
 *
 * What is removed: an echo whose name AND arguments equal a real call of the same response — the arguments compared
 * as decoded JSON (key order does not count, list order does). With it go:
 * - the fenced block it opens (```` ```json ```` or ```` ``` ````), commentary inside that block included;
 * - for a bare echo that starts its paragraph, the rest of its line (the model's commentary attached to it), unless
 *   that rest holds another `{` or a fence; a following line is prose of its own and stays.
 * An echo inside running prose loses only its JSON; the prose around it stays. When nothing is removed the text stays
 * byte for byte; after a removal the whitespace at each cut is joined and the text trimmed.
 *
 * What stays: an echo whose name no call of the response has, or whose arguments differ from every call of that name —
 * recorded as a warning ({@see AgentEchoedToolCall::OUTCOME_KEPT_NOT_CALLED},
 * {@see AgentEchoedToolCall::OUTCOME_KEPT_ARGUMENTS_DIFFER}). Nothing of an echo is ever executed.
 *
 * @phpstan-consistent-constructor
 */
class AgentEchoedToolCallText extends ValueObject
{
    /** @var int A JSON object longer than this (bytes) is not read as an echo */
    public const int MAX_ECHO_BYTES = 65536;

    /**
     * @var int The bytes the brace matching may read for one text, all candidates together: a text full of braces that
     *     never close (code, a stray quote) would otherwise cost each `{` up to {@see MAX_ECHO_BYTES}. Past it the scan
     *     stops and the rest of the text stays as written.
     */
    public const int MAX_SCANNED_BYTES = 2097152;

    /** @var string[] The keys besides the name and the arguments an echo may carry */
    public const array OPTIONAL_ECHO_KEYS = ['type', 'id', 'call_id'];

    /** @var string[] The keys that carry the arguments of an echo, one of them per echo */
    public const array ARGUMENTS_KEYS = ['arguments', 'input'];

    /** @var string The text to store */
    public string $text = '';

    /** @var AgentEchoedToolCalls The echoes found, removed or kept, in the order of the text */
    public AgentEchoedToolCalls $echoedToolCalls;

    /** @var int Characters the stored text is shorter than the model's (whitespace joined at the cuts included) */
    public int $removedCharacterCount = 0;

    /**
     * @param string $modelText the response's text as the loop would store it
     * @param ToolCalls|null $toolCalls the real calls of the same response (none: every echo is kept and warned)
     */
    public static function fromModelText(string $modelText, ?ToolCalls $toolCalls): static
    {
        $agentEchoedToolCallText = new static();
        $agentEchoedToolCallText->text = $modelText;
        $agentEchoedToolCallText->echoedToolCalls = new AgentEchoedToolCalls();
        if (!str_contains($modelText, '{') || preg_match('/"name"\s*:/', $modelText) !== 1) {
            return $agentEchoedToolCallText;
        }
        // method-local: the byte ranges to cut, [start, end), in the order of the text
        $removalRanges = [];
        $searchOffset = 0;
        $scannedByteCount = 0;
        $textLength = strlen($modelText);
        while ($searchOffset < $textLength && ($openBraceOffset = strpos($modelText, '{', $searchOffset)) !== false) {
            if ($scannedByteCount >= static::MAX_SCANNED_BYTES) {
                break;
            }
            $closeBraceOffset = static::findClosingBraceOffset($modelText, $openBraceOffset);
            $scannedByteCount += ($closeBraceOffset ?? min($textLength, $openBraceOffset + static::MAX_ECHO_BYTES)) - $openBraceOffset + 1;
            if ($closeBraceOffset === null) {
                $searchOffset = $openBraceOffset + 1;
                continue;
            }
            // a JSON object nested in another one is never a candidate: the scan goes on after the outer object
            $searchOffset = $closeBraceOffset + 1;
            $echoedCall = static::decodeEchoedCall(substr($modelText, $openBraceOffset, $closeBraceOffset - $openBraceOffset + 1));
            if ($echoedCall === null) {
                continue;
            }
            $outcome = static::resolveOutcome($echoedCall, $toolCalls);
            $agentEchoedToolCall = AgentEchoedToolCall::create((string)$echoedCall->name, $outcome);
            $agentEchoedToolCallText->echoedToolCalls->add($agentEchoedToolCall);
            if (!$agentEchoedToolCall->isRemoved()) {
                continue;
            }
            $removalStart = $openBraceOffset;
            $removalEnd = $closeBraceOffset + 1;
            $fenceRange = static::findEnclosingFenceRange($modelText, $openBraceOffset, $closeBraceOffset);
            if ($fenceRange !== null) {
                [$removalStart, $removalEnd] = $fenceRange;
                $agentEchoedToolCall->removedWithFence = true;
            } elseif (static::startsParagraph($modelText, $openBraceOffset)) {
                $commentaryEnd = static::findAttachedCommentaryEnd($modelText, $removalEnd);
                if ($commentaryEnd > $removalEnd) {
                    $removalEnd = $commentaryEnd;
                    $agentEchoedToolCall->removedWithCommentary = true;
                }
            }
            $agentEchoedToolCall->removedCharacterCount = mb_strlen(substr($modelText, $removalStart, $removalEnd - $removalStart));
            $removalRanges[] = [$removalStart, $removalEnd];
            $searchOffset = max($searchOffset, $removalEnd);
        }
        if ($removalRanges === []) {
            return $agentEchoedToolCallText;
        }
        $remainingText = $modelText;
        foreach (array_reverse($removalRanges) as [$removalStart, $removalEnd]) {
            $remainingText = static::joinAtCut(substr($remainingText, 0, $removalStart), substr($remainingText, $removalEnd));
        }
        $remainingText = trim($remainingText);
        $agentEchoedToolCallText->text = $remainingText;
        $agentEchoedToolCallText->removedCharacterCount = mb_strlen($modelText) - mb_strlen($remainingText);
        return $agentEchoedToolCallText;
    }

    /** At least one echo was found (removed or kept): the loop records the turn event. */
    public function hasEchoes(): bool
    {
        return $this->echoedToolCalls->count() > 0;
    }

    /**
     * @return array<string, mixed> the payload of the turn event `echoedToolCallText`: the characters removed, whether
     *     the text is empty now, whether an echo was kept (the warning), and each echo
     */
    public function toTurnEventPayload(): array
    {
        return [
            'removedCharacterCount' => $this->removedCharacterCount,
            'textEmptied' => $this->echoedToolCalls->hasRemovedEchoes() && $this->text === '',
            'warning' => $this->echoedToolCalls->hasKeptEchoes(),
            'echoes' => $this->echoedToolCalls->toTurnEventList(),
        ];
    }

    /**
     * The offset of the brace that closes the JSON object opened at `$openBraceOffset` (strings and escapes skipped),
     * or null when it does not close within {@see MAX_ECHO_BYTES}.
     */
    protected static function findClosingBraceOffset(string $text, int $openBraceOffset): ?int
    {
        $depth = 0;
        $insideString = false;
        $scanEnd = min(strlen($text), $openBraceOffset + static::MAX_ECHO_BYTES);
        for ($offset = $openBraceOffset; $offset < $scanEnd; $offset++) {
            $character = $text[$offset];
            if ($insideString) {
                if ($character === '\\') {
                    $offset++;
                } elseif ($character === '"') {
                    $insideString = false;
                }
                continue;
            }
            if ($character === '"') {
                $insideString = true;
            } elseif ($character === '{') {
                $depth++;
            } elseif ($character === '}') {
                $depth--;
                if ($depth === 0) {
                    return $offset;
                }
            }
        }
        return null;
    }

    /**
     * The call a JSON object in the text stands for, or null when it is no echo of a call: the keys `name` and one of
     * {@see ARGUMENTS_KEYS} holding an object (or a JSON string of one), nothing else but {@see OPTIONAL_ECHO_KEYS}.
     */
    protected static function decodeEchoedCall(string $objectText): ?ToolCall
    {
        $decodedObject = json_decode($objectText, true, 64);
        if (!is_array($decodedObject) || array_is_list($decodedObject)) {
            return null;
        }
        $echoedName = $decodedObject['name'] ?? null;
        if (!is_string($echoedName) || trim($echoedName) === '') {
            return null;
        }
        $argumentsKeys = array_values(array_intersect(static::ARGUMENTS_KEYS, array_keys($decodedObject)));
        if (count($argumentsKeys) !== 1) {
            return null;
        }
        if (array_diff(array_keys($decodedObject), ['name', $argumentsKeys[0]], static::OPTIONAL_ECHO_KEYS) !== []) {
            return null;
        }
        $echoedArguments = $decodedObject[$argumentsKeys[0]];
        if (is_string($echoedArguments)) {
            $echoedArguments = json_decode($echoedArguments, true, 64);
        }
        if (!is_array($echoedArguments)) {
            // arguments that are no object (nor a JSON string of one) are no call form of any wire
            return null;
        }
        $echoedCall = new ToolCall();
        $echoedCall->name = trim($echoedName);
        $echoedCall->arguments = $echoedArguments;
        // a `call_tool` echo stands for the call it wraps, as the real call was unwrapped
        AgentCallToolDelivery::unwrapCall($echoedCall, []);
        return $echoedCall;
    }

    /** Removed when a real call has the same name and arguments; else kept, with the reason. */
    protected static function resolveOutcome(ToolCall $echoedCall, ?ToolCalls $toolCalls): string
    {
        $nameWasCalled = false;
        $canonicalEchoedArguments = static::canonicalizeArguments($echoedCall->arguments);
        foreach ($toolCalls?->getElements() ?? [] as $toolCall) {
            if (($toolCall->name ?? null) !== $echoedCall->name) {
                continue;
            }
            $nameWasCalled = true;
            if (static::canonicalizeArguments($toolCall->arguments) === $canonicalEchoedArguments) {
                return AgentEchoedToolCall::OUTCOME_REMOVED;
            }
        }
        return $nameWasCalled ? AgentEchoedToolCall::OUTCOME_KEPT_ARGUMENTS_DIFFER : AgentEchoedToolCall::OUTCOME_KEPT_NOT_CALLED;
    }

    /**
     * Decoded JSON in one order: the keys of every object sorted, lists kept in their order.
     *
     * @param array<array-key, mixed> $arguments
     * @return array<array-key, mixed>
     */
    protected static function canonicalizeArguments(array $arguments): array
    {
        foreach ($arguments as $argumentKey => $argumentValue) {
            if (is_array($argumentValue)) {
                $arguments[$argumentKey] = static::canonicalizeArguments($argumentValue);
            }
        }
        if (!array_is_list($arguments)) {
            ksort($arguments, SORT_STRING);
        }
        return $arguments;
    }

    /**
     * The byte range [start, end) of the fenced block the echo opens: an opening fence line (```` ``` ```` with an
     * optional language) right before the JSON, and the next closing fence line after it. Null when the JSON stands
     * in no fence or is not the first content of its fence.
     *
     * @return int[]|null
     */
    protected static function findEnclosingFenceRange(string $text, int $openBraceOffset, int $closeBraceOffset): ?array
    {
        $textBeforeEcho = substr($text, 0, $openBraceOffset);
        if (preg_match('/(?:^|\n)([ \t]*```[A-Za-z0-9_-]*[ \t]*\r?\n\s*)$/', $textBeforeEcho, $openingFenceMatch, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $fenceStart = (int)$openingFenceMatch[1][1];
        if (preg_match('/\n[ \t]*```[ \t]*(?:\r?\n|$)/', $text, $closingFenceMatch, PREG_OFFSET_CAPTURE, $closeBraceOffset + 1) !== 1) {
            return null;
        }
        $fenceEnd = (int)$closingFenceMatch[0][1] + strlen($closingFenceMatch[0][0]);
        return [$fenceStart, $fenceEnd];
    }

    /** Only whitespace stands between the start of the text or of the paragraph (a blank line) and the echo. */
    protected static function startsParagraph(string $text, int $openBraceOffset): bool
    {
        $textBeforeEcho = substr($text, 0, $openBraceOffset);
        if (trim($textBeforeEcho) === '') {
            return true;
        }
        return preg_match('/\n[ \t]*\r?\n\s*$/', $textBeforeEcho) === 1;
    }

    /**
     * The end of the commentary attached to an echo that starts its paragraph: the rest of its line (up to the next
     * line break or the end of the text). A following line, even of the same paragraph, is prose of its own and
     * stays. The echo's end when that rest holds another `{` or a fence — then it is kept.
     */
    protected static function findAttachedCommentaryEnd(string $text, int $echoEnd): int
    {
        $lineBreakOffset = strpos($text, "\n", $echoEnd);
        $lineEnd = $lineBreakOffset === false ? strlen($text) : $lineBreakOffset;
        if ($lineEnd > $echoEnd && $text[$lineEnd - 1] === "\r") {
            $lineEnd--;
        }
        $restOfLine = substr($text, $echoEnd, $lineEnd - $echoEnd);
        if (trim($restOfLine) === '' || str_contains($restOfLine, '{') || str_contains($restOfLine, '```')) {
            return $echoEnd;
        }
        return $lineEnd;
    }

    /**
     * The text left and right of a cut, joined: the spaces at the cut dropped; a paragraph break where the cut had
     * two or more line breaks around it, a line break for one, a space between two words of one line.
     */
    protected static function joinAtCut(string $textBeforeCut, string $textAfterCut): string
    {
        $leftPart = rtrim($textBeforeCut, " \t");
        $rightPart = ltrim($textAfterCut, " \t");
        $lineBreaksLeft = substr_count(substr($leftPart, strlen(rtrim($leftPart, "\r\n"))), "\n");
        $lineBreaksRight = substr_count(substr($rightPart, 0, strlen($rightPart) - strlen(ltrim($rightPart, "\r\n"))), "\n");
        $leftPart = rtrim($leftPart, " \t\r\n");
        $rightPart = ltrim($rightPart, " \t\r\n");
        if ($leftPart === '' || $rightPart === '') {
            return $leftPart . $rightPart;
        }
        $lineBreaks = $lineBreaksLeft + $lineBreaksRight;
        return $leftPart . ($lineBreaks >= 2 ? "\n\n" : ($lineBreaks === 1 ? "\n" : ' ')) . $rightPart;
    }
}
