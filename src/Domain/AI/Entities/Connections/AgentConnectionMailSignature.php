<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignature;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignaturesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * The signature of ONE send-as address of a mail connection: where it lives (`source`), whether the package appends it
 * to the mails the agent writes, and its current version ({@see AgentConnectionMailSignatureVersion}, append-only).
 * No row = no signature (nothing is appended). Since 0.43.0.
 *
 * - GMAIL: the signature lives in Gmail ("Send mail as", `users.settings.sendAs`); reading needs `gmail.readonly`,
 *   setting `gmail.settings.basic`. Every state read or set is also kept as a version here; a state changed in Gmail
 *   becomes a version CHANGED_AT_PROVIDER at the next sync ({@see $providerContentHash}).
 * - MANAGED: stored here only (the one source for IMAP and for a Gmail connection without the settings permission).
 *
 * Gmail does not add its signature to mails sent through the API: the package appends it in both cases, once, above a
 * forwarded mail.
 *
 * @property AgentConnectionMailSignatures $parent
 * @method AgentConnectionMailSignatures getParent()
 * @method static AgentConnectionMailSignaturesService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['agentConnectionId', 'address'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionMailSignature::class)]
class AgentConnectionMailSignature extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string The signature lives in Gmail's send-as settings */
    public const string SOURCE_GMAIL = 'GMAIL';

    /** @var string The signature is stored with the connection only */
    public const string SOURCE_MANAGED = 'MANAGED';

    /** @var string[] */
    public const array SOURCES = [self::SOURCE_GMAIL, self::SOURCE_MANAGED];

    public ?int $agentConnectionId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnection $agentConnection;

    /** @var string|null The send-as address, lower case */
    #[Length(max: 255)]
    public ?string $address = null;

    /** @var string GMAIL or MANAGED */
    #[Length(max: 16)]
    #[Choice(choices: self::SOURCES)]
    public string $source = self::SOURCE_MANAGED;

    /** @var bool The package appends the current version to every mail the agent writes from this address */
    public bool $isAutoAppendEnabled = true;

    /** @var int|null The current version; null = no signature yet */
    public ?int $currentVersionId = null;

    /** @var DateTime|null The last comparison with the provider (GMAIL) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $providerSyncedAt = null;

    /** @var string|null The content hash of the provider's signature at the last comparison (GMAIL) */
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $providerContentHash = null;

    public static function normalizeAddress(string $address): string
    {
        return mb_strtolower(trim($address));
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(($this->agentConnectionId ?? 0) . '_' . $this->address);
    }
}
