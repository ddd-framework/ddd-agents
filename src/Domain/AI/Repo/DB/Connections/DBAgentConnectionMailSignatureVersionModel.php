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
#[ORM\Table(name: 'AgentConnectionMailSignatureVersions')]
class DBAgentConnectionMailSignatureVersionModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentConnectionMailSignatureVersion';

	public const string TABLE_NAME = 'AgentConnectionMailSignatureVersions';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersion';

	#[ORM\Column(type: 'integer')]
	public ?int $agentConnectionMailSignatureId;

	#[ORM\Column(type: 'integer')]
	public ?int $versionNumber;

	#[ORM\Column(type: 'string')]
	public ?string $html;

	#[ORM\Column(type: 'string')]
	public ?string $text;

	#[ORM\Column(type: 'string')]
	public ?string $contentHash;

	#[ORM\Column(type: 'string')]
	public ?string $origin;

	#[ORM\Column(type: 'integer')]
	public ?int $revertedToVersionId;

	#[ORM\Column(type: 'json')]
	public mixed $evidence;

	#[ORM\Column(type: 'string')]
	public ?string $layout;

	#[ORM\Column(type: 'string')]
	public ?string $logoFileReference;

	#[ORM\Column(type: 'string')]
	public ?string $logoPublicUrl;

	#[ORM\Column(type: 'integer')]
	public ?int $setByAccountId;

	#[ORM\Column(type: 'integer')]
	public ?int $aIConversationId;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAgentConnectionMailSignatureModel::class)]
	#[ORM\JoinColumn(name: 'agentConnectionMailSignatureId', referencedColumnName: 'id')]
	public ?DBAgentConnectionMailSignatureModel $agentConnectionMailSignature;

}