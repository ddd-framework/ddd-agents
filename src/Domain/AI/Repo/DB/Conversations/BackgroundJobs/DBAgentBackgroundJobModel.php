<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AgentBackgroundJobs')]
class DBAgentBackgroundJobModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentBackgroundJob';

	public const string TABLE_NAME = 'AgentBackgroundJobs';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob';

	#[ORM\Column(type: 'integer')]
	public int $rootConversationId;

	#[ORM\Column(type: 'integer')]
	public int $startedByConversationId;

	#[ORM\Column(type: 'integer')]
	public ?int $toolCallMessageId;

	#[ORM\Column(type: 'string')]
	public ?string $toolCallId;

	#[ORM\Column(type: 'string')]
	public ?string $toolName;

	#[ORM\Column(type: 'integer')]
	public int $accountId;

	#[ORM\Column(type: 'integer')]
	public ?int $agentSpaceId;

	#[ORM\Column(type: 'string')]
	public ?string $workspaceKey;

	#[ORM\Column(type: 'string')]
	public string $kind;

	#[ORM\Column(type: 'string')]
	public string $reference;

	#[ORM\Column(type: 'string')]
	public string $label;

	#[ORM\Column(type: 'string')]
	public string $state;

	#[ORM\Column(type: 'string')]
	public string $delivery;

	#[ORM\Column(type: 'string')]
	public ?string $liveStatus;

	#[ORM\Column(type: 'string')]
	public ?string $liveNote;

	#[ORM\Column(type: 'datetime')]
	public DateTime $startedAt;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $dueAt;

	#[ORM\Column(type: 'datetime')]
	public DateTime $deadlineAt;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $nextCheckAt;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $lastCheckedAt;

	#[ORM\Column(type: 'integer')]
	public int $checkCount = 0;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $endedAt;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $reportedAt;

	#[ORM\Column(type: 'string')]
	public ?string $reportKind;

	#[ORM\Column(type: 'json')]
	public mixed $outcome;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAIConversationModel::class)]
	#[ORM\JoinColumn(name: 'rootConversationId', referencedColumnName: 'id')]
	public DBAIConversationModel $rootConversation;

}