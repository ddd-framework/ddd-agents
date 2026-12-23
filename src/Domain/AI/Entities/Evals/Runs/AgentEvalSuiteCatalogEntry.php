<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One suite an operator can select (`AI.evalSuite.suites`): its name, the kind of its tasks, the flavors it runs in,
 * whether a run without a suite list takes it, and its cases.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalSuiteCatalogEntry extends ValueObject
{
    /** @var string The suite name */
    public string $suiteName = '';

    /** @var string The kind of its tasks (`toolsCase`, `selectionCase`, `recallCase` or an application's own) */
    public string $taskKind = '';

    /** @var string[] The flavors it runs in */
    public array $flavors = [];

    /** @var bool Whether a run without a suite list takes it */
    public bool $isDefault = true;

    /** @var int How many cases it offers */
    public int $caseCount = 0;

    /** @var int Of them, how many write */
    public int $writingCaseCount = 0;

    /** @var AgentEvalSuiteCatalogCases Its cases */
    public AgentEvalSuiteCatalogCases $cases;

    /** @var string|null Why its fixtures could not be read; null when they could */
    public ?string $unreadableReason = null;

    public function __construct()
    {
        parent::__construct();
        $this->cases = AgentEvalSuiteCatalogCases::newInstance();
    }

    /** Content-keyed by the suite name. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->suiteName);
    }
}
