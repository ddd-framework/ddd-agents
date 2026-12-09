<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AgentConnectionMailSignatures')]
class DBAgentConnectionMailSignatureModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentConnectionMailSignature';

	public const string TABLE_NAME = 'AgentConnectionMailSignatures';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature';

	#[ORM\Column(type: 'integer')]
	public ?int $agentConnectionId;

	#[ORM\Column(type: 'string')]
	public ?string $address;

	#[ORM\Column(type: 'string')]
	public ?string $source = 'MANAGED';

	#[ORM\Column(type: 'boolean')]
	public ?bool $isAutoAppendEnabled = true;

	#[ORM\Column(type: 'integer')]
	public ?int $currentVersionId;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $providerSyncedAt;

	#[ORM\Column(type: 'string')]
	public ?string $providerContentHash;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAgentConnectionModel::class)]
	#[ORM\JoinColumn(name: 'agentConnectionId', referencedColumnName: 'id')]
	public ?DBAgentConnectionModel $agentConnection;

}