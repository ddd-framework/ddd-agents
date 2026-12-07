<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AgentStepConfirmations')]
class DBAgentStepConfirmationModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentStepConfirmation';

	public const string TABLE_NAME = 'AgentStepConfirmations';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation';

	#[ORM\Column(type: 'integer')]
	public ?int $accountId;

	#[ORM\Column(type: 'integer')]
	public ?int $aiConversationId;

	#[ORM\Column(type: 'string')]
	public ?string $toolCallId;

	#[ORM\Column(type: 'string')]
	public ?string $toolName;

	#[ORM\Column(type: 'string')]
	public ?string $toolPackageClass;

	#[ORM\Column(type: 'string')]
	public ?string $toolArgumentsJson;

	#[ORM\Column(type: 'string')]
	public ?string $contentHash;

	#[ORM\Column(type: 'string')]
	public ?string $targetLine;

	#[ORM\Column(type: 'string')]
	public ?string $consequenceLine;

	#[ORM\Column(type: 'json')]
	public mixed $targetText;

	#[ORM\Column(type: 'json')]
	public mixed $consequenceText;

	#[ORM\Column(type: 'json')]
	public mixed $preview;

	#[ORM\Column(type: 'string')]
	public ?string $targetKey;

	#[ORM\Column(type: 'string')]
	public ?string $linesHash;

	#[ORM\Column(type: 'string')]
	public ?string $status = 'OPEN';

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $expiresAt;

	#[ORM\Column(type: 'integer')]
	public ?int $answeredByAccountId;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $answeredAt;

	#[ORM\Column(type: 'string')]
	public ?string $resultExcerpt;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAIConversationModel::class)]
	#[ORM\JoinColumn(name: 'aiConversationId', referencedColumnName: 'id')]
	public ?DBAIConversationModel $aiConversation;

}