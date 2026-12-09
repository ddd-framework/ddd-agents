<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailAttachmentReference;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionProviderCall;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileContent;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFactsSet;
use DDD\Domain\Common\Entities\Files\Sources\FileFamily;
use DDD\Domain\Common\Services\Files\FileSource;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use Throwable;

/**
 * The attachments of mails in connected mailboxes as the file source `mail`
 * (`mail/<connectionId>-<messageId>-<part>`, {@see AgentConnectionMailAttachmentReference}). The mail tools print the
 * reference per attachment; `copyFiles`, `readDocument(s)` and `viewImages` take it like any other file reference,
 * through Core's `FileSourcesService`, a drive store's import and the flow rule `FileFlowPolicyService`, with no code of
 * their own.
 *
 * Every read is a mail read through the connection gate ({@see AgentConnectionOperationsService::runRead()}): the
 * connection must be one the call's account reaches, usable, fit the conversation's audience and allow MAIL at READ
 * or higher; the mail must carry a label the reach may read. The call context comes from
 * {@see AgentToolCallScopeService}: outside an agent tool call (an admin file route, a console command) no attachment
 * exists. A malformed id, an unknown or unreachable connection, a mail or attachment that is not there: left out of
 * the facts, "not found" on read (one answer for all). A refusal of the gate itself (level, audience, status) names its
 * reason (400), as the mail tools do.
 *
 * Facts are measured from the bytes (type by its magic bytes, size, sha256, pixel size of a picture), never the
 * sender's declared type or size. The name is the sender's, cut to a plain file name; a generic one (`attachment`,
 * `noname` …) is replaced by the mail's subject, and the measured type's extension is appended where the name lacks a
 * fitting one ({@see AgentConnectionMailAttachmentFileName}). `findFilesFacts()` reads the bytes too, so its facts and
 * the read's agree. The cap
 * (`AI.agentConnections.mailAttachmentMaxBytes`, lowered by the caller's) is checked before the bytes are fetched and
 * after. The bytes read for the facts are kept for the rest of the same tool call ({@see AgentToolCallScopeService::rememberForToolCall()}), so a copy reads each attachment once.
 *
 * Audience: a connection only its owner uses is PERSONAL, one shared with a space INTERNAL
 * ({@see findAudienceOfConnection()}): a copy never reaches more people than can read the mail.
 */
class AgentConnectionMailAttachmentFileSourceService extends Service implements FileSource
{
    public const string SOURCE_NAME = AgentConnectionMailAttachmentReference::SOURCE_NAME;

    /** @var int The most attachments one facts call reads (each costs a provider read) */
    public const int MAX_FILES_PER_FACTS_CALL = 10;

    /** @var int The most attachment contents kept for one tool call */
    public const int MAX_REMEMBERED_CONTENTS = 4;

    /** @var string The content type of bytes whose type cannot be told */
    public const string UNKNOWN_CONTENT_TYPE = 'application/octet-stream';

    /** @var string The name of an attachment whose name is empty after cleaning */
    public const string FALLBACK_FILE_NAME = 'attachment';

    /** @var string Where an attachment lies, for people (`%s` the connection's name) */
    public const string CONTAINER_LABEL = 'Mail attachment, %s';

    /** @var string The tool name a read is audited under when the call names none */
    public const string AUDIT_TOOL_NAME = 'readMailAttachment';

    /** @var string The key prefix of the contents kept for the running call ({@see AgentToolCallScopeService}) */
    public const string REMEMBERED_CONTENT_KEY_PREFIX = 'mailAttachment:';

    public function getSourceName(): string
    {
        return self::SOURCE_NAME;
    }

