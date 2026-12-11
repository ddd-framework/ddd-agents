<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/** One boundary of a scope inside the external account: an allowed drive folder, mailbox label, calendar, contact label or contact source */
class AgentConnectionScopeBoundary extends ValueObject
{
    public const string KIND_FOLDER = 'FOLDER';
    public const string KIND_LABEL = 'LABEL';
    public const string KIND_CALENDAR = 'CALENDAR';
    public const string KIND_CONTACT_LABEL = 'CONTACT_LABEL';
    public const string KIND_CONTACT_SOURCE = 'CONTACT_SOURCE';
    public const string KIND_CHANNEL = 'CHANNEL';
    public const array KINDS = [self::KIND_FOLDER, self::KIND_LABEL, self::KIND_CALENDAR, self::KIND_CONTACT_LABEL, self::KIND_CONTACT_SOURCE, self::KIND_CHANNEL];

    /**
     * @var string A drive root that only named agent spaces use: {@see $value} is the root's item id, {@see $agentSpaceId}
     * one space that may use it. The line without a space states the restriction itself (it stands as long as the
     * root is restricted, also while no space is named). A root without such lines follows the releases of its
     * connection. Written by the drive releases service only.
     */
    public const string KIND_FOLDER_AGENT_SPACE = 'FOLDER_AGENT_SPACE';

    /**
     * @var string A drive root that is a rule instead of one item: {@see $value} is the rule (`ALL_SHARED_DRIVES`, every
     * shared drive the account sees, new ones included; `WHOLE_ACCOUNT`, My Drive and every shared drive; `MY_DRIVE`, the
     * account's whole My Drive, new folders in it included). Readers of
     * the folder boundary get the item ids the rule stands for now, never the rule itself. Written by the drive roots
     * service only.
     */
    public const string KIND_FOLDER_RULE = 'FOLDER_RULE';

    public const string FOLDER_RULE_ALL_SHARED_DRIVES = 'ALL_SHARED_DRIVES';
    public const string FOLDER_RULE_WHOLE_ACCOUNT = 'WHOLE_ACCOUNT';
    public const string FOLDER_RULE_MY_DRIVE = 'MY_DRIVE';
    public const array FOLDER_RULES = [self::FOLDER_RULE_ALL_SHARED_DRIVES, self::FOLDER_RULE_WHOLE_ACCOUNT, self::FOLDER_RULE_MY_DRIVE];

    /**
     * @var string Marks a release of the connection to an agent space that exists only because single drive roots were
     * released to that space ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService::syncDriveRootsOnlyRelease()}): it releases
     * FILES alone, its folder lines are exactly those roots, and the drive releases service keeps it in step with them
     * (removed with the last one, replaced by a share of the whole connection). {@see $value} is
     * {@see DRIVE_ROOTS_ONLY_VALUE}. Stands on a release, never on a connection.
     */
    public const string KIND_DRIVE_ROOTS_ONLY = 'DRIVE_ROOTS_ONLY';

    public const string DRIVE_ROOTS_ONLY_VALUE = 'FILES';

    /**
     * @var string The step of one folder (drive root) for the team of a release: {@see $value} is the root's id
     * (`AgentConnectionDriveRoot::$id`), {@see $level} one of `AgentConnectionDriveRoot::PLACE_FILES_LEVELS`. It only
     * lowers what the team may do in that folder (the strictest of it and the root's own `filesLevel` decides a write
     * there); it never opens a folder or a capability. No line = the folder works for the team as the account does.
     * Stands on a release, never on a connection; written by the drive releases service only (connections redesign).
     */
    public const string KIND_FOLDER_LEVEL = 'FOLDER_LEVEL';

    /** @var string[] kinds the package writes itself: never taken from a request ({@see AgentConnectionScopeBoundaries::normalized()}) */
    public const array SYSTEM_KINDS = [self::KIND_FOLDER_AGENT_SPACE, self::KIND_FOLDER_RULE, self::KIND_DRIVE_ROOTS_ONLY, self::KIND_FOLDER_LEVEL];

    public const array ALL_KINDS = [...self::KINDS, ...self::SYSTEM_KINDS];

    /** @var string FOLDER, LABEL, CALENDAR, CONTACT_LABEL, CONTACT_SOURCE, CHANNEL or a system kind */
    #[Choice(choices: self::ALL_KINDS)]
    public string $kind = self::KIND_FOLDER;

    /** @var string The provider's id or name of the folder, label or calendar */
    #[Length(max: 500)]
    public string $value = '';

    /** @var int|null {@see KIND_FOLDER_AGENT_SPACE}: the agent space that may use the drive root; null on every other line */
    public ?int $agentSpaceId = null;

    /** @var string|null {@see KIND_FOLDER_LEVEL}: the folder's step for the release's team; null on every other line */
    public ?string $level = null;

    public static function of(string $kind, string $value): static
    {
        $scopeBoundary = static::newInstance();
        $scopeBoundary->kind = strtoupper(trim($kind));
        $scopeBoundary->value = trim($value);
        return $scopeBoundary;
    }

    /**
     * A line of a drive root restricted to agent spaces: with `$agentSpaceId` the space that may use it, without one
     * the restriction itself ({@see KIND_FOLDER_AGENT_SPACE})
     */
    public static function ofDriveRootInAgentSpace(string $itemId, ?int $agentSpaceId): static
    {
        $scopeBoundary = static::of(self::KIND_FOLDER_AGENT_SPACE, $itemId);
        $scopeBoundary->agentSpaceId = $agentSpaceId;
        return $scopeBoundary;
    }

    /** The step of a folder for the team of a release ({@see KIND_FOLDER_LEVEL}) */
    public static function ofFolderLevel(int $agentConnectionDriveRootId, string $level): static
    {
        $scopeBoundary = static::of(self::KIND_FOLDER_LEVEL, (string)$agentConnectionDriveRootId);
        $scopeBoundary->level = $level;
        return $scopeBoundary;
    }

    public function isFolderLevelLine(): bool
    {
        return $this->kind === self::KIND_FOLDER_LEVEL;
    }

    public function isDriveRootAgentSpaceLine(): bool
    {
        return $this->kind === self::KIND_FOLDER_AGENT_SPACE;
    }

    /** A boundary of a known kind with a value: anything else cannot be read and limits to nothing */
    public function isReadable(): bool
    {
        return in_array($this->kind, static::ALL_KINDS, true) && trim($this->value) !== '';
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->kind . ':' . $this->value . ($this->agentSpaceId !== null ? ':' . $this->agentSpaceId : ''));
    }
}
