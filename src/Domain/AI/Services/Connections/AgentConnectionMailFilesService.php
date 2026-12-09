<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraftAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraftAttachments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailUpload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailUploads;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The files of a mail the agent drafts or sends (`draftMail` / `sendMail` `files`, the attachments of a forwarded mail,
 * the logo of a signature). Since 0.43.0.
 *
 * - Resolve at the tool call through the shared resolver ({@see AgentConnectionOutgoingFilesService}, the same
 *   references and refusal lines as a chat post): at most {@see getMaximumFiles()} files, each under the attachment
 *   cap, all together under {@see getMaxTotalBytes()} (host settings `AI.agentConnections.operationLimits.mailMaxFiles`
 *   and `mailFilesMaxBytes`, the constants their defaults; Gmail takes 25 MB). The draft keeps their facts
 *   ({@see AgentConnectionMailDraftAttachment}: name, type, size, sha256, origin), so the step's content hash covers
 *   them and the consent names them.
 * - The flow rule's target is the store `mail` ({@see buildFileFlowTargetOfMail()}): SHARED when a recipient is outside
 *   the internal domains (`AI.agentConnections.internalEmailDomains`) and the connection's own address, else INTERNAL
 *   (FileAudience has no EXTERNAL: SHARED is "people outside the operating team").
 * - Right before the provider call ({@see attachUploads()}) the bytes are read again under the caller's rights, the
 *   rule asked again; a file whose content changed since the draft was built (its sha256, else its size) is refused: the owner said
 *   yes to the other content.
 */
class AgentConnectionMailFilesService extends Service
{
    /** @var int The most files of one mail when `operationLimits.mailMaxFiles` is not set */
    public const int MAXIMUM_FILES = 10;

    /** @var int The most bytes of all files of one mail when `operationLimits.mailFilesMaxBytes` is not set (Gmail's 25 MB) */
    public const int MAXIMUM_TOTAL_BYTES = 26214400;

    /** @var string The store name of a mail as a target of the flow rule */
    public const string FILE_FLOW_STORE_NAME = 'mail';

    /** @var string The way out a size or rule refusal names */
    public const string SHARE_INSTEAD_HINT = 'Offer the owner to share it as a drive link in the text instead.';

    /** @var string The refusal of a file whose content changed after the draft was built */
    public const string FILE_CHANGED_SINCE_DRAFT = '%s changed since the mail was prepared; nothing was sent. Prepare the mail again so the owner sees the current file.';

