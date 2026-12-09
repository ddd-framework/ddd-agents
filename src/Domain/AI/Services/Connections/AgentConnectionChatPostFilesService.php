<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPostFile;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPostFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatUpload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatUploads;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowDecision;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

/**
 * Files the agent posts with a chat message (`postChatMessage` `files`): several files in ONE message.
 *
 * At the tool call the arguments (a file reference of any file source — `drive/812`, `images/901`, a `chatfile/…` —
 * or a path of the own drive) are resolved under the caller's rights to references with their facts; the post stores
 * only these ({@see AgentConnectionChatPostFile}), so the approval card names every file. Every file is asked to the
 * flow rule of the application ({@see FileFlowPolicyService::decideFileFlow()}) with the channel as its target
 * ({@see buildFileFlowTargetOfChannel()}: the store `chat`, the channel's audience, its label) when the post is
 * resolved and again right before the upload: a refused file is never posted, a file the rule wants confirmed makes
 * the post wait for a yes. Right before the upload the bytes are read again from the file source (never a link, never
 * stored), under the size cap of the connections (`AI.agentConnections.mailAttachmentMaxBytes` per file,
 * {@see getMaximumTotalBytes()} together); at most {@see getMaximumFiles()} files per post (host settings
 * `AI.agentConnections.operationLimits.chatPostMaxFiles` and `chatPostMaxTotalBytes`, the constants their defaults); names are cut to a plain file name with unsafe characters escaped
 * ({@see UnsafeNameCharacters}); a file whose decision strips metadata is posted without it.
 */
class AgentConnectionChatPostFilesService extends Service
{
    /** @var int The most files of one post when `operationLimits.chatPostMaxFiles` is not set */
    public const int MAXIMUM_FILES = 20;

    /** @var int The most bytes of all files of one post together when `operationLimits.chatPostMaxTotalBytes` is not set */
    public const int MAXIMUM_TOTAL_BYTES = 104857600;

