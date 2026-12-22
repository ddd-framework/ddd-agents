<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Fake;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFile;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFakeRecordedStep;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFakeRecordedSteps;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbounds;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use ReflectionNamedType;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailLabelsAgentConnectionAdapter;
use DDD\Domain\AI\Traits\Connections\FakeDriveAgentConnectionAdapterTrait;
use DDD\Domain\AI\Services\Connections\Adapters\GoogleDocumentsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CopyingDriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MyDriveSearchingDriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarInvitationsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ChatChannelHistoryAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\FilesAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\InboundAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailSignaturesAgentConnectionAdapter;
use DDD\Infrastructure\Libs\Config;
use DDD\Domain\AI\Traits\Connections\FakeMailAgentConnectionAdapterTrait;
use DDD\Domain\AI\Traits\Connections\FakeCalendarAgentConnectionAdapterTrait;
use DDD\Domain\AI\Traits\Connections\FakeContactsAgentConnectionAdapterTrait;

/**
 * The test double of every capability, for evals and unit tests: never reaches a provider. Its world is a fixture
 * (`AI.agentConnections.adapters.FAKE.fixture`, or {@see seed()}) of mails, calendars, events, contacts, files and
 * chat threads; every send, create and post is recorded in {@see $recordedSteps} and added to the world, so a later
 * read sees it. Inbound deliveries are JSON lists of {@see AgentConnectionInbound} fields, unsigned (a test only):
 * the adapter refuses to work in the production stage.
 */
#[Exclude]
class FakeAgentConnectionAdapter extends AgentConnectionAdapter implements MailLabelsAgentConnectionAdapter, MailAgentConnectionAdapter, MailSignaturesAgentConnectionAdapter, CalendarAgentConnectionAdapter, CalendarInvitationsAgentConnectionAdapter, ContactsAgentConnectionAdapter, FilesAgentConnectionAdapter, ChatAgentConnectionAdapter, ChatChannelHistoryAgentConnectionAdapter, InboundAgentConnectionAdapter, DriveAgentConnectionAdapter, CopyingDriveAgentConnectionAdapter, MyDriveSearchingDriveAgentConnectionAdapter, GoogleDocumentsAgentConnectionAdapter
{
    use FakeDriveAgentConnectionAdapterTrait;
    use FakeMailAgentConnectionAdapterTrait;
    use FakeCalendarAgentConnectionAdapterTrait;
    use FakeContactsAgentConnectionAdapterTrait;

    public const string PROVIDER = AgentConnection::PROVIDER_FAKE;

    /** @var array<string, mixed>|null the world of all fake connections of this process */
    protected static ?array $world = null;

    /**
     * @var int|null The mails of the world as seeded or read from the fixture, before any mail this adapter sends: the
     *     undated ones are dated counting back from it, so a sent mail moves none of them
     */
    protected static ?int $fixtureMailCount = null;

    /** @var AgentConnectionFakeRecordedSteps|null every outward step, oldest first */
    public static ?AgentConnectionFakeRecordedSteps $recordedSteps = null;

    /** @param array<string, mixed> $world mails, events, calendars, contacts, files, chat, users */
    public static function seed(array $world): void
    {
        static::$world = $world;
        static::$fixtureMailCount = static::countMailsOfWorld($world);
        static::$recordedSteps = new AgentConnectionFakeRecordedSteps();
    }

    public static function reset(): void
    {
        static::$world = null;
        static::$fixtureMailCount = null;
        static::$recordedSteps = new AgentConnectionFakeRecordedSteps();
    }

    /** @return array<string, mixed> */
    protected static function world(): array
    {
        if (static::$world === null) {
            $fixture = Config::get('AI.agentConnections.adapters.FAKE.fixture');
            static::$world = is_array($fixture) ? $fixture : [];
            static::$fixtureMailCount = static::countMailsOfWorld(static::$world);
        }
        return static::$world;
    }

    /**
     * The mails of the fixture, the count {@see $fixtureMailCount} holds; a world seeded or loaded before it existed
     * counts its mails now.
     */
    protected static function findFixtureMailCount(): int
    {
        return static::$fixtureMailCount ??= static::countMailsOfWorld(static::world());
    }

