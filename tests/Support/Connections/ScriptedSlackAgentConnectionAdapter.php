<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * The Slack adapter on scripted answers per API method (no network, no stored token): a test sets what a method answers
 * (a JSON body, or a whole response such as a 429) and reads which methods were called with which parameters.
 */
class ScriptedSlackAgentConnectionAdapter extends SlackAgentConnectionAdapter
{
    /** @var array<string, Response[]> per API method the answers, in order (the last one repeats) */
    public array $responsesByMethod = [];

    /** @var string[] the called methods, in order, each with its query (`conversations.list?cursor=…`) */
    public array $calls = [];

    /** @var array<int, array{0: string, 1: array<string, mixed>}> every API call as [method, parameters], in order */
    public array $apiCallParameters = [];

    public function __construct()
    {
        $this->setHttpClient(new HttpClient(['handler' => HandlerStack::create(function (RequestInterface $request): PromiseInterface {
            $method = substr($request->getUri()->getPath(), strlen('/api/'));
            $this->calls[] = $method . ($request->getUri()->getQuery() !== '' ? '?' . $request->getUri()->getQuery() : '');
            $responses = $this->responsesByMethod[$method] ?? [];
            if ($responses === []) {
                return Create::promiseFor(static::jsonResponse(['ok' => false, 'error' => 'unknown_method']));
            }
            $response = count($responses) > 1 ? array_shift($this->responsesByMethod[$method]) : $responses[0];
            return $response->getStatusCode() >= 400
                ? Create::rejectionFor(new ClientException('Slack answered ' . $response->getStatusCode(), $request, $response))
                : Create::promiseFor($response);
        })]));
    }

    /** @param array<string, mixed> ...$answers the bodies, in order */
    public function answer(string $method, array ...$answers): static
    {
        $this->responsesByMethod[$method] = array_map(static fn (array $answer): Response => static::jsonResponse($answer), $answers);
        return $this;
    }

    public function answerRateLimited(string $method, ?string $retryAfter): static
    {
        $this->responsesByMethod[$method] = [new Response(429, $retryAfter !== null ? ['Retry-After' => $retryAfter] : [], '')];
        return $this;
    }

    /** @return string[] the called methods without their queries */
    public function getCalledMethods(): array
    {
        return array_map(static fn (string $call): string => explode('?', $call)[0], $this->calls);
    }

    /** @param array<string, mixed> $answer */
    public static function jsonResponse(array $answer): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string)json_encode($answer));
    }

    protected function callApi(string $method, array $parameters, string $httpMethod = 'POST'): array
    {
        $this->apiCallParameters[] = [$method, $parameters];
        return $this->callApiWithToken($method, $parameters, $httpMethod, 'xoxb-test');
    }
}
