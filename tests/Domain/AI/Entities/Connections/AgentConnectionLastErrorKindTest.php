<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The kind of a connection's last error, which the screens show as a translated summary instead of the provider's
 * English text: by the status first, then by the provider's error code in the text; none without a stored error.
 */
class AgentConnectionLastErrorKindTest extends UnitTestCase
{
    public function testTheKindFollowsTheStatusAndTheProvidersErrorCode(): void
    {
        $kindsByStatusAndText = [
            [AgentConnection::STATUS_CONNECTED, 'permalink: Slack chat.getPermalink answered message_not_found.', AgentConnection::LAST_ERROR_KIND_ITEM_NOT_FOUND],
            [AgentConnection::STATUS_ERROR, 'Slack conversations.list answered missing_scope', AgentConnection::LAST_ERROR_KIND_MISSING_SCOPE],
            [AgentConnection::STATUS_CONNECTED, 'Slack chat.postMessage answered ratelimited', AgentConnection::LAST_ERROR_KIND_RATE_LIMITED],
            [AgentConnection::STATUS_PAUSED, 'Slack auth.test answered invalid_auth', AgentConnection::LAST_ERROR_KIND_AUTHORIZATION],
            [AgentConnection::STATUS_ERROR, 'Login refused by the mail server', AgentConnection::LAST_ERROR_KIND_PROVIDER_ERROR],
            [AgentConnection::STATUS_REVOKED, 'merged into connection 12', AgentConnection::LAST_ERROR_KIND_MERGED],
            [AgentConnection::STATUS_GRANT_REVOKED, 'invalid_grant: Token has been expired or revoked.', AgentConnection::LAST_ERROR_KIND_GRANT_REVOKED],
            [AgentConnection::STATUS_EXPIRED, 'no refresh token', AgentConnection::LAST_ERROR_KIND_EXPIRED],
        ];
        foreach ($kindsByStatusAndText as [$status, $lastErrorText, $expectedKind]) {
            $agentConnection = new AgentConnection();
            $agentConnection->status = $status;
            $agentConnection->lastErrorText = $lastErrorText;
            self::assertSame($expectedKind, $agentConnection->getLastErrorKind(), $lastErrorText);
        }
    }

    public function testNoKindWithoutAStoredError(): void
    {
        $agentConnection = new AgentConnection();
        $agentConnection->status = AgentConnection::STATUS_GRANT_REVOKED;
        self::assertNull($agentConnection->getLastErrorKind());
        $agentConnection->lastErrorText = '  ';
        self::assertNull($agentConnection->getLastErrorKind());
    }
}