    /** @param array<string, mixed> $world */
    protected static function countMailsOfWorld(array $world): int
    {
        return count(array_filter(is_array($world['mails'] ?? null) ? $world['mails'] : [], 'is_array'));
    }

    public function getCapabilities(): array
    {
        return [
            AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_CALENDAR,
            AgentConnectionPermission::CAPABILITY_CONTACTS, AgentConnectionPermission::CAPABILITY_FILES,
            AgentConnectionPermission::CAPABILITY_CHAT,
        ];
    }

    public function searchFiles(string $query, int $maximumResults, array $allowedFolderIds): AgentConnectionFiles
    {
        $files = new AgentConnectionFiles();
        foreach (static::world()['files'] ?? [] as $file) {
            if (!$this->isInAllowedFolders($file, $allowedFolderIds)) {
                continue;
            }
            if ($query === '' || str_contains(mb_strtolower(($file['name'] ?? '') . ' ' . ($file['text'] ?? '')), mb_strtolower($query))) {
                $fileWithoutText = $file;
                unset($fileWithoutText['text']);
                $addedElement = static::fill(new AgentConnectionFile(), $fileWithoutText);
                $files->add($addedElement);
            }
            if ($files->count() >= $maximumResults) {
                break;
            }
        }
        return $files;
    }

    public function createTextFile(string $name, string $text, ?string $parentFolderId): AgentConnectionSendResult
    {
        $sendResult = $this->recordStep('FILES:CREATE', ['name' => $name, 'text' => $text, 'parentFolderId' => $parentFolderId], 'file-');
        static::$world['files'][] = ['fileId' => $sendResult->externalId, 'name' => $name, 'text' => $text, 'mimeType' => 'text/plain', 'parentIds' => $parentFolderId !== null ? [$parentFolderId] : []];
        return $sendResult;
    }

    public function readChatThread(string $channelId, string $threadId, int $maximumMessages): AgentConnectionChatMessages
    {
        $chatMessages = new AgentConnectionChatMessages();
        foreach (static::world()['chat'] ?? [] as $chatMessage) {
            if (($chatMessage['channelId'] ?? '') === $channelId && (($chatMessage['threadId'] ?? $chatMessage['messageId'] ?? '') === $threadId)) {
                $addedElement = static::fill(new AgentConnectionChatMessage(), $chatMessage);
                $chatMessages->add($addedElement);
            }
        }
        return $chatMessages;
    }

    /**
     * The top-level messages of the channel in the world (no `threadId`, or the message's own id as `threadId`), in
     * the world's order, before `$beforeMessageId` and not before `$notBefore`; the newest `$maximumMessages`. A
     * message other messages of the world answer in its thread names their count.
     */
    public function readChatChannelHistory(string $channelId, int $maximumMessages, ?string $beforeMessageId = null, ?DateTime $notBefore = null): AgentConnectionChatMessages
    {
        $replyCounts = [];
        foreach (static::world()['chat'] ?? [] as $chatMessage) {
            $threadId = $chatMessage['threadId'] ?? null;
            if (($chatMessage['channelId'] ?? '') === $channelId && $threadId !== null && $threadId !== ($chatMessage['messageId'] ?? null)) {
                $replyCounts[$threadId] = ($replyCounts[$threadId] ?? 0) + 1;
            }
        }
        $topLevelMessages = [];
        foreach (static::world()['chat'] ?? [] as $chatMessage) {
            $messageId = (string)($chatMessage['messageId'] ?? '');
            if ($beforeMessageId !== null && $messageId === $beforeMessageId) {
                break;
            }
            $threadId = $chatMessage['threadId'] ?? null;
            if (($chatMessage['channelId'] ?? '') !== $channelId || ($threadId !== null && $threadId !== $messageId)) {
                continue;
            }
            $readMessage = static::fill(new AgentConnectionChatMessage(), $chatMessage);
            if ($notBefore !== null && $readMessage->postedAt !== null && $readMessage->postedAt < $notBefore) {
                continue;
            }
            $readMessage->threadId = isset($replyCounts[$messageId]) ? $messageId : null;
            $readMessage->replyCount = $replyCounts[$messageId] ?? 0;
            $topLevelMessages[] = $readMessage;
        }
        $chatMessages = new AgentConnectionChatMessages();
        foreach (array_slice($topLevelMessages, -max(1, $maximumMessages)) as $readMessage) {
            $chatMessages->add($readMessage);
        }
        return $chatMessages;
    }

