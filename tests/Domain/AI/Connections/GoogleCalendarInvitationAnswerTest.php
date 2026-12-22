<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitationAnswer;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\GivenConnectionGoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;
use Google\Client as GoogleClient;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * The Google answer to an invitation: the event is read, then patched under `If-Match` with `attendeesOmitted: true`
 * and the account's own entry only (its response and comment changed, its other fields kept), so no other attendee and
 * nothing of the event is written; the series answers the series' event id. Refused without a PATCH when the account is
 * no attendee, organizes the event, or the event changed since the approved read.
 */
class GoogleCalendarInvitationAnswerTest extends UnitTestCase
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

    public function testThePatchCarriesOnlyTheOwnEntryUnderTheEtagRead(): void
    {
        $googleAdapter = $this->buildAdapter(
            $this->buildEventResponse('ev-1', '"e-1"'),
            new Response(200, ['Content-Type' => 'application/json'], (string)json_encode(['id' => 'ev-1', 'etag' => '"e-2"']))
        );

        $sendResult = $googleAdapter->answerCalendarInvitation($this->buildAnswer('ev-1', '"e-1"', comment: 'Glad to join'));

        self::assertSame('ev-1', $sendResult->externalId);
        self::assertCount(2, $this->sentRequests);
        self::assertSame('GET', $this->sentRequests[0]['request']->getMethod());
        $patchRequest = $this->sentRequests[1]['request'];
        self::assertSame('PATCH', $patchRequest->getMethod());
        self::assertStringContainsString('/calendars/primary/events/ev-1', $patchRequest->getUri()->getPath());
        self::assertSame(['"e-1"'], $patchRequest->getHeader('If-Match'));
        self::assertStringContainsString('sendUpdates=all', $patchRequest->getUri()->getQuery());
        $patchBody = json_decode((string)$patchRequest->getBody(), true);
        self::assertSame(['attendees', 'attendeesOmitted'], $this->sortedKeys($patchBody), 'only the participant\'s response: no title, time or other field of the event');
        self::assertTrue($patchBody['attendeesOmitted']);
        self::assertSame([['email' => 'owner@example.com', 'responseStatus' => 'accepted', 'comment' => 'Glad to join', 'self' => true, 'optional' => true]], [$this->sortedByKeys($patchBody['attendees'][0], ['email', 'responseStatus', 'comment', 'self', 'optional'])]);
        self::assertCount(1, $patchBody['attendees'], 'never another attendee');
    }

    public function testTheSeriesAnswersTheSeriesEventSilentlyWhenTheOrganizerIsNotTold(): void
    {
        $googleAdapter = $this->buildAdapter(
            $this->buildEventResponse('series-1', '"s-1"', recurrence: ['RRULE:FREQ=WEEKLY']),
            new Response(200, ['Content-Type' => 'application/json'], (string)json_encode(['id' => 'series-1']))
        );
        $invitationAnswer = $this->buildAnswer('series-1', '"s-1"');
        $invitationAnswer->scope = AgentConnectionCalendarInvitationAnswer::SCOPE_SERIES;
        $invitationAnswer->responseStatus = 'declined';
        $invitationAnswer->notifyOrganizer = false;

        $googleAdapter->answerCalendarInvitation($invitationAnswer);

        $patchRequest = $this->sentRequests[1]['request'];
        self::assertStringContainsString('/calendars/primary/events/series-1', $patchRequest->getUri()->getPath());
        self::assertStringContainsString('sendUpdates=none', $patchRequest->getUri()->getQuery());
        $patchBody = json_decode((string)$patchRequest->getBody(), true);
        self::assertSame('declined', $patchBody['attendees'][0]['responseStatus']);
        self::assertSame('Earlier comment', $patchBody['attendees'][0]['comment'], 'no new comment keeps the entry\'s own');
    }

    public function testNoAttendeeAnOrganizerAndAChangedEventAreRefusedWithoutAPatch(): void
    {
        $googleAdapter = $this->buildAdapter($this->buildEventResponse('ev-1', '"e-1"', withSelf: false));
        $this->assertRefusedWithoutPatch($googleAdapter, $this->buildAnswer('ev-1', '"e-1"'), sprintf(AgentConnectionCalendarInvitationAnswer::NOT_AN_ATTENDEE, 'ev-1'));

        $googleAdapter = $this->buildAdapter($this->buildEventResponse('ev-1', '"e-1"', selfIsOrganizer: true));
        $this->assertRefusedWithoutPatch($googleAdapter, $this->buildAnswer('ev-1', '"e-1"'), sprintf(AgentConnectionCalendarInvitationAnswer::ORGANIZER_OF_EVENT, 'ev-1'));

        $googleAdapter = $this->buildAdapter($this->buildEventResponse('ev-1', '"e-9"'));
        $this->assertRefusedWithoutPatch($googleAdapter, $this->buildAnswer('ev-1', '"e-1"'), sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, 'ev-1', 'answer'));
    }

    public function testA412OnThePatchIsTheChangedSinceReadRefusal(): void
    {
        $googleAdapter = $this->buildAdapter(
            $this->buildEventResponse('ev-1', '"e-1"'),
            new Response(412, ['Content-Type' => 'application/json'], (string)json_encode(['error' => ['code' => 412, 'message' => 'Precondition Failed']]))
        );
        try {
            $googleAdapter->answerCalendarInvitation($this->buildAnswer('ev-1', '"e-1"'));
            self::fail('a 412 refuses the answer');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, 'ev-1', 'answer'), $refused->getMessage());
        }
    }

    protected function assertRefusedWithoutPatch(GivenConnectionGoogleAgentConnectionAdapter $googleAdapter, AgentConnectionCalendarInvitationAnswer $invitationAnswer, string $expectedMessage): void
    {
        $this->sentRequests = [];
        try {
            $googleAdapter->answerCalendarInvitation($invitationAnswer);
            self::fail('refused: ' . $expectedMessage);
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame($expectedMessage, $refused->getMessage());
        }
        foreach ($this->sentRequests as $sentRequest) {
            self::assertSame('GET', $sentRequest['request']->getMethod(), 'nothing is written');
        }
    }

    /** @param string[] $recurrence */
    protected function buildEventResponse(string $eventId, string $etag, bool $withSelf = true, bool $selfIsOrganizer = false, array $recurrence = []): Response
    {
        $attendees = [
            ['email' => 'sophie@example.com', 'displayName' => 'Sophie Martin', 'responseStatus' => 'accepted', 'organizer' => !$selfIsOrganizer],
            ['email' => 'max@example.org', 'responseStatus' => 'needsAction'],
        ];
        if ($withSelf) {
            $attendees[] = ['email' => 'owner@example.com', 'responseStatus' => 'needsAction', 'self' => true, 'optional' => true, 'comment' => 'Earlier comment', 'organizer' => $selfIsOrganizer];
        }
        $googleEvent = [
            'id' => $eventId, 'etag' => $etag, 'status' => 'confirmed', 'summary' => 'Quarterly planning',
            'start' => ['dateTime' => '2026-12-10T10:00:00+01:00'], 'end' => ['dateTime' => '2026-12-10T11:00:00+01:00'],
            'organizer' => ['email' => $selfIsOrganizer ? 'owner@example.com' : 'sophie@example.com'],
            'attendees' => $attendees,
        ];
        if ($recurrence !== []) {
            $googleEvent['recurrence'] = $recurrence;
        }
        return new Response(200, ['Content-Type' => 'application/json'], (string)json_encode($googleEvent));
    }

    protected function buildAnswer(string $eventId, string $etag, ?string $comment = null): AgentConnectionCalendarInvitationAnswer
    {
        $invitationAnswer = AgentConnectionCalendarInvitationAnswer::newInstance();
        $invitationAnswer->calendarId = 'primary';
        $invitationAnswer->eventId = $eventId;
        $invitationAnswer->etag = $etag;
        $invitationAnswer->responseStatus = 'accepted';
        $invitationAnswer->comment = $comment;
        $invitationAnswer->selfAddress = 'owner@example.com';
        return $invitationAnswer;
    }

    protected function buildAdapter(Response ...$responses): GivenConnectionGoogleAgentConnectionAdapter
    {
        $this->sentRequests = [];
        $handlerStack = HandlerStack::create(new MockHandler($responses));
        $handlerStack->push(Middleware::history($this->sentRequests));
        $googleClient = new GoogleClient();
        $googleClient->setHttpClient(new GuzzleClient(['handler' => $handlerStack]));
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 31;
        $agentConnection->provider = 'GOOGLE';
        $agentConnection->externalAddress = 'owner@example.com';
        return new GivenConnectionGoogleAgentConnectionAdapter($googleClient, $agentConnection);
    }

    /**
     * @param array<string, mixed> $values
     * @return string[]
     */
    protected function sortedKeys(array $values): array
    {
        $keys = array_keys($values);
        sort($keys);
        return $keys;
    }

    /**
     * @param array<string, mixed> $values
     * @param string[] $keys
     * @return array<string, mixed>
     */
    protected function sortedByKeys(array $values, array $keys): array
    {
        $sortedValues = [];
        foreach ($keys as $key) {
            $sortedValues[$key] = $values[$key] ?? null;
        }
        return $sortedValues;
    }
}
