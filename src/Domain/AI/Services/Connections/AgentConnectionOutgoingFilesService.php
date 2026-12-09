<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionOutgoingFile;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Common\Entities\Files\Sources\FileContent;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowDecision;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

/**
 * The one resolver of files an outward step carries: a chat post ({@see AgentConnectionChatPostFilesService}) and a
 * mail ({@see AgentConnectionMailFilesService}) name files the same way and are refused with the same lines. Since
 * 0.43.0 (before, the chat post resolved its files itself).
 *
 * - Resolve (at the tool call): an argument is a file reference of any file source (`drive/812`, `images/901`,
 *   `chatfile/…`, `mail/…`) or a path of the own drive (`drivespaces/<name>/…` too), resolved under the caller's
 *   rights to the reference and the facts the source states; the application's flow rule
 *   ({@see FileFlowPolicyService::decideFileFlow()}) is asked with the step's target; the facts are kept, never bytes.
 * - Read (right before the provider call): the flow rule is asked again (a rule or a target that changed since
 *   counts), a file the rule now wants confirmed although the step had no question for it is refused, the bytes are
 *   read from the source under the size cap, pictures lose their metadata where the rule says so.
 *
 * Every refusal is an {@see AgentConnectionRefusedException} with the argument and the reason; the step's own wording
 * comes from the caller (`$verb`: "posted", "attached").
 */
class AgentConnectionOutgoingFilesService extends Service
{
    /** @var string The refusal of a file the flow rule wants confirmed at the read, not when its step was built */
    public const string FILE_FLOW_CONSENT_NOW_REQUIRED = '%s needs a yes before it reaches %s now: name it again, so the owner is asked.';

    /**
     * One file argument resolved for `$fileFlowTarget`: the reference, the source's facts, the flow rule's decision.
     *
     * @param string $verb the participle of the step ("posted", "attached")
     * @param string $refusalHint a sentence appended to a size or rule refusal (the way out), empty for none
     * @throws AgentConnectionRefusedException
     */
    public function resolveFile(string $fileArgument, AgentToolCallProvenance $callProvenance, FileFlowTarget $fileFlowTarget, int $maxFileBytes, string $verb, string $refusalHint = ''): AgentConnectionOutgoingFile
    {
        try {
            $fileReference = $this->resolveFileReference($fileArgument, $callProvenance);
            $fileFacts = $this->getFileSourcesService()->requireFileFacts($fileReference);
        } catch (BadRequestException|NotFoundException|ForbiddenException $refusal) {
            throw new AgentConnectionRefusedException(sprintf('%s cannot be %s: %s', mb_substr($fileArgument, 0, 120), $verb, $refusal->getMessage()), previous: $refusal);
        }
        if ($fileFacts->sizeBytes !== null && $fileFacts->sizeBytes > $maxFileBytes) {
            throw new AgentConnectionRefusedException(trim(sprintf('%s is larger than %d MB; it cannot be %s. %s', $fileArgument, intdiv($maxFileBytes, 1048576), $verb, $refusalHint)));
        }
        $fileFlowDecision = $this->requireFileFlowAllowed($fileFacts, $fileFlowTarget, $verb, $refusalHint);
        $outgoingFile = new AgentConnectionOutgoingFile();
        $outgoingFile->reference = $fileReference->toString();
        $outgoingFile->name = static::buildPlainFileName($fileFacts->name, $fileReference->id);
        $outgoingFile->sizeBytes = $fileFacts->sizeBytes;
        $outgoingFile->contentType = $fileFacts->contentType;
        $outgoingFile->sha256 = $fileFacts->sha256;
        $outgoingFile->containerLabel = $fileFacts->containerLabel;
        $outgoingFile->requiresOwnerConsent = $fileFlowDecision->requiresOwnerConsent;
        return $outgoingFile;
    }

