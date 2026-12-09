<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignatureVersion;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureVersionsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * One state of a mail signature ({@see AgentConnectionMailSignature}), append-only: a set, a revert, a read from the
 * provider and a change found at the provider each write a new version; none is ever changed or removed (a connection
 * removed takes its signatures along). Since 0.43.0.
 *
 * @property AgentConnectionMailSignatureVersions $parent
 * @method AgentConnectionMailSignatureVersions getParent()
 * @method static AgentConnectionMailSignatureVersionsService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['agentConnectionMailSignatureId', 'versionNumber'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionMailSignatureVersion::class)]
class AgentConnectionMailSignatureVersion extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    public const string ORIGIN_READ_FROM_PROVIDER = 'READ_FROM_PROVIDER';
    public const string ORIGIN_DERIVED_FROM_SENT_MAILS = 'DERIVED_FROM_SENT_MAILS';
    public const string ORIGIN_DESIGNED = 'DESIGNED';
    public const string ORIGIN_EDITED_BY_HAND = 'EDITED_BY_HAND';
    public const string ORIGIN_CHANGED_AT_PROVIDER = 'CHANGED_AT_PROVIDER';
    public const string ORIGIN_REVERTED = 'REVERTED';

    /** @var string[] */
    public const array ORIGINS = [
        self::ORIGIN_READ_FROM_PROVIDER, self::ORIGIN_DERIVED_FROM_SENT_MAILS, self::ORIGIN_DESIGNED, self::ORIGIN_EDITED_BY_HAND,
        self::ORIGIN_CHANGED_AT_PROVIDER, self::ORIGIN_REVERTED,
    ];

    public ?int $agentConnectionMailSignatureId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnectionMailSignature $agentConnectionMailSignature;

    /** @var int|null 1…n per signature */
    public ?int $versionNumber = null;

    /** @var string|null The HTML form (sanitised; built by the package's layouts or read from the provider) */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $html = null;

    /** @var string|null The text form (the text part of a mail carries it below `-- `) */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $text = null;

    /** @var string|null sha256 of the normalised HTML and text forms */
    #[Length(max: 64)]
    public ?string $contentHash = null;

    /** @var string|null READ_FROM_PROVIDER, DERIVED_FROM_SENT_MAILS, DESIGNED, EDITED_BY_HAND, CHANGED_AT_PROVIDER or REVERTED */
    #[Length(max: 32)]
    #[Choice(choices: self::ORIGINS)]
    public ?string $origin = null;

    /** @var int|null The version a REVERTED version restores */
    public ?int $revertedToVersionId = null;

    /** @var AgentConnectionMailSignatureEvidence|null What a derived version rests on; null unless derived */
    public ?AgentConnectionMailSignatureEvidence $evidence;

    /** @var string|null The layout of a designed version (PLAIN, LOGO_LEFT, COLOR_BAR) */
    #[Length(max: 32)]
    public ?string $layout = null;

    /** @var string|null Where the logo of a designed version comes from (a file reference); null without a logo */
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $logoFileReference = null;

    /** @var string|null The public picture address of the logo in a version stored in Gmail (https) */
    #[Length(max: 500)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $logoPublicUrl = null;

    /** @var int|null Who gave the yes (the owner's account, or the person in the admin) */
    public ?int $setByAccountId = null;

    /** @var int|null The conversation in which the agent set it; null for a person's step */
    public ?int $aIConversationId = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(($this->agentConnectionMailSignatureId ?? 0) . '_' . ($this->versionNumber ?? 0));
    }
}
