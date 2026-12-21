<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Chronicles;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'ChronicleNodes')]
class DBChronicleNodeModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'ChronicleNode';

	public const string TABLE_NAME = 'ChronicleNodes';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Chronicles\ChronicleNode';

	#[ORM\Column(type: 'string')]
	public string $area;

	#[ORM\Column(type: 'string')]
	public string $periodType;

	#[ORM\Column(type: 'date')]
	public DateTime $periodFrom;

	#[ORM\Column(type: 'date')]
	public DateTime $periodTo;

	#[ORM\Column(type: 'string')]
	public ?string $headline;

	#[ORM\Column(type: 'string')]
	public ?string $summaryText;

	#[ORM\Column(type: 'json')]
	public mixed $attention;

	#[ORM\Column(type: 'integer')]
	public ?int $importance;

	#[ORM\Column(type: 'json')]
	public mixed $facts;

	#[ORM\Column(type: 'json')]
	public mixed $references;

	#[ORM\Column(type: 'string')]
	public string $coverageKey;

	#[ORM\Column(type: 'string')]
	public ?string $generatedBy;

	#[ORM\Column(type: 'integer')]
	public ?int $sourceConversationId;

	#[ORM\Column(type: 'string')]
	public ?string $aiModelName;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

}