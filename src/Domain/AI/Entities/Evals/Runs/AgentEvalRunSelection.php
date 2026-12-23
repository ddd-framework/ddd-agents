<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What an evaluation run covers, as an operator chose it: the suites, the agent models, the flavors, optionally a list
 * of case ids and a skill, the judge and the simulated owner's models; or, for a follow-up (the rest of a stopped run,
 * a repeat, one case), the exact case runs ({@see $caseRuns}). Stored on the run (`selection`), read by the estimate,
 * by the start and by the suite command of an admin-started run (`--evalRunId`).
 *
 * The signature ({@see buildSignature()}) is the SHA-256 of the canonical form ({@see buildCanonicalForm()}: every
 * list trimmed, without duplicates and in byte order, the default model as an empty name): two selections that plan
 * the same case runs with the same harness models carry the same signature, whatever order the operator picked them
 * in. Stored runs of one signature give the estimate its range of former totals.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunSelection extends ValueObject
{
    /** @var string How the suite names the conversation's default model */
    public const string DEFAULT_MODEL_LABEL = 'default';

    /** @var string[] The suites (names of `AI.evalSuite.suites`); empty = the suites a run takes by default */
    public array $suites = [];

    /** @var string[] The agent models (model names of the catalog; `default` = the conversation's default model beside named ones); empty = the default model only */
    public array $modelNames = [];

    /** @var string[] The flavors (`call`, `judge`); empty = both */
    public array $flavors = [];

    /** @var string[] Only these case ids; empty = every case of the suites */
    public array $caseIds = [];

    /** @var string|null Only the tools-style fixtures whose skill or file name matches; null = every fixture */
    public ?string $skill = null;

    /** @var string|null The judge model of the judge flavor; null = the configured one */
    public ?string $judgeModelName = null;

    /** @var string|null The simulated owner's model of the judge flavor; null = the configured one */
    public ?string $driverModelName = null;

    /**
     * @var AgentEvalRunSelectedCaseRuns|null Exactly these case runs (a follow-up selection); null = every case run the
     * filters above plan
     */
    public ?AgentEvalRunSelectedCaseRuns $caseRuns = null;

    /**
     * A selection from the filters, each list trimmed and without duplicates (the order of the operator kept).
     *
     * @param string[] $suites
     * @param string[] $modelNames
     * @param string[] $flavors
     * @param string[] $caseIds
     */
    public static function fromFilters(array $suites, array $modelNames, array $flavors, array $caseIds = [], ?string $skill = null): static
    {
        $agentEvalRunSelection = new static();
        $agentEvalRunSelection->suites = static::normalizeList($suites);
        $agentEvalRunSelection->modelNames = static::normalizeModelNames($modelNames);
        $agentEvalRunSelection->flavors = static::normalizeList($flavors);
        $agentEvalRunSelection->caseIds = static::normalizeList($caseIds);
        $trimmedSkill = trim((string)$skill);
        $agentEvalRunSelection->skill = $trimmedSkill !== '' ? $trimmedSkill : null;
        return $agentEvalRunSelection;
    }

    /**
     * A follow-up selection of exactly these case runs: the suites, models and flavors they cover, their case ids and
     * the harness models of `$harnessModelsOf` (the run it follows), so the planning narrows to them.
     */
    public static function forCaseRuns(AgentEvalRunSelectedCaseRuns $agentEvalRunSelectedCaseRuns, ?AgentEvalRunSelection $harnessModelsOf = null): static
    {
        $suites = [];
        $modelNames = [];
        $flavors = [];
        foreach ($agentEvalRunSelectedCaseRuns->getElements() as $agentEvalRunSelectedCaseRun) {
            $suites[] = $agentEvalRunSelectedCaseRun->suite;
            $modelNames[] = $agentEvalRunSelectedCaseRun->modelName ?? '';
            $flavors[] = $agentEvalRunSelectedCaseRun->flavor;
        }
        $agentEvalRunSelection = static::fromFilters($suites, $modelNames, $flavors, $agentEvalRunSelectedCaseRuns->getCaseIds());
        $agentEvalRunSelection->caseRuns = $agentEvalRunSelectedCaseRuns;
        $agentEvalRunSelection->judgeModelName = $harnessModelsOf?->judgeModelName;
        $agentEvalRunSelection->driverModelName = $harnessModelsOf?->driverModelName;
        return $agentEvalRunSelection;
    }

    /**
     * The model names as a selection keeps them: the named models trimmed and once; the default model (an empty name or
     * `default`) as the label `default` beside named ones, and no entry at all when it is the only one (an empty list is
     * the default model).
     *
     * @param array $modelNames
     * @return string[]
     */
    public static function normalizeModelNames(array $modelNames): array
    {
        $namedModelNames = [];
        $hasDefaultModel = false;
        foreach ($modelNames as $modelName) {
            if (!is_scalar($modelName) && $modelName !== null) {
                continue;
            }
            $normalizedModelName = AgentEvalRunSelectedCaseRun::normalizeModelName($modelName !== null ? (string)$modelName : null);
            if ($normalizedModelName === null) {
                $hasDefaultModel = true;
                continue;
            }
            $namedModelNames[] = $normalizedModelName;
        }
        $namedModelNames = static::normalizeList($namedModelNames);
        if ($hasDefaultModel && $namedModelNames !== []) {
            $namedModelNames[] = static::DEFAULT_MODEL_LABEL;
        }
        return $namedModelNames;
    }

    /**
     * A list as a selection keeps it: strings trimmed, empty ones and duplicates removed, the first order kept.
     *
     * @param array $values
     * @return string[]
     */
    public static function normalizeList(array $values): array
    {
        $normalizedValues = [];
        foreach ($values as $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $trimmedValue = trim((string)$value);
            if ($trimmedValue !== '') {
                $normalizedValues[$trimmedValue] = true;
            }
        }
        return array_map('strval', array_keys($normalizedValues));
    }

    /**
     * The model names as the planning takes them: null for the default model; one null when the selection names none.
     *
     * @return array<int, string|null>
     */
    public function getPlannedModelNames(): array
    {
        if ($this->modelNames === []) {
            return [null];
        }
        $plannedModelNamesByKey = [];
        foreach ($this->modelNames as $modelName) {
            $plannedModelName = AgentEvalRunSelectedCaseRun::normalizeModelName($modelName);
            $plannedModelNamesByKey[(string)$plannedModelName] = $plannedModelName;
        }
        return array_values($plannedModelNamesByKey);
    }

    /**
     * The flavors as the planning takes them: the selection's, or both.
     *
     * @return string[]
     */
    public function getPlannedFlavors(): array
    {
        return $this->flavors !== [] ? $this->flavors : [AgentEvalSuiteTask::FLAVOR_CALL, AgentEvalSuiteTask::FLAVOR_JUDGE];
    }

    /** Whether a planned task belongs to the selection: every task without a case-run list, else one of the list. */
    public function includesTask(AgentEvalSuiteTask $agentEvalSuiteTask): bool
    {
        return $this->caseRuns === null || $this->caseRuns->containsTask($agentEvalSuiteTask);
    }

    /**
     * The canonical form the signature hashes: every list in byte order, the default model as '', the case runs as
     * their keys.
     *
     * @return array<string, mixed>
     */
    public function buildCanonicalForm(): array
    {
        $plannedModelNames = [];
        foreach ($this->getPlannedModelNames() as $plannedModelName) {
            $plannedModelNames[] = (string)$plannedModelName;
        }
        return [
            'suites' => static::sortList($this->suites),
            'models' => static::sortList($plannedModelNames),
            'flavors' => static::sortList($this->getPlannedFlavors()),
            'caseIds' => static::sortList($this->caseIds),
            'skill' => $this->skill,
            'judgeModel' => $this->judgeModelName,
            'driverModel' => $this->driverModelName,
            'caseRuns' => $this->caseRuns?->getSortedCaseRunKeys(),
        ];
    }

    /**
     * The strings of a list each once, in byte order.
     *
     * @param string[] $values
     * @return string[]
     */
    protected static function sortList(array $values): array
    {
        $sortedValues = array_values(array_unique(array_map('strval', $values)));
        sort($sortedValues, SORT_STRING);
        return $sortedValues;
    }

    /** The SHA-256 (64 hex characters) of the canonical form. */
    public function buildSignature(): string
    {
        return hash('sha256', (string)json_encode($this->buildCanonicalForm(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** How many case runs the selection names exactly; null without a case-run list. */
    public function countCaseRuns(): ?int
    {
        return $this->caseRuns?->count();
    }
}
