<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesMcpResponseDto;
use PHPUnit\Framework\TestCase;

/** A store names the places a call does not mount; each note once, in the platform note beside the result */
class AgentDriveMountsOmissionNotesTest extends TestCase
{
    public function testOmissionNotesGoToThePlatformNoteOnceEach(): void
    {
        $agentDriveMounts = new AgentDriveMounts();
        $agentDriveMount = new AgentDriveMount();
        $agentDriveMount->mountName = 'library';
        $agentDriveMount->spaceKey = 'library';
        $agentDriveMounts->add($agentDriveMount);
        $agentDriveMounts->addOmissionNote('drive "Sales": the connection is "Only for me"');
        $agentDriveMounts->addOmissionNote('drive "Sales": the connection is "Only for me"');
        $agentDriveMounts->addOmissionNote('  ');

        self::assertCount(1, explode("\n", $agentDriveMounts->buildStateLines()), 'the notes stay out of the screened mount list');
        self::assertSame(['Not mounted here: drive "Sales": the connection is "Only for me"'], $agentDriveMounts->buildOmissionNoteLines());

        $agentDriveFilesMcpResponseDto = new AgentDriveFilesMcpResponseDto();
        $agentDriveFilesMcpResponseDto->mounts = $agentDriveMounts;
        $agentDriveFilesMcpResponseDto->addGuidanceLine('Computing over these files: …');
        self::assertStringNotContainsString('Not mounted here', $agentDriveFilesMcpResponseDto->toLlmMarkdown());
        self::assertSame("Computing over these files: …\nNot mounted here: drive \"Sales\": the connection is \"Only for me\"", $agentDriveFilesMcpResponseDto->buildPlatformNoteForModel());
    }
}
