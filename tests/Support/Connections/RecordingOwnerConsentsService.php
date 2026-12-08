<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;

/** The owner's consent step that records each question and answers that the owner's yes is still missing */
class RecordingOwnerConsentsService extends OwnerConsentsService
{
    /** @var OwnerConsentRequest[] */
    public array $askedRequests = [];

    public function __construct()
    {
    }

    public function requireOwnerConsentForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): OwnerConsentReservation
    {
        $this->askedRequests[] = $request;
        throw new OwnerConsentMissingException('NOT DONE: waiting for the owner\'s yes.');
    }
}
