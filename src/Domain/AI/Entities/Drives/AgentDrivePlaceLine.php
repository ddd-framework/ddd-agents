<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/** The identity line a search gave for one mounted place (drive, connection, account), also without hits */
class AgentDrivePlaceLine extends ValueObject
{
    /** @var string The mount path (`drivespaces/<name>`) */
    public string $mountPath = '';

    /** @var string The identity line as the place's store builds it */
    public string $line = '';

    public static function of(string $mountPath, string $line): static
    {
        $agentDrivePlaceLine = new static();
        $agentDrivePlaceLine->mountPath = $mountPath;
        $agentDrivePlaceLine->line = $line;
        return $agentDrivePlaceLine;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->mountPath);
    }
}