    /** The most files of one post: `AI.agentConnections.operationLimits.chatPostMaxFiles` */
    public function getMaximumFiles(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::CHAT_POST_MAX_FILES, static::MAXIMUM_FILES);
    }

    /** The most bytes of all files of one post together: `AI.agentConnections.operationLimits.chatPostMaxTotalBytes` */
    public function getMaximumTotalBytes(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::CHAT_POST_MAX_TOTAL_BYTES, static::MAXIMUM_TOTAL_BYTES);
    }

    /** @var string The refusal of a file the flow rule wants confirmed at the upload, not when its post was built */
    public const string FILE_FLOW_CONSENT_NOW_REQUIRED = '%s needs a yes before it reaches this channel now: post it again, so the owner is asked.';

    /** @var string The store name of a chat channel as a target of the flow rule */
    public const string FILE_FLOW_STORE_NAME = 'chat';

    /**
     * @param string[] $fileArguments
     * @throws AgentConnectionRefusedException
     */
    public function resolvePostFiles(array $fileArguments, AgentToolCallProvenance $callProvenance, AgentConnection $agentConnection, string $channelId): ?AgentConnectionChatPostFiles
    {
        $fileArguments = array_values(array_filter(array_map('trim', array_map('strval', $fileArguments)), 'strlen'));
        if ($fileArguments === []) {
            return null;
        }
        $fileFlowTarget = $this->buildFileFlowTargetOfChannel($agentConnection, $channelId);
        $maximumFiles = $this->getMaximumFiles();
        if (count($fileArguments) > $maximumFiles) {
            throw new AgentConnectionRefusedException(sprintf('One post takes at most %d files; %d were named.', $maximumFiles, count($fileArguments)));
        }
        $maxFileBytes = $this->getMaxFileBytes();
        $chatPostFiles = new AgentConnectionChatPostFiles();
        $totalBytes = 0;
        foreach ($fileArguments as $fileArgument) {
            try {
                $fileReference = $this->resolveFileReference($fileArgument, $callProvenance);
                $fileFacts = $this->getFileSourcesService()->requireFileFacts($fileReference);
            } catch (BadRequestException|NotFoundException|ForbiddenException $refusal) {
                throw new AgentConnectionRefusedException(sprintf('%s cannot be posted: %s', mb_substr($fileArgument, 0, 120), $refusal->getMessage()), previous: $refusal);
            }
            if ($fileFacts->sizeBytes !== null && $fileFacts->sizeBytes > $maxFileBytes) {
                throw new AgentConnectionRefusedException(sprintf('%s is larger than %d MB; it cannot be posted.', $fileArgument, intdiv($maxFileBytes, 1048576)));
            }
            $fileFlowDecision = $this->requireFileFlowAllowed($fileFacts, $fileFlowTarget);
            $totalBytes += (int)($fileFacts->sizeBytes ?? 0);
            $chatPostFile = new AgentConnectionChatPostFile();
            $chatPostFile->reference = $fileReference->toString();
            $chatPostFile->name = static::buildPostedFileName($fileFacts->name, $fileReference->id);
            $chatPostFile->sizeBytes = $fileFacts->sizeBytes;
            $chatPostFile->contentType = $fileFacts->contentType;
            $chatPostFile->requiresOwnerConsent = $fileFlowDecision->requiresOwnerConsent;
            $chatPostFiles->add($chatPostFile);
        }
        $maximumTotalBytes = $this->getMaximumTotalBytes();
        if ($totalBytes > $maximumTotalBytes) {
            throw new AgentConnectionRefusedException(sprintf('The files are larger than %d MB together; post them in several messages.', intdiv($maximumTotalBytes, 1048576)));
        }
        return $chatPostFiles;
    }

    /**
     * The upload of a post with files: the flow rule asked again, the bytes read from their sources under the caller's
     * rights, then one message.
     *
     * @throws AgentConnectionRefusedException
     */
    public function postWithFiles(SlackAgentConnectionAdapter $slackAdapter, AgentConnectionChatPost $chatPost, AgentConnection $agentConnection): AgentConnectionSendResult
    {
        return $slackAdapter->postChatMessageWithFiles($chatPost, $this->readUploads($chatPost, $this->buildFileFlowTargetOfChannel($agentConnection, $chatPost->channelId)));
    }

    /**
     * The bytes of the post's files, each asked to the flow rule again right before its read (a rule or a channel that
     * changed since the post was resolved counts).
     *
     * @throws AgentConnectionRefusedException
     */
    public function readUploads(AgentConnectionChatPost $chatPost, FileFlowTarget $fileFlowTarget): AgentConnectionChatUploads
    {
        $chatUploads = new AgentConnectionChatUploads();
        $totalBytes = 0;
        $maximumTotalBytes = $this->getMaximumTotalBytes();
        foreach ($chatPost->files?->getElements() ?? [] as $chatPostFile) {
            try {
                $fileReference = FileReference::fromString($chatPostFile->reference);
                $fileFlowDecision = $this->requireFileFlowAllowed($this->getFileSourcesService()->requireFileFacts($fileReference), $fileFlowTarget);
                // the rule wants a yes now that it did not want when the post was built: that post had none
                if ($fileFlowDecision->requiresOwnerConsent && !$chatPostFile->requiresOwnerConsent) {
                    throw new AgentConnectionRefusedException(sprintf(static::FILE_FLOW_CONSENT_NOW_REQUIRED, $chatPostFile->reference));
                }
                $fileContent = $this->getFileSourcesService()->readFileContent($fileReference, $this->getMaxFileBytes());
            } catch (BadRequestException|NotFoundException|ForbiddenException $refusal) {
                throw new AgentConnectionRefusedException(sprintf('%s could not be read for the post: %s', $chatPostFile->reference, $refusal->getMessage()), previous: $refusal);
            }
            $content = $fileContent->getContent();
            $contentType = (string)($fileContent->fileFacts->contentType ?? 'application/octet-stream');
            if ($fileFlowDecision->stripsMetadata && $fileContent->fileFacts->isImage()) {
                $content = $this->getFileSourcesService()->removeImageMetadata($content);
            }
            $totalBytes += strlen($content);
            if ($totalBytes > $maximumTotalBytes) {
                throw new AgentConnectionRefusedException('The files are too large together for one post.');
            }
            $chatUploads->add(AgentConnectionChatUpload::fromNameContentAndType(
                static::buildPostedFileName($fileContent->fileFacts->name !== '' ? $fileContent->fileFacts->name : $chatPostFile->name, $fileContent->fileFacts->fileReference->id),
                $content,
                $contentType
            ));
        }
        return $chatUploads;
    }

    /**
     * The target of the flow rule for a channel of the connection: the store `chat`, the audience of the channel's
     * address (INTERNAL for an internal channel, SHARED for one shared with another organisation or a channel the
     * connection names no address for), the channel's label as a person reads it.
     */
    public function buildFileFlowTargetOfChannel(AgentConnection $agentConnection, string $channelId): FileFlowTarget
    {
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        $agentConnectionAddress = $agentConnectionInboundService->findAddressOfChannel($agentConnection, $channelId);
        $audience = $agentConnectionAddress !== null && !$agentConnectionAddress->isExternal() ? FileAudience::INTERNAL : FileAudience::SHARED;
        return FileFlowTarget::forStore(static::FILE_FLOW_STORE_NAME, $audience, $agentConnectionInboundService->buildChannelLabel($agentConnectionAddress, $channelId));
    }

    /**
     * The flow rule's decision for one file into the channel; refused with the rule's reason
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireFileFlowAllowed(FileFacts $fileFacts, FileFlowTarget $fileFlowTarget): FileFlowDecision
    {
        /** @var FileFlowPolicyService $fileFlowPolicyService */
        $fileFlowPolicyService = DDDService::instance()->getService(FileFlowPolicyService::class);
        $fileFlowDecision = $fileFlowPolicyService->decideFileFlow($fileFacts, $fileFlowTarget);
        if (!$fileFlowDecision->isAllowed) {
            throw new AgentConnectionRefusedException(sprintf(
                '%s cannot be posted into %s: %s',
                $fileFacts->fileReference->toString(),
                (string)($fileFlowTarget->containerLabel ?? 'this channel'),
                (string)($fileFlowDecision->refusalReason ?? 'the application\'s file rule refuses it.')
            ));
        }
        return $fileFlowDecision;
    }
    /** A plain file name (no folder), unsafe characters escaped, at most 255 characters */
    public static function buildPostedFileName(string $fileName, string $fallbackName): string
    {
        $plainName = trim(basename(str_replace('\\', '/', $fileName)));
        $plainName = $plainName !== '' && $plainName !== '.' && $plainName !== '..' ? $plainName : $fallbackName;
        return mb_substr(UnsafeNameCharacters::escapeUnsafeNameCharacters($plainName), 0, 255);
    }

    /** A file source reference as it is, or a path of the own drive resolved to its file's reference */
    protected function resolveFileReference(string $fileArgument, AgentToolCallProvenance $callProvenance): FileReference
    {
        $fileReference = $this->getFileSourcesService()->findFileReference($fileArgument);
        if ($fileReference !== null) {
            return $fileReference;
        }
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveStoresService->findMountsOfCall($callProvenance), $fileArgument, $callProvenance);
        $agentDriveFile = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath)->findDriveFiles($callProvenance, [$agentDrivePath])->first();
        if ($agentDriveFile === null || $agentDriveFile->isFolder) {
            throw new NotFoundException('no such file (a folder cannot be posted).');
        }
        $driveFileReference = $this->getFileSourcesService()->findFileReference($agentDriveFile->reference);
        if ($driveFileReference === null) {
            throw new BadRequestException('this file has no reference a post can read.');
        }
        return $driveFileReference;
    }

    public function getMaxFileBytes(): int
    {
        return AgentConnectionsConfiguration::current()->getMailAttachmentMaxBytes();
    }

    protected function getFileSourcesService(): FileSourcesService
    {
        /** @var FileSourcesService $fileSourcesService */
        $fileSourcesService = DDDService::instance()->getService(FileSourcesService::class);
        return $fileSourcesService;
    }
}
