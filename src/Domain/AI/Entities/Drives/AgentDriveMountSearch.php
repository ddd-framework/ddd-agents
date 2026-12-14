<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\AI\Repo\Argus\Drives\ArgusAgentDriveMountSearch;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;

/**
 * The search of one mount in a `findFiles` call over several mounts, as ONE prepared HTTP request that runs side by
 * side with the others through {@see ArgusAgentDriveMountSearch} (built by the mount's
 * {@see \DDD\Domain\AI\Services\Drives\AgentDriveMountSearchLoader}, read back by the same loader). The request and the
 * answer carry credentials and file names: never serialized, never cached, never logged.
 */
#[LazyLoadRepo(LazyLoadRepo::ARGUS, ArgusAgentDriveMountSearch::class)]
class AgentDriveMountSearch extends ValueObject
{
    /** @var int The most bytes of an answer read (the transport's own limit) */
    public const int MAX_RESPONSE_BYTES = 4194304;

    /** @var string The mount this search belongs to ({@see AgentDriveMount::uniqueKey()}) */
    public string $mountKey = '';

    /** @var string GET, POST, PUT, PATCH or DELETE */
    public string $requestMethod = 'GET';

    /** @var string The absolute http(s) URL with its query */
    #[HideProperty]
    public string $requestUrl = '';

    /** @var string[] The request headers by name (the credential included) */
    #[HideProperty]
    public array $requestHeaders = [];

    /** @var string|null The request body (JSON text); null: none */
    #[HideProperty]
    public ?string $requestBody = null;

    /** @var string|null A client certificate file the transport presents (a gateway in front of the service); null: none */
    #[HideProperty]
    public ?string $clientCertificatePath = null;

    /** @var string|null The key file of {@see $clientCertificatePath} */
    #[HideProperty]
    public ?string $clientKeyPath = null;

    /** @var float Seconds the request may take; 0: the batch's */
    public float $timeoutSeconds = 0;

    /** @var bool An answer arrived (any status) */
    public bool $isAnswered = false;

    /** @var int|null The answer's HTTP status */
    public ?int $responseStatusCode = null;

    /** @var string[] The answer's headers by lower-case name (several values joined with `, `) */
    #[HideProperty]
    public array $responseHeaders = [];

    /** @var string|null The answer's body, raw */
    #[HideProperty]
    public ?string $responseBody = null;

    /** @var string|null Why no answer arrived (a timeout, the deadline, no connection) */
    public ?string $failureReason = null;

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->mountKey);
    }
}
