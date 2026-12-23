<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One case a suite offers to a selection: its id, its fixture, whether it writes (a production stage skips it).
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalSuiteCatalogCase extends ValueObject
{
    /** @var string The case id */
    public string $caseId = '';

    /** @var string The fixture file (without `.json`) */
    public string $fixtureName = '';

    /** @var string|null The skill the fixture covers; null when it names none */
    public ?string $skillName = null;

    /** @var string How it touches its scope: none, read, write or exclusive */
    public string $access = '';

    /** @var bool Whether it writes (access write or exclusive) */
    public bool $writes = false;

    public static function forCase(string $caseId, string $fixtureName, ?string $skillName, string $access, bool $writes): static
    {
        $agentEvalSuiteCatalogCase = new static();
        $agentEvalSuiteCatalogCase->caseId = $caseId;
        $agentEvalSuiteCatalogCase->fixtureName = $fixtureName;
        $agentEvalSuiteCatalogCase->skillName = $skillName !== null && $skillName !== '' ? $skillName : null;
        $agentEvalSuiteCatalogCase->access = $access;
        $agentEvalSuiteCatalogCase->writes = $writes;
        return $agentEvalSuiteCatalogCase;
    }

    /** Content-keyed: a case id once per suite. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->caseId);
    }
}
