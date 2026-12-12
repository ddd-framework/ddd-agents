<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\AI\Repo\DB\AgentSpaces\DBAgentSpaceModel;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AgentSpaceAnchors')]
class DBAgentSpaceAnchorModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentSpaceAnchor';

	public const string TABLE_NAME = 'AgentSpaceAnchors';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor';

	#[ORM\Column(type: 'integer')]
	public int $agentSpaceId;

	#[ORM\Column(type: 'string')]
	public string $kind;

	#[ORM\Column(type: 'string')]
	public ?string $sharedAudienceKey;

	#[ORM\Column(type: 'integer')]
	public ?int $personalAccountId;

	#[ORM\Column(type: 'string')]
	public ?string $recordKind;

	#[ORM\Column(type: 'integer')]
	public ?int $recordId;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAgentSpaceModel::class)]
	#[ORM\JoinColumn(name: 'agentSpaceId', referencedColumnName: 'id')]
	public DBAgentSpaceModel $agentSpace;

}