    /** Whether mail attachments can exist at all: AgentConnections on and a mail-capable provider enabled */
    public static function isAvailable(): bool
    {
        try {
            $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
            if (!$agentConnectionsConfiguration->isEnabled()) {
                return false;
            }
            /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
            $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
            foreach ($agentConnectionsConfiguration->getEnabledProviders() as $provider) {
                if ($agentConnectionAdaptersService->getAdapter($provider)->supportsCapability(AgentConnectionPermission::CAPABILITY_MAIL)) {
                    return true;
                }
            }
            return false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The facts of the attachments the running call may read, measured from their bytes; at most
     * {@see MAX_FILES_PER_FACTS_CALL} ids are read.
     *
     * @throws BadRequestException When the gate refuses a read (level, audience, status) or the attachment is over the cap
     */
    public function findFilesFacts(array $ids): FileFactsSet
    {
        $fileFactsSet = new FileFactsSet();
        foreach (array_slice(array_values($ids), 0, static::MAX_FILES_PER_FACTS_CALL) as $id) {
            $fileContent = $this->findAttachmentFileContent((string)$id, $this->getMaxAttachmentBytes());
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
        $fileContent = $this->findAttachmentFileContent($id, min($maxBytes, $this->getMaxAttachmentBytes()));
        if ($fileContent === null) {
            throw new NotFoundException(sprintf('%s/%s was not found.', self::SOURCE_NAME, $id));
        }
        if ($fileContent->getSizeBytes() > $maxBytes) {
            throw new BadRequestException(AgentConnectionMailAttachmentContent::buildTooLargeText($fileContent->fileFacts->name, $maxBytes));
        }
        return $fileContent;
    }

    /**
     * The bytes and facts of one attachment for the running call; null when it does not exist for it.
     *
     * @throws BadRequestException
     */
    protected function findAttachmentFileContent(string $id, int $maxBytes): ?FileContent
    {
        $mailAttachmentReference = AgentConnectionMailAttachmentReference::tryFromId($id);
        $callProvenance = $this->findRunningToolCallProvenance();
        if ($mailAttachmentReference === null || $callProvenance === null) {
            return null;
        }
        $rememberedContent = $this->findRememberedContent($callProvenance, $mailAttachmentReference->toId());
        if ($rememberedContent !== null) {
            if ($rememberedContent->getSizeBytes() > $maxBytes) {
                throw new BadRequestException(AgentConnectionMailAttachmentContent::buildTooLargeText($rememberedContent->fileFacts->name, $maxBytes));
            }
            return $rememberedContent;
        }
        $actingAccountId = $callProvenance->getConversationOwnerAccountIdOrAuthAccountId(AuthService::instance()->getAccount()?->id !== null ? (int)AuthService::instance()->getAccount()->id : null);
        if ($actingAccountId === null) {
            return null;
        }
        $agentConnectionReach = AgentConnectionReach::ofCall($callProvenance);
        $agentConnection = $this->findUsableConnection($mailAttachmentReference->connectionId, $actingAccountId, $agentConnectionReach);
        $mailAdapter = $agentConnection !== null ? $this->findMailAdapterOfConnection($agentConnection) : null;
        if ($agentConnection === null || $mailAdapter === null) {
            return null;
        }
        $agentConnectionOperation = AgentConnectionOperation::create(
            $agentConnection,
            AgentConnectionPermission::CAPABILITY_MAIL,
            AgentConnectionAction::OPERATION_READ,
            (string)($callProvenance->toolName ?? static::AUDIT_TOOL_NAME),
            $actingAccountId,
            $callProvenance
        );
        try {
            /** @var AgentConnectionMailAttachmentContent|null $mailAttachmentContent */
            $mailAttachmentContent = $this->getOperationsService()->runRead(
                $agentConnectionOperation,
                AgentConnectionProviderCall::of($mailAdapter, 'readMailAttachment', $mailAttachmentReference->messageId, $mailAttachmentReference->attachmentId, $maxBytes),
                $mailAttachmentReference->toString()
            );
        } catch (AgentConnectionProviderException $providerFailure) {
            // a provider failure of one attachment is that attachment's refusal, never the end of a whole copy
            throw new BadRequestException(sprintf('%s could not be read: %s', $mailAttachmentReference->toString(), $providerFailure->getMessage()), previous: $providerFailure);
        }
        if (!$mailAttachmentContent instanceof AgentConnectionMailAttachmentContent
            || !$this->isWithinAllowedLabels($agentConnection, $actingAccountId, $agentConnectionReach, $mailAttachmentContent)) {
            return null;
        }
        $fileContent = FileContent::fromFactsAndContent(
            $this->buildFileFacts($mailAttachmentReference, $agentConnection, $mailAttachmentContent),
            $mailAttachmentContent->getContent()
        );
        $this->rememberContent($callProvenance, $mailAttachmentReference->toId(), $fileContent);
        return $fileContent;
    }

    /** The facts of an attachment, measured from its bytes */
    protected function buildFileFacts(AgentConnectionMailAttachmentReference $mailAttachmentReference, AgentConnection $agentConnection, AgentConnectionMailAttachmentContent $mailAttachmentContent): FileFacts
    {
        $content = $mailAttachmentContent->getContent();
        $fileFacts = new FileFacts();
        $fileFacts->fileReference = $mailAttachmentReference->toFileReference();
        $measuredContentType = RasterImageDecoder::describeContentType($content);
        $fileFacts->contentType = in_array($measuredContentType, ['unknown', 'empty'], true) ? static::UNKNOWN_CONTENT_TYPE : $measuredContentType;
        $fileFacts->family = FileFamily::fromContentType($fileFacts->contentType, $mailAttachmentContent->attachment->fileName);
        $fileFacts->sizeBytes = strlen($content);
        $fileFacts->sha256 = hash('sha256', $content);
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
        $fileFacts->name = static::buildFileName($mailAttachmentContent, $fileFacts->contentType);
        if ($mailAttachmentContent->attachment->isMessage && $fileFacts->family !== FileFamily::IMAGE) {
            // a mail in the mail (since 0.41.0): its bytes are text the measure calls plain; it stays an .eml, read as a mail
            $fileFacts->contentType = 'message/rfc822';
            $fileFacts->name = AgentConnectionMailAttachmentFileName::cleanFileName((string)preg_replace('/(\.eml)?(\.[A-Za-z0-9]{1,5})?$/', '', $fileFacts->name)) . '.eml';
        }
        $fileFacts->family = FileFamily::fromContentType($fileFacts->contentType, $fileFacts->name);
        $fileFacts->audience = $this->findAudienceOfConnection($agentConnection);
        $fileFacts->isContentUntrusted = true;
        $fileFacts->containerLabel = sprintf(static::CONTAINER_LABEL, $agentConnection->getLabel());
        return $fileFacts;
    }

    /**
     * Who sees an attachment where it lies, decided by the MAIL capability: INTERNAL when the mailbox is shared with a
     * space for MAIL (an active release whose MAIL ceiling is above OFF, or an agent's own mailbox), else PERSONAL — also
     * for a connection shared only for its calendar or drive. Never unknown. A host with its own rule overrides this
     * method at the same path.
     */
    protected function findAudienceOfConnection(AgentConnection $agentConnection): string
    {
        if ($agentConnection->isAgentOwned()) {
            return FileAudience::INTERNAL;
        }
        foreach ($this->getAgentConnectionsService()->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_MAIL) !== AgentConnectionPermission::LEVEL_OFF) {
                return FileAudience::INTERNAL;
            }
        }
        return FileAudience::PERSONAL;
    }

    /**
     * The name every sink stores ({@see AgentConnectionMailAttachmentFileName}): the declared name the adapter chose,
     * else the mail's subject, else `attachment-<part>`; the extension of the MEASURED type appended where the name
     * lacks a fitting one. The facts and the read are built from the same bytes, so a copy stores this name.
     */
    protected static function buildFileName(AgentConnectionMailAttachmentContent $mailAttachmentContent, string $measuredContentType): string
    {
        return AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType(
            $mailAttachmentContent->attachment->fileName,
            $mailAttachmentContent->messageSubject,
            $mailAttachmentContent->attachment->attachmentId,
            $measuredContentType
        );
    }

    /** The sender's name cut to a plain file name: no folders, no control or format characters, capped with the extension kept */
    public static function buildPlainFileName(string $fileName): string
    {
        $plainFileName = AgentConnectionMailAttachmentFileName::cleanFileName($fileName);
        return $plainFileName !== '' ? $plainFileName : static::FALLBACK_FILE_NAME;
    }

    /** Fail closed: under a label boundary the mail must carry an allowed label (IMAP mails carry none) */
    protected function isWithinAllowedLabels(AgentConnection $agentConnection, int $actingAccountId, AgentConnectionReach $agentConnectionReach, AgentConnectionMailAttachmentContent $mailAttachmentContent): bool
    {
        $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount($agentConnection, $actingAccountId, $agentConnectionReach);
        if ($agentConnectionAccess === null) {
            return false;
        }
        $allowedLabels = $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_LABEL);
        return $allowedLabels === null || array_intersect($mailAttachmentContent->messageLabels, $allowedLabels) !== [];
    }

