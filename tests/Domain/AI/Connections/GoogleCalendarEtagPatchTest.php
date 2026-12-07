<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\GoogleCalendarPatchTestAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;
use Google\Client as GoogleClient;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * The change of a Google event is conditional: the patch carries `If-Match` on the etag the step read, so a change
 * landing between that read and the patch is refused by Google (412) and reaches the owner as "changed meanwhile",
 * never overwritten. A cancel deletes under `If-Match` on the etag the step was approved on, so a changed event is
 * refused instead of cancelled as it is now. The client is deferred for that one call only.
 */
class GoogleCalendarEtagPatchTest extends UnitTestCase
{
    /** @var array<int, array{request: RequestInterface}> the requests sent */
    protected array $sentRequests = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(GoogleClient::class)) {
            self::markTestSkipped('needs google/apiclient, which the package only suggests');
        }
    }

    public function testThePatchCarriesTheEtagItWasReadAt(): void
    {
        $googleClient = $this->buildGoogleClient(new Response(200, ['Content-Type' => 'application/json'], (string)json_encode(['id' => 'ev-1', 'etag' => '"e-2"'])));

        $updatedEvent = (new GoogleCalendarPatchTestAdapter($googleClient))->patchIfUnchanged($this->buildEvent(), '"e-1"');

        self::assertSame('ev-1', $updatedEvent->getId());
        self::assertCount(1, $this->sentRequests);
        $patchRequest = $this->sentRequests[0]['request'];
        self::assertSame('PATCH', $patchRequest->getMethod());
        self::assertSame(['"e-1"'], $patchRequest->getHeader('If-Match'));
        self::assertStringContainsString('/calendars/primary/events/ev-1', $patchRequest->getUri()->getPath());
        self::assertStringContainsString('sendUpdates=all', $patchRequest->getUri()->getQuery());
        self::assertFalse($googleClient->shouldDefer(), 'the client is deferred for the one call only');
    }

    public function testAnEventChangedSinceTheReadIsRefusedNotOverwritten(): void
    {
        $googleClient = $this->buildGoogleClient(new Response(412, ['Content-Type' => 'application/json'], (string)json_encode(['error' => ['code' => 412, 'message' => 'Precondition Failed']])));

        try {
            (new GoogleCalendarPatchTestAdapter($googleClient))->patchIfUnchanged($this->buildEvent(), '"e-1"');
            self::fail('a 412 refuses the change');
        } catch (AgentConnectionRefusedException $refusedException) {
            self::assertStringContainsString('changed in the calendar since it was read', $refusedException->getMessage());
        }
        self::assertFalse($googleClient->shouldDefer());
    }

    public function testTheCancelDeletesUnderTheEtagTheStepWasApprovedOn(): void
    {
        $googleClient = $this->buildGoogleClient(new Response(204));
        $calendarEvent = $this->buildEvent();
        $calendarEvent->etag = '"e-1"';
        $calendarEvent->notifyAttendees = false;

        (new GoogleCalendarPatchTestAdapter($googleClient))->deleteIfUnchanged($calendarEvent);

        self::assertCount(1, $this->sentRequests);
        $deleteRequest = $this->sentRequests[0]['request'];
        self::assertSame('DELETE', $deleteRequest->getMethod());
        self::assertSame(['"e-1"'], $deleteRequest->getHeader('If-Match'));
        self::assertStringContainsString('/calendars/primary/events/ev-1', $deleteRequest->getUri()->getPath());
        self::assertStringContainsString('sendUpdates=none', $deleteRequest->getUri()->getQuery());
        self::assertFalse($googleClient->shouldDefer(), 'the client is deferred for the one call only');
    }

    public function testACancelOfAnEventChangedSinceTheApprovedReadIsRefused(): void
    {
        $googleClient = $this->buildGoogleClient(new Response(412, ['Content-Type' => 'application/json'], (string)json_encode(['error' => ['code' => 412, 'message' => 'Precondition Failed']])));
        $calendarEvent = $this->buildEvent();
        $calendarEvent->etag = '"e-1"';

        try {
            (new GoogleCalendarPatchTestAdapter($googleClient))->deleteIfUnchanged($calendarEvent);
            self::fail('a 412 refuses the cancel');
        } catch (AgentConnectionRefusedException $refusedException) {
            self::assertSame(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, 'ev-1', 'cancel'), $refusedException->getMessage());
            self::assertStringNotContainsString('Weekly sync', $refusedException->getMessage(), 'the refusal names the event by id, never by its foreign title');
        }
        self::assertFalse($googleClient->shouldDefer());
    }

    public function testACancelWithoutAnEtagDeletesWithoutCondition(): void
    {
        $googleClient = $this->buildGoogleClient(new Response(204));

        (new GoogleCalendarPatchTestAdapter($googleClient))->deleteIfUnchanged($this->buildEvent());

        self::assertCount(1, $this->sentRequests);
        self::assertSame([], $this->sentRequests[0]['request']->getHeader('If-Match'));
    }

    protected function buildGoogleClient(Response ...$responses): GoogleClient
    {
        $handlerStack = HandlerStack::create(new MockHandler($responses));
        $handlerStack->push(Middleware::history($this->sentRequests));
        $googleClient = new GoogleClient();
        $googleClient->setHttpClient(new GuzzleClient(['handler' => $handlerStack]));
        return $googleClient;
    }

    protected function buildEvent(): AgentConnectionCalendarEvent
    {
        $calendarEvent = AgentConnectionCalendarEvent::newInstance();
        $calendarEvent->eventId = 'ev-1';
        $calendarEvent->calendarId = 'primary';
        $calendarEvent->title = 'Weekly sync';
        return $calendarEvent;
    }
}
