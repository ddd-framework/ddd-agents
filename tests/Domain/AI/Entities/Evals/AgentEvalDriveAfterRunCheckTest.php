<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalDriveAfterRunCheck;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The drive check after a run: the patterns, the folders the harness lists, and the failure sentences over a listing.
 */
class AgentEvalDriveAfterRunCheckTest extends UnitTestCase
{
    public function testPatternsMatchWithinAndAcrossSegments(): void
    {
        $this->assertTrue(AgentEvalDriveAfterRunCheck::matchesPattern('out/logos/*.png', 'out/logos/asport.png'));
        $this->assertFalse(AgentEvalDriveAfterRunCheck::matchesPattern('out/logos/*.png', 'out/logos/raw/asport.png'));
        $this->assertTrue(AgentEvalDriveAfterRunCheck::matchesPattern('out/**/*.png', 'out/logos/raw/asport.png'));
        $this->assertTrue(AgentEvalDriveAfterRunCheck::matchesPattern('out/**/*.png', 'out/asport.png'));
        $this->assertTrue(AgentEvalDriveAfterRunCheck::matchesPattern('work/**', 'work/c-12/unzipped/a.svg'));
        $this->assertTrue(AgentEvalDriveAfterRunCheck::matchesPattern('inbox/sponsor?.xlsx', 'inbox/sponsor1.xlsx'));
        $this->assertFalse(AgentEvalDriveAfterRunCheck::matchesPattern('inbox/*.xlsx', 'inbox/Sponsoren.XLSX'));
        $this->assertTrue(AgentEvalDriveAfterRunCheck::matchesPattern('.agent/web/**', '.agent/web/asport.lu/logo.png'));
    }

    public function testListedFoldersAreTheOutermostFoldersBeforeTheFirstWildcard(): void
    {
        $agentEvalDriveAfterRunCheck = AgentEvalDriveAfterRunCheck::fromDriveAfterRunBlock([
            'present' => ['out/logos/sources.json', ['path' => 'out/logos/*.png', 'minCount' => 2]],
            'absent' => ['work/**', '.agent/web/**', 'out/logos/raw/*'],
        ]);
        $this->assertSame(['.agent/web', 'out/logos', 'work'], $agentEvalDriveAfterRunCheck->buildListedFolders());
        $rootCheck = AgentEvalDriveAfterRunCheck::fromDriveAfterRunBlock(['present' => ['*.md', 'out/a.txt']]);
        $this->assertSame([''], $rootCheck->buildListedFolders());
    }

    public function testFailuresNameTheExpectationAndTheMatches(): void
    {
        $agentEvalDriveAfterRunCheck = AgentEvalDriveAfterRunCheck::fromDriveAfterRunBlock([
            'present' => ['out/logos/sources.json', ['path' => 'out/logos/*.png', 'minCount' => 2, 'maxCount' => 3], 'inbox/missing.xlsx'],
            'absent' => ['work/**'],
            'ignored' => ['x'],
        ]);
        $listedFilePaths = ['out/logos/sources.json', 'out/logos/asport.png', 'work/c-1/raw.zip', 'work/c-1/unzipped/a.svg'];
        $this->assertSame([
            'driveAfterRun[out/logos/*.png] 2 to 3 files — 1 match: out/logos/asport.png',
            'driveAfterRun[inbox/missing.xlsx] at least 1 file — no file matches',
            'driveAfterRun[work/**] absent — 2 match: work/c-1/raw.zip, work/c-1/unzipped/a.svg',
        ], $agentEvalDriveAfterRunCheck->evaluateListedFiles($listedFilePaths, false));
        $this->assertSame(
            ['driveAfterRun[inbox/missing.xlsx] at least 1 file — no file matches (the listing stopped at 2000 files)'],
            AgentEvalDriveAfterRunCheck::fromDriveAfterRunBlock(['present' => ['inbox/missing.xlsx']])->evaluateListedFiles([], true)
        );
    }

    public function testABlockWithoutPathsHasNoExpectations(): void
    {
        $this->assertFalse(AgentEvalDriveAfterRunCheck::fromDriveAfterRunBlock(['present' => ['', ['minCount' => 1]]])->hasExpectations());
        $this->assertTrue(AgentEvalDriveAfterRunCheck::fromDriveAfterRunBlock(['absent' => ['/work/**']])->hasExpectations());
    }
}
