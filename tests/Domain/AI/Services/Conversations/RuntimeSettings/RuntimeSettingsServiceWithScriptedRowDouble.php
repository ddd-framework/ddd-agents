<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RuntimeSettings;

use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService;
use RuntimeException;

/**
 * The runtime settings service with the stored row given by the test (null = no row), the table check answered by
 * the test and the process cache group left out. Everything else runs as it is.
 */
class RuntimeSettingsServiceWithScriptedRowDouble extends AgentRuntimeSettingsService
{
    /** @var array<string, mixed>|null The stored row of the environment as the database would return it */
    public ?array $storedRow = null;

    public bool $tableAvailable = true;

    /** True = the read of the row throws (a broken connection) */
    public bool $readThrows = false;

    /** How often the row was read from the "table" */
    public int $rowReads = 0;

    /** @var string[] What the service logged */
    public array $loggedFailures = [];

    /** @var string[] Model names the catalog offers the agent */
    public array $selectableModelNames = ['model-default', 'model-large'];

    public function isSettingsTableAvailable(): bool
    {
        return $this->tableAvailable;
    }

    public function findSelectableModelNames(): array
    {
        return $this->selectableModelNames;
    }

    protected function readValuesThroughProcessCache(string $environment): ?\DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues
    {
        return $this->buildValuesFromRow($this->readStoredRow($environment) ?? []);
    }

    protected function readStoredRow(string $environment): ?array
    {
        $this->rowReads++;
        if ($this->readThrows) {
            throw new RuntimeException('the settings cannot be read');
        }
        return $this->tableAvailable ? $this->storedRow : null;
    }

    protected function logFailedReadOnce(string $what, \Throwable $error): void
    {
        if (static::$failedReadWasLogged) {
            return;
        }
        static::$failedReadWasLogged = true;
        $this->loggedFailures[] = $what . ': ' . $error->getMessage();
    }
}
