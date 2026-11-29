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
#[ORM\Table(name: 'AgentRuntimeSettings')]
class DBAgentRuntimeSettingModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentRuntimeSetting';

	public const string TABLE_NAME = 'AgentRuntimeSettings';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSetting';

	#[ORM\Column(type: 'string')]
	public string $environment;

	#[ORM\Column(type: 'string')]
	public ?string $defaultModelName;

	#[ORM\Column(type: 'string')]
	public ?string $defaultReasoningEffort;

	#[ORM\Column(type: 'string')]
	public ?string $reasoningEffortCeiling;

	#[ORM\Column(type: 'integer')]
	public ?int $compactionTriggerTokens;

	#[ORM\Column(type: 'boolean')]
	public ?bool $storeRequestSnapshot;

	#[ORM\Column(type: 'boolean')]
	public ?bool $decisionModelEnabled;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

}