    /**
     * The bytes of one resolved file right before the provider call: the flow rule asked again, the bytes read under
     * the caller's rights and the cap, a picture's metadata removed where the decision says so.
     *
     * @param bool $wasConsentAsked the step asked the owner for this file when it was built
     * @param string $stepNoun the step as a person names it ("the post", "the mail")
     * @throws AgentConnectionRefusedException
     */
    public function readFile(string $reference, FileFlowTarget $fileFlowTarget, int $maxFileBytes, bool $wasConsentAsked, string $verb, string $stepNoun): FileContent
    {
        try {
            $fileReference = FileReference::fromString($reference);
            $fileFlowDecision = $this->requireFileFlowAllowed($this->getFileSourcesService()->requireFileFacts($fileReference), $fileFlowTarget, $verb);
            // the rule wants a yes now that it did not want when the step was built: that step had none
            if ($fileFlowDecision->requiresOwnerConsent && !$wasConsentAsked) {
                throw new AgentConnectionRefusedException(sprintf(static::FILE_FLOW_CONSENT_NOW_REQUIRED, $reference, (string)($fileFlowTarget->containerLabel ?? 'its target')));
            }
            $fileContent = $this->getFileSourcesService()->readFileContent($fileReference, $maxFileBytes);
        } catch (BadRequestException|NotFoundException|ForbiddenException $refusal) {
            throw new AgentConnectionRefusedException(sprintf('%s could not be read for %s: %s', $reference, $stepNoun, $refusal->getMessage()), previous: $refusal);
        }
        // the facts name the bytes as read from the source (a step compares them with what it was built on)
        $fileContent->fileFacts->sha256 ??= hash('sha256', $fileContent->getContent());
        $fileContent->fileFacts->sizeBytes ??= strlen($fileContent->getContent());
        if ($fileFlowDecision->stripsMetadata && $fileContent->fileFacts->isImage()) {
            return FileContent::fromFactsAndContent($fileContent->fileFacts, $this->getFileSourcesService()->removeImageMetadata($fileContent->getContent()));
        }
        return $fileContent;
    }

    /**
     * The flow rule's decision for one file into the target; refused with the rule's reason
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireFileFlowAllowed(FileFacts $fileFacts, FileFlowTarget $fileFlowTarget, string $verb, string $refusalHint = ''): FileFlowDecision
    {
        /** @var FileFlowPolicyService $fileFlowPolicyService */
        $fileFlowPolicyService = DDDService::instance()->getService(FileFlowPolicyService::class);
        $fileFlowDecision = $fileFlowPolicyService->decideFileFlow($fileFacts, $fileFlowTarget);
        if (!$fileFlowDecision->isAllowed) {
            throw new AgentConnectionRefusedException(trim(sprintf(
                '%s cannot be %s into %s: %s %s',
                $fileFacts->fileReference->toString(),
                $verb,
                (string)($fileFlowTarget->containerLabel ?? 'this target'),
                (string)($fileFlowDecision->refusalReason ?? 'the application\'s file rule refuses it.'),
                $refusalHint
            )));
        }
        return $fileFlowDecision;
    }

    /** A plain file name (no folder), unsafe characters escaped, at most 255 characters */
    public static function buildPlainFileName(string $fileName, string $fallbackName): string
    {
        $plainName = trim(basename(str_replace('\\', '/', $fileName)));
        $plainName = $plainName !== '' && $plainName !== '.' && $plainName !== '..' ? $plainName : $fallbackName;
        return mb_substr(UnsafeNameCharacters::escapeUnsafeNameCharacters($plainName), 0, 255);
    }

    /** A file source reference as it is, or a path of the own drive resolved to its file's reference */
    public function resolveFileReference(string $fileArgument, AgentToolCallProvenance $callProvenance): FileReference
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
            throw new NotFoundException('no such file (a folder cannot be sent).');
        }
        $driveFileReference = $this->getFileSourcesService()->findFileReference($agentDriveFile->reference);
        if ($driveFileReference === null) {
            throw new BadRequestException('this file has no reference a step can read.');
        }
        return $driveFileReference;
    }

    /** The cap of one file: the connections' attachment cap (`AI.agentConnections.mailAttachmentMaxBytes`) */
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
