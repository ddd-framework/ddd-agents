<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationProviderCall;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationProviderAdapter;

/**
 * An image provider whose started calls run at once and settle `$callSeconds` after their start (no network): it
 * measures how many calls were in flight together. A prompt holding `$failingPromptPart` fails on its first call.
 */
class ConcurrentFakeImageProviderAdapter extends AIImageGenerationProviderAdapter
{
    /** @var string A 1 × 1 PNG (a real picture: the contact sheet decodes it) */
    public const string ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public float $callSeconds = 0.3;

    public ?string $failingPromptPart = null;

    public int $startedCallCount = 0;

    /** @var int Calls made synchronously (`generateImages()`): a turn that did not take its call started ahead */
    public int $synchronousCallCount = 0;

    public int $maxCallsInFlight = 0;

    /** @var string[] The prompts in the order their calls started */
    public array $startedPrompts = [];

    /** @var array<int, string|null> The output formats the started calls asked for, in start order */
    public array $startedOutputFormats = [];

    /** @var array<int, array{0: AIImageGenerationProviderCall, 1: float, 2: AIImageGenerationRequest, 3: AIModel, 4: string}> calls in flight */
    protected array $callsInFlight = [];

    /** @var array<string, true> prompts that failed once */
    protected array $failedPrompts = [];

    public function getDefaultProviderName(): string
    {
        return 'fake';
    }

    public function getProviderName(): string
    {
        return 'fake';
    }

    public function generateImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult
    {
        $this->synchronousCallCount++;
        return $this->buildResult($aiModel, $size);
    }

    public function editImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult
    {
        throw new AIImageGenerationProviderException('no edits here');
    }

    public function startGenerateImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationProviderCall
    {
        $providerCall = new AIImageGenerationProviderCall();
        $this->startedCallCount++;
        $this->startedPrompts[] = $aiImageGenerationRequest->prompt;
        $this->startedOutputFormats[] = $aiImageGenerationRequest->outputFormat;
        $this->callsInFlight[spl_object_id($providerCall)] = [$providerCall, microtime(true) + $this->callSeconds, $aiImageGenerationRequest, $aiModel, $size];
        $this->maxCallsInFlight = max($this->maxCallsInFlight, count($this->callsInFlight));
        return $providerCall;
    }

    public function advanceProviderCalls(float $maxWaitSeconds): void
    {
        if ($this->callsInFlight === []) {
            return;
        }
        $nextSettleAt = min(array_map(static fn(array $callInFlight): float => $callInFlight[1], $this->callsInFlight));
        $waitSeconds = max(0.0, min($maxWaitSeconds, $nextSettleAt - microtime(true)));
        usleep((int)($waitSeconds * 1_000_000));
        foreach ($this->callsInFlight as $callObjectId => [$providerCall, $settleAt, $aiImageGenerationRequest, $aiModel, $size]) {
            if ($settleAt > microtime(true)) {
                continue;
            }
            unset($this->callsInFlight[$callObjectId]);
            $prompt = $aiImageGenerationRequest->prompt;
            if ($this->failingPromptPart !== null && str_contains($prompt, $this->failingPromptPart) && !isset($this->failedPrompts[$prompt])) {
                $this->failedPrompts[$prompt] = true;
                $providerCall->settleWithFailure(new AIImageGenerationProviderException('The image provider refused the request (HTTP 429, rate_limit_exceeded): slow down', 429, 'rate_limit_exceeded'));
                continue;
            }
            $providerCall->settleWithResult($this->buildResult($aiModel, $size));
        }
    }

    protected function buildResult(AIModel $aiModel, string $size): AIImageGenerationResult
    {
        $aiImageGenerationResult = new AIImageGenerationResult();
        $aiImageGenerationResult->aiModel = $aiModel;
        $aiImageGenerationResult->providerName = 'fake';
        $aiImageGenerationResult->size = $size;
        $aiGeneratedImage = new AIGeneratedImage();
        $aiGeneratedImage->bytes = (string)base64_decode(self::ONE_PIXEL_PNG_BASE64);
        $aiGeneratedImage->contentType = 'image/png';
        $aiImageGenerationResult->images->add($aiGeneratedImage);
        return $aiImageGenerationResult;
    }
}
