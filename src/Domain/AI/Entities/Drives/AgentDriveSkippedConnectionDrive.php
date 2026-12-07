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

    /**
     * @var bool The owner's button was not written because the search ran as a parallel call (which writes no
     *     conversation row): the result line says to ask again on its own, where the button is shown
     */
    public bool $isOwnerButtonWithheldInParallelCall = false;

    /** The result line's tail when the owner's button was withheld in a parallel call */
    public const string BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT = 'ask again on its own to get the button';

    public static function of(int $agentConnectionId, string $connectionLabel, string $reason, string $refusalText, bool $isOwnerButtonWithheldInParallelCall = false): static
    {
        $agentDriveSkippedConnectionDrive = new static();
        $agentDriveSkippedConnectionDrive->agentConnectionId = $agentConnectionId;
        $agentDriveSkippedConnectionDrive->connectionLabel = $connectionLabel;
        $agentDriveSkippedConnectionDrive->reason = $reason;
        $agentDriveSkippedConnectionDrive->refusalText = $refusalText;
        $agentDriveSkippedConnectionDrive->isOwnerButtonWithheldInParallelCall = $isOwnerButtonWithheldInParallelCall;
        return $agentDriveSkippedConnectionDrive;
    }

    /**
     * The result line: `Not searched here: the connected drive "<name>" (<reason>).`, with `; ask again on its own to
     * get the button` before the period when the owner's button was withheld in a parallel call.
     */
    public function buildResultLine(): string
    {
        return sprintf(
            'Not searched here: the connected drive "%s" (%s)%s.',
            $this->connectionLabel,
            rtrim($this->reason, '.'),
            $this->isOwnerButtonWithheldInParallelCall ? '; ' . static::BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT : ''
        );
    }

    /**
     * The platform-note line: the gate's refusal, and when the owner's button was withheld in a parallel call, that
     * no button is shown and the same search on its own shows it.
     */
    public function buildGuidanceLine(): string
    {
        $guidanceLine = sprintf('Connected drive "%s" not searched: %s', $this->connectionLabel, $this->refusalText);
        if ($this->isOwnerButtonWithheldInParallelCall) {
            $guidanceLine .= ' No button is shown: this search ran beside other tool calls. Call findFiles again on its own (no other tool in the same response) and the owner gets the button.';
        }
        return $guidanceLine;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic((string)$this->agentConnectionId);
    }
}
