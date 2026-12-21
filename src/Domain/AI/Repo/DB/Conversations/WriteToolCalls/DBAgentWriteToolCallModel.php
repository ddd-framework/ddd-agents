<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AgentWriteToolCalls')]
class DBAgentWriteToolCallModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentWriteToolCall';

	public const string TABLE_NAME = 'AgentWriteToolCalls';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall';

	#[ORM\Column(type: 'integer')]
	public int $accountId;

	#[ORM\Column(type: 'string')]
	public string $toolName;

	#[ORM\Column(type: 'string')]
	public string $effect;

	#[ORM\Column(type: 'string')]
	public ?string $argumentsSummary;

	#[ORM\Column(type: 'string')]
	public string $outcome;

	#[ORM\Column(type: 'integer')]
	public ?int $conversationId;

	#[ORM\Column(type: 'integer')]
	public ?int $durationMs;

	#[ORM\Column(type: 'string')]
	public ?string $reason;

	#[ORM\Column(type: 'string')]
	public ?string $errorClass;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

}