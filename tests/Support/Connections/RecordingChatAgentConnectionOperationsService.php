<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionProviderCall;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;

/**
 * The gate of {@see SkippedDrivesAgentConnectionOperationsService} for the chat tools: a read runs the space, audience
 * and level gates, then records the channel the provider would read instead of calling it; an outward step runs the
 * same gates and records its recipients.
 */
class RecordingChatAgentConnectionOperationsService extends SkippedDrivesAgentConnectionOperationsService
{
    /** @var string[] the channel ids of the reads, in order */
    public array $readChannelIds = [];

    /** @var string[] the provider methods of the reads, in order (`readChatThread`, `readChatChannelHistory`) */
    public array $readMethods = [];

    /** @var array<int, array<int, mixed>> the provider arguments of the reads, in order */
    public array $readArguments = [];

    /** @var string[] the channel ids of the posts, in order */
    public array $postedChannelIds = [];

    /** @var AgentConnectionOperation[] the outward steps, in order (their card texts) */
    public array $postedOperations = [];

    public function runRead(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target = ''): mixed
    {
        $this->requireConnectionUsableHere($agentConnectionOperation, AgentConnectionPermission::LEVEL_READ);
        if ($providerCall instanceof AgentConnectionProviderCall) {
            $this->readChannelIds[] = (string)($providerCall->arguments[0] ?? '');
            $this->readMethods[] = $providerCall->method;
            $this->readArguments[] = $providerCall->arguments;
        }
        return new AgentConnectionChatMessages();
    }

    public function runOutwardStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        $this->requireConnectionUsableHere($agentConnectionOperation, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $this->postedChannelIds = [...$this->postedChannelIds, ...$agentConnectionOperation->recipients];
        $this->postedOperations[] = $agentConnectionOperation;
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->channelId = $agentConnectionOperation->recipients[0] ?? null;
        return $sendResult;
    }
}
