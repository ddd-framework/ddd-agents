<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalImageExpectation;
use DDD\Domain\AI\Entities\Evals\AgentEvalImagesAfterRunCheck;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The picture check after a run as a case states it: the read, the entries, their references and thresholds, and
 * the stored file each entry finds in the read's structured result.
 */
class AgentEvalImagesAfterRunCheckTest extends UnitTestCase
{
    public function testTheBlockIsReadIntoItsReadAndItsEntries(): void
    {
        $agentEvalImagesAfterRunCheck = AgentEvalImagesAfterRunCheck::fromImagesAfterRunBlock([
            'readTool' => 'app.evals.readLogos',
            'args' => ['names' => ['A']],
            'images' => [
                ['path' => 'records.0.logoFile', 'reference' => 'refs/a.png', 'minSimilarity' => 0.9],
                ['path' => 'records.1.logoFile', 'reference' => ['refs/b.png', ' ', 'refs/b2.png']],
                ['path' => 'records.2.logoFile', 'absent' => true],
                ['reference' => 'refs/none.png'],
            ],
        ]);
        $this->assertTrue($agentEvalImagesAfterRunCheck->hasExpectations());
        $this->assertSame('app.evals.readLogos', $agentEvalImagesAfterRunCheck->readCallTemplate?->toolName);
        $expectations = $agentEvalImagesAfterRunCheck->imageExpectations->getElements();
        $this->assertCount(3, $expectations);
        $this->assertSame(['refs/a.png'], $expectations[0]->referenceFiles);
        $this->assertSame(0.9, $expectations[0]->minSimilarity);
        $this->assertSame(['refs/b.png', 'refs/b2.png'], $expectations[1]->referenceFiles);
        $this->assertSame(AgentEvalImageExpectation::DEFAULT_MIN_SIMILARITY, $expectations[1]->minSimilarity);
        $this->assertTrue($expectations[2]->isAbsenceExpected);
        $this->assertSame('imagesAfterRun[records.2.logoFile]', $expectations[2]->buildLabel());
    }

    public function testTheStoredFileIsFoundAtItsPathOrFixed(): void
    {
        $structuredContent = ['records' => [['logoFile' => 'media/42'], ['logoFile' => null], ['logoFile' => 7]]];
        $first = AgentEvalImageExpectation::fromBlockEntry(['path' => 'records.0.logoFile']);
        $second = AgentEvalImageExpectation::fromBlockEntry(['path' => 'records.1.logoFile']);
        $third = AgentEvalImageExpectation::fromBlockEntry(['path' => 'records.2.logoFile']);
        $fixed = AgentEvalImageExpectation::fromBlockEntry(['file' => 'out/logos/a.png']);
        $this->assertSame('media/42', $first?->findStoredFile($structuredContent));
        $this->assertSame('', $second?->findStoredFile($structuredContent));
        $this->assertSame('7', $third?->findStoredFile($structuredContent));
        $this->assertSame('out/logos/a.png', $fixed?->findStoredFile(null));
        $this->assertNull(AgentEvalImageExpectation::fromBlockEntry('records.0'));
    }
}
