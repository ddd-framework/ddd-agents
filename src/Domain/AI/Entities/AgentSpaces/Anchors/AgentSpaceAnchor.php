<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors\DBAgentSpaceAnchor;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\Base\Entities\Attributes\NoRecursiveUpdate;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * WHAT A SPACE IS FOR: the anchor ties one {@see AgentSpace} to what it serves — an account (PERSONAL: that account's
 * personal space), an audience key (SHARED: the shared space of an audience, e.g. the internal admins or the team of
 * one customer, `customer-42`) or, reserved for a later release, one record of the application (RECORD). Opt-in per
 * kind ({@see AgentSpaceAnchorsConfiguration}); a space without an anchor is a space of the application, as before.
 *
 * Why "anchor" and not "owner": only a personal space has an owner; a shared space belongs to its whole audience and a
 * record space to its record, so the row names what the space is fastened to, not who owns it. The table name an
 * application sees carries its own `Base.Database.tablePrefix` (e.g. `EntityAgentSpaceAnchors`).
 *
 * - A table of its own, never columns of the space: an application without the feature keeps its space table, and an
 *   application whose spaces use `accountId` for other kinds of space still gets exactly one personal space per account
 *   (the unique key is {@see self::$personalAccountId} here).
 * - Exactly one anchor per row, matching {@see self::$kind}: {@see self::$sharedAudienceKey} (SHARED; its space has no
 *   `accountId`), {@see self::$personalAccountId} (PERSONAL; its space carries the same `accountId`), or the pair
 *   {@see self::$recordKind} + {@see self::$recordId} (RECORD, reserved: the columns and their unique key exist so the
 *   record kind needs no migration; this release creates no such row and refuses work in one). Each anchor is unique,
 *   and so is the space.
 * - Written once by {@see AgentSpaceAnchorsService} (find or create, the insert race decided by the unique keys); it goes
 *   with its space (the reference cascades). A write of the space never writes it (`#[NoRecursiveUpdate]`).
 *
 * @method static AgentSpaceAnchorsService getService()
 * @method static DBAgentSpaceAnchor getRepoClassInstance(string $repoType = null)
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentSpaceAnchor::class)]
#[NoRecursiveUpdate]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['recordKind', 'recordId'])]
class AgentSpaceAnchor extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string The shared space of an audience: its members read its conversations */
    public const string KIND_SHARED = 'SHARED';

    /** @var string The personal space of one account: only its owner works and reads there */
    public const string KIND_PERSONAL = 'PERSONAL';

    /** @var string RESERVED: the space of one record of the application (a later release) */
    public const string KIND_RECORD = 'RECORD';

    /** @var string[] Every kind, the reserved one included */
    public const array KINDS = [self::KIND_SHARED, self::KIND_PERSONAL, self::KIND_RECORD];

    /** @var int The longest shared audience key and record kind (the columns' length) */
    public const int MAX_KEY_LENGTH = 64;

    /** @var string The violation of a row whose anchor does not match its kind */
    public const string VIOLATION_ANCHOR_DOES_NOT_MATCH_KIND = 'A space anchor names exactly the anchor of its kind: the audience key of a shared space, the account of a personal space, or the record of a record space.';

    /** @var int|null The space this row anchors */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_UNIQUE)]
    public ?int $agentSpaceId = null;

    /** @var AgentSpace|null The space this row anchors; deleting the space deletes the anchor */
    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    public ?AgentSpace $agentSpace;

    /** @var string|null SHARED, PERSONAL or RECORD (reserved) */
    #[NotNull]
    #[Length(max: 16)]
    #[Choice(choices: self::KINDS)]
    public ?string $kind = null;

    /** @var string|null The key of the audience whose shared space this is */
    #[Length(max: self::MAX_KEY_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_UNIQUE)]
    public ?string $sharedAudienceKey = null;

    /** @var int|null The account whose personal space this is */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_UNIQUE)]
    public ?int $personalAccountId = null;

    /** @var string|null RESERVED: the kind of record of a record space (e.g. `location`) */
    #[Length(max: self::MAX_KEY_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $recordKind = null;

    /** @var int|null RESERVED: the id of the record of a record space */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $recordId = null;

    /** @return static The anchor of the shared space of the audience, not stored and without its space yet */
    public static function ofSharedAudienceKey(string $sharedAudienceKey): static
    {
        $agentSpaceAnchor = static::newInstance();
        $agentSpaceAnchor->kind = static::KIND_SHARED;
        $agentSpaceAnchor->sharedAudienceKey = $sharedAudienceKey;
        return $agentSpaceAnchor;
    }

    /** @return static The anchor of the personal space of the account, not stored and without its space yet */
    public static function ofPersonalAccountId(int $personalAccountId): static
    {
        $agentSpaceAnchor = static::newInstance();
        $agentSpaceAnchor->kind = static::KIND_PERSONAL;
        $agentSpaceAnchor->personalAccountId = $personalAccountId;
        return $agentSpaceAnchor;
    }

    /**
     * The kind of the row when its anchor matches it; null for a row that does not (such a row is treated as unknown:
     * every check refuses it).
     */
    public function findKind(): ?string
    {
        $hasSharedAnchor = ($this->sharedAudienceKey ?? null) !== null;
        $hasPersonalAnchor = ($this->personalAccountId ?? null) !== null;
        $hasRecordAnchor = ($this->recordKind ?? null) !== null && ($this->recordId ?? null) !== null;
        $hasAnyRecordColumn = ($this->recordKind ?? null) !== null || ($this->recordId ?? null) !== null;
        return match ($this->kind ?? null) {
            static::KIND_SHARED => $hasSharedAnchor && !$hasPersonalAnchor && !$hasAnyRecordColumn ? static::KIND_SHARED : null,
            static::KIND_PERSONAL => $hasPersonalAnchor && !$hasSharedAnchor && !$hasAnyRecordColumn ? static::KIND_PERSONAL : null,
            static::KIND_RECORD => $hasRecordAnchor && !$hasSharedAnchor && !$hasPersonalAnchor ? static::KIND_RECORD : null,
            default => null,
        };
    }

    public function isShared(): bool
    {
        return $this->findKind() === static::KIND_SHARED;
    }

    public function isPersonal(): bool
    {
        return $this->findKind() === static::KIND_PERSONAL;
    }

    /** The key of this space on the wire ({@see AgentSpaceKey}); null for a row whose anchor does not match its kind */
    public function findAgentSpaceKey(): ?AgentSpaceKey
    {
        return match ($this->findKind()) {
            static::KIND_SHARED => AgentSpaceKey::forShared((string)$this->sharedAudienceKey),
            static::KIND_PERSONAL => AgentSpaceKey::forPersonal(),
            static::KIND_RECORD => AgentSpaceKey::forRecord((string)$this->recordKind, (int)$this->recordId),
            default => null,
        };
    }

    /** A row is written with exactly the anchor of its kind. */
    #[Callback]
    public function validateAnchorMatchesKind(ExecutionContextInterface $context, mixed $payload): void
    {
        if ($this->findKind() !== null) {
            return;
        }
        $context->buildViolation(static::VIOLATION_ANCHOR_DOES_NOT_MATCH_KIND)->atPath('kind')->addViolation();
    }
}
