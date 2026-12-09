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
#[ORM\Table(name: 'AgentConnectionPermissionChanges')]
class DBAgentConnectionPermissionChangeModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentConnectionPermissionChange';

	public const string TABLE_NAME = 'AgentConnectionPermissionChanges';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange';

	#[ORM\Column(type: 'integer')]
	public ?int $agentConnectionId;

	#[ORM\Column(type: 'string')]
	public ?string $kind = 'LEVEL';

	#[ORM\Column(type: 'string')]
	public ?string $capability;

	#[ORM\Column(type: 'integer')]
	public ?int $agentSpaceId;

	#[ORM\Column(type: 'string')]
	public ?string $placeLabel;

	#[ORM\Column(type: 'string')]
	public ?string $fromValue;

	#[ORM\Column(type: 'string')]
	public ?string $toValue;

	#[ORM\Column(type: 'string')]
	public ?string $neededValue;

	#[ORM\Column(type: 'string')]
	public ?string $limitKind;

	#[ORM\Column(type: 'string')]
	public ?string $trigger = 'SETTINGS';

	#[ORM\Column(type: 'integer')]
	public ?int $changedByAccountId;

	#[ORM\Column(type: 'integer')]
	public ?int $actingAccountId;

	#[ORM\Column(type: 'string')]
	public ?string $operation;

	#[ORM\Column(type: 'string')]
	public ?string $note;

	#[ORM\Column(type: 'boolean')]
	public ?bool $hasEffect = true;

	#[ORM\Column(type: 'integer')]
	public ?int $aiConversationId;

	#[ORM\Column(type: 'string')]
	public ?string $toolName;

	#[ORM\Column(type: 'integer')]
	public ?int $revertsChangeId;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $revertedAt;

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