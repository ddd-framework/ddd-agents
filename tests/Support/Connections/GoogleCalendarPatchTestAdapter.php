<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Traits\Connections\GoogleCalendarAgentConnectionAdapterTrait;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;

/** The calendar side of the Google adapter over a given client, to check the conditional patch and delete against a mocked HTTP client */
class GoogleCalendarPatchTestAdapter
{
    use GoogleCalendarAgentConnectionAdapterTrait;

    public function __construct(protected GoogleClient $googleClient)
    {
    }

    public function getAuthorizedClient(): GoogleClient
    {
        return $this->googleClient;
    }

    /** Patches the event under `If-Match` on `$currentEtag` */
    public function patchIfUnchanged(AgentConnectionCalendarEvent $calendarEvent, string $currentEtag): GoogleCalendar\Event
    {
        $eventPatch = new GoogleCalendar\Event();
        $eventPatch->setSummary($calendarEvent->title);
        return $this->patchGoogleEventIfUnchanged(new GoogleCalendar($this->googleClient), 'primary', $calendarEvent, $eventPatch, $currentEtag);
    }

    /** Deletes the event under `If-Match` on the etag it carries (none without one) */
    public function deleteIfUnchanged(AgentConnectionCalendarEvent $calendarEvent): void
    {
        $this->deleteGoogleEventIfUnchanged(new GoogleCalendar($this->googleClient), 'primary', $calendarEvent);
    }
}
