<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Exceptions\Evals\AgentEvalPreconditionNotEstablishedException;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The drift check of a case (`drift`): before anything else of the case, the harness asks one tool whether the outside
 * source the case's gold was measured on (a live web page, a feed, a shared folder) still is what the gold describes.
 * A drifted source makes the case NOT APPLICABLE with the reason
 * {@see AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED} ("skipped (drift)"): neither a pass nor a fail, so a
 * changed page never reads as a regression of the agent.
 *
 * The block (one step, as a `restore.setup` step without `resultContains` and `undo`):
 * ```
 * "drift": {"tool": "checkEvalPicturePageDrift", "args": {"url": "https://example.com/team/", "pictureCount": 17, "contentHash": "…"}}
 * ```
 * The tool is called with structured output and answers `{drifted: bool, detail: string}`
 * ({@see RESULT_FIELD_DRIFTED}, {@see RESULT_FIELD_DETAIL}). An error answer, or an answer without `drifted`, ends the
 * case as a failed precondition (the source could not be checked).
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalDriftCheck extends ValueObject
{
    /** @var string The structured field that says the source drifted */
    public const string RESULT_FIELD_DRIFTED = 'drifted';

    /** @var string The structured field with what changed, as the operator reads it */
    public const string RESULT_FIELD_DETAIL = 'detail';

    /** @var int Characters of the detail the reason keeps */
    public const int DETAIL_MAX_LENGTH = 300;

    /** @var AgentEvalHarnessToolCall|null The call of the check; null for a block that names no tool */
    public ?AgentEvalHarnessToolCall $harnessToolCall = null;

    /**
     * The check of a decoded `drift` block; null for a block that is no map or names no tool.
     *
     * @param mixed $driftBlock
     */
    public static function fromDriftBlock(mixed $driftBlock): ?static
    {
        if (!is_array($driftBlock) || !isset($driftBlock['tool']) || !is_string($driftBlock['tool']) || trim($driftBlock['tool']) === '') {
            return null;
        }
        $agentEvalDriftCheck = static::newInstance();
        $agentEvalDriftCheck->harnessToolCall = AgentEvalHarnessToolCall::forTool(
            AgentEvalHarnessToolCall::STEP_DRIFT,
            trim($driftBlock['tool']),
            is_array($driftBlock['args'] ?? null) ? $driftBlock['args'] : [],
            true
        );
        return $agentEvalDriftCheck;
    }

    /**
     * Ends the case before the agent runs when the executed check answered an error or no verdict (a failed
     * precondition), or says the source drifted (not applicable for drift). Returns quietly for a source that holds.
     *
     * @throws AgentEvalPreconditionNotEstablishedException
     */
    public function refuseCaseOfDriftedSource(): void
    {
        $harnessToolCall = $this->harnessToolCall;
        if ($harnessToolCall === null) {
            return;
        }
        if ($harnessToolCall->resultIsError) {
            throw new AgentEvalPreconditionNotEstablishedException(sprintf(
                "the drift check '%s' of the case failed, the agent was not run: %s",
                $harnessToolCall->toolName,
                mb_substr($harnessToolCall->getFirstContentTextOfResult() ?? $harnessToolCall->getResultContent(), 0, AgentEvalHarnessToolCall::REFUSAL_TOOL_MESSAGE_MAX_LENGTH)
            ));
        }
        $structuredContent = $harnessToolCall->getResultStructuredContent();
        $drifted = is_array($structuredContent) ? ($structuredContent[static::RESULT_FIELD_DRIFTED] ?? null) : null;
        if (!is_bool($drifted)) {
            throw new AgentEvalPreconditionNotEstablishedException(sprintf(
                "the drift check '%s' of the case answered no `%s`, the agent was not run",
                $harnessToolCall->toolName,
                static::RESULT_FIELD_DRIFTED
            ));
        }
        if (!$drifted) {
            return;
        }
        $detail = is_array($structuredContent) && is_string($structuredContent[static::RESULT_FIELD_DETAIL] ?? null)
            ? trim((string)preg_replace('/\s+/', ' ', $structuredContent[static::RESULT_FIELD_DETAIL]))
            : '';
        throw AgentEvalPreconditionNotEstablishedException::forSourceDrift(mb_substr(
            $harnessToolCall->toolName . ($detail !== '' ? ': ' . $detail : ''),
            0,
            static::DETAIL_MAX_LENGTH
        ));
    }
}
