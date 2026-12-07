<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A connected drive a drive search of a call left out because the connection gate refuses it there (a connection set
 * "Only for me" in a conversation others read, or FILES at OFF in this space): the fact for the result and the gate's
 * refusal for the platform note. Nothing of the drive was read.
 */
class AgentDriveSkippedConnectionDrive extends ValueObject
{
    /** @var int The connection's id */
    public int $agentConnectionId = 0;

    /** @var string The connection's name as the owner knows it */
    public string $connectionLabel = '';

    /** @var string Why it is left out, as a fact (no instruction): the result line names it */
    public string $reason = '';

    /** @var string The gate's refusal with what helps (and whether a button is shown): the platform note carries it */
    public string $refusalText = '';

    public static function of(int $agentConnectionId, string $connectionLabel, string $reason, string $refusalText): static
    {
        $agentDriveSkippedConnectionDrive = new static();
        $agentDriveSkippedConnectionDrive->agentConnectionId = $agentConnectionId;
        $agentDriveSkippedConnectionDrive->connectionLabel = $connectionLabel;
        $agentDriveSkippedConnectionDrive->reason = $reason;
        $agentDriveSkippedConnectionDrive->refusalText = $refusalText;
        return $agentDriveSkippedConnectionDrive;
    }

    /** The result line: `Not searched here: the connected drive "<name>" (<reason>).` */
    public function buildResultLine(): string
    {
        return sprintf('Not searched here: the connected drive "%s" (%s).', $this->connectionLabel, rtrim($this->reason, '.'));
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic((string)$this->agentConnectionId);
    }
}