    /**
     * Resolves the named files and adds them to the draft's attachments (`$origin`: FILE, FORWARDED, SIGNATURE). The
     * draft's recipients must be set first: they decide the rule's target.
     *
     * @param string[] $fileArguments
     * @param array<string, string> $originLabels an origin label per argument (a forwarded mail's attachments name their mail)
     * @throws AgentConnectionRefusedException
     */
    public function addFilesToDraft(AgentConnectionMailDraft $mailDraft, array $fileArguments, AgentToolCallProvenance $callProvenance, AgentConnection $agentConnection, string $origin = AgentConnectionMailDraftAttachment::ORIGIN_FILE, array $originLabels = []): void
    {
        $fileArguments = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $fileArguments)), 'strlen')));
        if ($fileArguments === []) {
            return;
        }
        $mailDraft->attachments ??= new AgentConnectionMailDraftAttachments();
        $maximumFiles = $this->getMaximumFiles();
        $namedFileCount = $mailDraft->attachments->getAttachedFiles()->count() + count($fileArguments);
        if ($namedFileCount > $maximumFiles && $origin !== AgentConnectionMailDraftAttachment::ORIGIN_SIGNATURE) {
            throw new AgentConnectionRefusedException(sprintf('One mail takes at most %d files; %d were named. %s', $maximumFiles, $namedFileCount, static::SHARE_INSTEAD_HINT));
        }
        $fileFlowTarget = $this->buildFileFlowTargetOfMail($agentConnection, $mailDraft);
        $outgoingFilesService = $this->getOutgoingFilesService();
        foreach ($fileArguments as $fileArgument) {
            $outgoingFile = $outgoingFilesService->resolveFile($fileArgument, $callProvenance, $fileFlowTarget, $outgoingFilesService->getMaxFileBytes(), 'attached', static::SHARE_INSTEAD_HINT);
            $draftAttachment = new AgentConnectionMailDraftAttachment();
            $draftAttachment->fileReference = $outgoingFile->reference;
            $draftAttachment->fileName = $outgoingFile->name;
            $draftAttachment->mimeType = $outgoingFile->contentType;
            $draftAttachment->sizeBytes = $outgoingFile->sizeBytes;
            $draftAttachment->contentHash = $outgoingFile->sha256;
            $draftAttachment->origin = $origin;
            $draftAttachment->originLabel = $originLabels[$fileArgument] ?? $outgoingFile->containerLabel;
            $draftAttachment->requiresOwnerConsent = $outgoingFile->requiresOwnerConsent ? true : null;
            if ($origin === AgentConnectionMailDraftAttachment::ORIGIN_SIGNATURE) {
                $draftAttachment->isInline = true;
                $draftAttachment->contentId = AgentConnectionMailSignatureService::LOGO_CONTENT_ID;
            }
            $mailDraft->attachments->add($draftAttachment);
        }
        $totalBytes = $mailDraft->attachments->getTotalSizeBytes();
        if ($totalBytes > $this->getMaxTotalBytes()) {
            throw new AgentConnectionRefusedException(sprintf(
                'The files are larger than %d MB together (%s); one mail takes at most %d MB. %s',
                intdiv($this->getMaxTotalBytes(), 1048576),
                AgentConnectionMailDraftAttachment::formatSize($totalBytes),
                intdiv($this->getMaxTotalBytes(), 1048576),
                static::SHARE_INSTEAD_HINT
            ));
        }
    }

    /**
     * Reads the bytes of every file of the draft right before the provider call and sets them on the draft
     * ({@see AgentConnectionMailDraft::setUploads()}); nothing for a draft without files.
     *
     * @throws AgentConnectionRefusedException a file the rule refuses now, one that changed, one too large
     */
    public function attachUploads(AgentConnectionMailDraft $mailDraft, AgentConnection $agentConnection): AgentConnectionMailDraft
    {
        if (!$mailDraft->hasAttachments()) {
            return $mailDraft;
        }
        $fileFlowTarget = $this->buildFileFlowTargetOfMail($agentConnection, $mailDraft);
        $outgoingFilesService = $this->getOutgoingFilesService();
        $mailUploads = new AgentConnectionMailUploads();
        foreach ($mailDraft->attachments->getElements() as $draftAttachment) {
            $fileContent = $outgoingFilesService->readFile(
                $draftAttachment->fileReference,
                $fileFlowTarget,
                $outgoingFilesService->getMaxFileBytes(),
                $draftAttachment->requiresOwnerConsent === true,
                'attached',
                'the mail'
            );
            $content = $fileContent->getContent();
            // the consent covered the content the draft named: the bytes read now must be those (their hash as read
            // from the source, before any metadata was removed; the size where the draft knew no hash)
            if (!static::isContentAsDrafted($draftAttachment, $fileContent->fileFacts->sha256, $fileContent->fileFacts->sizeBytes)) {
                throw new AgentConnectionRefusedException(sprintf(static::FILE_CHANGED_SINCE_DRAFT, $draftAttachment->fileName));
            }
            $mailUpload = AgentConnectionMailUpload::fromNameContentAndType(
                $draftAttachment->fileName,
                $content,
                (string)($fileContent->fileFacts->contentType ?? $draftAttachment->mimeType ?? 'application/octet-stream'),
                $draftAttachment->isInlinePicture() ? $draftAttachment->contentId : null
            );
            $mailUploads->add($mailUpload);
        }
        if ($mailUploads->getTotalSizeBytes() > $this->getMaxTotalBytes()) {
            throw new AgentConnectionRefusedException(sprintf('The files are too large together for one mail (at most %d MB); nothing was sent. %s', intdiv($this->getMaxTotalBytes(), 1048576), static::SHARE_INSTEAD_HINT));
        }
        return $mailDraft->setUploads($mailUploads);
    }

    /**
     * Whether the bytes read now are the ones the draft named: the same sha256 where the draft knew one, else the same
     * size where both are known. A source that stated a hash at the draft and states none now is refused. Pure.
     */
    public static function isContentAsDrafted(AgentConnectionMailDraftAttachment $draftAttachment, ?string $readSha256, ?int $readSizeBytes): bool
    {
        if ($draftAttachment->contentHash !== null && $draftAttachment->contentHash !== '') {
            return $readSha256 !== null && hash_equals($draftAttachment->contentHash, $readSha256);
        }
        return $draftAttachment->sizeBytes === null || $readSizeBytes === null || $draftAttachment->sizeBytes === $readSizeBytes;
    }

    /**
     * Saves the draft in the mailbox with its files: the bytes read right before the provider call (the provider call
     * of `draftMail`, inside the connection gate)
     *
     * @throws AgentConnectionRefusedException
     */
    public function createDraftWithFiles(MailAgentConnectionAdapter $mailAdapter, AgentConnectionMailDraft $mailDraft, AgentConnection $agentConnection): AgentConnectionSendResult
    {
        return $mailAdapter->createMailDraft($this->attachUploads($mailDraft, $agentConnection));
    }

    /**
     * The target of the flow rule for a mail: the store `mail`, SHARED when any recipient lies outside the internal
     * domains and the connection's own address (or the mail has none yet), else INTERNAL; the label names the
     * recipients as a person reads them (at most three, then "and N more").
     */
    public function buildFileFlowTargetOfMail(AgentConnection $agentConnection, AgentConnectionMailDraft $mailDraft): FileFlowTarget
    {
        $recipients = $mailDraft->getAllRecipients();
        $audience = $recipients !== [] && $this->areAllRecipientsInternal($agentConnection, $recipients) ? FileAudience::INTERNAL : FileAudience::SHARED;
        $shownRecipients = array_slice($recipients, 0, 3);
        $label = 'the mail to ' . ($shownRecipients !== [] ? implode(', ', $shownRecipients) : 'its recipients')
            . (count($recipients) > 3 ? ' and ' . (count($recipients) - 3) . ' more' : '');
        return FileFlowTarget::forStore(static::FILE_FLOW_STORE_NAME, $audience, $label);
    }

    /** @param string[] $recipients lower case */
    public function areAllRecipientsInternal(AgentConnection $agentConnection, array $recipients): bool
    {
        $internalDomains = array_map('mb_strtolower', (array)(Config::get(AgentConnectionsConfiguration::CONFIG_KEY . '.internalEmailDomains') ?? []));
        $ownAddress = mb_strtolower((string)$agentConnection->externalAddress);
        foreach ($recipients as $recipient) {
            // one well-formed address each: a list in one value counts as outside (the rule's audience is SHARED)
            if (!AgentConnectionOperationsService::isInternalRecipientAddress($recipient, $ownAddress, $internalDomains)) {
                return false;
            }
        }
        return true;
    }

    /** The most files of one mail: `AI.agentConnections.operationLimits.mailMaxFiles` */
    public function getMaximumFiles(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::MAIL_MAX_FILES, static::MAXIMUM_FILES);
    }

    /** The most bytes of all files of one mail together: `AI.agentConnections.operationLimits.mailFilesMaxBytes` */
    public function getMaxTotalBytes(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::MAIL_FILES_MAX_BYTES, static::MAXIMUM_TOTAL_BYTES);
    }

    protected function getOutgoingFilesService(): AgentConnectionOutgoingFilesService
    {
        /** @var AgentConnectionOutgoingFilesService $agentConnectionOutgoingFilesService */
        $agentConnectionOutgoingFilesService = DDDService::instance()->getService(AgentConnectionOutgoingFilesService::class);
        return $agentConnectionOutgoingFilesService;
    }
}
