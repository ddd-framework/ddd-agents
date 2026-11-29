<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallDecodedResult;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One run of a sub-agent as the trace shows it: its state, its times (usable for a lane on a time axis), how it ended
 * and what it cost. The tokens are those stamped on the run; a run stored before the stamp has none.
 */
class AgentTraceSubAgentRun extends ValueObject
{
    /** @var int The number of the run of its sub-agent, from 1 */
    public int $runNumber = 1;

    /** @var string The status of the run ({@see DelegationSubAgentRun}) */
    public string $status = DelegationSubAgentRun::STATUS_QUEUED;

    /** @var DateTime|null When the run was queued */
    public ?DateTime $queuedAt = null;

    /** @var DateTime|null When the run started */
    public ?DateTime $startedAt = null;

    /** @var DateTime|null When the run ended */
    public ?DateTime $finishedAt = null;

    /** @var int Characters of the readable result of a run in the trace */
    public const int RESULT_TEXT_MAX_CHARS = 8000;

    /** @var string The start of a serialized tool response a run stored as its verdict */
    public const string TOOL_RESPONSE_TEXT_START = '{"content":[';

    /**
     * @var string|null What the sub-agent reported at the end of the run, as stored. For a run that answered with the
     *     serialized response of a tool ({@see $isToolResponse}) the stored value is that JSON and is built at the
     *     DEBUG level only; {@see $resultText} is its readable form at both levels.
     */
    public ?string $verdict = null;

    /**
     * @var string|null What the run reported, readable: the verdict of an agent run, or — for a run that answered with
     *     the serialized response of a tool — the text of that response, as the model reads a tool result. Credentials
     *     shortened, at most {@see self::RESULT_TEXT_MAX_CHARS} characters. Built at both levels.
     */
    public ?string $resultText = null;

    /** @var bool|null Whether {@see $resultText} was cut */
    public ?bool $isResultTextCut = null;

    /** @var bool Whether the run answered with the serialized response of a tool (a background tool run) */
    public bool $isToolResponse = false;

    /** @var bool|null A tool response only: whether the tool answered with an error */
    public ?bool $isError = null;

    /** @var string|null Why the run failed ({@see DelegationSubAgentRun::FAILURE_REASONS}) */
    public ?string $failureReason = null;

    /** @var string|null The detail of the failure */
    public ?string $failureDetail = null;

    /** @var string|null Who continued the sub-agent with this run (`parent`, `admin`, `owner`, `cli`); null for its first run */
    public ?string $continuedBy = null;

    /** @var float|null DEBUG: what the run cost */
    public ?float $costInUsd = null;

    /** @var int|null DEBUG: input tokens stamped on the run */
    public ?int $inputTokens = null;

    /** @var int|null DEBUG: output tokens stamped on the run */
    public ?int $outputTokens = null;

    /** @var int|null DEBUG: cached input tokens stamped on the run */
    public ?int $cachedInputTokens = null;

