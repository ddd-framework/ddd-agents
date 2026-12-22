<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelShortfall;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelShortfalls;
use DDD\Domain\AI\Entities\Connections\AgentConnectionOAuthCompletion;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionOAuthStartPostRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The OAuth callback's return URL: `connected=<id>` as before, the levels not granted in full in `levelShortfalls`; a
 * reconsent not granted in full keeps its `connectError`. The connect's levels come from `requestedLevels`.
 */
class AdminAgentConnectionOAuthReturnTest extends UnitTestCase
{
    public function testAConnectGrantedInFullReturnsAsBefore(): void
    {
        $returnUrl = (new AdminAgentConnectionOAuthFixtureController())->buildOAuthCallbackCompletedUrlForTest('https://app.example/connections', AgentConnectionOAuthCompletion::of(static::buildConnection(), AgentConnectionLevelShortfalls::newInstance(), false));

        self::assertSame('https://app.example/connections?connected=52', $returnUrl);
    }

    public function testAConnectWithShortfallsIsConnectedAndNamesThem(): void
    {
        $returnUrl = (new AdminAgentConnectionOAuthFixtureController())->buildOAuthCallbackCompletedUrlForTest('https://app.example/connections', AgentConnectionOAuthCompletion::of(static::buildConnection(), static::buildShortfalls(), false));

        self::assertSame('https://app.example/connections?connected=52&levelShortfalls=MAIL%3ASEND_WITH_APPROVAL%3ADRAFT%2CFILES%3AWRITE_WITH_APPROVAL%3AOFF', $returnUrl);
    }

    public function testAReconsentWithShortfallsKeepsItsError(): void
    {
        $returnUrl = (new AdminAgentConnectionOAuthFixtureController())->buildOAuthCallbackCompletedUrlForTest('https://app.example/connections', AgentConnectionOAuthCompletion::of(static::buildConnection(), static::buildShortfalls(), true));

        self::assertStringStartsWith('https://app.example/connections?connectError=' . rawurlencode('The provider did not grant everything for MAIL SEND_WITH_APPROVAL, FILES WRITE_WITH_APPROVAL (a permission was unticked).'), $returnUrl);
        self::assertStringEndsWith('&levelShortfalls=MAIL%3ASEND_WITH_APPROVAL%3ADRAFT%2CFILES%3AWRITE_WITH_APPROVAL%3AOFF', $returnUrl);
    }

    public function testTheConnectTakesTheRequestedLevelsOfTheRequest(): void
    {
        $requestDto = new AdminAgentConnectionOAuthStartPostRequestDto();
        $requestDto->requestedLevels = [AgentConnectionLevelRequest::of('MAIL', 'DRAFT'), (object)['capability' => 'FILES', 'level' => 'WRITE_WITH_APPROVAL']];

        $levelRequests = (new AdminAgentConnectionOAuthFixtureController())->resolveConnectLevelRequestsForTest($requestDto, new Account());

        self::assertSame(['MAIL' => 'DRAFT', 'FILES' => 'WRITE_WITH_APPROVAL'], $levelRequests->toLevelsByCapability());
    }

    protected static function buildConnection(): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 52;
        return $agentConnection;
    }

    protected static function buildShortfalls(): AgentConnectionLevelShortfalls
    {
        $levelShortfalls = AgentConnectionLevelShortfalls::newInstance();
        $mailShortfall = AgentConnectionLevelShortfall::of('MAIL', 'SEND_WITH_APPROVAL', 'DRAFT');
        $levelShortfalls->add($mailShortfall);
        $filesShortfall = AgentConnectionLevelShortfall::of('FILES', 'WRITE_WITH_APPROVAL', 'OFF');
        $levelShortfalls->add($filesShortfall);
        return $levelShortfalls;
    }
}