    public function postChatMessage(AgentConnectionChatPost $chatPost): AgentConnectionSendResult
    {
        $sendResult = $this->recordStep('CHAT:SEND', $chatPost->toObject(false), 'post-');
        $sendResult->channelId = $chatPost->channelId;
        $sendResult->threadId = $chatPost->threadId ?? $sendResult->externalId;
        static::$world['chat'][] = ['channelId' => $chatPost->channelId, 'threadId' => $sendResult->threadId, 'messageId' => $sendResult->externalId, 'text' => $chatPost->text, 'isFromAgent' => true, 'isFromPureBot' => true];
        return $sendResult;
    }

    public function findVerifiedEmailOfUser(string $externalUserId): ?string
    {
        return static::world()['users'][$externalUserId]['email'] ?? null;
    }

    public function verifyAndParseDelivery(array $headers, string $rawBody, DateTime $receivedAt): AgentConnectionInbounds
    {
        static::refuseInProduction();
        $inbounds = new AgentConnectionInbounds();
        foreach ((array)json_decode($rawBody, true) as $inboundFields) {
            $addedElement = static::fill(new AgentConnectionInbound(), (array)$inboundFields);
            $inbounds->add($addedElement);
        }
        return $inbounds;
    }

    public function forConnection(AgentConnection $agentConnection): static
    {
        static::refuseInProduction();
        return parent::forConnection($agentConnection);
    }

    /** The test double never runs in production: its inbound is unsigned and its world is a fixture */
    public static function refuseInProduction(): void
    {
        if (AgentConnectionsConfiguration::current()->isProductionStage()) {
            throw new ForbiddenException('The FAKE connection adapter is not available in production.');
        }
    }

    public static function countRecordedSteps(): int
    {
        return static::$recordedSteps?->count() ?? 0;
    }

    /** @param array<string, mixed> $payload */
    protected function recordStep(string $operation, mixed $payload, string $idPrefix): AgentConnectionSendResult
    {
        static::$recordedSteps ??= new AgentConnectionFakeRecordedSteps();
        $recordedStep = AgentConnectionFakeRecordedStep::of($operation, $payload);
        static::$recordedSteps->add($recordedStep);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = $idPrefix . static::countRecordedSteps();
        return $sendResult;
    }

    protected static function toTimestamp(string $time): ?int
    {
        $parsedTime = static::parseTime($time);
        return $parsedTime?->getTimestamp();
    }

    /** An ISO 8601 time of the fixture (with offset or a plain date) as a framework DateTime; null when it is none */
    protected static function parseTime(string $time): ?DateTime
    {
        if (trim($time) === '') {
            return null;
        }
        $parsedTime = DateTime::fromString($time, [DATE_ATOM, 'Y-m-d\\TH:i:sP', 'Y-m-d\\TH:i:s.vP', '!Y-m-d']);
        return $parsedTime instanceof DateTime ? $parsedTime : null;
    }

    /** @param array<string, mixed> $file @param string[] $allowedFolderIds */
    protected function isInAllowedFolders(array $file, array $allowedFolderIds): bool
    {
        return $allowedFolderIds === [] || array_intersect((array)($file['parentIds'] ?? []), $allowedFolderIds) !== [];
    }

    /**
     * @template T of object
     * @param T $valueObject
     * @param array<string, mixed> $values
     * @return T
     */
    protected static function fill(object $valueObject, array $values): object
    {
        foreach ($values as $propertyName => $value) {
            if (!property_exists($valueObject, $propertyName)) {
                continue;
            }
            $propertyType = (new ReflectionProperty($valueObject, $propertyName))->getType();
            if ($propertyType instanceof ReflectionNamedType && is_a($propertyType->getName(), DateTime::class, true) && is_string($value)) {
                $value = static::parseTime($value);
            }
            $valueObject->$propertyName = $value;
        }
        return $valueObject;
    }
}
