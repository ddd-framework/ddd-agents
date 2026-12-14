<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperation;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;

/**
 * ONE mount's search as an Argus call, a child of {@see ArgusAgentDriveMountSearches}: the request its loader prepared
 * goes out as an external call (its own headers only: no tracking header, no default bearer, no debug flags) over the
 * private transport (no redirect, a bounded read, never in the call log); the raw answer is kept for the loader. Never
 * cached: a search answer depends on the caller's rights and changes with the drive.
 */
#[ArgusLoad(cacheLevel: ArgusCache::CACHELEVEL_NONE, cacheTtl: 0)]
class ArgusAgentDriveMountSearch extends AgentDriveMountSearch
{
    use ArgusTrait;

    /** A loader for the prepared request of a mount search (the answer fields stay empty) */
    public static function fromMountSearch(AgentDriveMountSearch $agentDriveMountSearch): static
    {
        $argusAgentDriveMountSearch = static::newInstance();
        $argusAgentDriveMountSearch->mountKey = $agentDriveMountSearch->mountKey;
        $argusAgentDriveMountSearch->requestMethod = $agentDriveMountSearch->requestMethod;
        $argusAgentDriveMountSearch->requestUrl = $agentDriveMountSearch->requestUrl;
        $argusAgentDriveMountSearch->requestHeaders = $agentDriveMountSearch->requestHeaders;
        $argusAgentDriveMountSearch->requestBody = $agentDriveMountSearch->requestBody;
        $argusAgentDriveMountSearch->clientCertificatePath = $agentDriveMountSearch->clientCertificatePath;
        $argusAgentDriveMountSearch->clientKeyPath = $agentDriveMountSearch->clientKeyPath;
        $argusAgentDriveMountSearch->timeoutSeconds = $agentDriveMountSearch->timeoutSeconds;
        return $argusAgentDriveMountSearch;
    }

    /** Puts the prepared request into this instance's load settings (endpoint and timeout); call before the load */
    public function applyPreparedRequest(): void
    {
        $argusSettings = $this->getArgusSettings();
        $argusSettings->argusLoad->loadEndpoint = strtoupper($this->requestMethod) . ':' . $this->requestUrl;
        $argusSettings->timeout = $this->timeoutSeconds;
    }

    protected function getLoadPayload(): ?array
    {
        $loadPayload = [
            'headers' => $this->requestHeaders,
            ArgusApiOperation::EXTERNAL_CALL => true,
            ArgusApiOperation::PRIVATE_TRANSPORT => ['response' => ArgusApiOperation::PRIVATE_RESPONSE_FORMAT_BINARY, 'max_response_bytes' => static::MAX_RESPONSE_BYTES],
        ];
        if ($this->requestBody !== null) {
            $loadPayload['body'] = $this->requestBody;
        }
        if ($this->clientCertificatePath !== null && $this->clientCertificatePath !== '') {
            $loadPayload['cert'] = $this->clientCertificatePath;
            if ($this->clientKeyPath !== null && $this->clientKeyPath !== '') {
                $loadPayload['ssl_key'] = $this->clientKeyPath;
            }
        }
        return $loadPayload;
    }

    public function handleLoadResponse(mixed &$callResponseData = null, ?ArgusApiOperation &$apiOperation = null): void
    {
        if (!is_array($callResponseData) || !array_key_exists('body', $callResponseData) || $apiOperation?->responseStatusCode === null) {
            $rejectionReason = trim((string)($apiOperation?->rejectionReason ?? ''));
            $this->isAnswered = false;
            $this->failureReason = $rejectionReason !== '' ? mb_substr($rejectionReason, 0, 160) : 'no answer';
            $this->postProcessLoadResponse($callResponseData, false, cacheFailure: false);
            return;
        }
        $this->isAnswered = true;
        $this->failureReason = null;
        $this->responseStatusCode = $apiOperation->responseStatusCode;
        $this->responseBody = (string)$callResponseData['body'];
        $responseHeaders = [];
        foreach ((array)($apiOperation->responseHeaders ?? []) as $headerName => $headerValues) {
            $responseHeaders[strtolower((string)$headerName)] = implode(', ', array_map('strval', (array)$headerValues));
        }
        $this->responseHeaders = $responseHeaders;
        $this->postProcessLoadResponse($callResponseData, true, cacheFailure: false);
    }
}
