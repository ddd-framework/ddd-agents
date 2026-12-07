<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Tests\Agents\Support\UnitTestCase;

/** The bundle key of a consent request: the drive-write form, a mount's key, and no bundle for an empty key */
class OwnerConsentRequestBundleKeyTest extends UnitTestCase
{
    public function testTheWritesIntoOneDriveSpaceShareOneKey(): void
    {
        $agentDriveMount = new AgentDriveMount();
        $agentDriveMount->storeName = 'clouddrive';
        $agentDriveMount->spaceKey = 'team';

        self::assertSame('drive-write|clouddrive|team', $agentDriveMount->buildWriteBundleKey());
        self::assertSame('drive-write|connection:5|My Drive', OwnerConsentRequest::buildDriveWriteBundleKey('connection:5', 'My Drive'));
    }

    public function testAnEmptyKeyMeansNoBundle(): void
    {
        $ownerConsentRequest = OwnerConsentRequest::forAction('copyFiles', 'DRIVE_COPY', 'copy a', 'b', 'k');

        self::assertNull($ownerConsentRequest->bundleKey, 'no bundling by default');
        self::assertNull($ownerConsentRequest->withBundleKey('  ')->bundleKey);
        self::assertSame('drive-write|clouddrive|team', $ownerConsentRequest->withBundleKey(' drive-write|clouddrive|team ')->bundleKey);
    }
}
