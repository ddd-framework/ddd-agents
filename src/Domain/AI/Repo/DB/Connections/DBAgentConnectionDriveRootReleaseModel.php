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
#[ORM\Table(name: 'AgentConnectionDriveRootReleases')]
class DBAgentConnectionDriveRootReleaseModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentConnectionDriveRootRelease';

	public const string TABLE_NAME = 'AgentConnectionDriveRootReleases';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRelease';

	#[ORM\Column(type: 'integer')]
	public int $agentConnectionDriveRootId;

	#[ORM\Column(type: 'integer')]
	public int $agentConnectionId;

	#[ORM\Column(type: 'integer')]
	public int $agentSpaceId;

	#[ORM\Column(type: 'integer')]
	public ?int $grantedByAccountId;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $revokedAt;

	#[ORM\Column(type: 'integer')]
	public ?int $revokedByAccountId;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAgentConnectionDriveRootModel::class)]
	#[ORM\JoinColumn(name: 'agentConnectionDriveRootId', referencedColumnName: 'id')]
	public DBAgentConnectionDriveRootModel $agentConnectionDriveRoot;

}