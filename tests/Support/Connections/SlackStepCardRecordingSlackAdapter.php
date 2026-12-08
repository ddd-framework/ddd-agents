<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

/**
 * The scripted Slack adapter that also keeps the parameters of every call (the blocks of a card, the user of an
 * ephemeral line): `chat.postMessage` answers a fixed `ts`, `chat.update` and `chat.postEphemeral` answer ok.
 */
class SlackStepCardRecordingSlackAdapter extends ScriptedSlackAgentConnectionAdapter
{
    public const string CARD_TS = '1765000000.000100';

    /** @var array<int, array{method: string, parameters: array<string, mixed>}> */
    public array $recordedCalls = [];

    public function __construct()
    {
        parent::__construct();
        $this->answer('chat.postMessage', ['ok' => true, 'ts' => self::CARD_TS, 'channel' => 'C0CHANNEL']);
        $this->answer('chat.update', ['ok' => true, 'ts' => self::CARD_TS, 'channel' => 'C0CHANNEL']);
        $this->answer('chat.postEphemeral', ['ok' => true, 'message_ts' => '1765000000.000200']);
    }

    /** @return array<int, array<string, mixed>> the parameters of the calls of one method, in order */
    public function findParametersOfMethod(string $method): array
    {
        $parametersOfMethod = [];
        foreach ($this->recordedCalls as $recordedCall) {
            if ($recordedCall['method'] === $method) {
                $parametersOfMethod[] = $recordedCall['parameters'];
            }
        }
        return $parametersOfMethod;
    }

    protected function callApi(string $method, array $parameters, string $httpMethod = 'POST'): array
    {
        $this->recordedCalls[] = ['method' => $method, 'parameters' => $parameters];
        return parent::callApi($method, $parameters, $httpMethod);
    }
}
