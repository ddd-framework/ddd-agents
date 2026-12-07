<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;

/**
 * The owner's consent step without a database: until the owner clicked (`$ownerConfirmed`), every step is stored and
 * shown (`$shownSteps`) and the write is held; after the click the step is allowed.
 */
class OwnerClickAgentConnectionOwnerConsentsService extends OwnerConsentsService
{
    public bool $ownerConfirmed = false;

    /** @var OwnerConsentRequest[] the steps shown to the owner, in order */
    public array $shownSteps = [];

    public function requireOwnerConsentForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): OwnerConsentReservation
    {
        if (!$this->ownerConfirmed) {
            $this->shownSteps[] = $request;
            throw new OwnerConsentMissingException('NOT DONE: the step is shown to the owner with a Run button.');
        }
        return OwnerConsentReservation::ungated($request, OwnerConsentVerdict::ungated());
    }
}
