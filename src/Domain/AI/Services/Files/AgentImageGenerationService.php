<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Files;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageInput;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Entities\MediaItems\AIImageIptcTag;
use DDD\Domain\Common\Entities\MediaItems\AIImageKind;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Libs\Encrypt;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The agent's image calls (skill `Agent.ImageGeneration`): input pictures read through Core's file sources only
 * (`drive/<id>`, `media/<id>`, a chat attachment, a path of a mounted drive that resolves to `drive/<id>`; a connected
 * drive's `external/<id>` is refused with the move: copy it into the own drive first), the call through ddd-ai's
 * {@see AIImageGenerationService} (the configured providers, the capability check, the gates, the cost), and every
 * result kept as a NEW file in the visible folder `AI.agentImageGeneration.folderName` of the conversation's own drive
 * through the {@see AgentFileSink}. An original is never overwritten.
 *
 * Each result carries the AI mark: `AIImageKind::GENERATED` for a new image, `EDITED` for an edit, an enhancement and a
 * background removal (Core's XMP packet in the bytes where the provider wrote neither C2PA nor XMP; a provider's C2PA
 * manifest is kept intact), the tags `ai-image` and `ai-generated` / `ai-edited`, and a description naming the
 * operation, the model, the prompt, the sources and the conversation.
 *
 * A conversation without an agent space (and outside an eval case's workspace) has no drive to keep the result in:
 * every call is refused before anything is paid, never kept elsewhere.
 */
class AgentImageGenerationService extends Service
{
    /** @var string The tag every result carries */
    public const string TAG_AI_IMAGE = 'ai-image';

    /** @var string The tag of a new image */
    public const string TAG_AI_GENERATED = 'ai-generated';

    /** @var string The tag of a changed image (edit, enhancement, background removal) */
    public const string TAG_AI_EDITED = 'ai-edited';

    /** @var int Characters of the prompt in a file name */
    public const int FILE_NAME_PROMPT_CHARACTERS = 48;

    /** @var int Characters of the prompt in the description */
    public const int DESCRIPTION_PROMPT_CHARACTERS = 1500;

    /** @var string The refusal of a call without an agent space */
    public const string NO_AGENT_SPACE_REFUSAL = 'This conversation has no agent space, so there is no drive to keep images in. Nothing was generated.';

    /** @var string[] The words of each operation in a file name */
    public const array FILE_NAME_WORDS_BY_OPERATION = [
        AIImageOperation::GENERATE => '',
        AIImageOperation::EDIT => 'edited',
        AIImageOperation::ENHANCE => 'enhanced',
        AIImageOperation::REMOVE_BACKGROUND => 'cut out',
    ];

    public function getSettings(): AgentImageGenerationSettings
    {
        return AgentImageGenerationSettings::fromConfig();
    }

    /**
     * Whether the tools can run here: switched on, a provider is configured, a file sink keeps the results
     */
    public function isAvailable(): bool
    {
        if (!$this->getSettings()->enabled || !$this->getAgentFileSinksService()->hasFileSink()) {
            return false;
        }
        return $this->getAIImageGenerationService()->isAvailable();
    }

    /**
     * Runs one image call and keeps its results in the drive.
     *
     * @param string[] $inputArguments The input pictures as the model named them (references or drive paths), in order
     * @throws BadRequestException no agent space, an input that cannot be read, the request does not fit the models, or
     *     the provider refused (its reason in the text)
     * @throws ForbiddenException the flow rule keeps an input from the model
     * @throws NotFoundException an input is not found for the caller
     */
    public function runImageCall(
        AIImageGenerationRequest $aiImageGenerationRequest,
        array $inputArguments,
        ?string $maskArgument,
        ?string $fileNameHint,
        AgentToolCallProvenance $callProvenance
    ): AgentGeneratedImageFiles {
        $agentFileSinkContext = $this->buildSinkContext($callProvenance);
        $settings = $this->getSettings();
        foreach ($inputArguments as $inputArgument) {
            $aiImageInput = $this->readInputPicture($inputArgument, $settings->inputMaxEdgePixels, $callProvenance);
            $aiImageGenerationRequest->inputImages->add($aiImageInput);
        }
        if ($maskArgument !== null && trim($maskArgument) !== '') {
            $aiImageGenerationRequest->mask = $this->readInputPicture($maskArgument, $settings->inputMaxEdgePixels, $callProvenance);
            $this->requireMaskOfFirstInputSize($aiImageGenerationRequest);
        }
        $aiImageGenerationRequest->safetyIdentifier ??= $this->buildSafetyIdentifier($agentFileSinkContext);
        $instructionsOfCaller = trim($aiImageGenerationRequest->prompt);
        try {
            $aiImageGenerationResult = $this->getAIImageGenerationService()->runImageCall(
                $aiImageGenerationRequest,
                AuthService::instance()->getAccount(),
                $callProvenance->conversation ?? null
            );
        } catch (AIImageGenerationProviderException $providerException) {
            throw new BadRequestException($providerException->getMessage() . ' Nothing was generated.');
        }
        $agentGeneratedImageFiles = new AgentGeneratedImageFiles();
        $agentGeneratedImageFiles->operation = $aiImageGenerationRequest->operation;
        $agentGeneratedImageFiles->modelName = $aiImageGenerationResult->aiModel->name;
        $agentGeneratedImageFiles->modelExternalId = (string)$aiImageGenerationResult->aiModel->externalId;
        $agentGeneratedImageFiles->providerName = $aiImageGenerationResult->providerName;
        $agentGeneratedImageFiles->size = $aiImageGenerationResult->size;
        $agentGeneratedImageFiles->quality = $aiImageGenerationResult->quality;
        $agentGeneratedImageFiles->costInUSD = $aiImageGenerationResult->costs !== null ? (float)$aiImageGenerationResult->costs->amount : null;
        $agentGeneratedImageFiles->isCostEstimated = $aiImageGenerationResult->isCostEstimated;
        $agentGeneratedImageFiles->isRerender = $aiImageGenerationResult->isRerender;
        $agentGeneratedImageFiles->sourceReferences = $aiImageGenerationRequest->inputImages->getSourceReferences();
        $agentGeneratedImageFiles->maskReference = $aiImageGenerationRequest->mask?->sourceReference;
        $agentGeneratedImageFiles->folderName = $settings->folderName;
        $imageCount = $aiImageGenerationResult->images->count();
        foreach ($aiImageGenerationResult->images->getElements() as $position => $aiGeneratedImage) {
            $agentFileToStore = $this->buildFileToStore(
                $aiGeneratedImage,
                $agentGeneratedImageFiles,
                $instructionsOfCaller,
                $fileNameHint,
                $imageCount > 1 ? $position + 1 : null,
                $callProvenance,
                $settings
            );
            $agentGeneratedImageFiles->addStoredFile($this->getAgentFileSinksService()->storeFile($agentFileToStore, $agentFileSinkContext));
        }
        if ($agentGeneratedImageFiles->getWrittenReferences() !== []) {
            $agentGeneratedImageFiles->folderReference = $this->findFolderReference($agentGeneratedImageFiles->folderName, $callProvenance);
        }
        return $agentGeneratedImageFiles;
    }

    /**
     * The reference (`drive/<id>`) of the folder the results went to, read from the conversation's own drive, so a
     * question "where are the pictures" is answered with `showFiles` on it without a search. Null when the folder is
     * not found there or the read fails (logged); the result then names the folder by its path only.
     */
    public function findFolderReference(string $folderName, AgentToolCallProvenance $callProvenance): ?string
    {
        if (trim($folderName) === '') {
            return null;
        }
        try {
            $agentDriveStoresService = $this->getAgentDriveStoresService();
            $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveStoresService->findMountsOfCall($callProvenance), $folderName, $callProvenance);
            $agentDriveFolder = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath)->findDriveFiles($callProvenance, [$agentDrivePath])->first();
        } catch (AgentRunClaimLostException $runClaimLost) {
            throw $runClaimLost;
        } catch (Throwable $throwable) {
            DDDService::instance()->getLogger()->warning('[AgentImageGeneration] the folder of the results was not found', ['reason' => $throwable->getMessage()]);
            return null;
        }
        if ($agentDriveFolder === null || !$agentDriveFolder->isFolder || $agentDriveFolder->reference === '') {
            return null;
        }
        return $agentDriveFolder->reference;
    }

    /**
     * The sink context of the call: the conversation's agent space (an eval case's workspace instead) and its operator
     *
     * @throws BadRequestException without an agent space or a file store
     */
    public function buildSinkContext(AgentToolCallProvenance $callProvenance): AgentFileSinkContext
    {
        $agentSpaceId = (int)($callProvenance->agentSpaceId ?? $callProvenance->agentSpace?->id ?? 0);
        $workspaceKey = trim((string)($callProvenance->workspaceKey ?? ''));
        if ($agentSpaceId <= 0 && $workspaceKey === '') {
            throw new BadRequestException(static::NO_AGENT_SPACE_REFUSAL);
        }
        if (!$this->getAgentFileSinksService()->hasFileSink()) {
            throw new BadRequestException('No file store is installed here, so there is no drive to keep images in. Nothing was generated.');
        }
        $agentFileSinkContext = new AgentFileSinkContext();
        $agentFileSinkContext->agentSpaceId = $agentSpaceId > 0 ? $agentSpaceId : null;
        $agentFileSinkContext->workspaceKey = $workspaceKey !== '' ? $workspaceKey : null;
        $authAccount = AuthService::instance()->getAccount();
        $agentFileSinkContext->accountId = isset($authAccount->id) ? (int)$authAccount->id : $callProvenance->conversationOwnerAccountId;
        $agentFileSinkContext->conversationId = $callProvenance->conversationId;
        $agentFileSinkContext->toolName = $callProvenance->toolName;
        return $agentFileSinkContext;
    }

    /**
     * One input picture: a file source reference as given, or a path of a mounted drive resolved to its file's
     * reference; read and rendered through {@see AgentFilePicturesService::renderPictureForImageModel()}
     *
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function readInputPicture(string $inputArgument, int $maxEdgePixels, AgentToolCallProvenance $callProvenance): AIImageInput
    {
        $fileReference = $this->findFileReferenceOfArgument(trim($inputArgument), $callProvenance);
        try {
            $fileImagePreview = $this->getAgentFilePicturesService()->renderPictureForImageModel($fileReference, $maxEdgePixels);
        } catch (ForbiddenException $flowRefusal) {
            throw new ForbiddenException(sprintf('%s cannot be used: %s Nothing was generated.', $inputArgument, $flowRefusal->getMessage()));
        } catch (NotFoundException $notFound) {
            throw new NotFoundException(sprintf('%s cannot be used: %s Nothing was generated.', $inputArgument, $notFound->getMessage()));
        } catch (BadRequestException $refusal) {
            throw new BadRequestException(sprintf('%s cannot be used: %s Nothing was generated.', $inputArgument, $refusal->getMessage()));
        }
        $contentType = (string)$fileImagePreview->contentType;
        return AIImageInput::fromBytes(
            $fileImagePreview->getContent(),
            $contentType,
            'image.' . ($contentType === 'image/png' ? 'png' : 'jpg'),
            $fileReference->toString(),
            $fileImagePreview->width,
            $fileImagePreview->height
        );
    }

    /**
     * The file source reference of an argument: `<source>/<id>` of a registered source, else a path of a mounted
     * drive whose file has one; a file of a connected drive has none
     *
     * @throws BadRequestException
     * @throws NotFoundException
     */
    public function findFileReferenceOfArgument(string $inputArgument, AgentToolCallProvenance $callProvenance): FileReference
    {
        if ($inputArgument === '') {
            throw new BadRequestException('An empty picture reference was given. Nothing was generated.');
        }
        $fileSourcesService = $this->getFileSourcesService();
        $fileReference = $fileSourcesService->findFileReference($inputArgument);
        if ($fileReference !== null) {
            return $fileReference;
        }
        $agentDriveStoresService = $this->getAgentDriveStoresService();
        $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveStoresService->findMountsOfCall($callProvenance), $inputArgument, $callProvenance);
        $agentDriveFile = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath)->findDriveFiles($callProvenance, [$agentDrivePath])->first();
        if ($agentDriveFile === null || $agentDriveFile->isFolder) {
            throw new NotFoundException(sprintf('%s is no picture of a mounted drive. Check it with listFiles or findFiles. Nothing was generated.', $inputArgument));
        }
        $fileReference = $fileSourcesService->findFileReference($agentDriveFile->reference);
        if ($fileReference === null) {
            throw new BadRequestException(sprintf('%s lies in a connected drive: copy it into the own drive with copyFiles first, then use the copy. Nothing was generated.', $inputArgument));
        }
        return $fileReference;
    }

    /**
     * A mask must have the size of the image it masks (the first input)
     *
     * @throws BadRequestException
     */
    protected function requireMaskOfFirstInputSize(AIImageGenerationRequest $aiImageGenerationRequest): void
    {
        $firstInput = $aiImageGenerationRequest->inputImages->first();
        $mask = $aiImageGenerationRequest->mask;
        if ($firstInput === null || $mask === null) {
            throw new BadRequestException('A mask needs the image it masks. Nothing was generated.');
        }
        if ($mask->contentType !== 'image/png') {
            throw new BadRequestException('The mask must be a PNG with transparency (transparent = the region to change). Nothing was generated.');
        }
        if ($firstInput->width !== $mask->width || $firstInput->height !== $mask->height) {
            throw new BadRequestException(sprintf(
                'The mask (%dx%d) must have the size of the image it masks (%dx%d). Nothing was generated.',
                (int)$mask->width,
                (int)$mask->height,
                (int)$firstInput->width,
                (int)$firstInput->height
            ));
        }
    }

    /**
     * A stable, anonymous id of the operator for the provider's abuse detection: the account id hashed with the
     * platform's secret salt (`Encrypt::hashWithSalt()`, so the id cannot be guessed back from small numbers); null
     * without an operator or without the salt (no identifier is sent then)
     */
    protected function buildSafetyIdentifier(AgentFileSinkContext $agentFileSinkContext): ?string
    {
        if ((int)($agentFileSinkContext->accountId ?? 0) <= 0 || trim((string)(Config::getEnv(Encrypt::ENVIRONMENT_HASH_SALT) ?? '')) === '') {
            return null;
        }
        return Encrypt::hashWithSalt('agent-image-operator:' . (int)$agentFileSinkContext->accountId);
    }

    /** The file of one result: the AI mark in its bytes where possible, a readable name, the description, the tags */
    protected function buildFileToStore(
        AIGeneratedImage $aiGeneratedImage,
        AgentGeneratedImageFiles $agentGeneratedImageFiles,
        string $instructionsOfCaller,
        ?string $fileNameHint,
        ?int $numberInBatch,
        AgentToolCallProvenance $callProvenance,
        AgentImageGenerationSettings $settings
    ): AgentFileToStore {
        $aiImageKind = $agentGeneratedImageFiles->operation === AIImageOperation::GENERATE ? AIImageKind::GENERATED : AIImageKind::EDITED;
        $agentFileToStore = new AgentFileToStore();
        $agentFileToStore->bytes = AIImageIptcTag::buildImageBytesWithTagIfCarryingNeitherC2paNorXmp($aiGeneratedImage->bytes, $aiImageKind);
        $agentFileToStore->contentType = $aiGeneratedImage->contentType;
        $agentFileToStore->folderPath = $settings->folderName;
        $agentFileToStore->fileName = $this->buildFileName($agentGeneratedImageFiles, $instructionsOfCaller, $fileNameHint, $numberInBatch, $aiGeneratedImage->getFileExtension());
        $agentFileToStore->aiImageKind = $aiImageKind;
        $agentFileToStore->tags = [static::TAG_AI_IMAGE, $aiImageKind === AIImageKind::GENERATED ? static::TAG_AI_GENERATED : static::TAG_AI_EDITED];
        $agentFileToStore->description = $this->buildDescription($agentGeneratedImageFiles, $instructionsOfCaller, $aiGeneratedImage, $callProvenance);
        $agentFileToStore->comment = mb_substr(sprintf(
            'AI image (%s) by %s%s',
            strtolower(str_replace('_', ' ', $agentGeneratedImageFiles->operation)),
            $agentGeneratedImageFiles->modelExternalId,
            $agentGeneratedImageFiles->sourceReferences !== [] ? ' from ' . implode(', ', $agentGeneratedImageFiles->sourceReferences) : ''
        ), 0, 500);
        $agentFileToStore->isContentUntrusted = false;
        $agentFileToStore->scanWaitSeconds = $settings->scanWaitSeconds;
        return $agentFileToStore;
    }

    /**
     * `<date> <words>.<ext>`: the hint or the start of the prompt, the operation's word, the number in a batch; only
     * letters, digits, space, dot, dash and underscore
     */
    public function buildFileName(AgentGeneratedImageFiles $agentGeneratedImageFiles, string $instructionsOfCaller, ?string $fileNameHint, ?int $numberInBatch, string $extension): string
    {
        $words = trim((string)$fileNameHint) !== '' ? (string)$fileNameHint : $instructionsOfCaller;
        $words = preg_replace('/[^\p{L}\p{N} ._-]+/u', ' ', $words) ?? '';
        $words = trim(preg_replace('/\s+/u', ' ', $words) ?? '', ' .-_');
        if (mb_strlen($words) > static::FILE_NAME_PROMPT_CHARACTERS) {
            $words = rtrim(mb_substr($words, 0, static::FILE_NAME_PROMPT_CHARACTERS), ' .-_');
            $lastSpace = mb_strrpos($words, ' ');
            $words = $lastSpace !== false && $lastSpace > 16 ? mb_substr($words, 0, $lastSpace) : $words;
        }
        $operationWord = static::FILE_NAME_WORDS_BY_OPERATION[$agentGeneratedImageFiles->operation] ?? '';
        $nameParts = array_filter([
            date('Y-m-d'),
            $words !== '' ? $words : 'image',
            $operationWord !== '' ? $operationWord : null,
            $numberInBatch !== null ? (string)$numberInBatch : null,
        ], static fn(?string $namePart): bool => $namePart !== null && $namePart !== '');
        return implode(' ', $nameParts) . '.' . $extension;
    }

    /** The description of a result: operation, model, size, prompt, sources, conversation */
    protected function buildDescription(AgentGeneratedImageFiles $agentGeneratedImageFiles, string $instructionsOfCaller, AIGeneratedImage $aiGeneratedImage, AgentToolCallProvenance $callProvenance): string
    {
        $lines = [
            sprintf(
                'AI image (%s) · model %s (%s) · %s%s',
                strtolower(str_replace('_', ' ', $agentGeneratedImageFiles->operation)),
                $agentGeneratedImageFiles->modelExternalId,
                $agentGeneratedImageFiles->providerName,
                $aiGeneratedImage->width !== null ? $aiGeneratedImage->width . '×' . $aiGeneratedImage->height : $agentGeneratedImageFiles->size,
                $agentGeneratedImageFiles->isRerender ? ' · redrawn by the model' : ''
            ),
        ];
        if ($instructionsOfCaller !== '') {
            $lines[] = 'Prompt: ' . mb_substr($instructionsOfCaller, 0, static::DESCRIPTION_PROMPT_CHARACTERS);
        }
        if ($agentGeneratedImageFiles->sourceReferences !== []) {
            $lines[] = 'Sources: ' . implode(', ', $agentGeneratedImageFiles->sourceReferences) . ($agentGeneratedImageFiles->maskReference !== null ? ' · mask ' . $agentGeneratedImageFiles->maskReference : '');
        }
        if ($callProvenance->conversationId !== null) {
            $lines[] = 'Conversation ' . $callProvenance->conversationId;
        }
        return implode("\n", $lines);
    }

    protected function getAIImageGenerationService(): AIImageGenerationService
    {
        /** @var AIImageGenerationService $aiImageGenerationService */
        $aiImageGenerationService = DDDService::instance()->getService(AIImageGenerationService::class);
        return $aiImageGenerationService;
    }

    protected function getAgentFileSinksService(): AgentFileSinksService
    {
        /** @var AgentFileSinksService $agentFileSinksService */
        $agentFileSinksService = DDDService::instance()->getService(AgentFileSinksService::class);
        return $agentFileSinksService;
    }

    protected function getAgentFilePicturesService(): AgentFilePicturesService
    {
        /** @var AgentFilePicturesService $agentFilePicturesService */
        $agentFilePicturesService = DDDService::instance()->getService(AgentFilePicturesService::class);
        return $agentFilePicturesService;
    }

    protected function getAgentDriveStoresService(): AgentDriveStoresService
    {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        return $agentDriveStoresService;
    }

    protected function getFileSourcesService(): FileSourcesService
    {
        /** @var FileSourcesService $fileSourcesService */
        $fileSourcesService = DDDService::instance()->getService(FileSourcesService::class);
        return $fileSourcesService;
    }
}
