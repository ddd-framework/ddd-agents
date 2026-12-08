<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatFile;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileContent;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFactsSet;
use DDD\Domain\Common\Entities\Files\Sources\FileFamily;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileSource;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use Throwable;

/**
 * The files posted in a chat conversation (Slack) as the file source `chatfile`
 * (`chatfile/<threadMessageId>-<fileId>`). The conversation receives the references in an `AttachedFiles` block of the
 * message that carried them, like an upload of the admin chat; `viewImages`, `readDocument(s)` and `copyFiles` take
 * them through Core's `FileSourcesService` and the flow rule, with no code of their own.
 *
 * A read belongs to its conversation: only a tool call of the conversation the message went into reads the file
 * ({@see AgentToolCallScopeService}); every other reader (another conversation, an admin route, a console command)
 * finds nothing ("not found"). The bytes are downloaded with the bot token from Slack's file host
 * ({@see SlackAgentConnectionAdapter::downloadChatFile()}) on each read, under the cap of mail attachments
 * (`AI.agentConnections.mailAttachmentMaxBytes`, lowered by the caller's); type and size are measured from the bytes,
 * the poster's name is cut to a plain file name and its unsafe characters are escaped ({@see UnsafeNameCharacters}).
 */
class AgentConnectionChatFileSourceService extends Service implements FileSource
{
    public const string SOURCE_NAME = 'chatfile';

    /** @var string `<threadMessageId>-<fileId>` */
    public const string ID_PATTERN = '/^([1-9][0-9]{0,17})-([A-Z0-9]{5,32})$/';

    public const string UNKNOWN_CONTENT_TYPE = 'application/octet-stream';

    public const string CONTAINER_LABEL = 'Chat file, %s';

    public const int MAX_FILES_PER_FACTS_CALL = 10;

    /** @var string The key prefix of a downloaded file kept for the rest of the tool call (facts, then bytes: one download) */
    public const string REMEMBERED_CONTENT_KEY_PREFIX = 'chatfile:';

    public const int MAX_REMEMBERED_CONTENTS = 10;

    /** Chat files exist only while AgentConnections is switched on */
    public static function isAvailable(): bool
    {
        return AgentConnectionsConfiguration::current()->isEnabled();
    }

    public function getSourceName(): string
    {
        return self::SOURCE_NAME;
    }

    public static function buildFileReference(AgentConnectionThreadMessage $agentConnectionThreadMessage, AgentConnectionChatFile $chatFile): FileReference
    {
        return new FileReference(self::SOURCE_NAME, (int)$agentConnectionThreadMessage->id . '-' . $chatFile->fileId);
    }

    /** The name shown and stored: the poster's name cut to a plain file name, unsafe characters escaped */
    public static function buildDisplayFileName(string $postedName, string $fileId): string
    {
        $plainFileName = AgentConnectionMailAttachmentFileName::cleanFileName($postedName);
        $plainFileName = $plainFileName !== '' ? $plainFileName : $fileId;
        return UnsafeNameCharacters::escapeUnsafeNameCharacters($plainFileName);
    }

    public function findFilesFacts(array $ids): FileFactsSet
    {
        $fileFactsSet = new FileFactsSet();
        foreach (array_slice(array_values($ids), 0, static::MAX_FILES_PER_FACTS_CALL) as $id) {
            $fileContent = $this->findChatFileContent((string)$id, $this->getMaxFileBytes());
            if ($fileContent !== null) {
                $fileFactsSet->add($fileContent->fileFacts);
            }
        }
        return $fileFactsSet;
    }

    /**
     * @throws NotFoundException
     * @throws BadRequestException
     */
    public function readFileContent(string $id, int $maxBytes): FileContent
    {
        $fileContent = $this->findChatFileContent($id, min($maxBytes, $this->getMaxFileBytes()));
        if ($fileContent === null) {
            throw new NotFoundException(sprintf('%s/%s was not found.', self::SOURCE_NAME, $id));
        }
        return $fileContent;
    }

