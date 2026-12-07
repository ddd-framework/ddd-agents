<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Tests\Agents\Support\Connections\GivenClientGoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;
use Google\Client as GoogleClient;
use Google\Service\Exception as GoogleServiceException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * Gmail's 404 or 400 for an unknown or malformed mail id (a stale or injected reference) is "not found" (null, as the
 * adapter contract says), never an error that counts against the owner's mailbox; any other error stays an error.
 */
class GmailAttachmentUnknownMailTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(GoogleClient::class)) {
            self::markTestSkipped('needs google/apiclient, which the package only suggests');
        }
    }

    public function testAnUnknownOrMalformedMailIdIsNotFound(): void
    {
        foreach ([404 => 'Requested entity was not found.', 400 => 'Invalid id value'] as $status => $reason) {
            $googleAdapter = new GivenClientGoogleAgentConnectionAdapter($this->buildGoogleClient(new Response($status, ['Content-Type' => 'application/json'], (string)json_encode(['error' => ['code' => $status, 'message' => $reason]]))));
            self::assertNull($googleAdapter->readMailAttachment('1a2507381b23a44f', '1', 1_000_000), (string)$status);
        }
    }

    public function testAnyOtherErrorOfGmailStaysAnError(): void
    {
        $googleAdapter = new GivenClientGoogleAgentConnectionAdapter($this->buildGoogleClient(new Response(500, ['Content-Type' => 'application/json'], (string)json_encode(['error' => ['code' => 500, 'message' => 'Backend Error']]))));
        $this->expectException(GoogleServiceException::class);
        $googleAdapter->readMailAttachment('1a2507381b23a44f', '1', 1_000_000);
    }

    protected function buildGoogleClient(Response ...$responses): GoogleClient
    {
        $googleClient = new GoogleClient();
        $googleClient->setHttpClient(new GuzzleClient(['handler' => HandlerStack::create(new MockHandler($responses))]));
        return $googleClient;
    }
}
