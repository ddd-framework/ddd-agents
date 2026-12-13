<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Files;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Files\Images\AgentImageCallAhead;
use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageCallsInFlight;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageInput;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Domain\Base\Repo\DB\Doctrine\Scopes\ScopeBoundServiceStateInterface;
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
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use Symfony\Contracts\Service\ResetInterface;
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
 * manifest is kept intact) and the tags `ai-image` and `ai-generated` / `ai-edited`. The description holds only what
 * the picture shows (the subject: a set item's own text, a `subject` argument, else the file name hint, else "AI
 * image"; the drive's search reads it, so style words of a prompt never make every picture match "hand-drawn"); the
 * provenance (operation, model, size, the whole prompt, sources, conversation) is the version comment, which the
 * drive keeps but does not index ({@see buildProvenance()}).
 *
 * A conversation without an agent space (and outside an eval case's workspace) has no drive to keep the result in:
 * every call is refused before anything is paid, never kept elsewhere.
 *
 * The items of a picture set run in ONE worker message: the set run starts each item's provider call before the item's
 * turn ({@see startImageCallAheadOfToolRun()}), all at once, and drives an item's turn once its call settled; the turn's
 * {@see runImageCall()} takes that call ({@see takeImageCallStartedAhead()}) instead of calling the provider. The calls
 * started ahead are state of this process, kept by conversation id until their turn takes them.
 *
 * The folder reference of the results ({@see findFolderReference()}) is read once per folder and kept
 * {@see FOLDER_REFERENCE_MEMO_SECONDS} in the process: the items of a set write into one folder, and its lookup is
 * six drive calls. Forgotten on a database scope switch and per worker job or request (`kernel.reset`).
 */
class AgentImageGenerationService extends Service implements ScopeBoundServiceStateInterface, ResetInterface
{
    /** @var string The type of the pictures of a named folder: their paths are announced before they are painted */
    public const string PICTURE_EXTENSION_IN_NAMED_FOLDER = 'png';

    /** @var string The tag every result carries */
    public const string TAG_AI_IMAGE = 'ai-image';

    /** @var string The tag of a new image */
    public const string TAG_AI_GENERATED = 'ai-generated';

    /** @var string The tag of a changed image (edit, enhancement, background removal) */
    public const string TAG_AI_EDITED = 'ai-edited';

    /** @var int Characters of the prompt in a file name */
    public const int FILE_NAME_PROMPT_CHARACTERS = 48;

    /** @var int Characters of the prompt in the provenance (the version comment) */
    public const int DESCRIPTION_PROMPT_CHARACTERS = 1500;

    /** @var int Characters of the subject in the description */
    public const int SUBJECT_MAX_CHARACTERS = 300;

    /** @var int Characters of the provenance (the version comment the drive keeps, not word-indexed) */
    public const int PROVENANCE_MAX_CHARACTERS = 2000;

    /** @var string The description of a picture whose subject is not known */
    public const string DESCRIPTION_WITHOUT_SUBJECT = 'AI image';

    /** @var string The refusal of a call without an agent space */
    public const string NO_AGENT_SPACE_REFUSAL = 'This conversation has no agent space, so there is no drive to keep images in. Nothing was generated.';

    /** @var string[] The words of each operation in a file name */
    public const array FILE_NAME_WORDS_BY_OPERATION = [
        AIImageOperation::GENERATE => '',
        AIImageOperation::EDIT => 'edited',
        AIImageOperation::ENHANCE => 'enhanced',
        AIImageOperation::REMOVE_BACKGROUND => 'cut out',
    ];

    /** @var string The tool whose calls a set run starts ahead */
    public const string GENERATE_IMAGES_TOOL_NAME = 'generateImages';

    /** @var int The longest exact file name (without the extension) a picture of a named folder gets */
    public const int EXACT_FILE_NAME_MAX_CHARACTERS = 80;

    /** @var int The most segments of a named picture folder */
    public const int FOLDER_MAX_SEGMENTS = 8;

    /** @var int The longest segment of a named picture folder */
    public const int FOLDER_SEGMENT_MAX_CHARACTERS = 120;

    /**
     * @var array<int, AgentImageCallAhead> The provider calls started ahead of their tool run's turn, by the tool run's
     *      conversation id: state of the process (the set run that started them drives their transfers), never
     *      serialized or returned as this array
     */
    protected array $imageCallsStartedAheadByConversationId = [];

    /** @var int Seconds a found folder reference of the results is kept in the process (the items of a set share the folder) */
    public const int FOLDER_REFERENCE_MEMO_SECONDS = 30;

    /** @var array<string, string> Found folder references by `<agentSpaceId>:<workspaceKey>:<folderName>` */
    protected array $folderReferencesByFolderKey = [];

    /** @var array<string, float> When a folder reference was found, by the same key */
    protected array $folderReferenceFoundAtByFolderKey = [];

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
        AgentToolCallProvenance $callProvenance,
        ?string $subject = null
    ): AgentGeneratedImageFiles {
        return $this->runImageCallIntoFolder($aiImageGenerationRequest, $inputArguments, $maskArgument, $fileNameHint, null, $callProvenance, $subject);
    }

    /**
     * {@see runImageCall()} into a folder the caller named: with `$folder` (a folder of the own drive, normalized by
     * {@see normalizeFolderOfPictures()}) each picture lands there named exactly `<file name>.<ext>`
     * ({@see buildExactFileBaseName()}, ` 2`, ` 3` … after the name in a batch; a name taken in the folder gets ` (2)`
     * from the sink); without it in the images folder as `<date> <words>.<ext>`. `$subject` (what the picture shows,
     * without style) becomes the files' description.
     *
     * @param string[] $inputArguments
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function runImageCallIntoFolder(
        AIImageGenerationRequest $aiImageGenerationRequest,
        array $inputArguments,
        ?string $maskArgument,
        ?string $fileNameHint,
        ?string $folder,
        AgentToolCallProvenance $callProvenance,
        ?string $subject = null
    ): AgentGeneratedImageFiles {
        $folder = static::normalizeFolderOfPictures($folder);
        static::applyPictureTypeOfNamedFolder($aiImageGenerationRequest, $folder);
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
            $aiImageGenerationResult = $this->runProviderCallOfRequest($aiImageGenerationRequest, $callProvenance);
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
        $agentGeneratedImageFiles->folderName = $folder ?? $settings->folderName;
        $agentGeneratedImageFiles->subject = $subject !== null && trim($subject) !== '' ? trim($subject) : null;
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
            if ($folder !== null) {
                $this->placeFileInNamedFolder($agentFileToStore, $folder, $fileNameHint ?? $instructionsOfCaller, $imageCount > 1 ? $position + 1 : null, $aiGeneratedImage->getFileExtension());
            }
            $agentGeneratedImageFiles->addStoredFile($this->getAgentFileSinksService()->storeFile($agentFileToStore, $agentFileSinkContext));
        }
        if ($agentGeneratedImageFiles->getWrittenReferences() !== []) {
            $agentGeneratedImageFiles->folderReference = $this->findFolderReference($agentGeneratedImageFiles->folderName, $callProvenance);
        }
        return $agentGeneratedImageFiles;
    }

    /**
     * A named folder's pictures carry the type their announced paths name (a picture set lists them at its start): a
     * request without an output format asks for {@see PICTURE_EXTENSION_IN_NAMED_FOLDER}. Applied alike to the tool
     * run's request and to the call a set run starts ahead of it, so both ask for the same picture.
     */
    public static function applyPictureTypeOfNamedFolder(AIImageGenerationRequest $aiImageGenerationRequest, ?string $normalizedFolder): void
    {
        if ($normalizedFolder !== null && ($aiImageGenerationRequest->outputFormat === null || trim($aiImageGenerationRequest->outputFormat) === '')) {
            $aiImageGenerationRequest->outputFormat = static::PICTURE_EXTENSION_IN_NAMED_FOLDER;
        }
    }

    /**
     * The provider's result of a request: the call a set run started ahead for this tool run when there is one (its
     * refusal or failure is thrown as this call's), else one call of ddd-ai's
     * {@see AIImageGenerationService::runImageCall()}. The call started ahead was built from this tool run's own
     * arguments and is the tool run's ONE provider call: it is taken even when its request differs from the one built
     * here ({@see AgentImageCallAhead::buildRequestFingerprint()}; logged as a warning naming both fingerprints), never
     * dropped for a second call, which would book the picture twice.
     *
     * @throws AIImageGenerationProviderException
     * @throws BadRequestException
     */
    protected function runProviderCallOfRequest(AIImageGenerationRequest $aiImageGenerationRequest, AgentToolCallProvenance $callProvenance): AIImageGenerationResult
    {
        $agentImageCallAhead = $callProvenance->conversationId !== null ? $this->takeImageCallStartedAhead((int)$callProvenance->conversationId) : null;
        if ($agentImageCallAhead !== null) {
            $requestFingerprintOfToolRun = AgentImageCallAhead::buildRequestFingerprint($aiImageGenerationRequest);
            if ($agentImageCallAhead->requestFingerprint !== $requestFingerprintOfToolRun) {
                DDDService::instance()->getLogger()->warning('[AgentImageGeneration] the call started ahead asked for another picture than the tool run builds: it is taken, the picture is paid once', [
                    'conversationId' => $callProvenance->conversationId,
                    'fingerprintStartedAhead' => $agentImageCallAhead->requestFingerprint,
                    'fingerprintOfToolRun' => $requestFingerprintOfToolRun,
                ]);
            }
            return $this->completeImageCallStartedAhead($agentImageCallAhead);
        }
        return $this->getAIImageGenerationService()->runImageCall(
            $aiImageGenerationRequest,
            AuthService::instance()->getAccount(),
            $callProvenance->conversation ?? null
        );
    }

    /** Whether a set run can start a tool run's call ahead: a `generateImages` call without input pictures */
    public function canStartToolRunAhead(string $toolName, array $toolArguments): bool
    {
        if ($toolName !== static::GENERATE_IMAGES_TOOL_NAME) {
            return false;
        }
        $references = $toolArguments['references'] ?? [];
        foreach (is_array($references) ? $references : [] as $reference) {
            if (is_string($reference) && trim($reference) !== '') {
                return false;
            }
        }
        return true;
    }

    /**
     * Starts the provider call of ONE `generateImages` tool run before its turn, so a set run sends the calls of all its
     * items at once: the request as the tool builds it ({@see buildRequestOfGenerateImagesArguments()}), the sink
     * context and safety identifier of the tool run's conversation, ddd-ai's checks and gates
     * ({@see AIImageGenerationService::startImageCall()}: billed to the signed-in account, for the conversation). A
     * refused start (no drive, a gate, a model that cannot) is kept and thrown by the turn as the call's own refusal.
     * Null when the tool run cannot be started ahead ({@see canStartToolRunAhead()}); its turn then calls the provider.
     */
    public function startImageCallAheadOfToolRun(AIConversation $toolRunConversation, string $toolName, array $toolArguments): ?AgentImageCallAhead
    {
        if (!isset($toolRunConversation->id) || !$this->canStartToolRunAhead($toolName, $toolArguments)) {
            return null;
        }
        $agentImageCallAhead = new AgentImageCallAhead((int)$toolRunConversation->id);
        try {
            $aiImageGenerationRequest = $this->buildRequestOfGenerateImagesArguments($toolArguments);
            // the picture type the tool run's `generateImages` asks for in a named folder (a set's pictures land there)
            static::applyPictureTypeOfNamedFolder($aiImageGenerationRequest, static::normalizeFolderOfPictures(static::findTextArgument($toolArguments, 'folder')));
            // the quality the tool run's `generateImages` will ask for: without a named one the goals pick it (as the
            // tool does), else the started call would differ from the tool run's and be paid twice
            $aiImageGenerationRequest->quality ??= $this->findPictureQualityOfGoals($toolRunConversation);
            $callProvenance = new AgentToolCallProvenance(
                null,
                null,
                (int)$toolRunConversation->id,
                $toolRunConversation->agentSpace ?? null,
                $toolRunConversation->rootConversationId ?? null,
                null,
                $toolRunConversation->scheduleId ?? null,
                $toolName,
                $toolRunConversation
            );
            $callProvenance->workspaceKey = isset($toolRunConversation->runSettings) ? $toolRunConversation->runSettings->workspaceKey : null;
            $aiImageGenerationRequest->safetyIdentifier ??= $this->buildSafetyIdentifier($this->buildSinkContext($callProvenance));
            $agentImageCallAhead->requestFingerprint = AgentImageCallAhead::buildRequestFingerprint($aiImageGenerationRequest);
            $agentImageCallAhead->aiImageCallInFlight = $this->getAIImageGenerationService()->startImageCall(
                $aiImageGenerationRequest,
                AuthService::instance()->getAccount(),
                $toolRunConversation
            );
        } catch (AgentRunClaimLostException $runClaimLost) {
            throw $runClaimLost;
        } catch (Throwable $startRefusal) {
            $agentImageCallAhead->startRefusal = $startRefusal;
        }
        $this->imageCallsStartedAheadByConversationId[(int)$toolRunConversation->id] = $agentImageCallAhead;
        return $agentImageCallAhead;
    }

    /**
     * The picture quality the optimisation goals of a conversation pick for a call that names none, as `generateImages`
     * picks it (`AI.optimisationGoals.pictureQuality`); null without goals or when the read fails
     */
    protected function findPictureQualityOfGoals(AIConversation $conversation): ?string
    {
        try {
            /** @var AgentOptimisationGoalsService $agentOptimisationGoalsService */
            $agentOptimisationGoalsService = DDDService::instance()->getService(AgentOptimisationGoalsService::class);
            $pictureQuality = $agentOptimisationGoalsService->findPictureQualityOfConversation($conversation);
        } catch (Throwable) {
            return null;
        }
        return $pictureQuality !== null && trim($pictureQuality) !== '' ? strtolower(trim($pictureQuality)) : null;
    }

    /**
     * The request of a `generateImages` call from its arguments, as the tool builds it (`prompt`, `count`, `size`,
     * `quality`, `transparentBackground`, `outputFormat`, `model`)
     *
     * @throws BadRequestException a count below 1
     */
    public function buildRequestOfGenerateImagesArguments(array $toolArguments): AIImageGenerationRequest
    {
        $count = isset($toolArguments['count']) && is_numeric($toolArguments['count']) ? (int)$toolArguments['count'] : null;
        if ($count !== null && $count < 1) {
            throw new BadRequestException('`count` is at least 1. Nothing was generated.');
        }
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->operation = AIImageOperation::GENERATE;
        $aiImageGenerationRequest->prompt = (string)($toolArguments['prompt'] ?? '');
        $aiImageGenerationRequest->numberOfImages = $count ?? 1;
        $aiImageGenerationRequest->size = static::findTextArgument($toolArguments, 'size');
        $quality = static::findTextArgument($toolArguments, 'quality');
        $aiImageGenerationRequest->quality = $quality !== null ? strtolower($quality) : null;
        $aiImageGenerationRequest->transparentBackground = filter_var($toolArguments['transparentBackground'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $outputFormat = static::findTextArgument($toolArguments, 'outputFormat');
        $aiImageGenerationRequest->outputFormat = $outputFormat !== null ? strtolower($outputFormat) : null;
        $aiImageGenerationRequest->modelName = static::findTextArgument($toolArguments, 'model');
        return $aiImageGenerationRequest;
    }

    /** A text argument trimmed; null when missing or blank */
    protected static function findTextArgument(array $toolArguments, string $argumentName): ?string
    {
        $argumentValue = $toolArguments[$argumentName] ?? null;
        return is_scalar($argumentValue) && trim((string)$argumentValue) !== '' ? trim((string)$argumentValue) : null;
    }

    /** The call started ahead for a tool run's conversation, left where it is; null when none */
    public function findImageCallStartedAhead(int $conversationId): ?AgentImageCallAhead
    {
        return $this->imageCallsStartedAheadByConversationId[$conversationId] ?? null;
    }

    /** The call started ahead for a tool run's conversation, handed over once (the turn takes it); null when none */
    public function takeImageCallStartedAhead(int $conversationId): ?AgentImageCallAhead
    {
        $agentImageCallAhead = $this->imageCallsStartedAheadByConversationId[$conversationId] ?? null;
        unset($this->imageCallsStartedAheadByConversationId[$conversationId]);
        return $agentImageCallAhead;
    }

    /**
     * Forgets the call started ahead for a tool run whose turn did not take it (the run was stopped, its claim lost): a
     * call the provider ran is completed first, so its cost is booked although its pictures are dropped
     */
    public function forgetImageCallStartedAhead(int $conversationId): void
    {
        $agentImageCallAhead = $this->takeImageCallStartedAhead($conversationId);
        if ($agentImageCallAhead !== null) {
            $this->completeImageCallStartedAheadForItsCost($agentImageCallAhead);
        }
    }

    /**
     * Lets the calls started ahead progress until at least one more settled, none is left to wait for, or
     * `$maxWaitSeconds` passed (ddd-ai's {@see AIImageGenerationService::waitForSettledImageCalls()})
     */
    public function waitForImageCallsStartedAhead(float $maxWaitSeconds): void
    {
        $unsettledCalls = new AIImageCallsInFlight();
        foreach ($this->imageCallsStartedAheadByConversationId as $agentImageCallAhead) {
            if ($agentImageCallAhead->aiImageCallInFlight !== null && !$agentImageCallAhead->aiImageCallInFlight->isSettled()) {
                $unsettledCalls->add($agentImageCallAhead->aiImageCallInFlight);
            }
        }
        if ($unsettledCalls->count() > 0) {
            $this->getAIImageGenerationService()->waitForSettledImageCalls($unsettledCalls, $maxWaitSeconds);
        }
    }

    /**
     * The result of a call started ahead (waits until it settled, books its cost once); its refused start or the
     * provider's failure is thrown
     *
     * @throws AIImageGenerationProviderException
     */
    protected function completeImageCallStartedAhead(AgentImageCallAhead $agentImageCallAhead): AIImageGenerationResult
    {
        if ($agentImageCallAhead->startRefusal !== null) {
            throw $agentImageCallAhead->startRefusal;
        }
        if ($agentImageCallAhead->aiImageCallInFlight === null) {
            throw new BadRequestException('The picture call was not started. Nothing was generated.');
        }
        return $this->getAIImageGenerationService()->completeImageCall($agentImageCallAhead->aiImageCallInFlight);
    }

    /** Completes a call started ahead whose pictures are not used, for its cost (a failed call books nothing) */
    protected function completeImageCallStartedAheadForItsCost(AgentImageCallAhead $agentImageCallAhead): void
    {
        if ($agentImageCallAhead->aiImageCallInFlight === null) {
            return;
        }
        try {
            $this->getAIImageGenerationService()->completeImageCall($agentImageCallAhead->aiImageCallInFlight);
        } catch (Throwable) {
            // a failed call made and charged nothing
        }
    }

    /**
     * The reference (`drive/<id>`) of the folder the results went to, read from the conversation's own drive, so a
     * question "where are the pictures" is answered with `showFiles` on it without a search. Null when the folder is
     * not found there or the read fails (logged); the result then names the folder by its path only. A found reference
     * is kept {@see FOLDER_REFERENCE_MEMO_SECONDS} for the agent space, workspace and folder (the next items of a set).
     */
    public function findFolderReference(string $folderName, AgentToolCallProvenance $callProvenance): ?string
    {
        if (trim($folderName) === '') {
            return null;
        }
        $folderKey = static::buildFolderReferenceKey($folderName, $callProvenance);
        $memoizedFolderReference = $this->folderReferencesByFolderKey[$folderKey] ?? null;
        if ($memoizedFolderReference !== null && microtime(true) - ($this->folderReferenceFoundAtByFolderKey[$folderKey] ?? 0.0) < static::FOLDER_REFERENCE_MEMO_SECONDS) {
            return $memoizedFolderReference;
        }
        $folderReference = $this->readFolderReference($folderName, $callProvenance);
        if ($folderReference !== null) {
            $this->folderReferencesByFolderKey[$folderKey] = $folderReference;
            $this->folderReferenceFoundAtByFolderKey[$folderKey] = microtime(true);
        }
        return $folderReference;
    }

    /** The memo key of a folder reference: `<agentSpaceId>:<workspaceKey>:<folderName>` */
    public static function buildFolderReferenceKey(string $folderName, AgentToolCallProvenance $callProvenance): string
    {
        return (int)($callProvenance->agentSpaceId ?? $callProvenance->agentSpace?->id ?? 0) . ':' . trim((string)($callProvenance->workspaceKey ?? '')) . ':' . trim($folderName, " /");
    }

    /** Forgets the kept folder references (the calls started ahead stay: their set run drives them) */
    public function forgetFolderReferences(): void
    {
        $this->folderReferencesByFolderKey = [];
        $this->folderReferenceFoundAtByFolderKey = [];
    }

    public function resetStateForScopeChange(): void
    {
        $this->forgetFolderReferences();
    }

    public function reset(): void
    {
        $this->forgetFolderReferences();
    }

    /** {@see findFolderReference()} without the memo: the folder read from the conversation's own drive */
    protected function readFolderReference(string $folderName, AgentToolCallProvenance $callProvenance): ?string
    {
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
        $agentFileToStore->description = static::buildDescription($agentGeneratedImageFiles->subject, $fileNameHint);
        $agentFileToStore->comment = $this->buildProvenance($agentGeneratedImageFiles, $instructionsOfCaller, $aiGeneratedImage, $callProvenance);
        $agentFileToStore->isContentUntrusted = false;
        $agentFileToStore->scanWaitSeconds = $settings->scanWaitSeconds;
        return $agentFileToStore;
    }

    /** A picture of a named folder: there, named exactly `<file name>[ <n>].<ext>` (no date, no operation word) */
    protected function placeFileInNamedFolder(AgentFileToStore $agentFileToStore, string $folder, string $fileName, ?int $numberInBatch, string $extension): void
    {
        $agentFileToStore->folderPath = $folder;
        $agentFileToStore->fileName = static::buildExactFileBaseName($fileName) . ($numberInBatch !== null ? ' ' . $numberInBatch : '') . '.' . $extension;
    }

    /**
     * The exact file name (without extension) of a picture in a named folder: the label as written, without the
     * characters a name may not hold ({@see UnsafeNameCharacters}, slash, backslash, `:*?"<>|`), blanks collapsed, at most
     * {@see EXACT_FILE_NAME_MAX_CHARACTERS}; `image` when nothing is left. The same label always gives the same name.
     */
    public static function buildExactFileBaseName(string $fileName): string
    {
        $baseName = preg_replace(UnsafeNameCharacters::ESCAPED_NAME_CHARACTERS_PATTERN, '', $fileName) ?? '';
        $baseName = preg_replace('#[/\\\\:*?"<>|]+#u', ' ', $baseName) ?? '';
        $baseName = trim(preg_replace('/\s+/u', ' ', $baseName) ?? '', ' .');
        if (mb_strlen($baseName) > static::EXACT_FILE_NAME_MAX_CHARACTERS) {
            $baseName = rtrim(mb_substr($baseName, 0, static::EXACT_FILE_NAME_MAX_CHARACTERS), ' .');
        }
        return $baseName !== '' ? $baseName : 'image';
    }

    /**
     * A folder of the own drive for pictures, as the model wrote it (`work/report/img/`): plain segments without the
     * leading and trailing slash; null for none. Refused: `.` / `..` segments, a connected drive (`external/…`), a
     * character a name may not hold, more than {@see FOLDER_MAX_SEGMENTS} segments or a segment over
     * {@see FOLDER_SEGMENT_MAX_CHARACTERS}.
     *
     * @throws BadRequestException
     */
    public static function normalizeFolderOfPictures(?string $folder): ?string
    {
        $folder = trim((string)$folder);
        if ($folder === '') {
            return null;
        }
        $segments = [];
        foreach (explode('/', str_replace('\\', '/', $folder)) as $writtenSegment) {
            if (trim($writtenSegment) !== '') {
                $segments[] = $writtenSegment;
            }
        }
        if ($segments === []) {
            return null;
        }
        if (strtolower(trim($segments[0])) === 'external') {
            throw new BadRequestException(sprintf('`folder` "%s" is in a connected drive: pictures land in your own drive only (e.g. work/<task>/img). Nothing was generated.', $folder));
        }
        if (count($segments) > static::FOLDER_MAX_SEGMENTS) {
            throw new BadRequestException(sprintf('`folder` "%s" has more than %d levels. Nothing was generated.', $folder, static::FOLDER_MAX_SEGMENTS));
        }
        foreach ($segments as $position => $segment) {
            $segment = trim($segment);
            $unsafeReason = UnsafeNameCharacters::findUnsafeNameCharactersReason($segment);
            if ($segment === '.' || $segment === '..' || $unsafeReason !== null || mb_strlen($segment) > static::FOLDER_SEGMENT_MAX_CHARACTERS) {
                throw new BadRequestException(sprintf(
                    '`folder` "%s" is no folder of your own drive (%s): plain names joined by "/", e.g. work/<task>/img. Nothing was generated.',
                    UnsafeNameCharacters::escapeUnsafeNameCharacters($folder),
                    $unsafeReason ?? ($segment === '.' || $segment === '..' ? 'no "." or ".." levels' : 'a level is too long')
                ));
            }
            $segments[$position] = $segment;
        }
        return implode('/', $segments);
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

    /**
     * The description of a result: only what it shows (the subject, else the file name hint, else
     * {@see DESCRIPTION_WITHOUT_SUBJECT}), blanks collapsed, at most {@see SUBJECT_MAX_CHARACTERS}. The drive's search
     * reads it: the prompt's style words stay out ({@see buildProvenance()}).
     */
    public static function buildDescription(?string $subject, ?string $fileNameHint): string
    {
        foreach ([$subject, $fileNameHint] as $subjectText) {
            $subjectText = trim((string)preg_replace('/\s+/u', ' ', (string)$subjectText));
            if ($subjectText !== '') {
                return mb_substr($subjectText, 0, static::SUBJECT_MAX_CHARACTERS);
            }
        }
        return static::DESCRIPTION_WITHOUT_SUBJECT;
    }

    /**
     * The provenance of a result, kept as its version comment (the drive keeps it with the version and shows it in the
     * history, its search does not read it): operation, model, size, the whole prompt, sources, conversation; at most
     * {@see PROVENANCE_MAX_CHARACTERS}
     */
    public function buildProvenance(AgentGeneratedImageFiles $agentGeneratedImageFiles, string $instructionsOfCaller, AIGeneratedImage $aiGeneratedImage, AgentToolCallProvenance $callProvenance): string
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
        return mb_substr(implode("\n", $lines), 0, static::PROVENANCE_MAX_CHARACTERS);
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