    /**
     * @param DelegationSubAgentRun $delegationSubAgentRun
     * @param bool $withCostAndTokens the DEBUG fields
     * @return static
     */
    public static function fromRun(DelegationSubAgentRun $delegationSubAgentRun, bool $withCostAndTokens): static
    {
        $agentTraceSubAgentRun = new static();
        $agentTraceSubAgentRun->runNumber = $delegationSubAgentRun->runNumber;
        $agentTraceSubAgentRun->status = $delegationSubAgentRun->status;
        $agentTraceSubAgentRun->queuedAt = $delegationSubAgentRun->queuedAt;
        $agentTraceSubAgentRun->startedAt = $delegationSubAgentRun->startedAt;
        $agentTraceSubAgentRun->finishedAt = $delegationSubAgentRun->finishedAt;
        $agentTraceSubAgentRun->verdict = $delegationSubAgentRun->verdict;
        if (($delegationSubAgentRun->verdict ?? '') !== '') {
            $storedVerdict = (string)$delegationSubAgentRun->verdict;
            $storedResultReading = self::readResultOfStoredText($storedVerdict);
            $readableText = RequestSnapshot::shortenSecretsInText($storedResultReading->text);
            $isToolResponse = $storedResultReading->isToolResponse;
            $isError = $storedResultReading->isError;
            $agentTraceSubAgentRun->isToolResponse = $isToolResponse;
            $agentTraceSubAgentRun->isError = $isToolResponse ? $isError : null;
            $agentTraceSubAgentRun->isResultTextCut = mb_strlen($readableText) > self::RESULT_TEXT_MAX_CHARS;
            $agentTraceSubAgentRun->resultText = $agentTraceSubAgentRun->isResultTextCut ? mb_substr($readableText, 0, self::RESULT_TEXT_MAX_CHARS) : $readableText;
            if ($isToolResponse && !$withCostAndTokens) {
                // the serialized response is a DEBUG field; the readable text stands in at the STEPS level
                $agentTraceSubAgentRun->verdict = null;
            }
        }
        $agentTraceSubAgentRun->failureReason = $delegationSubAgentRun->failureReason;
        $agentTraceSubAgentRun->failureDetail = $delegationSubAgentRun->failureDetail;
        $agentTraceSubAgentRun->continuedBy = $delegationSubAgentRun->continuedBy;
        if ($withCostAndTokens) {
            $agentTraceSubAgentRun->costInUsd = $delegationSubAgentRun->costInUsd;
            // the token stamps of a run arrive with the package version that writes them: read them only when the run has them
            foreach (['inputTokens', 'outputTokens', 'cachedInputTokens'] as $tokenPropertyName) {
                if (property_exists($delegationSubAgentRun, $tokenPropertyName) && $delegationSubAgentRun->$tokenPropertyName !== null) {
                    $agentTraceSubAgentRun->$tokenPropertyName = (int)$delegationSubAgentRun->$tokenPropertyName;
                }
            }
        }
        return $agentTraceSubAgentRun;
    }

    /**
     * A stored answer of a run in its readable form. An answer that is the serialized response of a tool reads as the
     * text of that response ({@see ToolCallDecodedResult}, the reading the model gets of a tool result); a response
     * that was stored cut still reads as its text up to the cut. Every other answer reads as it is. Pure.
     *
     * @param string $storedText
     * @return AgentTraceStoredResultReading the readable text, whether the stored text is a tool response, whether that response is an error
     */
    public static function readResultOfStoredText(string $storedText): AgentTraceStoredResultReading
    {
        $trimmedText = trim($storedText);
        if (!str_starts_with($trimmedText, self::TOOL_RESPONSE_TEXT_START)) {
            return AgentTraceStoredResultReading::of($trimmedText, false, false);
        }
        $decodedResponse = json_decode($trimmedText, true);
        if (is_array($decodedResponse) && is_array($decodedResponse['content'] ?? null)) {
            $decodedResult = ToolCallDecodedResult::fromResultText($trimmedText);
            return AgentTraceStoredResultReading::of($decodedResult->contentText, true, $decodedResult->isError);
        }
        // a response stored cut: the text parts up to the cut, each read as far as it is whole
        if (preg_match_all('/\{"type":"text","text":"((?:[^"\\\\]|\\\\.)*)("?)/su', $trimmedText, $textPartMatches, PREG_SET_ORDER) < 1) {
            return AgentTraceStoredResultReading::of($trimmedText, false, false);
        }
        $textParts = [];
        foreach ($textPartMatches as $textPartMatch) {
            $decodedText = json_decode('"' . $textPartMatch[1] . '"');
            if (!is_string($decodedText)) {
                // the cut left a unicode escape unfinished (or half a surrogate pair): read the part without it
                $decodedText = json_decode('"' . preg_replace('/\\\\u[0-9a-fA-F]{0,4}$/', '', $textPartMatch[1]) . '"');
            }
            if (is_string($decodedText) && trim($decodedText) !== '') {
                $textParts[] = trim($decodedText);
            }
        }
        if ($textParts === []) {
            return AgentTraceStoredResultReading::of($trimmedText, false, false);
        }
        return AgentTraceStoredResultReading::of(implode("\n", $textParts), true, str_contains($trimmedText, '"isError":true'));
    }

    /** @return bool Whether the run carries its own token stamp */
    public function hasTokenStamp(): bool
    {
        return $this->inputTokens !== null || $this->outputTokens !== null;
    }
}
