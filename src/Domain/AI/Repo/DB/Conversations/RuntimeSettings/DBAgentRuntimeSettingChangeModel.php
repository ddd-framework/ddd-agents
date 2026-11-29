<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AgentRuntimeSettingChanges')]
class DBAgentRuntimeSettingChangeModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentRuntimeSettingChange';

	public const string TABLE_NAME = 'AgentRuntimeSettingChanges';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChange';

	#[ORM\Column(type: 'string')]
	public string $environment;

	#[ORM\Column(type: 'string')]
	public string $settingName;

	#[ORM\Column(type: 'string')]
	public ?string $oldValue;

	#[ORM\Column(type: 'string')]
	public ?string $newValue;

	#[ORM\Column(type: 'integer')]
	public ?int $changedByAccountId;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

}