    /** The connection with this id among those the account reaches in this call; null otherwise */
    protected function findUsableConnection(int $connectionId, int $actingAccountId, AgentConnectionReach $agentConnectionReach): ?AgentConnection
    {
        foreach ($this->getAgentConnectionsService()->findUsableConnectionsOfAccount($actingAccountId, $agentConnectionReach)->getElements() as $agentConnection) {
            if ((int)$agentConnection->id === $connectionId) {
                return $agentConnection;
            }
        }
        return null;
    }

    protected function findMailAdapterOfConnection(AgentConnection $agentConnection): ?MailAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $agentConnectionAdapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        return $agentConnectionAdapter instanceof MailAgentConnectionAdapter ? $agentConnectionAdapter : null;
    }

    protected function findRememberedContent(AgentToolCallProvenance $callProvenance, string $referenceId): ?FileContent
    {
        $agentToolCallScopeService = $this->getAgentToolCallScopeService();
        if ($agentToolCallScopeService->findRunningToolCallProvenance() !== $callProvenance) {
            return null;
        }
        $rememberedContent = $agentToolCallScopeService->findRememberedForToolCall(static::REMEMBERED_CONTENT_KEY_PREFIX . $referenceId);
        return $rememberedContent instanceof FileContent ? $rememberedContent : null;
    }

    protected function rememberContent(AgentToolCallProvenance $callProvenance, string $referenceId, FileContent $fileContent): void
    {
        $agentToolCallScopeService = $this->getAgentToolCallScopeService();
        if ($agentToolCallScopeService->findRunningToolCallProvenance() === $callProvenance) {
            $agentToolCallScopeService->rememberForToolCall(static::REMEMBERED_CONTENT_KEY_PREFIX . $referenceId, $fileContent, static::REMEMBERED_CONTENT_KEY_PREFIX, static::MAX_REMEMBERED_CONTENTS);
        }
    }

    public function getMaxAttachmentBytes(): int
    {
        return AgentConnectionsConfiguration::current()->getMailAttachmentMaxBytes();
    }

    protected function findRunningToolCallProvenance(): ?AgentToolCallProvenance
    {
        return $this->getAgentToolCallScopeService()->findRunningToolCallProvenance();
    }

    protected function getAgentToolCallScopeService(): AgentToolCallScopeService
    {
        /** @var AgentToolCallScopeService $agentToolCallScopeService */
        $agentToolCallScopeService = DDDService::instance()->getService(AgentToolCallScopeService::class);
        return $agentToolCallScopeService;
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        /** @var AgentConnectionOperationsService $agentConnectionOperationsService */
        $agentConnectionOperationsService = DDDService::instance()->getService(AgentConnectionOperationsService::class);
        return $agentConnectionOperationsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }
}
