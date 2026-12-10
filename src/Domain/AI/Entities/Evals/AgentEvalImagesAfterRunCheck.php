<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The picture check after an evaluation run (`expect.imagesAfterRun`): whether the pictures the agent stored are the
 * expected ones, by their perceptual fingerprint ({@see AgentEvalImageFingerprint}) — no model judges it.
 *
 * The block:
 * ```
 * { "readTool": "app.evals.readStoredLogos", "args": {"names": ["Asport Cycling"]},
 *   "images": [
 *     {"path": "records.0.logoFile", "reference": "config/evals/references/asport.png", "minSimilarity": 0.85},
 *     {"path": "records.1.logoFile", "reference": ["…/a.png", "…/b.svg"]},
 *     {"path": "records.2.logoFile", "absent": true}
 *   ] }
 * ```
 * The harness makes the read (like the read of `expect.stateAfterRun`, `argsFromToolResult` included); each entry
 * names a dotted path into its structured result whose value is a file reference (`<source>/<id>`, e.g. `media/42`) or
 * a drive path of the case's workspace. `reference` is one or several pictures of the application (paths relative to
 * its project directory) or file references; the best match counts. `minSimilarity` (0..1, default
 * {@see AgentEvalImageExpectation::DEFAULT_MIN_SIMILARITY}) is the least similarity the picture needs. `absent: true` instead requires the path
 * to hold no file (e.g. a record whose owner has no logo). Without `readTool` the paths are read from nothing, so
 * every entry needs `file` instead of `path`: a fixed drive path or reference.
 *
 * Run by {@see \DDD\Domain\AI\Services\Eval\AgentEvalImageChecksService}.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalImagesAfterRunCheck extends ValueObject
{
    /** @var array<string, mixed> The decoded `imagesAfterRun` block as the case states it */
    public array $imagesAfterRunBlock = [];

    /** @var AgentEvalHarnessToolCall|null The read, before its arguments are read from the agent's calls; null without a read tool */
    public ?AgentEvalHarnessToolCall $readCallTemplate = null;

    /** @var AgentEvalImageExpectations|null The pictures, in block order */
    public ?AgentEvalImageExpectations $imageExpectations = null;

    /**
     * The check of a decoded `expect.imagesAfterRun` block; entries with neither `path` nor `file` are dropped.
     *
     * @param array<string, mixed> $imagesAfterRunBlock
     */
    public static function fromImagesAfterRunBlock(array $imagesAfterRunBlock): static
    {
        $agentEvalImagesAfterRunCheck = static::newInstance();
        $agentEvalImagesAfterRunCheck->imagesAfterRunBlock = $imagesAfterRunBlock;
        $readToolName = (string)($imagesAfterRunBlock['readTool'] ?? '');
        if ($readToolName !== '') {
            $readCallTemplate = AgentEvalHarnessToolCall::forTool(
                AgentEvalHarnessToolCall::STEP_STATE_READ,
                $readToolName,
                is_array($imagesAfterRunBlock['args'] ?? null) ? $imagesAfterRunBlock['args'] : [],
                true
            );
            $readCallTemplate->argumentExtractions = $readCallTemplate->buildArgumentExtractions($imagesAfterRunBlock['argsFromToolResult'] ?? null);
            $agentEvalImagesAfterRunCheck->readCallTemplate = $readCallTemplate;
        }
        $agentEvalImagesAfterRunCheck->imageExpectations = AgentEvalImageExpectations::newInstance();
        foreach ((array)($imagesAfterRunBlock['images'] ?? []) as $imageEntry) {
            $agentEvalImageExpectation = AgentEvalImageExpectation::fromBlockEntry($imageEntry);
            if ($agentEvalImageExpectation !== null) {
                $agentEvalImagesAfterRunCheck->imageExpectations->add($agentEvalImageExpectation);
            }
        }
        return $agentEvalImagesAfterRunCheck;
    }

    /**
     * The block as the case states it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->imagesAfterRunBlock;
    }

    /** Whether the block names at least one picture. */
    public function hasExpectations(): bool
    {
        return $this->imageExpectations !== null && $this->imageExpectations->count() > 0;
    }

    /**
     * The read's arguments out of the agent's own calls (argument key → value, null when unread).
     *
     * @return array<string, mixed>
     */
    public function resolveReadArgumentsFromToolCallsOf(AIConversationMessages $messages): array
    {
        return $this->readCallTemplate?->resolveArgumentsFromToolCallsOf($messages) ?? [];
    }

    /**
     * The failure of a read whose argument could not be read from the agent's calls (the first unread one); empty
     * when every argument was read.
     *
     * @param array<string, mixed> $resolvedReadArguments
     * @return string[]
     */
    public function buildUnresolvedArgumentFailures(array $resolvedReadArguments): array
    {
        foreach ($resolvedReadArguments as $argumentKey => $argumentValue) {
            if ($argumentValue === null) {
                return ["imagesAfterRun: could not resolve '{$argumentKey}' from the agent's tool results"];
            }
        }
        return [];
    }

    /**
     * The read with the resolved arguments on top of the fixed ones; null without a read tool.
     *
     * @param array<string, mixed> $resolvedReadArguments
     */
    public function buildReadCall(array $resolvedReadArguments): ?AgentEvalHarnessToolCall
    {
        return $this->readCallTemplate?->buildCallWithResolvedArguments($resolvedReadArguments);
    }
}
