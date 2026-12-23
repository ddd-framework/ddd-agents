<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimateLine;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRun;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRuns;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteRunProgress;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A selection's signature is its canonical form: the operator's order, duplicates and the default model's spelling do
 * not change it; a case-run list does. The value objects of a run survive the JSON of their columns.
 */
class AgentEvalRunSelectionTest extends UnitTestCase
{
    public function testTheSignatureIgnoresOrderDuplicatesAndTheDefaultModelSpelling(): void
    {
        $firstSelection = AgentEvalRunSelection::fromFilters(['tools', 'selection', 'tools'], ['VENDOR.MODEL_B', 'VENDOR.MODEL_A'], ['judge', 'call']);
        $secondSelection = AgentEvalRunSelection::fromFilters(['selection', 'tools'], ['VENDOR.MODEL_A', ' VENDOR.MODEL_B '], []);
        self::assertSame($firstSelection->buildSignature(), $secondSelection->buildSignature());
        self::assertSame(64, strlen($firstSelection->buildSignature()));

        $defaultModel = AgentEvalRunSelection::fromFilters(['tools'], [], ['call']);
        $defaultModelByLabel = AgentEvalRunSelection::fromFilters(['tools'], ['default'], ['call']);
        self::assertSame($defaultModel->buildSignature(), $defaultModelByLabel->buildSignature());
        self::assertSame([null], $defaultModel->getPlannedModelNames());

        $withCaseRuns = AgentEvalRunSelection::forCaseRuns(AgentEvalRunSelectedCaseRuns::newInstance());
        self::assertNotSame($defaultModel->buildSignature(), $withCaseRuns->buildSignature());
    }

    public function testACaseRunListNarrowsThePlanToItsCaseRuns(): void
    {
        $agentEvalRunSelectedCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
        $selectedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.list', null, 'call');
        $agentEvalRunSelectedCaseRuns->add($selectedCaseRun);
        $agentEvalRunSelection = AgentEvalRunSelection::forCaseRuns($agentEvalRunSelectedCaseRuns);

        self::assertSame(['tools'], $agentEvalRunSelection->suites);
        self::assertSame(['catalog.list'], $agentEvalRunSelection->caseIds);
        self::assertSame([null], $agentEvalRunSelection->getPlannedModelNames());
        self::assertTrue($agentEvalRunSelection->includesTask($this->buildTask('tools', 'catalog.list', null, 'call')));
        self::assertFalse($agentEvalRunSelection->includesTask($this->buildTask('tools', 'catalog.list', null, 'judge')));
        self::assertFalse($agentEvalRunSelection->includesTask($this->buildTask('tools', 'catalog.list', 'VENDOR.MODEL_A', 'call')));
    }

    public function testTheValueObjectsOfARunSurviveTheirJson(): void
    {
        $agentEvalRunSelectedCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
        $selectedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.list', 'VENDOR.MODEL_A', 'judge');
        $agentEvalRunSelectedCaseRuns->add($selectedCaseRun);
        $agentEvalRunSelection = AgentEvalRunSelection::forCaseRuns($agentEvalRunSelectedCaseRuns);
        $agentEvalRunSelection->judgeModelName = 'VENDOR.JUDGE';
        $readSelection = AgentEvalRunSelection::newInstance();
        $storedSelection = json_decode((string)$agentEvalRunSelection->toJSON());
        $readSelection->setPropertiesFromObject($storedSelection);
        self::assertSame($agentEvalRunSelection->buildSignature(), $readSelection->buildSignature());
        self::assertSame('VENDOR.JUDGE', $readSelection->judgeModelName);
        self::assertInstanceOf(AgentEvalRunSelectedCaseRun::class, $readSelection->caseRuns?->first());

        $agentEvalRunEstimate = AgentEvalRunEstimate::newInstance();
        $agentEvalRunEstimate->lines->findOrAddLine(AgentEvalRunEstimateLine::PART_JUDGE)->addCaseRuns(3, 0.1, AgentEvalRunEstimateLine::UNIT_SOURCE_MEASURED);
        $agentEvalRunEstimate->blockers->addBlocker('usage_log_off', 'The usage log is off.');
        $readEstimate = AgentEvalRunEstimate::newInstance();
        $storedEstimate = json_decode((string)$agentEvalRunEstimate->toJSON());
        $readEstimate->setPropertiesFromObject($storedEstimate);
        self::assertSame(0.3, $readEstimate->lines->findLine(AgentEvalRunEstimateLine::PART_JUDGE)?->costInUSD);
        self::assertTrue($readEstimate->blockers->hasCode('usage_log_off'));

        $agentEvalSuiteRunProgress = AgentEvalSuiteRunProgress::newInstance();
        $agentEvalSuiteRunProgress->queuedCaseRuns->add($selectedCaseRun);
        $readProgress = AgentEvalSuiteRunProgress::newInstance();
        $storedProgress = json_decode((string)$agentEvalSuiteRunProgress->toJSON());
        $readProgress->setPropertiesFromObject($storedProgress);
        self::assertSame(1, $readProgress->queuedCaseRuns->count());
    }

    protected function buildTask(string $suite, string $caseId, ?string $modelName, string $flavor): AgentEvalSuiteTask
    {
        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->suite = $suite;
        $agentEvalSuiteTask->caseId = $caseId;
        $agentEvalSuiteTask->modelName = $modelName;
        $agentEvalSuiteTask->flavor = $flavor;
        return $agentEvalSuiteTask;
    }
}