    /**
     * The bytes and facts of one chat file for the running call; null when it does not exist for it.
     *
     * @throws BadRequestException a file over the cap, or a provider failure of this file
     */
    protected function findChatFileContent(string $id, int $maxBytes): ?FileContent
    {
        if (!preg_match(static::ID_PATTERN, $id, $matches)) {
            return null;
        }
        $runningConversationId = $this->findRunningConversationId();
        if ($runningConversationId === null) {
            return null;
        }
        $agentConnectionThreadMessage = $this->findThreadMessageIgnoringRights((int)$matches[1]);
        if (!$agentConnectionThreadMessage instanceof AgentConnectionThreadMessage || (int)$agentConnectionThreadMessage->aiConversationId !== $runningConversationId) {
            return null;
        }
        /** @var AgentToolCallScopeService $agentToolCallScopeService */
        $agentToolCallScopeService = DDDService::instance()->getService(AgentToolCallScopeService::class);
        $rememberedContent = $agentToolCallScopeService->findRememberedForToolCall(static::REMEMBERED_CONTENT_KEY_PREFIX . $id);
        if ($rememberedContent instanceof FileContent && $rememberedContent->getSizeBytes() <= $maxBytes) {
            return $rememberedContent;
        }
        $chatFile = $agentConnectionThreadMessage->files?->findByFileId($matches[2]);
        $agentConnection = $this->getAgentConnectionsService()->findIgnoringRights((int)$agentConnectionThreadMessage->agentConnectionId);
        if (!$chatFile instanceof AgentConnectionChatFile || !$agentConnection instanceof AgentConnection || !$agentConnection->isUsable()) {
            return null;
        }
        $chatAdapter = $this->findSlackAdapterOfConnection($agentConnection);
        if ($chatAdapter === null) {
            return null;
        }
        try {
            $download = $chatAdapter->downloadChatFile($chatFile->fileId, $maxBytes);
        } catch (AgentConnectionRefusedException $tooLarge) {
            throw new BadRequestException(sprintf('%s/%s: %s', self::SOURCE_NAME, $id, $tooLarge->getMessage()), previous: $tooLarge);
        } catch (AgentConnectionProviderException $providerFailure) {
            $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $providerFailure, 'chat file');
            throw new BadRequestException(sprintf('%s/%s could not be read: %s', self::SOURCE_NAME, $id, $providerFailure->getMessage()), previous: $providerFailure);
        }
        $fileContent = FileContent::fromFactsAndContent(
            $this->buildFileFacts(new FileReference(self::SOURCE_NAME, $id), $chatFile, $agentConnection, $download->getContent()),
            $download->getContent()
        );
        $agentToolCallScopeService->rememberForToolCall(static::REMEMBERED_CONTENT_KEY_PREFIX . $id, $fileContent, static::REMEMBERED_CONTENT_KEY_PREFIX, static::MAX_REMEMBERED_CONTENTS);
        return $fileContent;
    }

    /** The facts of a chat file, measured from its bytes */
    protected function buildFileFacts(FileReference $fileReference, AgentConnectionChatFile $chatFile, AgentConnection $agentConnection, string $content): FileFacts
    {
        $fileFacts = new FileFacts();
        $fileFacts->fileReference = $fileReference;
        $measuredContentType = RasterImageDecoder::describeContentType($content);
        $fileFacts->contentType = in_array($measuredContentType, ['unknown', 'empty'], true) ? static::UNKNOWN_CONTENT_TYPE : $measuredContentType;
        $fileFacts->sizeBytes = strlen($content);
        $fileFacts->sha256 = hash('sha256', $content);
        $fileFacts->family = FileFamily::fromContentType($fileFacts->contentType, $chatFile->name);
        if ($fileFacts->family === FileFamily::IMAGE) {
            try {
                $rasterImageInfo = RasterImageDecoder::probe($content);
                $fileFacts->contentType = $rasterImageInfo->mimeType;
                $fileFacts->width = $rasterImageInfo->width;
                $fileFacts->height = $rasterImageInfo->height;
            } catch (Throwable) {
                // no allowed raster format: the sinks refuse to decode it, the facts keep the measured type
            }
        }
        $fileFacts->name = AgentConnectionMailAttachmentFileName::appendExtensionOfMeasuredContentType(
            static::buildDisplayFileName($chatFile->name, $chatFile->fileId),
            $fileFacts->contentType
        );
        $fileFacts->family = FileFamily::fromContentType($fileFacts->contentType, $fileFacts->name);
        // the channel's readers saw the file: nobody beyond the conversation's channel learns it through a copy
        $fileFacts->audience = FileAudience::INTERNAL;
        $fileFacts->isContentUntrusted = true;
        $fileFacts->containerLabel = sprintf(static::CONTAINER_LABEL, $agentConnection->getLabel());
        return $fileFacts;
    }

    public function getMaxFileBytes(): int
    {
        return AgentConnectionsConfiguration::current()->getMailAttachmentMaxBytes();
    }

    protected function findRunningConversationId(): ?int
    {
        /** @var AgentToolCallScopeService $agentToolCallScopeService */
        $agentToolCallScopeService = DDDService::instance()->getService(AgentToolCallScopeService::class);
        $callProvenance = $agentToolCallScopeService->findRunningToolCallProvenance();
        if ($callProvenance === null) {
            return null;
        }
        $conversationId = $callProvenance->rootConversationId ?? $callProvenance->conversationId;
        return $conversationId !== null ? (int)$conversationId : null;
    }

    protected function findThreadMessageIgnoringRights(int $threadMessageId): ?AgentConnectionThreadMessage
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionThreadMessage = AgentConnectionThreadMessage::getService()->find($threadMessageId);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionThreadMessage instanceof AgentConnectionThreadMessage ? $agentConnectionThreadMessage : null;
    }

    protected function findSlackAdapterOfConnection(AgentConnection $agentConnection): ?SlackAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $adapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        return $adapter instanceof SlackAgentConnectionAdapter ? $adapter : null;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }
}
