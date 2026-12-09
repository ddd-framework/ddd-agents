<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\FileChanges;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AIConversationFileChanges')]
class DBAIConversationFileChangeModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AIConversationFileChange';

	public const string TABLE_NAME = 'AIConversationFileChanges';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange';

	#[ORM\Column(type: 'integer')]
	public int $aiConversationId;

	#[ORM\Column(type: 'integer')]
	public ?int $rootConversationId;

	#[ORM\Column(type: 'integer')]
	public ?int $aiConversationMessageId;

	#[ORM\Column(type: 'string')]
	public ?string $toolCallId;

	#[ORM\Column(type: 'string')]
	public ?string $toolName;

	#[ORM\Column(type: 'integer')]
	public ?int $accountId;

	#[ORM\Column(type: 'integer')]
	public ?int $agentSpaceId;

	#[ORM\Column(type: 'string')]
	public string $source;

	#[ORM\Column(type: 'string')]
	public ?string $mountKind;

	#[ORM\Column(type: 'string')]
	public ?string $mountName;

	#[ORM\Column(type: 'integer')]
	public ?int $driveSpaceId;

	#[ORM\Column(type: 'string')]
	public string $path;

	#[ORM\Column(type: 'string')]
	public ?string $previousPath;

	#[ORM\Column(type: 'string')]
	public string $changeType;

	#[ORM\Column(type: 'integer')]
	public ?int $sizeBefore;

	#[ORM\Column(type: 'integer')]
	public ?int $sizeAfter;

	#[ORM\Column(type: 'string')]
	public ?string $sha256Before;

	#[ORM\Column(type: 'string')]
	public ?string $sha256After;

	#[ORM\Column(type: 'string')]
	public ?string $contentType;

	#[ORM\Column(type: 'boolean')]
	public ?bool $isBinary = false;

	#[ORM\Column(type: 'integer')]
	public ?int $linesAdded;

	#[ORM\Column(type: 'integer')]
	public ?int $linesRemoved;

	#[ORM\Column(type: 'string')]
	public string $diffState = 'NONE';

	#[ORM\Column(type: 'string')]
	public ?string $diffPreview;

	#[ORM\Column(type: 'string')]
	public ?string $diffStorageKey;

	#[ORM\Column(type: 'integer')]
	public ?int $driveNodeId;

	#[ORM\Column(type: 'integer')]
	public ?int $driveFileVersionId;

	#[ORM\Column(type: 'integer')]
	public ?int $previousDriveFileVersionId;

	#[ORM\Column(type: 'string')]
	public ?string $externalItemId;

	#[ORM\Column(type: 'string')]
	public ?string $externalRevisionId;

	#[ORM\Column(type: 'string')]
	public ?string $previousExternalRevisionId;

	#[ORM\Column(type: 'string')]
	public ?string $sourceUrl;

	#[ORM\Column(type: 'integer')]
	public ?int $agentBackgroundJobId;

	#[ORM\Column(type: 'string')]
	public ?string $fileRole;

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
	public DBAIConversationModel $aiConversation;

}