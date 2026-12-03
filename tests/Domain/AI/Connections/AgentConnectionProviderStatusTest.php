<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent;
use DDD\Tests\Agents\Support\Connections\SmallChunkGoogleDriveWorkspaceClient;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use RuntimeException;

/**
 * The provider's HTTP status as a typed field of the connection exceptions: set by the Google drive client on a
 * refusal (4xx) and a failure (5xx), null for a guard and the network, found again behind the gate's wrapping.
 */
class AgentConnectionProviderStatusTest extends UnitTestCase
{
    public function testTheGoogleDriveClientSetsTheProvidersStatus(): void
    {
        try {
            $this->buildClient(new Response(404, [], (string)json_encode(['error' => ['code' => 404, 'message' => 'File not found: folder-9.']])))
                ->listFolderChildren('folder-9', null, 100);
            self::fail('a 404 is a refusal');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(404, $refused->getProviderStatus());
        }
        try {
            $this->buildClient(new Response(403, [], (string)json_encode(['error' => ['code' => 403, 'message' => 'Insufficient permissions.']])))
                ->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(Utils::streamFor('bytes'), 5, 'application/pdf'));
            self::fail('a 403 is a refusal');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(403, $refused->getProviderStatus(), 'the upload path too');
        }
        try {
            $this->buildClient(new Response(503, [], (string)json_encode(['error' => ['code' => 503, 'message' => 'Backend Error']])))
                ->getDriveItem('file-1');
            self::fail('a 503 is a failure');
        } catch (AgentConnectionProviderException $failure) {
            self::assertSame(503, $failure->getProviderStatus());
        }
    }

    public function testAGuardAndTheNetworkCarryNoStatusAndTheGatesWrappingKeepsIt(): void
    {
        self::assertNull((new AgentConnectionRefusedException('The level of this connection does not allow writing.'))->getProviderStatus());
        self::assertNull(AgentConnectionRefusedException::findProviderStatusOf(new AgentConnectionRefusedException('The drive provider refused (404): x')), 'the sentence is never read');
        $providerFailure = AgentConnectionProviderException::withProviderStatus('The drive provider failed (502): Bad Gateway', 502, new RuntimeException('transport'));
        // the gate's wrapping (AgentConnectionOperationsService::callProvider()): a named `previous`, never a literal for the by-reference details
        $wrapped = new AgentConnectionProviderException('The provider of "Drive" answered with an error: ' . $providerFailure->getMessage(), previous: $providerFailure);
        self::assertNull($wrapped->getProviderStatus());
        self::assertSame(502, AgentConnectionProviderException::findProviderStatusOf($wrapped));
        self::assertArrayNotHasKey('providerStatus', get_object_vars($providerFailure), 'not part of an error answer');
    }

    /** A client over a mocked Guzzle client answering `$responses` in order */
    protected function buildClient(Response ...$responses): SmallChunkGoogleDriveWorkspaceClient
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->method('request')->willReturnCallback(static function () use (&$responses): Response {
            $response = array_shift($responses);
            self::assertNotNull($response, 'a request more than the test expects');
            return $response;
        });
        return new SmallChunkGoogleDriveWorkspaceClient($httpClient);
    }
}
