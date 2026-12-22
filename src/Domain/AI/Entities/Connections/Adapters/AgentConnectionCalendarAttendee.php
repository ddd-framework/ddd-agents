<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One attendee of a calendar event as the provider lists it: the address, the name, the answer to the invitation and
 * the role. The name is written by others: untrusted content.
 */
class AgentConnectionCalendarAttendee extends ValueObject
{
    /** @var string The invitation has not been answered */
    public const string RESPONSE_NEEDS_ACTION = 'needsAction';

    /** @var string The attendee declined */
    public const string RESPONSE_DECLINED = 'declined';

    /** @var string The attendee answered "maybe" */
    public const string RESPONSE_TENTATIVE = 'tentative';

    /** @var string The attendee accepted */
    public const string RESPONSE_ACCEPTED = 'accepted';

    /** @var string The address, lower case */
    public string $address = '';

    /** @var string|null The name the provider shows for the attendee */
    public ?string $name = null;

    /** @var string|null needsAction, declined, tentative or accepted */
    public ?string $responseStatus = null;

    /** @var bool The attendee organizes the event */
    public bool $isOrganizer = false;

    /** @var bool The attendee is optional */
    public bool $isOptional = false;

    /** @var bool The attendee is the connected account itself */
    public bool $isSelf = false;

    /** @var string|null The attendee's comment on the answer (written by the attendee: untrusted content) */
    public ?string $comment = null;

    public static function of(string $address, ?string $name = null, ?string $responseStatus = null): static
    {
        $calendarAttendee = new static();
        $calendarAttendee->address = mb_strtolower(trim($address));
        $calendarAttendee->name = $name !== null && trim($name) !== '' ? trim($name) : null;
        $calendarAttendee->responseStatus = $responseStatus;
        return $calendarAttendee;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->address);
    }
}
