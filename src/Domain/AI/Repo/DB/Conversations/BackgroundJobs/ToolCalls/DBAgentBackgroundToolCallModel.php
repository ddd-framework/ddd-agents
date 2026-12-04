<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AgentBackgroundToolCalls')]
class DBAgentBackgroundToolCallModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentBackgroundToolCall';

	public const string TABLE_NAME = 'AgentBackgroundToolCalls';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall';

	#[ORM\Column(type: 'integer')]
	public int $agentBackgroundJobId;

	#[ORM\Column(type: 'integer')]
	public int $rootConversationId;

	#[ORM\Column(type: 'integer')]
	public int $accountId;

	#[ORM\Column(type: 'integer')]
	public int $toolCallMessageId;

	#[ORM\Column(type: 'string')]
	public string $toolName;

	#[ORM\Column(type: 'string')]
	public string $argumentsHash;

	#[ORM\Column(type: 'integer')]
	public ?int $sourceUserMessageId;

	#[ORM\Column(type: 'integer')]
	public ?int $loadedCapabilitiesMessageId;

	#[ORM\Column(type: 'json')]
	public mixed $gatePass;

	#[ORM\Column(type: 'string')]
	public string $deliveryMode;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $executionStartedAt;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $detachedAt;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $endedAt;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $cancelledAt;

	#[ORM\Column(type: 'json')]
	public mixed $outcomeToolCall;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $resultAppendedAt;

	#[ORM\Column(type: 'integer')]
	public ?int $resultMessageId;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAgentBackgroundJobModel::class)]
	#[ORM\JoinColumn(name: 'agentBackgroundJobId', referencedColumnName: 'id')]
	public DBAgentBackgroundJobModel $agentBackgroundJob;

}