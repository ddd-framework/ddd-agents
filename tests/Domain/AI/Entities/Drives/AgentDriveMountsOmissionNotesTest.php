<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use PHPUnit\Framework\TestCase;

/** A store names the places a call does not mount; the state lines carry each note once, after the mounts */
class AgentDriveMountsOmissionNotesTest extends TestCase
{
    public function testOmissionNotesFollowTheMountsOnceEach(): void
    {
        $agentDriveMounts = new AgentDriveMounts();
        $agentDriveMount = new AgentDriveMount();
        $agentDriveMount->mountName = 'library';
        $agentDriveMount->spaceKey = 'library';
        $agentDriveMounts->add($agentDriveMount);
        $agentDriveMounts->addOmissionNote('drive "Sales": the connection is "Only for me"');
        $agentDriveMounts->addOmissionNote('drive "Sales": the connection is "Only for me"');
        $agentDriveMounts->addOmissionNote('  ');

        $stateLines = explode("\n", $agentDriveMounts->buildStateLines());
        self::assertCount(2, $stateLines);
        self::assertSame('Not mounted here: drive "Sales": the connection is "Only for me"', $stateLines[1]);
    }
}
