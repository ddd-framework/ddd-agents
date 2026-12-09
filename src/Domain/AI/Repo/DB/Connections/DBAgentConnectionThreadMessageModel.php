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
#[ORM\Table(name: 'AgentConnectionThreadMessages')]
class DBAgentConnectionThreadMessageModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AgentConnectionThreadMessage';

	public const string TABLE_NAME = 'AgentConnectionThreadMessages';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage';

	#[ORM\Column(type: 'integer')]
	public ?int $agentConnectionId;

	#[ORM\Column(type: 'integer')]
	public ?int $agentConnectionThreadId;

	#[ORM\Column(type: 'integer')]
	public ?int $aiConversationId;

	#[ORM\Column(type: 'string')]
	public ?string $externalMessageId;

	#[ORM\Column(type: 'string')]
	public ?string $authorExternalUserId;

	#[ORM\Column(type: 'string')]
	public ?string $authorName;

	#[ORM\Column(type: 'integer')]
	public ?int $authorAccountId;

	#[ORM\Column(type: 'string')]
	public ?string $marker = 'READ_SILENT';

	#[ORM\Column(type: 'string')]
	public ?string $decidedBy = 'SETTINGS';

	#[ORM\Column(type: 'float')]
	public ?float $addressedProbability;

	#[ORM\Column(type: 'boolean')]
	public ?bool $triggersTurn = false;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $turnClaimedAt;

	#[ORM\Column(type: 'integer')]
	public ?int $conversationMessageIndex;

	#[ORM\Column(type: 'integer')]
	public ?int $stepConfirmationId;

	#[ORM\Column(type: 'string')]
	public ?string $text;

	#[ORM\Column(type: 'json')]
	public mixed $files;

	#[ORM\Column(type: 'string')]
	public ?string $permalink;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $postedAt;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAgentConnectionThreadModel::class)]
	#[ORM\JoinColumn(name: 'agentConnectionThreadId', referencedColumnName: 'id')]
	public ?DBAgentConnectionThreadModel $agentConnectionThread;

}