<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\Constraints;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;

/**
 * Create or update files in ONE folder of ONE connected drive ({@see \DDD\Domain\AI\Entities\Mandates\AgentMandate::ACTION_CONNECTION_FILE_WRITE}).
 * Covers a step of the same connection whose target folder is {@see $folderExternalId} (or, with
 * {@see $includesSubfolders}, lies below it), on the drive {@see $driveRootId} when one is named, with an allowed
 * operation. A removal (trash, delete) and a move are never covered.
 */
class ConnectionFileWriteMandateConstraints extends AgentMandateConstraints
{
    public const ?string ACTION_CLASS = AgentMandate::ACTION_CONNECTION_FILE_WRITE;

    public const string OPERATION_CREATE = 'CREATE';

    public const string OPERATION_UPDATE = 'UPDATE';

    public const array OPERATIONS = [self::OPERATION_CREATE, self::OPERATION_UPDATE];

    /** @var int|null The connection the files are written through */
    public ?int $agentConnectionId = null;

    /** @var string|null The provider's id of the shared drive; null = any drive of the connection */
    public ?string $driveRootId = null;

    /** @var string|null The provider's id of the folder the files land in */
    public ?string $folderExternalId = null;

    /** @var bool Whether folders below {@see $folderExternalId} are covered too */
    public bool $includesSubfolders = false;

    /** @var string[] The allowed operations: CREATE, UPDATE */
    public array $operations = [self::OPERATION_CREATE];

    /** @var string|null The folder path as the owner reads it ("RB-MANAGEMENT / Reports"); display only */
    public ?string $folderPathLabel = null;

    public static function create(int $agentConnectionId, string $folderExternalId, array $operations = [self::OPERATION_CREATE], bool $includesSubfolders = false, ?string $driveRootId = null, ?string $folderPathLabel = null): static
    {
        $constraints = new static();
        $constraints->agentConnectionId = $agentConnectionId;
        $constraints->folderExternalId = $folderExternalId;
        $constraints->operations = array_values(array_intersect(self::OPERATIONS, array_map('strtoupper', $operations)));
        $constraints->includesSubfolders = $includesSubfolders;
        $constraints->driveRootId = $driveRootId;
        $constraints->folderPathLabel = $folderPathLabel;
        return $constraints;
    }

    public function covers(AgentMandateStep $agentMandateStep): bool
    {
        if ($this->agentConnectionId === null || $agentMandateStep->agentConnectionId !== $this->agentConnectionId) {
            return false;
        }
        if (($this->folderExternalId ?? '') === '' || $agentMandateStep->folderIdChain === []) {
            return false;
        }
        if (!in_array((string)$agentMandateStep->operation, $this->operations, true)) {
            return false;
        }
        if ($this->driveRootId !== null && $this->driveRootId !== '' && $agentMandateStep->driveId !== $this->driveRootId) {
            return false;
        }
        if ($agentMandateStep->folderIdChain[0] === $this->folderExternalId) {
            return true;
        }
        return $this->includesSubfolders && in_array($this->folderExternalId, $agentMandateStep->folderIdChain, true);
    }

    public function toCanonicalArray(): array
    {
        return [
            'objectType' => static::class,
            'agentConnectionId' => $this->agentConnectionId,
            'driveRootId' => $this->driveRootId,
            'folderExternalId' => $this->folderExternalId,
            'includesSubfolders' => $this->includesSubfolders,
            'operations' => static::normalizeList($this->operations),
        ];
    }

    public function describeForOwner(): string
    {
        $folder = ($this->folderPathLabel ?? '') !== '' ? $this->folderPathLabel : 'folder ' . $this->folderExternalId;
        $verbs = in_array(self::OPERATION_UPDATE, $this->operations, true) ? 'create or update files' : 'create files';
        return $verbs . ' in "' . $folder . '"' . ($this->includesSubfolders ? ' and its subfolders' : '')
            . ' (connection #' . $this->agentConnectionId . ')';
    }

    public function getAgentConnectionId(): ?int
    {
        return $this->agentConnectionId;
    }
}
