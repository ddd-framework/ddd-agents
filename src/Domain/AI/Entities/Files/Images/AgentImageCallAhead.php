<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files\Images;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageCallInFlight;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use Throwable;

/**
 * The provider call of ONE tool run of a picture set, started before the run's turn
 * ({@see \DDD\Domain\AI\Services\Files\AgentImageGenerationService::startImageCallAheadOfToolRun()}): the set run
 * sends the calls of all its items at once and drives each item's turn once its call settled; the turn's
 * `generateImages` takes this call instead of calling the provider ({@see \DDD\Domain\AI\Services\Files\AgentImageGenerationService::takeImageCallStartedAhead()}). A start that
 * was refused (a gate, a model that cannot) keeps the refusal, which the turn throws as the call's own.
 *
 * Holds raw binary through its call, is never serialized or persisted, and is therefore not a DDD value object.
 */
class AgentImageCallAhead
{
    /** @var int The tool-run conversation whose turn takes the call */
    public int $conversationId;

    /** @var string The request's fingerprint before it was sent ({@see buildRequestFingerprint()}) */
    public string $requestFingerprint = '';

    /** @var AIImageCallInFlight|null The started call; null when the start was refused */
    public ?AIImageCallInFlight $aiImageCallInFlight = null;

    /** @var Throwable|null The refusal of the start */
    public ?Throwable $startRefusal = null;

    /** @var float When the call was started (`microtime(true)`) */
    public float $startedAt;

    public function __construct(int $conversationId)
    {
        $this->conversationId = $conversationId;
        $this->startedAt = microtime(true);
    }

    /** Whether the turn can take it now: the start was refused or the provider answered */
    public function isSettled(): bool
    {
        return $this->startRefusal !== null || $this->aiImageCallInFlight === null || $this->aiImageCallInFlight->isSettled();
    }

    /** Whether the provider answered with a failure (a refused start is no provider failure: a second try is refused alike) */
    public function hasProviderFailure(): bool
    {
        return $this->aiImageCallInFlight !== null && $this->aiImageCallInFlight->providerCall->hasFailed();
    }

    /**
     * What a request asks of the provider, as one string: two requests with the same fingerprint are the same call
     * (operation, the caller's words, count, size, quality, background, format, model, safety identifier; a request with
     * input pictures or a mask is never started ahead)
     */
    public static function buildRequestFingerprint(AIImageGenerationRequest $aiImageGenerationRequest): string
    {
        return hash('sha256', json_encode([
            $aiImageGenerationRequest->operation,
            trim($aiImageGenerationRequest->prompt),
            $aiImageGenerationRequest->numberOfImages,
            $aiImageGenerationRequest->size,
            $aiImageGenerationRequest->quality,
            $aiImageGenerationRequest->transparentBackground,
            $aiImageGenerationRequest->outputFormat,
            $aiImageGenerationRequest->modelName,
            $aiImageGenerationRequest->safetyIdentifier,
            $aiImageGenerationRequest->inputImages->count(),
            $aiImageGenerationRequest->mask !== null,
        ], JSON_THROW_ON_ERROR));
    }
}
