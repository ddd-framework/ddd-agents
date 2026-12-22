<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Services;

use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall;
use DDD\Domain\AI\Services\Conversations\WriteToolCalls\AgentWriteToolCallsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultRecording;

use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperations;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\MCPPackages\MCPEmptyStringIsValue;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolJsonTextArguments;
use DDD\Domain\AI\Entities\MCPPackages\MCPRequiresAdminWithAccessToAllResources;
use DDD\Domain\AI\Entities\MCPPackages\MCPSchema;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResultIdentifiers;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceToolArgument;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallImageStoreService;
use DDD\Domain\AI\Entities\MCPPackages\MCPServerProvidedInput;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolOverlays;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseImageProvider;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEntitlement;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresMandate;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolContentTrust;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolFetchesModelChosenUrl;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolAllowedInManagedRun;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolWritesAgentMemoryOnly;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsBaseMCPPackage;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\StepTexts\OwnerConsentStepTexts;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\MCPPackages\MCPContainsFilterProperties;
use DDD\Domain\AI\Entities\MCPPackages\MCPExposedFilterProperties;
use DDD\Domain\AI\Entities\MCPPackages\MCPExposedSortProperties;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolCallRefusedTemporarilyException;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Libs\Execution\AgentToolExecutionAlarm;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\Base\Entities\QueryOptions\FiltersOptions;
use DDD\Domain\Base\Entities\QueryOptions\OrderByOptions;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateFirstUseBinding;
use DDD\Infrastructure\Exceptions\Exception as FrameworkException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ServiceUnavailableException;
use Psr\Log\LogLevel;
use DDD\Domain\AI\Entities\Mandates\AgentMandateGrantArguments;
use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGateOutcome;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageEnvelopeContext;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseDictatedWidgetTypeProvider;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseOutcomeProvider;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResultDeclaresContentTrust;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolImageBudget;
use DDD\Domain\AI\Entities\MCPPackages\ToolCallImageReference;
use DDD\Domain\AI\Entities\MCPPackages\ToolCallImageStore;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImageRejection;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\Common\Services\CacheScopeInvalidationsService;
use DDD\Domain\AI\Services\Conversations\Entitlements\AIConversationEntitlementsService;
use DDD\Domain\AI\Services\Conversations\Eligibility\AgentAutomationEligibilityService;
use DDD\Domain\AI\Entities\Conversations\Eligibility\AgentEligibilityLogContext;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolResultFactsService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Mcp\Dtos\JsonRpcError;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Domain\AI\Services\Conversations\Agent\AgentTurnUntrustedReadsService;
use DDD\DDDBundle;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Infrastructure\Services\Service;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Infrastructure\Traits\Serializer\Serializer;
use DDD\Infrastructure\Traits\Serializer\SerializerRegistry;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use Exception;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use DDD\Domain\Base\Entities\Translatable\Translatable;
use DDD\Infrastructure\Libs\Datafilter;
use DDD\Infrastructure\Libs\Encrypt;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use DDD\Symfony\Extended\EncryptedCookie;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewBindableResult;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewBindableResultRecord;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\EntityReferences\ListsEntityReferenceRows;
use Throwable;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolCallServiceThrowErrorsSnapshot;

/**
 * Shared MCP tool execution core — extracted out of {@see \DDD\Presentation\Mcp\MCPController}.
 *
 * One execution path, two callers:
 *  - {@see \DDD\Presentation\Mcp\MCPController} (HTTP adapter): JSON-RPC tools/call → here, with the bundle's packages.
 *  - the in-process agent loop ({@see \DDD\Domain\AI\Entities\Skills\AISkill} → packages): same call,
 *    with the loaded skills' packages, under the request's already-resolved auth context.
 *
 * The candidate package list is a parameter, so the listed/callable surface is whatever the caller
 * passes (bundle for HTTP, loaded skills for the agent) — the execution logic cannot diverge.
 */
class MCPToolExecutorService extends Service
{
    /** @var string The admin audit's answer of a background call whose body never ran (`%s` = the tool) */
    public const string BACKGROUND_CALL_NEVER_RAN_TEXT = "Tool '%s' was NOT executed: its background job ended before a worker ran it. Nothing was changed.";

    /** The name an empty entry of a raw `orderBy` argument carries in the refusal of a property outside the allow-list */
    public const string EMPTY_ORDER_BY_ENTRY_LABEL = '(empty entry)';

    /**
     * The tool→loop fields a markdown-rendered result keeps in its control-only `structuredContent`
     * (every key {@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentDelegationRequestFromToolResult} reads).
     */
    public const array LOOP_CONTROL_FIELD_NAMES = [
        'backgroundOperations',
        'delegationTasks',
        'delegationTaskLabels',
        'delegationSkillNames',
        'delegationMaxStepsPerTurn',
        'delegationModelName',
        'delegationNextStepWhenAllSubAgentsEnded',
        'delegationAwaitedConversationIds',
        'delegationNotifiesParentWithoutResuming',
        'turnMinimumSteps',
        'outcome',
    ];

    /**
     * @var int Per-tool-call DEFAULT cap on images split from one result — excess degrades to a text
     * note. A tool whose honest output is more (several composed sheets) raises it with #[MCPToolImageBudget], up
     * to {@see MAX_IMAGES_PER_TOOL_CALL_CEILING}.
     */
    public const int DEFAULT_MAX_IMAGES_PER_TOOL_CALL = 4;

    /** @var int The hard ceiling no #[MCPToolImageBudget] can exceed — the flood guard stays a guard. */
    public const int MAX_IMAGES_PER_TOOL_CALL_CEILING = 12;

    /** @var int Aggregate DECODED-byte budget of all images in one result (the per-image ceiling is on ToolResultImage) — excess degrades to a text note. */
    public const int MAX_IMAGE_BYTES_PER_TOOL_CALL = 6_291_456; // 6 MB

    /** @var int The most validation violations a failed call's text lists ({@see buildValidationViolationsText()}) */
    public const int MAX_VALIDATION_VIOLATIONS_IN_FAILURE_TEXT = 10;

    /** @var int The longest message of one listed violation, in characters */
    public const int MAX_VALIDATION_VIOLATION_MESSAGE_CHARS = 200;

    /** @var int Characters of a busy service's own message in the failure text of a transient refusal */
    public const int MAX_TRANSIENT_REFUSAL_MESSAGE_CHARS = 400;

    /** @var int The previous exceptions searched for a transient refusal below the thrown one */
    public const int MAX_TRANSIENT_REFUSAL_CHAIN_DEPTH = 8;

    /** @var int The longest wait a transient refusal's text names, in seconds (a longer `Retry-After` is cut to it) */
    public const int MAX_TRANSIENT_REFUSAL_RETRY_AFTER_SECONDS = 300;

    /**
     * @deprecated read the tool's own budget via {@see imageBudgetForTool()}; kept as the default's alias for callers
     *             that compose their attachments against the cap.
     */
    public const int MAX_IMAGES_PER_TOOL_CALL = self::DEFAULT_MAX_IMAGES_PER_TOOL_CALL;

    /**
     * Execute a tool and return the layer-neutral {@see ToolResult} the agent loop feeds back. Wraps
     * {@see callTool()} and maps the Presentation MCPToolResponse → ToolResult, so no Presentation type
     * leaks into the result the domain consumes.
     *
     * @param array<string, mixed>|null $arguments
     * @param array<int, class-string> $packageClasses
     * @throws JsonRpcError when the tool is not found in any candidate package
     */
    /**
     * The recorded-run comparison's tool results: while set, every tool call of this process is recorded or answered
     * from the recording ({@see ToolResultRecording}). Null in every normal run.
     */
    public static ?ToolResultRecording $toolResultRecording = null;

    public function execute(string $toolName, ?array $arguments, array $packageClasses, ?array $logContext = null, ?MCPServerProvidedInput $serverProvidedInput = null): ToolResult
    {
        if (self::$toolResultRecording !== null) {
            /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
            $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
            if (self::$toolResultRecording->mode === ToolResultRecording::MODE_PLAY) {
                $playedToolResult = self::$toolResultRecording->playResult($toolName, $arguments);
                // the tool did not run, so nothing was booked: the costs the recorded call booked go on the open recording
                if ($playedToolResult->recordedBookedCosts !== null) {
                    $aIUsageEnvelopesService->recordBookedCostsOf($playedToolResult->recordedBookedCosts);
                }
                return $playedToolResult;
            }
            // the Argus calls the tool makes are its own business: a replay plays the tool's result, never those calls
            $transportRecording = ArgusApiOperations::$transportRecording;
            if ($transportRecording !== null) {
                $transportRecording->insideToolExecution = true;
            }
            // the AI costs THIS tool books, kept with its result and then handed whole to the enclosing recording — the
            // same hand-over the replay makes, so the recorded and the replayed tool call carry identical costs
            $toolBookedCosts = $aIUsageEnvelopesService->startRecordingBookedCosts();
            try {
                $recordedToolResult = $this->executeTool($toolName, $arguments, $packageClasses, $logContext, $serverProvidedInput);
            } finally {
                $aIUsageEnvelopesService->stopRecordingBookedCosts($toolBookedCosts);
                $aIUsageEnvelopesService->recordBookedCostsOf($toolBookedCosts);
                if ($transportRecording !== null) {
                    $transportRecording->insideToolExecution = false;
                }
            }
            self::$toolResultRecording->recordResult($toolName, $arguments, $recordedToolResult, $toolBookedCosts);
            return $recordedToolResult;
        }
        return $this->executeTool($toolName, $arguments, $packageClasses, $logContext, $serverProvidedInput);
    }

    /** The tool call itself — {@see execute()} without the recorded-run comparison's recording. */
    protected function executeTool(string $toolName, ?array $arguments, array $packageClasses, ?array $logContext = null, ?MCPServerProvidedInput $serverProvidedInput = null): ToolResult
    {
        // Every agent tool call decides cache-scope bypasses from CURRENT invalidation rows: the service's
        // per-process snapshot statics are never refreshed on their own, so in the long-running worker a
        // snapshot taken before an earlier write HID that write's invalidation and the next read served the
        // stale cache (a field was written, the summary built from it still showed the old value).
        // on the RESOLVED instance (late static binding): an application's same-path service resets its own statics too
        /** @var CacheScopeInvalidationsService $cacheScopeInvalidationsService */
        $cacheScopeInvalidationsService = DDDService::instance()->getService(CacheScopeInvalidationsService::class);
        $cacheScopeInvalidationsService::resetSnapshotStatics();
        $response = $this->callTool($toolName, $arguments, $packageClasses, null, false, $serverProvidedInput);
        return $this->buildToolResultOfResponse($toolName, $response, $arguments, $packageClasses, $logContext);
    }

    /**
     * The layer-neutral result of a tool's MCP response, for every agent path (inline, and the gates and body of a
     * background job): the image parts split from the text, the bindable record, the refusal kind, the trust verdict,
     * the platform note and the dictated widget; an error result is logged.
     *
     * @param array<array-key, mixed>|null $arguments
     * @param array<int, class-string> $packageClasses
     * @param array<string, mixed>|null $logContext
     */
    protected function buildToolResultOfResponse(string $toolName, MCPToolResponse $response, ?array $arguments, array $packageClasses, ?array $logContext): ToolResult
    {
        // Split the MCP content parts: image parts leave the text into $toolResult->images, everything else
        // (text/resource) stays in the json-encoded content. Without this the tool's base64 is json_encoded
        // into the tool TEXT — tens of thousands of tokens billed, no image decoded (the armed
        // trap). Validation runs per image; a rejected image degrades to a text note, never a failed call.
        $toolResultImages = [];
        $nonImageContentParts = [];
        $imageBudget = $this->imageBudgetForTool($toolName, $packageClasses);
        $imageBytesUsed = 0;
        foreach ($response->content as $contentPart) {
            if (!is_array($contentPart) || ($contentPart['type'] ?? null) !== 'image') {
                $nonImageContentParts[] = $contentPart;
                continue;
            }
            if (count($toolResultImages) >= $imageBudget) {
                $nonImageContentParts[] = ['type' => 'text', 'text' => "[an image was dropped: more than $imageBudget images in one tool result]"];
                continue;
            }
            $toolResultImage = ToolResultImage::decodeMcpImageContentPart($contentPart);
            if ($toolResultImage instanceof ToolResultImageRejection) {
                $nonImageContentParts[] = ['type' => 'text', 'text' => "[an image was dropped: {$toolResultImage->reason}]"];
                continue;
            }
            // Aggregate budget: many valid images can still be too many bytes for one result (a result-count limit alone
            // is not a bound).
            if ($imageBytesUsed + $toolResultImage->byteSize > self::MAX_IMAGE_BYTES_PER_TOOL_CALL) {
                $nonImageContentParts[] = ['type' => 'text', 'text' => '[an image was dropped: the images of this result exceed ' . intdiv(self::MAX_IMAGE_BYTES_PER_TOOL_CALL, 1_048_576) . ' MB together]'];
                continue;
            }
            $imageBytesUsed += $toolResultImage->byteSize;
            $toolResultImages[] = $toolResultImage;
        }
        $responseWithoutImages = new MCPToolResponse($nonImageContentParts, $response->structuredContent, $response->isError);
        $responseWithoutImages->preservedFacts = $response->preservedFacts;
        $toolResult = new ToolResult(
            json_encode($responseWithoutImages->jsonSerialize(), JSON_THROW_ON_ERROR),
            $response->isError,
        );
        // the `ComposedView` record of a bindable result rides BESIDE the result, never inside it
        $toolResult->bindableResult = $response->isError ? null : $response->getBindableResultRecord()?->toStoredArray();
        $toolResult->images = $toolResultImages;
        $toolResult->refusalKind = $response->refusalKind;
        $toolResult->refusalIsFinal = $response->isFinalRefusal();
        $toolResult->refusalIsTemporary = $response->isTemporaryRefusal();
        $toolResult->refusalRetryAfterSeconds = $response->getRefusalRetryAfterSeconds();
        // the result's own per-call declaration wins over the tool's static rule (MCPToolResultDeclaresContentTrust)
        $declaredTrustedContent = $response->getDeclaredTrustedContent();
        $toolResult->returnedUntrustedContent = $response->isError
            ? null
            : ($declaredTrustedContent !== null ? !$declaredTrustedContent : MCPToolContentTrust::isUntrustedToolInPackages($toolName, $packageClasses));
        // a result that holds third-party passages in marks carries the reading rule of the marks in its platform note;
        // so does the owner-confirmation refusal of a tool that returns untrusted content: its step line quotes what the
        // tool read (a foreign event's title, place and description)
        $toolResult->platformNoteForModel = ToolResultUntrustedSegments::buildPlatformNoteWithReadingRule(
            $response->getPlatformNoteForModel(),
            $this->joinTextContentParts($nonImageContentParts),
            $toolResult->returnedUntrustedContent === true || $this->isOwnerConfirmationRefusalOfUntrustedTool($toolName, $response, $packageClasses)
        );
        $toolResult->dictatedWidgetType = $response->isError ? null : $response->getDictatedWidgetType();
        $toolResult->galleryFileReferences = $response->isError ? [] : $response->getGalleryFileReferences();
        $toolResult->galleryTitle = $response->isError ? null : $response->getGalleryTitle();
        // what the call did as facts for a reader rides beside the result (also on a failed call: its issues)
        $toolResult->outcome = $response->getToolCallOutcome();
        if ($toolResult->isError) {
            $this->logToolFailure($toolName, $arguments ?? [], $toolResult->content, null, $logContext);
        }
        return $toolResult;
    }

    /**
     * Whether `$response` is the owner-confirmation refusal of a tool that returns untrusted content: its step line
     * quotes what the tool read from outside, so the refusal carries the reading rule in its platform note.
     *
     * @param array<int, class-string> $packageClasses
     */
    protected function isOwnerConfirmationRefusalOfUntrustedTool(string $toolName, MCPToolResponse $response, array $packageClasses): bool
    {
        return $response->isError
            && $response->refusalKind === MCPToolResponse::REFUSAL_OWNER_CONFIRMATION_REQUIRED
            && MCPToolContentTrust::isUntrustedToolInPackages($toolName, $packageClasses);
    }

    /**
     * The text parts of an MCP content list, joined by a blank line (the other parts are left out).
     *
     * @param array<int, mixed> $contentParts
     */
    protected function joinTextContentParts(array $contentParts): string
    {
        $texts = [];
        foreach ($contentParts as $contentPart) {
            if (is_array($contentPart) && ($contentPart['type'] ?? null) === 'text' && is_string($contentPart['text'] ?? null)) {
                $texts[] = $contentPart['text'];
            }
        }
        return implode("\n\n", $texts);
    }

    /**
     * The image cap for $toolName: its own #[MCPToolImageBudget] (method before package class, bounded by
     * {@see MAX_IMAGES_PER_TOOL_CALL_CEILING}) when one of the candidate packages declares it, else
     * {@see DEFAULT_MAX_IMAGES_PER_TOOL_CALL}. Reflection only — the tool is resolved to its package exactly like the
     * dispatch does; an unknown tool gets the default.
     *
     * @param array<int, class-string> $packageClasses
     */
    public function imageBudgetForTool(string $toolName, array $packageClasses): int
    {
        foreach ($packageClasses as $packageClass) {
            try {
                $packageReflection = new ReflectionClass($packageClass);
                if (!$packageReflection->hasMethod($toolName)) {
                    continue;
                }
                $method = $packageReflection->getMethod($toolName);
                if ($method->getAttributes(MCPTool::class) === []) {
                    continue;
                }
                $budgetAttributes = $method->getAttributes(MCPToolImageBudget::class) ?: $packageReflection->getAttributes(MCPToolImageBudget::class);
                if ($budgetAttributes === []) {
                    return self::DEFAULT_MAX_IMAGES_PER_TOOL_CALL;
                }
                /** @var MCPToolImageBudget $budgetAttribute */
                $budgetAttribute = $budgetAttributes[0]->newInstance();
                return max(1, min(self::MAX_IMAGES_PER_TOOL_CALL_CEILING, $budgetAttribute->images));
            } catch (\ReflectionException) {
                continue;
            }
        }
        return self::DEFAULT_MAX_IMAGES_PER_TOOL_CALL;
    }

    /**
     * Re-resolve the bytes of a persisted tool-call image through the loaded package that declares its store
     * ({@see ToolCallImageStore}) — the loop calls this per model call for every image-bearing result inside the wire
     * window whose bytes this process does not hold (a worker chunk yielded, a turn boundary, a resumed worker). Null
     * for an inline image (never re-resolvable), an unknown store, or a picture that no longer exists; a store
     * failure is swallowed — a picture must never break a model call.
     *
     * @param array<int, class-string> $packageClasses
     */
    public function resolveToolCallImage(ToolCallImageReference $toolCallImageReference, array $packageClasses): ?ToolResultImage
    {
        if (!$toolCallImageReference->isReResolvable()) {
            return null;
        }
        if ($toolCallImageReference->sourceStore === ToolCallImageReference::SOURCE_STORE_SPOOL) {
            // the package's own store of pictures without a store (AgentToolCallImageStoreService: L1, L2, L3)
            try {
                /** @var AgentToolCallImageStoreService $agentToolCallImageStoreService */
                $agentToolCallImageStoreService = DDDService::instance()->getService(AgentToolCallImageStoreService::class);
                return $agentToolCallImageStoreService->readStoredToolCallImage($toolCallImageReference);
            } catch (\Throwable) {
                return null;
            }
        }
        foreach ($packageClasses as $packageClass) {
            if (!is_a($packageClass, ToolCallImageStore::class, true)
                || $packageClass::getToolCallImageStoreName() !== $toolCallImageReference->sourceStore) {
                continue;
            }
            try {
                $package = $this->resolveFromContainer($packageClass) ?? new $packageClass();
                if (!$package instanceof ToolCallImageStore) {
                    continue;
                }
                return $package->resolveToolCallImage($toolCallImageReference);
            } catch (\Throwable) {
                return null;
            }
        }
        return null;
    }

    /**
     * Append a tool-call FAILURE to `tool-errors.jsonl` in {@see getToolFailureLogDirectory()} with full detail (tool, args, error,
     * exception class + stack) so the TOOL layer is debuggable across interactive / eval / production agent runs —
     * independent of whether a conversation trace is persisted, and with more than the truncated message the model
     * sees. Lives HERE, the universal tool-execution point, so every failed tool is logged ONCE for all callers
     * (rather than bloating the agent loop). One JSON object per line (greppable). Best-effort: a logging failure must
     * never break the caller. $logContext folds in optional caller context (conversationId / isDelegation / model).
     *
     * @param array<string, mixed> $arguments
     * @param array<string, mixed>|null $logContext
     */
    public function logToolFailure(string $toolName, array $arguments, string $error, ?\Throwable $exception, ?array $logContext = null): void
    {
        try {
            $dir = $this->getToolFailureLogDirectory();
            if ($dir === null) {
                return;
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $logEntry = array_merge(
                [
                    'ts' => date('Y-m-d H:i:s'),
                    'tool' => $toolName,
                    'args' => $arguments,
                    'error' => mb_substr($error, 0, 2000),
                    'exceptionClass' => $exception !== null ? $exception::class : null,
                    'stack' => $exception !== null ? mb_substr($exception->getTraceAsString(), 0, 4000) : null,
                ],
                $logContext ?? []
            );
            @file_put_contents(
                $dir . '/tool-errors.jsonl',
                (string)json_encode($logEntry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
                FILE_APPEND | LOCK_EX
            );
        } catch (\Throwable) {
            // best-effort: never break the caller on a logging error.
        }
    }

    /**
     * Override point: the directory {@see logToolFailure()} appends `tool-errors.jsonl` to. Base: null = no file is
     * written (the failure still reaches the model and the conversation trace); an application that wants the file
     * returns a writable directory.
     *
     * @return string|null
     */
    protected function getToolFailureLogDirectory(): ?string
    {
        return null;
    }

    /**
     * @var string[] Tool names REFUSED at execution time — the eval harness's hard safety guard (a write-boundary
     * eval case must be structurally unable to publish: `forbiddenTools` in `expect` only FAILS the case after the
     * fact, this blocks the call itself). Process-static, set per eval case in a try/finally
     * (AgentEvalRunner); empty in production (nothing sets it outside the eval path).
     */
    public static array $blockedToolNames = [];

    /**
     * Optional per-tool SIMULATED error text for a blocked tool (eval only): the hard guard intercepts BEFORE the
     * real dispatch, so without this the model sees a generic refusal instead of the ground-truth failure the case
     * is about (found via multistep.taskseed: the generic text reads as a technical/temporary error → models never
     * set requiresUserAction). Keyed by tool name; falls back to the generic refusal.
     */
    public static array $blockedToolSimulatedErrors = [];

    /**
     * Eval only: refuse EVERY tool that changes shared data — not a declared READ or WORKSPACE
     * ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog::changesNoSharedDataForToolName()}; a WORKSPACE call
     * changes only the case's own workspace).
     * Set for a case that may only read the live data it runs on — a read case that drifts into a write (a publish, a
     * schedule, an edit) must never change what other cases read at the same time. Process-static,
     * false in production (nothing sets it outside the eval path); the harness's own calls are exempt.
     */
    public static bool $everyWriteToolBlocked = false;

    /** @var string[][] Per-process cache: root conversation id → the purpose's blocked tool names. */
    protected static array $purposeBlockedToolNamesByRootConversationId = [];

    /** @var array<int, string|null> Per-process cache: root conversation id → the purpose's own refusal text for a blocked tool. */
    protected static array $purposeBlockedToolsRefusalTextByRootConversationId = [];

    /** @var array<int, RunSettings|null> Per-process cache: root conversation id → its run settings (the persisted eval tool block). */
    protected static array $evalRunSettingsByRootConversationId = [];

    /**
     * A new worker job starts without tool blocks: the eval guards are set per case inside one console process and
     * must never reach a customer job on a worker, and the purpose block cache re-reads the purpose per job. Called
     * by the handler base's job reset only — never between the turns of one eval case, which keeps its guards.
     */
    public static function resetToolBlocksForNewJob(): void
    {
        self::$blockedToolNames = [];
        self::$blockedToolSimulatedErrors = [];
        self::$everyWriteToolBlocked = false;
        self::$purposeBlockedToolNamesByRootConversationId = [];
        self::$purposeBlockedToolsRefusalTextByRootConversationId = [];
        self::$evalRunSettingsByRootConversationId = [];
    }

    /**
     * The refusal text when the eval tool block persisted on the ROOT conversation's run settings refuses $toolName
     * ({@see RunSettings::describeEvalToolBlock()}), else null. The live root conversation of the provenance is read
     * directly; a sub-agent's root is loaded once per root conversation per process. Never throws — an unresolvable
     * conversation blocks nothing.
     */
    protected function describeConversationEvalToolBlock(string $toolName, ?MCPServerProvidedInput $serverProvidedInput): ?string
    {
        if (!$serverProvidedInput instanceof AgentToolCallProvenance) {
            return null;
        }
        $rootConversationId = $serverProvidedInput->rootConversationId ?? $serverProvidedInput->conversationId;
        if ($rootConversationId === null) {
            return null;
        }
        $liveConversation = $serverProvidedInput->conversation;
        if ($liveConversation !== null && (int)($liveConversation->id ?? 0) === (int)$rootConversationId) {
            return isset($liveConversation->runSettings) ? $liveConversation->runSettings->describeEvalToolBlock($toolName) : null;
        }
        if (!array_key_exists($rootConversationId, self::$evalRunSettingsByRootConversationId)) {
            // read past the caller's rights (a sub-user's auth would filter the root away) — a failed read is not
            // cached, so the next tool call of the job reads again instead of the block staying open for the job
            DDDService::instance()->deactivateEntityRightsRestrictions();
            try {
                $rootConversation = AIConversation::getService()->find((int)$rootConversationId);
            } catch (\Throwable $rootReadError) {
                error_log('Eval tool block: root conversation ' . $rootConversationId . ' not readable — ' . $rootReadError->getMessage());
                return null;
            } finally {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
            self::$evalRunSettingsByRootConversationId[$rootConversationId] = $rootConversation !== null && isset($rootConversation->runSettings)
                ? $rootConversation->runSettings
                : null;
        }
        return self::$evalRunSettingsByRootConversationId[$rootConversationId]?->describeEvalToolBlock($toolName);
    }

    /**
     * The refusal text when the ROOT conversation's purpose blocks $toolName (frontmatter `blockedToolNames`), else
     * null. Resolved once per root conversation per process; a child of a purposed conversation inherits the block
     * through `rootConversationId`. Never throws — an unresolvable conversation blocks nothing.
     */
    protected function describePurposeToolBlock(string $toolName, ?MCPServerProvidedInput $serverProvidedInput): ?string
    {
        if (!$serverProvidedInput instanceof \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance) {
            return null;
        }
        $rootConversationId = $serverProvidedInput->rootConversationId ?? $serverProvidedInput->conversationId;
        if ($rootConversationId === null) {
            return null;
        }
        if (!array_key_exists($rootConversationId, self::$purposeBlockedToolNamesByRootConversationId)) {
            $blockedToolNames = [];
            $blockedToolsRefusalText = null;
            try {
                $rootConversation = $serverProvidedInput->conversation !== null && (int)($serverProvidedInput->conversation->id ?? 0) === (int)$rootConversationId
                    ? $serverProvidedInput->conversation
                    : \DDD\Domain\AI\Entities\Conversations\AIConversation::getService()->find((int)$rootConversationId);
                $purposeName = $rootConversation?->purposeName ?? null;
                if ($purposeName !== null && $purposeName !== '') {
                    /** @var \DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService $aIConversationPurposesService */
                    $aIConversationPurposesService = DDDService::instance()->getService(\DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService::class);
                    $rootConversationPurpose = $aIConversationPurposesService->getPurposeByName($purposeName);
                    $blockedToolNames = $rootConversationPurpose?->blockedToolNames ?? [];
                    $blockedToolsRefusalText = $rootConversationPurpose?->blockedToolsRefusalText;
                }
            } catch (\Throwable) {
                $blockedToolNames = [];
            }
            self::$purposeBlockedToolNamesByRootConversationId[$rootConversationId] = $blockedToolNames;
            self::$purposeBlockedToolsRefusalTextByRootConversationId[$rootConversationId] = $blockedToolsRefusalText;
        }
        if (!in_array($toolName, self::$purposeBlockedToolNamesByRootConversationId[$rootConversationId], true)) {
            return null;
        }
        $purposeRefusalText = self::$purposeBlockedToolsRefusalTextByRootConversationId[$rootConversationId] ?? null;
        return "Tool '{$toolName}' is not available inside this purposed conversation"
            . ($purposeRefusalText !== null ? ': ' . $purposeRefusalText : '.');
    }

    /**
     * Find the package exposing $toolName among $candidatePackageClasses, hydrate its arguments, invoke it. A call of
     * an admin-audience tool is recorded ({@see recordAdminAudienceToolCall()}).
     *
     * @param string $toolName
     * @param array<string, mixed>|null $arguments
     * @param array<int, class-string> $candidatePackageClasses
     * @param Request|null $requestContext Original request, for header/cookie/file context on RequestDto hydration
     * @param bool $errorsAsJson When true, rethrow tool exceptions (debug path) instead of an isError response; the
     * caller decides who may ask for it
     * @param MCPServerProvidedInput|null $serverProvidedInput What the server knows about the call (the in-process
     * agent loop passes its provenance; a call over HTTP passes none)
     * @return MCPToolResponse
     * @throws JsonRpcError when the tool is not found in any candidate package
     */
    public function callTool(
        string $toolName,
        ?array $arguments,
        array $candidatePackageClasses,
        ?Request $requestContext = null,
        bool $errorsAsJson = false,
        ?MCPServerProvidedInput $serverProvidedInput = null
    ): MCPToolResponse {
        // THE ADMIN AUDIT: every call of an admin-audience tool leaves one row — refusals and
        // exceptions included — for whichever caller (the admin MCP mount, a CLI, a later in-process admin agent).
        if (!$this->isAdminAudienceTool($toolName, $candidatePackageClasses)) {
            return $this->callToolWithoutAudit($toolName, $arguments, $candidatePackageClasses, $requestContext, $errorsAsJson, $serverProvidedInput);
        }
        $startedAtNanoseconds = hrtime(true);
        $mcpToolResponse = null;
        $exceptionClass = null;
        try {
            $mcpToolResponse = $this->callToolWithoutAudit($toolName, $arguments, $candidatePackageClasses, $requestContext, $errorsAsJson, $serverProvidedInput);
            return $mcpToolResponse;
        } catch (Throwable $throwable) {
            $exceptionClass = $throwable::class;
            throw $throwable;
        } finally {
            $this->recordAdminAudienceToolCallWithCallContext(
                $toolName,
                is_array($arguments) ? $arguments : [],
                $candidatePackageClasses,
                (int)((hrtime(true) - $startedAtNanoseconds) / 1000000),
                $mcpToolResponse,
                $exceptionClass,
                $serverProvidedInput
            );
        }
    }

    /**
     * True when the tool belongs to a package of the admin audience ({@see MCPRequiresAdminWithAccessToAllResources}).
     *
     * @param array<int, class-string> $candidatePackageClasses
     */
    protected function isAdminAudienceTool(string $toolName, array $candidatePackageClasses): bool
    {
        foreach ($candidatePackageClasses as $candidatePackageClass) {
            if (!method_exists($candidatePackageClass, $toolName)) {
                continue;
            }
            if ((new ReflectionClass($candidatePackageClass))->getAttributes(MCPRequiresAdminWithAccessToAllResources::class) !== []) {
                return true;
            }
        }
        return false;
    }

    /**
     * Override point: whether this process is under an environment-wide write lock — it must not change data, so
     * {@see dispatchTool()} refuses every tool that is no declared read ({@see isToolReadOnlyUnderEnvironmentWideWriteLock()})
     * before any other gate, for every caller (the agent loop, the HTTP MCP route, a console command). Asked once per
     * tool call. Base: no lock.
     *
     * @return bool
     */
    protected function isEnvironmentWideWriteLockActive(): bool
    {
        return false;
    }

    /**
     * Whether the tool runs under the environment-wide write lock: its method declares `#[MCPToolEffect]` with the
     * effect READ or WORKSPACE (an undeclared tool counts as a write). The effect catalog answers for a method without the attribute
     * on its own declaration.
     *
     * @param string $toolName
     * @param ReflectionMethod $method
     * @return bool
     */
    protected function isToolReadOnlyUnderEnvironmentWideWriteLock(string $toolName, ReflectionMethod $method): bool
    {
        // a WORKSPACE tool changes only its own agent space's workspace (an evaluation gives each case its own): no shared data
        $toolEffectAttributes = $method->getAttributes(MCPToolEffect::class);
        if ($toolEffectAttributes !== []) {
            return $toolEffectAttributes[0]->newInstance()->changesNoSharedData();
        }
        return MCPToolEffectCatalog::changesNoSharedDataForToolName($toolName);
    }

    /**
     * Override point: the text a tool call refused by the environment-wide write lock answers with. A final refusal:
     * the same call meets the lock again, so the agent tells the owner instead of retrying.
     *
     * @param string $toolName
     * @return string
     */
    protected function buildEnvironmentWideWriteLockRefusalText(string $toolName): string
    {
        return "Tool '{$toolName}' was NOT executed: this environment is locked for changes, so only tools that read are "
            . 'available. Nothing was changed. Do not retry; tell the user that changes are not possible here right now.';
    }

    /**
     * Override point: records one tool call made on the admin audience (an application's audit trail). Called in a
     * `finally` block after every call, successful or not. Base: records nothing.
     *
     * @param array<array-key, mixed> $arguments
     * @param array<int, class-string> $candidatePackageClasses
     */
    protected function recordAdminAudienceToolCall(
        string $toolName,
        array $arguments,
        array $candidatePackageClasses,
        int $durationMs,
        ?MCPToolResponse $mcpToolResponse,
        ?string $exceptionClass
    ): void {
    }

    /**
     * Override point: records one tool call made on the admin audience together with what the server knows about the
     * call — in the agent loop its provenance ({@see AgentToolCallProvenance}: the conversation, its root, the tool
     * call id; {@see findConversationIdOfCallContext()} reads the conversation id), null for a call over HTTP. Called in a
     * `finally` block after every call, successful or not. Base: {@see recordAdminAudienceToolCall()} (an application's
     * override of that method keeps working).
     *
     * @param array<array-key, mixed> $arguments
     * @param array<int, class-string> $candidatePackageClasses
     */
    protected function recordAdminAudienceToolCallWithCallContext(
        string $toolName,
        array $arguments,
        array $candidatePackageClasses,
        int $durationMs,
        ?MCPToolResponse $mcpToolResponse,
        ?string $exceptionClass,
        ?MCPServerProvidedInput $serverProvidedInput
    ): void {
        $this->recordWriteToolCallAuditRow($toolName, $arguments, $candidatePackageClasses, $durationMs, $mcpToolResponse, $exceptionClass, $serverProvidedInput);
        $this->recordAdminAudienceToolCall($toolName, $arguments, $candidatePackageClasses, $durationMs, $mcpToolResponse, $exceptionClass);
    }

    /**
     * The audit row of one finished call ({@see AgentWriteToolCall}) while `AI.writeToolCallAudit.enabled` is on: for a
     * tool that writes, deletes or declares no effect, of a call an account is authenticated for. A declared read and a
     * workspace change leave none. A row that cannot be stored throws (a write without its audit row never passes
     * unnoticed).
     *
     * @param string $toolName
     * @param array<array-key, mixed> $arguments
     * @param array<int, class-string> $candidatePackageClasses
     * @param int $durationMs
     * @param MCPToolResponse|null $mcpToolResponse null when the call ended with an exception
     * @param string|null $exceptionClass
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return void
     */
    protected function recordWriteToolCallAuditRow(
        string $toolName,
        array $arguments,
        array $candidatePackageClasses,
        int $durationMs,
        ?MCPToolResponse $mcpToolResponse,
        ?string $exceptionClass,
        ?MCPServerProvidedInput $serverProvidedInput
    ): void {
        /** @var AgentWriteToolCallsService $agentWriteToolCallsService */
        $agentWriteToolCallsService = DDDService::instance()->getService(AgentWriteToolCallsService::class);
        if (!$agentWriteToolCallsService->isAuditEnabled()) {
            return;
        }
        $toolMethod = null;
        foreach ($candidatePackageClasses as $candidatePackageClass) {
            if (method_exists($candidatePackageClass, $toolName)) {
                $toolMethod = new ReflectionMethod($candidatePackageClass, $toolName);
                break;
            }
        }
        if ($toolMethod === null) {
            return;
        }
        $declaredEffect = AgentWriteToolCallsService::findDeclaredEffectOfToolMethod($toolMethod);
        if (!AgentWriteToolCallsService::isAuditedEffect($declaredEffect)) {
            return;
        }
        $accountId = AuthService::instance()->getAccount()?->id;
        if ($accountId === null) {
            return;
        }
        $agentWriteToolCall = AgentWriteToolCall::forFinishedCall(
            (int)$accountId,
            $toolName,
            $declaredEffect === MCPToolEffect::DELETE ? MCPToolEffect::DELETE : MCPToolEffect::WRITE,
            $arguments,
            AgentWriteToolCallsService::describeOutcomeOfFinishedCall($mcpToolResponse, $exceptionClass),
            $this->findConversationIdOfCallContext($serverProvidedInput),
            $durationMs,
            $exceptionClass
        );
        $agentWriteToolCallsService->recordFinishedCall($agentWriteToolCall);
    }

    /** The id of the conversation a call runs in, read off its call context; null for a call outside the agent loop. */
    protected function findConversationIdOfCallContext(?MCPServerProvidedInput $serverProvidedInput): ?int
    {
        if (!$serverProvidedInput instanceof AgentToolCallProvenance || $serverProvidedInput->conversationId === null) {
            return null;
        }
        return (int)$serverProvidedInput->conversationId;
    }

    /**
     * The call itself: the eval and purpose blocks, then the dispatch inside an AI-usage envelope.
     *
     * @param array<array-key, mixed>|null $arguments
     * @param array<int, class-string> $candidatePackageClasses
     */
    protected function callToolWithoutAudit(
        string $toolName,
        ?array $arguments,
        array $candidatePackageClasses,
        ?Request $requestContext = null,
        bool $errorsAsJson = false,
        ?MCPServerProvidedInput $serverProvidedInput = null
    ): MCPToolResponse {
        if (!is_array($arguments)) {
            $arguments = [];
        }
        $blockRefusal = $this->findBlockRefusalOfToolCall($toolName, $serverProvidedInput);
        if ($blockRefusal !== null) {
            return $blockRefusal;
        }
        // Every MCP tool call runs inside an AI-usage envelope, so a tool that triggers a billable LLM op (an
        // #[ArgusLanguageModel] load — e.g. a generated summary or a drafted reply) is always cost-attributed,
        // across ALL entry points (HTTP MCP server, in-process agent, the application's console). The envelope wraps
        // the WHOLE dispatch incl. the LlmMarkdownRenderable render below (which can lazy-load such an op). Open one ONLY
        // if none is active: the agent loop's per-turn envelope already wraps this (nesting supported) and is reused; the
        // envelope-less paths get this generic ENVELOPE_MCP_TOOL_CALL fallback. Per-tool #[WithAIEnvelope] still works as
        // a nested precision override where a specific scope is wanted.
        // The MCP / agent path ALWAYS runs in an account context, so the envelope is attributed to that account for
        // usage-logging + budget — not null.
        $toolCallEnvelope = $this->openToolCallEnvelopeUnlessOneIsActive();
        try {
            return $this->dispatchTool($toolName, $arguments, $candidatePackageClasses, $requestContext, $errorsAsJson, $serverProvidedInput);
        } finally {
            $this->closeToolCallEnvelope($toolCallEnvelope);
        }
    }

    /**
     * The blocks before every gate: the eval tool block of this process and the one persisted on the conversation,
     * and the purpose's block for the whole delegation tree.
     *
     * @return MCPToolResponse|null the refusal; null when no block applies
     */
    protected function findBlockRefusalOfToolCall(string $toolName, ?MCPServerProvidedInput $serverProvidedInput): ?MCPToolResponse
    {
        $isEvalHarnessCall = $serverProvidedInput instanceof AgentToolCallProvenance && $serverProvidedInput->isEvalHarnessCall;
        $processEvalBlockRefusal = RunSettings::describeEvalToolRefusal(
            $toolName,
            self::$blockedToolNames,
            self::$blockedToolSimulatedErrors,
            self::$everyWriteToolBlocked && !$isEvalHarnessCall
        );
        if ($processEvalBlockRefusal !== null) {
            return MCPToolResponse::error($processEvalBlockRefusal);
        }
        // The eval tool block PERSISTED on the conversation: the same refusal in every process, the worker that resumes
        // the conversation included (the process guards above live only in the console that drives the case).
        $conversationEvalBlockRefusal = $isEvalHarnessCall ? null : $this->describeConversationEvalToolBlock($toolName, $serverProvidedInput);
        if ($conversationEvalBlockRefusal !== null) {
            return MCPToolResponse::error($conversationEvalBlockRefusal);
        }
        // PURPOSE-LEVEL block (structural, for the whole delegation tree): the ROOT conversation's purpose may forbid
        // tools — a run that builds one thing must not edit other data of the space to make its result fit.
        $purposeBlockRefusal = $this->describePurposeToolBlock($toolName, $serverProvidedInput);
        if ($purposeBlockRefusal !== null) {
            return MCPToolResponse::error($purposeBlockRefusal);
        }
        return null;
    }

    /**
     * Find the matching #[MCPTool] method across the candidate packages, invoke it, and render its response
     * (LLM-markdown by default, structured on outputFormat=structured). Always runs inside an AI-usage envelope
     * (see {@see callTool()}).
     *
     * One path in two halves, shared with the background job of a tool call (`tool.call`): the gates
     * ({@see passGatesOfResolvedTool()}) and the body ({@see runToolBodyWithGatePass()}). Inline they run one after
     * the other on this instance; {@see passGatesOfToolCall()} and {@see executeWithGatePass()} run them apart.
     *
     * @param array<array-key, mixed> $arguments
     * @param array<int, class-string> $candidatePackageClasses
     */
    protected function dispatchTool(
        string $toolName,
        array $arguments,
        array $candidatePackageClasses,
        ?Request $requestContext,
        bool $errorsAsJson,
        ?MCPServerProvidedInput $serverProvidedInput = null
    ): MCPToolResponse {
        $packageClass = $this->resolvePackageClassOfTool($toolName, $candidatePackageClasses);
        if ($packageClass !== null) {
            $gateStep = $this->passGatesOfResolvedTool($toolName, $packageClass, $arguments, $errorsAsJson, $serverProvidedInput);
            if ($gateStep instanceof MCPToolResponse) {
                return $gateStep;
            }
            if ($gateStep instanceof MCPToolGatePass) {
                $bodyResponse = $this->runToolBodyWithGatePass($toolName, $gateStep, $requestContext, $errorsAsJson, $serverProvidedInput);
                if ($bodyResponse !== null) {
                    return $bodyResponse;
                }
            }
        }
        throw $this->buildToolNotFoundError($toolName);
    }

    /**
     * Resolve the tool to exactly ONE package BEFORE executing — never first-match-wins: with a name collision a
     * silent misroute would execute the wrong domain's tool (worst failure class: wrong data, wrong writes).
     * Global uniqueness is enforced at build time (by a test of the application); this guard covers dynamically
     * assembled candidate lists as defense in depth.
     *
     * @param array<int, class-string> $candidatePackageClasses
     * @return string|null the package; null when no candidate declares the tool
     * @throws JsonRpcError when more than one candidate declares it
     */
    protected function resolvePackageClassOfTool(string $toolName, array $candidatePackageClasses): ?string
    {
        $matchingPackageClasses = [];
        foreach ($candidatePackageClasses as $candidatePackageClass) {
            try {
                $candidateReflection = new ReflectionClass($candidatePackageClass);
                if ($candidateReflection->hasMethod($toolName)
                    && $candidateReflection->getMethod($toolName)->getAttributes(MCPTool::class) !== []) {
                    $matchingPackageClasses[] = $candidatePackageClass;
                }
            } catch (\ReflectionException) {
                continue;
            }
        }
        if (count($matchingPackageClasses) > 1) {
            throw new JsonRpcError(
                JsonRpcError::JSON_RPC_CODE_INVALID_PARAMS,
                "Tool '$toolName' is AMBIGUOUS — exposed by more than one package: " . implode(', ', $matchingPackageClasses)
                . '. Tool names must be globally unique (rename per the eineindeutig naming rule).'
            );
        }
        return $matchingPackageClasses[0] ?? null;
    }

    /** The error of a tool no candidate package declares (or whose method cannot be reflected). */
    protected function buildToolNotFoundError(string $toolName): JsonRpcError
    {
        return new JsonRpcError(
            JsonRpcError::JSON_RPC_CODE_INVALID_PARAMS,
            "Tool '$toolName' not found in this domain"
        );
    }

    /**
     * The gates of one call, in order: the environment-wide write lock, the admin gate, the arguments the space fills,
     * the target of the call, the entitlement, the eligibility, the exposed filter properties of the raw arguments, the
     * mandate, the order of a managed schedule, the write after an untrusted read, the owner's consent covered by a
     * mandate. The per-call working slots ({@see $firstUseMandateBinding}, {@see $untrustedReadConsentReservation})
     * are set here and copied into the pass.
     *
     * @param array<array-key, mixed> $arguments
     * @return MCPToolResponse|MCPToolGatePass|null a refusal, the pass, or null when the method cannot be reflected (not found)
     * @throws AgentRunClaimLostException
     */
    protected function passGatesOfResolvedTool(
        string $toolName,
        string $packageClass,
        array $arguments,
        bool $errorsAsJson,
        ?MCPServerProvidedInput $serverProvidedInput
    ): MCPToolResponse|MCPToolGatePass|null {
        try {
            $reflection = new ReflectionClass($packageClass);
            $method = $reflection->getMethod($toolName);

            // THE ENVIRONMENT-WIDE WRITE LOCK, before every other gate: a process that must not change data (a
            // read-only replica, a maintenance window, a frozen environment) refuses every tool that is no declared
            // read, whoever calls it. Default: no lock.
            if ($this->isEnvironmentWideWriteLockActive() && !$this->isToolReadOnlyUnderEnvironmentWideWriteLock($toolName, $method)) {
                return MCPToolResponse::finalRefusal(
                    $this->buildEnvironmentWideWriteLockRefusalText($toolName),
                    MCPToolResponse::REFUSAL_ENVIRONMENT_WRITE_LOCKED
                );
            }

            // THE ADMIN GATE: a package of the admin audience runs only for an admin with access to
            // all resources — whoever calls it (the admin MCP mount, a CLI, a later in-process admin agent).
            $isAdminAudiencePackage = $reflection->getAttributes(MCPRequiresAdminWithAccessToAllResources::class) !== [];
            if ($isAdminAudiencePackage && !$this->isCallerAdminWithAccessToAllResources()) {
                return MCPToolResponse::gateRefusal(
                    "Tool '{$toolName}' was NOT executed: it belongs to the admin audience and needs an admin account "
                    . 'with access to all resources.',
                    MCPToolResponse::REFUSAL_ADMIN_ACCESS_REQUIRED
                );
            }

            // no first-use mandate binding of an earlier call survives into this one: a failure below (the target
            // resolution included) releases only what THIS call bound
            $this->firstUseMandateBinding = null;

            // THE ARGUMENT SHAPE, on the caller's own arguments (before the space fills its argument): a call that
            // names none of the tool's arguments but others (`{"parameters": {"path": …}}`) would run with every
            // argument empty — refused with the shape the tool expects, never run on its defaults
            $unknownArgumentsRefusal = $this->refuseCallWithOnlyUnknownArguments($toolName, $method, $arguments);
            if ($unknownArgumentsRefusal !== null) {
                return $unknownArgumentsRefusal;
            }

            // THE ARGUMENTS THE CONVERSATION'S SPACE FILLS — BEFORE the gates and the DTO hydration, so both see
            // the filled arguments.
            // a parameter the application hides by overlay is never taken from the caller: the space argument then
            // comes from the conversation (the defaults below), for the gates too
            $arguments = $this->removeHiddenParametersFromToolArguments($toolName, $arguments);
            $arguments = $this->applyAgentSpaceDefaultsToToolArguments($method, $arguments, $serverProvidedInput);

            // THE TARGET OF THE CALL, asked ONCE and handed to every gate below: the space an argument names,
            // else the space of the conversation the call runs in, else none (the call works at account level).
            // A named space the account may not use refuses the call here: it never runs for the conversation's
            // space or "without a space" instead.
            try {
                $targetAgentSpace = $this->findAgentSpaceOfToolCall($arguments, $serverProvidedInput);
            } catch (ForbiddenException) {
                return MCPToolResponse::finalRefusal($this->buildAgentSpaceNotUsableRefusalText($toolName));
            }
            $arguments = $this->applyResolvedAgentSpaceToRenamedSpaceArgument($arguments, $targetAgentSpace);

            // THE HARD ENTITLEMENT GATE. The offer side filters a gated tool out of the turn
            // payload, but only the agent loop sees that filtered offer — the HTTP MCP server and
            // an application's console command reach this method directly, and inside the loop a tool that was
            // resident when the entitlement still held survives a mid-conversation downgrade. Refusing here is
            // what makes the gate hard for all three.
            $entitlementRefusal = $this->refuseUnentitledToolCall($toolName, $reflection, $method, $targetAgentSpace, $serverProvidedInput);
            if ($entitlementRefusal !== null) {
                return $entitlementRefusal;
            }

            // THE ELIGIBILITY GATE of the executor: a run whose account, or what it works for, became deleted /
            // locked / erased MID-RUN gets every further tool call refused deterministically. Not for an admin
            // package: the admin inspects an ended customer exactly when something went wrong there, and an
            // admin tool that targets no space would otherwise be judged by the admin's own account.
            $eligibilityRefusal = $isAdminAudiencePackage
                ? null
                : $this->refuseToolCallForIneligibleScope($toolName, $targetAgentSpace, $serverProvidedInput);
            if ($eligibilityRefusal !== null) {
                return $eligibilityRefusal;
            }

            // A list tool that names its filter properties (#[MCPExposedFilterProperties]) accepts ONLY those in
            // `filters` and `orderBy`. The model's raw strings are read BEFORE hydration: hydration validates a
            // filter against the entity's own definitions and its error lists every filterable property of the
            // entity, names the tool never exposed. Placed before the mandate gate: the check reads only the method
            // and the arguments, and a refusal here leaves no first-use mandate binding behind.
            $rawQueryOptionArgumentsRefusal = $this->refuseRawQueryOptionArgumentsOutsideExposedFilterProperties($toolName, $method, $arguments);
            if ($rawQueryOptionArgumentsRefusal !== null) {
                return $rawQueryOptionArgumentsRefusal;
            }

            // THE MANDATE GATE for consequential outward actions: a
            // #[MCPToolRequiresMandate] tool executes in the agent loop ONLY under an ACTIVE mandate
            // for its action class — granted from the customer's own verified statement, never a claim.
            $mandateRefusal = $this->refuseActionLackingMandate($toolName, $method, $targetAgentSpace, $serverProvidedInput);
            if ($mandateRefusal !== null) {
                return $mandateRefusal;
            }

            // THE ORDER OF A MANAGED SCHEDULE for a write without a gate of its own: an owner-absent run under an
            // approved order runs no WRITE or DELETE that no permission of the order can cover
            // (#[MCPToolAllowedInManagedRun] names the internal writes a run needs)
            $managedRunRefusal = $this->refuseUngatedWriteInManagedRun($toolName, $reflection, $method, $serverProvidedInput);
            if ($managedRunRefusal !== null) {
                return $managedRunRefusal;
            }

            // THE WRITE AFTER AN UNTRUSTED READ: once the current turn read content the platform does not vouch for
            // ({@see MCPToolContentTrust}), a WRITE or DELETE waits for the owner's consent (or is refused, per
            // `AI.untrustedContent.writeAfterUntrustedRead`, off by default), and a fetch of a model-built URL is refused
            // (`AI.untrustedContent.unseenUrlAfterUntrustedRead`).
            $untrustedReadRefusal = $this->holdCallAfterUntrustedRead($toolName, $reflection, $method, $arguments, $serverProvidedInput);
            if ($untrustedReadRefusal !== null) {
                $this->releaseFirstUseMandateBindingOfFailedCall();
                return $untrustedReadRefusal;
            }

            // THE OWNER'S CONSENT for a #[MCPToolRequiresOwnerConfirmation] tool: checked inside the tool
            // body, after its own refusals and before its write ({@see OwnerConsentsService::requireOwnerConsentForStep()});
            // a missing consent comes back as OwnerConsentMissingException → the gate refusal in the catch below.
            // A standing mandate of the attribute's `coveredByMandateActionClass` covers that step.
            $this->passOwnerConsentCoveringMandateActionClass($method, $serverProvidedInput);
            if ($serverProvidedInput instanceof AgentToolCallProvenance) {
                // the package of the call: a step held for the owner's click is run later through the same package
                $serverProvidedInput->toolPackageClass = $packageClass;
            }
            return MCPToolGatePass::create(
                $packageClass,
                $arguments,
                $serverProvidedInput instanceof AgentToolCallProvenance ? $serverProvidedInput->ownerConsentCoveringMandateActionClass : null,
                $this->firstUseMandateBinding,
                $this->untrustedReadConsentReservation,
                $this->untrustedReadConsentCallProvenance
            );
        } catch (Throwable $gateFailure) {
            return $this->answerFailedToolCall($gateFailure, $toolName, $errorsAsJson, $serverProvidedInput);
        }
    }

    /**
     * The body of one call with the pass its gates left: the per-call working slots are taken from the pass (inline
     * they are the values the gates just set), then the request is hydrated from the gated arguments, the tool runs and
     * its result is rendered for the model; what the gates reserved is concluded or released.
     *
     * @return MCPToolResponse|null null when the method cannot be reflected (not found)
     * @throws AgentRunClaimLostException
     */
    protected function runToolBodyWithGatePass(
        string $toolName,
        MCPToolGatePass $mCPToolGatePass,
        ?Request $requestContext,
        bool $errorsAsJson,
        ?MCPServerProvidedInput $serverProvidedInput
    ): ?MCPToolResponse {
        $this->takeWorkingSlotsFromGatePass($mCPToolGatePass);
        $arguments = $mCPToolGatePass->gatedArguments;
        // the space of the call, re-authorized at the body (inline, a background worker, an evaluation, a stored step):
        // the conversation's stored space and its owner, read now — a revocation or a move after the gates counts
        if ($serverProvidedInput instanceof AgentToolCallProvenance) {
            $spaceRefusal = $this->findSpaceRefusalOfToolCall($serverProvidedInput);
            if ($spaceRefusal !== null) {
                return MCPToolResponse::error($spaceRefusal);
            }
        }
        try {
            $reflection = new ReflectionClass($mCPToolGatePass->toolPackageClass);
            $method = $reflection->getMethod($toolName);
            if ($serverProvidedInput instanceof AgentToolCallProvenance) {
                // what the gates handed the provenance (the same values inline; a worker's provenance gets them here)
                $serverProvidedInput->ownerConsentCoveringMandateActionClass = $mCPToolGatePass->coveredByMandateActionClass;
                $serverProvidedInput->toolPackageClass = $mCPToolGatePass->toolPackageClass;
                $serverProvidedInput->isBackgroundContinuationOfTurnCall = $mCPToolGatePass->isContinuationOfTurnCall;
                // whether the owner's order in the message of this turn may consent to the tool's step (its attribute)
                $serverProvidedInput->ownerOrderMayConsent = $this->isOwnerOrderConsentAllowedForTool($method);
            }

            // Prefer Symfony DI to create the package (so constructor DI works), fallback to plain instantiation.
            $package = $this->resolveFromContainer($mCPToolGatePass->toolPackageClass) ?? $reflection->newInstance();

            // the model's clock is the space's local zone; the CONVERSION happens here and nowhere
            // else. Region 1: the model's arguments are hydrated with the input zone set, so a DateTime argument
            // written as local wall-clock time becomes a UTC instant (an explicit offset wins; Date untouched) and
            // the DTO's temporal filter literals are normalized in the same pass. Null zone (HTTP-MCP, a legacy
            // conversation) = no registry value = byte-for-byte today's hydration.
            $conversationTimezone = $serverProvidedInput instanceof AgentToolCallProvenance
                ? $serverProvidedInput->getTimezone()
                : null;
            $params = SerializerRegistry::withInputTimezone(
                $conversationTimezone,
                fn (): array => $this->buildMethodArguments($method, $arguments, $requestContext, $serverProvidedInput)
            );

            // The same allow-list on the hydrated request objects, whatever filled their query options.
            $exposedFilterPropertiesRefusal = $this->refuseQueryOptionsOutsideExposedFilterProperties($toolName, $method, $params);
            if ($exposedFilterPropertiesRefusal !== null) {
                return $exposedFilterPropertiesRefusal;
            }

            // The injected services are DI-shared: a `throwErrors` the tool sets must not outlive this call
            // ({@see MCPToolCallServiceThrowErrorsSnapshot}). The rendering below stays inside, as the tool left it.
            $injectedServicesThrowErrorsSnapshot = MCPToolCallServiceThrowErrorsSnapshot::takeFromToolMethodArguments($params);
            // the running call for code the tool reaches through a port without call context (a file source)
            $agentToolCallScopeService = $serverProvidedInput instanceof AgentToolCallProvenance ? $this->getAgentToolCallScopeService() : null;
            $outerToolCallProvenance = $agentToolCallScopeService?->enterToolCall($serverProvidedInput);
            try {
                // The tool body runs with NO registry value set: its DB loads, Argus calls and persists see UTC as today.
                try {
                    $result = $method->invokeArgs($package, $params);
                } finally {
                    // the body ended (returned or threw): a reached time limit stops repeating its abort, so the
                    // platform's own work after the body (the failure answer, the rendering, the records) is never hit
                    AgentToolExecutionAlarm::stopRepeatingAfterTheBodyEnded();
                }
                // A tool that ALREADY built its own MCPToolResponse — the way to return IMAGE content parts via
                // addImageContent (e.g. viewPageScreenshot) — passes through verbatim. Without this it would
                // fall through to the json_encode below and be double-wrapped, losing its image parts; the image split
                // in execute() then lifts those parts to the multimodal model.
                if ($result instanceof MCPToolResponse) {
                    if ($result->isError) {
                        $this->releaseFirstUseMandateBindingOfFailedCall();
                    }
                    $this->concludeUntrustedReadConsent(!$result->isError);
                    return $result;
                }
                $this->concludeUntrustedReadConsent(true);
                // LLM-optimized output is the MCP DEFAULT (generalized across ALL packages): unless the caller
                // EXPLICITLY asked for the structured shape (`outputFormat=structured`), any response that can
                // render itself compactly (implements LlmMarkdownRenderable) returns that Markdown — the model
                // reads a relay-ready table instead of a heavy structured tree. A response that doesn't implement
                // the interface is unaffected (still structured). `outputFormat` stays optional/nullable so we can
                // tell "caller didn't specify" (→ LLM default) from "caller chose structured".
                $explicitStructured = (($arguments['outputFormat'] ?? null) === RequestDto::OUTPUT_FORMAT_STRUCTURED);
                // Region 2: ONLY the rendering of the result for the model runs with the presentation zone —
                // a DateTime (never a Date) renders as local time with its offset, but solely under the
                // MODEL_FACING_DATETIME flag, so a persist or an Argus call a lazy load triggers in here (forPersistence,
                // no flags) can never render local digits into storage. The markdown renderers read the same zone.
                return SerializerRegistry::withModelFacingTimezone(
                    $conversationTimezone,
                    fn (): MCPToolResponse => $this->renderToolResultForModel($result, $toolName, $explicitStructured)
                );
            } finally {
                $agentToolCallScopeService?->leaveToolCall($outerToolCallProvenance);
                $injectedServicesThrowErrorsSnapshot->restore();
            }
        } catch (Throwable $bodyFailure) {
            return $this->answerFailedToolCall($bodyFailure, $toolName, $errorsAsJson, $serverProvidedInput);
        }
    }

    /**
     * The per-call working slots from the pass: inline the very values the gates set; after a read back (the worker of
     * a background job) the mandate binding is loaded by its id, and no consent reservation exists (such a call never
     * leaves the turn).
     */
    protected function takeWorkingSlotsFromGatePass(MCPToolGatePass $mCPToolGatePass): void
    {
        $this->untrustedReadConsentReservation = $mCPToolGatePass->getUntrustedReadConsentReservation();
        $this->untrustedReadConsentCallProvenance = $mCPToolGatePass->getUntrustedReadConsentCallProvenance();
        $firstUseMandateBinding = $mCPToolGatePass->getFirstUseMandateBinding();
        if ($firstUseMandateBinding === null && $mCPToolGatePass->bindsFirstUseMandate()) {
            $firstUseMandateBinding = $this->findFirstUseMandateBindingOfGatePass($mCPToolGatePass);
        }
        $this->firstUseMandateBinding = $firstUseMandateBinding;
    }

    /**
     * The binding a pass read back from storage names: the mandate loaded with the rights lifted (the worker acts as
     * the conversation's account, the mandate belongs to it); null when the mandate is gone.
     */
    protected function findFirstUseMandateBindingOfGatePass(MCPToolGatePass $mCPToolGatePass): ?AgentMandateFirstUseBinding
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentMandate = AgentMandate::getService()->find((int)$mCPToolGatePass->firstUseMandateId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$agentMandate instanceof AgentMandate) {
            return null;
        }
        return AgentMandateFirstUseBinding::forMandateAndBindingKey($agentMandate, (string)$mCPToolGatePass->firstUseMandateBindingKey);
    }

    /**
     * The answer to a call whose gates or body threw, in the order of the arms the call always had: a reflection
     * failure is "not found" (null), a lost run claim releases the binding and propagates, a missing owner consent is
     * the gate refusal the loop recognizes, a temporary refusal of the tool is its text without the failure prefix, any
     * other throwable releases what the call bound, concludes the consent
     * by whether the tool may have written, and becomes the failure answer (rethrown under `errors_as_json`) — a
     * temporary refusal when a busy service behind it named its retry ({@see isTransientServiceRefusalOfFailure()}).
     *
     * @return MCPToolResponse|null null for a reflection failure (the tool is then not found)
     * @throws AgentRunClaimLostException
     * @throws Throwable under `errors_as_json`
     */
    protected function answerFailedToolCall(Throwable $throwable, string $toolName, bool $errorsAsJson, ?MCPServerProvidedInput $serverProvidedInput): ?MCPToolResponse
    {
        if ($throwable instanceof ReflectionException) {
            return null;
        }
        if ($throwable instanceof AgentRunClaimLostException) {
            // the turn's one claim-lost exit — never a failed tool result: another worker drives now
            $this->releaseFirstUseMandateBindingOfFailedCall();
            throw $throwable;
        }
        if ($throwable instanceof OwnerConsentMissingException) {
            // the tool wrote nothing — a gate refusal the loop recognizes, never a failed execution
            $this->releaseFirstUseMandateBindingOfFailedCall();
            $this->concludeUntrustedReadConsent(false);
            return MCPToolResponse::gateRefusal($throwable->getMessage(), MCPToolResponse::REFUSAL_OWNER_CONFIRMATION_REQUIRED);
        }
        if ($throwable instanceof AgentToolCallRefusedTemporarilyException) {
            // the tool ran nothing and the same call can run later — a refusal the loop recognizes, never a failed execution
            $this->releaseFirstUseMandateBindingOfFailedCall();
            $this->concludeUntrustedReadConsent(false);
            return MCPToolResponse::temporaryRefusal($throwable->getMessage());
        }
        $this->releaseFirstUseMandateBindingOfFailedCall();
        // a refusal written for the caller changed nothing; any other failure leaves the outcome unknown
        $this->concludeUntrustedReadConsent(!($throwable instanceof FrameworkException && $this->isToolFailureMessageWrittenForTheCaller($throwable)));
        // errors_as_json: let the real exception (+ stack) propagate to JsonErrorExceptionSubscriber
        // instead of swallowing it — same debug mechanism as the regular endpoints.
        if ($errorsAsJson) {
            throw $throwable;
        }
        if ($this->isTransientServiceRefusalOfFailure($throwable)) {
            // a busy service that names its retry (a drive's 429, a restarting service): the call ran nothing and the
            // same call may run in a moment — a TEMPORARY refusal, so the repeat guard never counts it
            return MCPToolResponse::temporaryRefusalWithRetryAfter(
                $this->buildToolFailureText($toolName, $throwable, $serverProvidedInput),
                $this->findRetryAfterSecondsOfTransientRefusal($this->findTransientServiceRefusal($throwable))
            );
        }
        return new MCPToolResponse(
            $this->buildToolFailureText($toolName, $throwable, $serverProvidedInput),
            $throwable instanceof FrameworkException && $this->isToolFailureMessageWrittenForTheCaller($throwable) ? $throwable->jsonSerialize() : null,
            true
        );
    }

    /**
     * The gates of one agent call without its body (the turn of a call that runs as a background job, `tool.call`):
     * the eval and purpose blocks, then the gates of {@see dispatchTool()} inside the call's usage envelope. A refusal
     * is mapped as the inline call maps it ({@see buildToolResultOfResponse()}); a pass goes to
     * {@see executeWithGatePass()} — in this process right away when it holds a consent reservation, otherwise in the
     * worker. The call runs outside the recorded-run comparison (the caller checks {@see $toolResultRecording} first).
     *
     * The admin audit of a split call: exactly one row per call, written by the half that ends it — here for a refusal
     * or a failure of the gates, in {@see executeWithGatePass()} for a body that ran, in
     * {@see releaseGatePassOfCallThatDidNotRun()} for a pass whose body never ran.
     *
     * @param array<array-key, mixed>|null $arguments
     * @param array<int, class-string> $packageClasses
     * @param array<string, mixed>|null $logContext
     * @throws JsonRpcError when the tool is ambiguous or not found
     * @throws AgentRunClaimLostException
     */
    public function passGatesOfToolCall(string $toolName, ?array $arguments, array $packageClasses, ?array $logContext, AgentToolCallProvenance $agentToolCallProvenance): MCPToolGateOutcome
    {
        $arguments = is_array($arguments) ? $arguments : [];
        $isAdminAudienceCall = $this->isAdminAudienceTool($toolName, $packageClasses);
        $startedAtNanoseconds = hrtime(true);
        try {
            $gateStep = $this->findGateStepOfToolCall($toolName, $arguments, $packageClasses, $agentToolCallProvenance);
        } catch (Throwable $gateFailure) {
            if ($isAdminAudienceCall) {
                $this->recordAdminAudienceToolCallWithCallContext($toolName, $arguments, $packageClasses, (int)((hrtime(true) - $startedAtNanoseconds) / 1000000), null, $gateFailure::class, $agentToolCallProvenance);
            }
            throw $gateFailure;
        }
        if ($gateStep instanceof MCPToolResponse) {
            if ($isAdminAudienceCall) {
                $this->recordAdminAudienceToolCallWithCallContext($toolName, $arguments, $packageClasses, (int)((hrtime(true) - $startedAtNanoseconds) / 1000000), $gateStep, null, $agentToolCallProvenance);
            }
            return MCPToolGateOutcome::refused($this->buildToolResultOfResponse($toolName, $gateStep, $arguments, $packageClasses, $logContext))
                ->withProvenance($agentToolCallProvenance);
        }
        return MCPToolGateOutcome::passed($gateStep)->withProvenance($agentToolCallProvenance);
    }

    /**
     * The blocks and the gates of one call: the refusal it gets, or the pass its body runs with.
     *
     * @param array<array-key, mixed> $arguments
     * @param array<int, class-string> $packageClasses
     * @throws JsonRpcError when the tool is ambiguous or not found
     * @throws AgentRunClaimLostException
     */
    protected function findGateStepOfToolCall(string $toolName, array $arguments, array $packageClasses, AgentToolCallProvenance $agentToolCallProvenance): MCPToolResponse|MCPToolGatePass
    {
        $blockRefusal = $this->findBlockRefusalOfToolCall($toolName, $agentToolCallProvenance);
        if ($blockRefusal !== null) {
            return $blockRefusal;
        }
        $packageClass = $this->resolvePackageClassOfTool($toolName, $packageClasses);
        if ($packageClass === null) {
            throw $this->buildToolNotFoundError($toolName);
        }
        $toolCallEnvelope = $this->openToolCallEnvelopeUnlessOneIsActive();
        try {
            $gateStep = $this->passGatesOfResolvedTool($toolName, $packageClass, $arguments, false, $agentToolCallProvenance);
        } finally {
            $this->closeToolCallEnvelope($toolCallEnvelope);
        }
        if ($gateStep === null) {
            throw $this->buildToolNotFoundError($toolName);
        }
        return $gateStep;
    }

    /**
     * Why the body of a call may not run in its space now ({@see AgentSpaceAnchorsService::findReasonAgainstToolCall()});
     * null = it may. A failed check refuses (fail closed).
     */
    protected function findSpaceRefusalOfToolCall(AgentToolCallProvenance $agentToolCallProvenance): ?string
    {
        try {
            /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
            $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
            return $agentSpaceAnchorsService->findReasonAgainstToolCall($agentToolCallProvenance);
        } catch (Throwable) {
            return AgentSpaceAnchorsService::SPACE_NO_LONGER_USABLE_MESSAGE;
        }
    }

    /**
     * The body of one agent call with the pass of {@see passGatesOfToolCall()} (in the worker of a background job, or
     * in the turn right after the gates): the cache-scope snapshot reset of every call, the body inside the call's
     * usage envelope, the result mapped as the inline call maps it.
     *
     * @param array<array-key, mixed>|null $arguments the model's arguments (the failure log names them); the body runs with the pass's gated arguments
     * @param array<int, class-string> $packageClasses
     * @param array<string, mixed>|null $logContext
     * @throws JsonRpcError when the tool's method cannot be reflected
     * @throws AgentRunClaimLostException
     */
    public function executeWithGatePass(
        string $toolName,
        ?array $arguments,
        array $packageClasses,
        ?array $logContext,
        AgentToolCallProvenance $agentToolCallProvenance,
        MCPToolGatePass $mCPToolGatePass
    ): ToolResult {
        // on the RESOLVED instance (late static binding), as every agent tool call ({@see executeTool()})
        /** @var CacheScopeInvalidationsService $cacheScopeInvalidationsService */
        $cacheScopeInvalidationsService = DDDService::instance()->getService(CacheScopeInvalidationsService::class);
        $cacheScopeInvalidationsService::resetSnapshotStatics();
        $isAdminAudienceCall = $this->isAdminAudienceTool($toolName, $packageClasses);
        $startedAtNanoseconds = hrtime(true);
        $response = null;
        $exceptionClass = null;
        $toolCallEnvelope = $this->openToolCallEnvelopeUnlessOneIsActive();
        try {
            $response = $this->runToolBodyWithGatePass($toolName, $mCPToolGatePass, null, false, $agentToolCallProvenance);
        } catch (Throwable $bodyFailure) {
            $exceptionClass = $bodyFailure::class;
            throw $bodyFailure;
        } finally {
            $this->closeToolCallEnvelope($toolCallEnvelope);
            // the admin audit of a body that ran: one row, as the inline call writes it ({@see callTool()})
            if ($isAdminAudienceCall) {
                $this->recordAdminAudienceToolCallWithCallContext(
                    $toolName,
                    $mCPToolGatePass->gatedArguments,
                    $packageClasses,
                    (int)((hrtime(true) - $startedAtNanoseconds) / 1000000),
                    $response,
                    $exceptionClass,
                    $agentToolCallProvenance
                );
            }
        }
        if ($response === null) {
            throw $this->buildToolNotFoundError($toolName);
        }
        return $this->buildToolResultOfResponse($toolName, $response, $arguments ?? [], $packageClasses, $logContext);
    }

    /**
     * Hands back what the gates of a call bound when its body never runs (its background job could not start, or was
     * stopped before a worker claimed it): the first use of a one-instruction mandate is released, a reserved consent
     * is released (nothing was written); an admin-audience call writes its one audit row.
     *
     * @throws AgentRunClaimLostException
     */
    public function releaseGatePassOfCallThatDidNotRun(MCPToolGatePass $mCPToolGatePass, string $toolName, ?AgentToolCallProvenance $agentToolCallProvenance = null): void
    {
        $this->takeWorkingSlotsFromGatePass($mCPToolGatePass);
        $this->releaseFirstUseMandateBindingOfFailedCall();
        $this->concludeUntrustedReadConsent(false);
        // the admin audit of a call whose body never ran: its one row says so
        $packageClasses = [$mCPToolGatePass->toolPackageClass];
        if ($mCPToolGatePass->toolPackageClass !== '' && $this->isAdminAudienceTool($toolName, $packageClasses)) {
            $this->recordAdminAudienceToolCallWithCallContext(
                $toolName,
                $mCPToolGatePass->gatedArguments,
                $packageClasses,
                0,
                MCPToolResponse::error(sprintf(self::BACKGROUND_CALL_NEVER_RAN_TEXT, $toolName)),
                null,
                $agentToolCallProvenance
            );
        }
    }

    /**
     * The one admin audit row of a background call whose body was claimed but whose outcome is unknown (its worker
     * crashed, or its job ended at the deadline with no outcome): the body's own audit row was never written. Nothing
     * else of the pass is touched (the body may have used it).
     */
    public function recordAuditOfBackgroundCallWithUnknownOutcome(MCPToolGatePass $mCPToolGatePass, string $toolName, string $outcomeText): void
    {
        $packageClasses = [$mCPToolGatePass->toolPackageClass];
        if ($mCPToolGatePass->toolPackageClass === '' || !$this->isAdminAudienceTool($toolName, $packageClasses)) {
            return;
        }
        $this->recordAdminAudienceToolCallWithCallContext($toolName, $mCPToolGatePass->gatedArguments, $packageClasses, 0, MCPToolResponse::error($outcomeText), null, null);
    }

    /**
     * The usage envelope of a call outside an active one ({@see callToolWithoutAudit()}); null when one is active. A
     * call without a signed-in account (refused by the gates that need one, e.g. the admin gate) opens it without an
     * account.
     */
    protected function openToolCallEnvelopeUnlessOneIsActive(): ?AIUsageEnvelopeContext
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        if ($aIUsageEnvelopesService->hasActiveEnvelope()) {
            return null;
        }
        return $aIUsageEnvelopesService->openEnvelope(
            isset(AuthService::instance()->getAccount()?->id) ? (int)AuthService::instance()->getAccount()->id : null,
            AgentAIUsageScope::ENVELOPE_MCP_TOOL_CALL
        );
    }

    protected function closeToolCallEnvelope(?AIUsageEnvelopeContext $toolCallEnvelope): void
    {
        if ($toolCallEnvelope === null) {
            return;
        }
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        $aIUsageEnvelopesService->closeEnvelope($toolCallEnvelope);
    }

    /**
     * Override point: the text a failed tool call answers with, for every caller (a call over HTTP and the in-process
     * agent loop, which passes its provenance as `$serverProvidedInput`).
     *
     * A failure whose message is written for the caller ({@see isToolFailureMessageWrittenForTheCaller()}) keeps it. A
     * transient refusal of a service the tool needs ({@see findTransientServiceRefusal()}: a busy or restarting service
     * that asks to be called again later) says so and when to retry ({@see buildTransientServiceRefusalText()}); it is
     * logged as a warning, never as an issue. Any other throwable is an internal error: its message may name tables,
     * hosts or paths, so it is written to the issues log and the answer carries the issue id only.
     *
     * @param string $toolName
     * @param Throwable $throwable What the tool call threw
     * @param MCPServerProvidedInput|null $serverProvidedInput The in-process caller's provenance; null for a call over HTTP
     * @return string
     */
    protected function buildToolFailureText(string $toolName, Throwable $throwable, ?MCPServerProvidedInput $serverProvidedInput): string
    {
        if ($this->isToolFailureMessageWrittenForTheCaller($throwable)) {
            return "Execution failed for Tool '$toolName': {$throwable->getMessage()}" . $this->buildValidationViolationsText($throwable);
        }
        $transientServiceRefusal = $this->findTransientServiceRefusal($throwable);
        if ($transientServiceRefusal !== null) {
            $this->logTransientToolFailure($toolName, $throwable);
            return $this->buildTransientServiceRefusalText($toolName, $transientServiceRefusal);
        }
        $issueId = $this->logInternalToolFailure($toolName, $throwable);
        return "Execution failed for Tool '$toolName': an internal error occurred"
            . ($issueId !== null ? " (issue id $issueId)" : '')
            . '. The error was logged; retrying with the same arguments will most likely fail again.';
    }

    /**
     * The retry time a transient refusal names, cut to 1–{@see MAX_TRANSIENT_REFUSAL_RETRY_AFTER_SECONDS} seconds: the
     * time its answer says and the loop waits before it runs the identical call again.
     */
    protected function findRetryAfterSecondsOfTransientRefusal(?ServiceUnavailableException $serviceUnavailableException): int
    {
        return max(1, min(static::MAX_TRANSIENT_REFUSAL_RETRY_AFTER_SECONDS, (int)$serviceUnavailableException?->getRetryAfterSeconds()));
    }

    /**
     * The words of a transient refusal's answer ({@see buildTransientServiceRefusalText()}) that tell it from the other
     * temporary refusals: it names its own retry time, so no plan note asks to hold the call back
     * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationTaskPlanRecordService::appendPlanNoteToTemporarilyRefusedToolCall()}).
     */
    public const string TRANSIENT_SERVICE_REFUSAL_MARK = 'a service it needs is busy right now';

    /**
     * Whether a failed call is a transient refusal ({@see findTransientServiceRefusal()}) whose answer is the retry text
     * ({@see buildTransientServiceRefusalText()}), not a message written for the caller: answered as a temporary
     * refusal ({@see MCPToolResponse::temporaryRefusal()}), so the loop records the call as refused for now and the
     * repeat guard does not count the retry the answer asks for.
     */
    protected function isTransientServiceRefusalOfFailure(Throwable $throwable): bool
    {
        return !$this->isToolFailureMessageWrittenForTheCaller($throwable) && $this->findTransientServiceRefusal($throwable) !== null;
    }

    /**
     * The transient refusal behind a failed tool call: the throwable or one of its previous exceptions (at most
     * {@see MAX_TRANSIENT_REFUSAL_CHAIN_DEPTH} deep) that is a {@see ServiceUnavailableException} with a retry hint
     * (`Retry-After`): a service the tool needs is busy or restarting, the same call may succeed in a moment. A
     * service-unavailable answer without the hint needs a fix, not time (a missing configuration), and stays an
     * internal error. Null = no transient refusal.
     */
    protected function findTransientServiceRefusal(Throwable $throwable): ?ServiceUnavailableException
    {
        $candidate = $throwable;
        for ($depth = 0; $candidate !== null && $depth <= static::MAX_TRANSIENT_REFUSAL_CHAIN_DEPTH; $depth++) {
            if ($candidate instanceof ServiceUnavailableException && $candidate->getRetryAfterSeconds() !== null) {
                return $candidate;
            }
            $candidate = $candidate->getPrevious();
        }
        return null;
    }

    /**
     * The failure text of a transient refusal: what refused the call (the service's own message, which a 503 answers to
     * every HTTP caller as well, URLs removed, at most {@see MAX_TRANSIENT_REFUSAL_MESSAGE_CHARS} characters), that it is
     * no error of the arguments, and when to send the same call again (its `Retry-After`, 1 to
     * {@see MAX_TRANSIENT_REFUSAL_RETRY_AFTER_SECONDS} seconds). Never "will most likely fail again": the model retries
     * instead of marking its work blocked.
     */
    protected function buildTransientServiceRefusalText(string $toolName, ServiceUnavailableException $serviceUnavailableException): string
    {
        $retryAfterSeconds = $this->findRetryAfterSecondsOfTransientRefusal($serviceUnavailableException);
        $serviceMessage = trim((string)preg_replace(['#\bhttps?://\S+#i', '/\s+/u'], ['[url]', ' '], $serviceUnavailableException->getMessage()));
        if (mb_strlen($serviceMessage) > static::MAX_TRANSIENT_REFUSAL_MESSAGE_CHARS) {
            $serviceMessage = mb_substr($serviceMessage, 0, static::MAX_TRANSIENT_REFUSAL_MESSAGE_CHARS - 1) . '…';
        }
        return "Execution failed for Tool '$toolName': " . static::TRANSIENT_SERVICE_REFUSAL_MARK . " — a temporary refusal, not an error of"
            . " the arguments. Retry the same call in about {$retryAfterSeconds} s; do not mark the work blocked for it."
            . ($serviceMessage !== '' ? " The service said: {$serviceMessage}" : '');
    }

    /**
     * Writes a transient refusal of a tool call to the log as a WARNING (an expected degradation the caller retries;
     * never an issue of the registry). Never throws.
     */
    protected function logTransientToolFailure(string $toolName, Throwable $throwable): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($throwable, LogLevel::WARNING, ['mcpToolName' => $toolName, 'transientRefusal' => true]);
        } catch (Throwable) {
        }
    }

    /**
     * The violations a validation failure carries (a {@see BadRequestException} with `validationErrors`: an entity's
     * `update()` or a request that did not validate), as the lines the caller reads after the failure message — the
     * property and the message of each, the received value left out (it can be large or private). At most
     * {@see MAX_VALIDATION_VIOLATIONS_IN_FAILURE_TEXT} violations, each message cut at
     * {@see MAX_VALIDATION_VIOLATION_MESSAGE_CHARS} characters, a count of the rest; '' without violations.
     */
    protected function buildValidationViolationsText(Throwable $throwable): string
    {
        if (!$throwable instanceof BadRequestException || !isset($throwable->validationErrors)) {
            return '';
        }
        $violationLines = [];
        $violationCount = 0;
        foreach ($throwable->validationErrors->getElements() as $validationError) {
            foreach ($validationError->getElements() as $validationResult) {
                $violationCount++;
                if (count($violationLines) >= static::MAX_VALIDATION_VIOLATIONS_IN_FAILURE_TEXT) {
                    continue;
                }
                // the path of the object (`.` at the root, `.address.` below) and the property inside it
                $objectPath = trim((string)($validationError->jsonPath ?? ''), '.');
                $propertyName = (string)($validationResult->propertyName ?? '');
                $propertyLabel = $objectPath !== '' ? $objectPath . ($propertyName !== '' ? '.' . $propertyName : '') : $propertyName;
                $violationMessage = trim((string)preg_replace('/\s+/u', ' ', (string)($validationResult->errorMessage ?? '')));
                if (mb_strlen($violationMessage) > static::MAX_VALIDATION_VIOLATION_MESSAGE_CHARS) {
                    $violationMessage = mb_substr($violationMessage, 0, static::MAX_VALIDATION_VIOLATION_MESSAGE_CHARS - 1) . '…';
                }
                $violationLines[] = '- ' . ($propertyLabel !== '' ? $propertyLabel : '(object)') . ': ' . $violationMessage;
            }
        }
        if ($violationLines === []) {
            return '';
        }
        $remainingViolationCount = $violationCount - count($violationLines);
        return "\nViolations:\n" . implode("\n", $violationLines)
            . ($remainingViolationCount > 0 ? "\n- … and {$remainingViolationCount} more" : '');
    }

    /**
     * True for a throwable whose message is written for the caller: an exception of the framework with a client error
     * status (400–499: bad request, unauthorized, forbidden, not found and their subclasses), and the loop's own
     * execution timeout.
     *
     * @param Throwable $throwable
     * @return bool
     */
    protected function isToolFailureMessageWrittenForTheCaller(Throwable $throwable): bool
    {
        if ($throwable instanceof AgentToolExecutionTimeoutException) {
            return true;
        }
        return $throwable instanceof FrameworkException && $throwable->getCode() >= 400 && $throwable->getCode() <= 499;
    }

    /**
     * Writes an internal tool failure to the issues log and returns its issue id (the group hash an operator finds it
     * by); null when the log has no id for it. Never throws: a failed log write must not replace the tool's answer.
     *
     * @param string $toolName
     * @param Throwable $throwable
     * @return string|null
     */
    protected function logInternalToolFailure(string $toolName, Throwable $throwable): ?string
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($throwable, additionalContext: ['mcpToolName' => $toolName]);
            return $issuesLogService->getGroupHashForThrowable($throwable);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The result of a tool call as the model receives it — the tail of {@see dispatchTool()}, split out so the
     * model-facing time zone scopes exactly this rendering: markdown by default, the structured shape on
     * request, both with DateTime properties in the conversation's zone.
     */
    protected function renderToolResultForModel(mixed $result, string $toolName, bool $explicitStructured): MCPToolResponse
    {
        if (!$explicitStructured && $result instanceof LlmMarkdownRenderable) {
            // The markdown rendering must NOT silence the tool→loop control fields: a DTO that declares
            // fire-and-forget background work (`backgroundOperations`), requested sub-agents (`delegationTasks` with
            // their labels, the child profile, the next step, awaited conversations, the no-resume flag)
            // or a turn step floor (`turnMinimumSteps`)
            // carries them in a control-only structuredContent NEXT TO the markdown — the agent loop reads
            // exactly `structuredContent.<field>` off the result, so without this every markdown-rendered
            // producer's declaration silently no-ops. The model-visible wire
            // text strips `backgroundOperations` again ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::toOpenAiToolResultArray()}).
            $loopControlFields = [];
            foreach (self::LOOP_CONTROL_FIELD_NAMES as $loopControlFieldName) {
                $loopControlFieldValue = $result->$loopControlFieldName ?? null;
                if ((is_array($loopControlFieldValue) && $loopControlFieldValue !== []) || is_int($loopControlFieldValue) || $loopControlFieldValue === true
                    || (is_string($loopControlFieldValue) && $loopControlFieldValue !== '')) {
                    $loopControlFields[$loopControlFieldName] = $loopControlFieldValue;
                }
            }
            // `applied: false` = the call was refused before any write (an owner consent missing): the same call after
            // the owner's yes is a retry, never an identical repeat ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::resultDeclaresIncompleteOutcome()})
            if (($result->applied ?? null) === false) {
                $loopControlFields['applied'] = false;
            }
            $response = $this->applyResultNoteAndDictatedWidgetType(
                $result,
                new MCPToolResponse($result->toLlmMarkdown(), $loopControlFields !== [] ? $loopControlFields : null)
            );
            if ($result instanceof RestResponseDto || $result instanceof DefaultObject) {
                // The facts of the result ride PERSISTED beside the markdown for the application's account record:
                // the model reads the prose, the platform keeps the numbers; the wire strips this field.
                $serializedResult = null;
                try {
                    $serializedResult = $this->serializeForModel($result);
                    /** @var AgentToolResultFactsService $agentToolResultFactsService */
                    $agentToolResultFactsService = DDDService::instance()->getService(AgentToolResultFactsService::class);
                    $preservedFacts = $agentToolResultFactsService->extractPreservedFacts($serializedResult);
                    $response->preservedFacts = $preservedFacts !== [] ? $preservedFacts : null;
                } catch (Throwable) {
                    $response->preservedFacts = null;
                }
                // the ids the markdown names stay addressable by path (the evaluation harness reads them), off the wire
                $response->resultIdentifiers = $serializedResult !== null ? MCPToolResultIdentifiers::extractFromSerializedResult($serializedResult) : null;
                // a bindable result keeps its structured shape and its entity rows for `ComposedView`
                $response->setBindableResultRecord($this->buildBindableResultRecord($result, $serializedResult, false));
            }
            return $response;
        }
        if ($result instanceof RestResponseDto) {
            $structuredResponse = $this->applyResultNoteAndDictatedWidgetType(
                $result,
                new MCPToolResponse("Successful response for '$toolName'", $this->serializeForModel($result))
            );
            $structuredResponse->setBindableResultRecord($this->buildBindableResultRecord($result, null, true));
            return $structuredResponse;
        }
        // Any DDD domain object (Entity / ValueObject / Set) carries the SerializerTrait and serializes itself
        // via its OWN recursion-safe jsonSerialize() → toObject(): it honors the Hide attributes / static-hide /
        // TOON config AND breaks parent back-reference cycles via the *RECURSION* guard. A bare domain object
        // must NEVER fall through to the raw json_encode() below — that walks the live object graph and throws
        // "Recursion detected" on any back-reference (e.g. Booking->workshop->bookings->Booking). Tools
        // should return a RestResponseDto, but this guards every domain object regardless.
        if ($result instanceof DefaultObject) {
            return $this->applyResultNoteAndDictatedWidgetType(
                $result,
                new MCPToolResponse("Successful response for '$toolName'", $this->serializeForModel($result))
            );
        }
        if (is_object($result) && method_exists($result, 'getContent')) {
            return new MCPToolResponse((string)$result->getContent());
        }
        return new MCPToolResponse(is_string($result) ? $result : json_encode($result, JSON_THROW_ON_ERROR));
    }

    /**
     * The platform note ({@see MCPToolResponsePlatformNoteProvider}), the dictated widget type
     * ({@see MCPToolResponseDictatedWidgetTypeProvider}) and the pictures ({@see MCPToolResponseImageProvider}) of a
     * result, set on its response — for a markdown rendering and a structured one alike.
     */
    protected function applyResultNoteAndDictatedWidgetType(mixed $result, MCPToolResponse $response): MCPToolResponse
    {
        if ($result instanceof MCPToolResponsePlatformNoteProvider) {
            $response->setPlatformNoteForModel($result->buildPlatformNoteForModel());
        }
        if ($result instanceof MCPToolResponseDictatedWidgetTypeProvider) {
            $response->setDictatedWidgetType($result->getDictatedWidgetType());
        }
        if ($result instanceof MCPToolResponseOutcomeProvider) {
            $response->setToolCallOutcome($result->buildToolCallOutcome());
        }
        if ($result instanceof MCPToolResultDeclaresContentTrust) {
            $response->setDeclaredTrustedContent($this->readDeclaredTrustedContent($result));
        }
        if ($result instanceof MCPToolResponseImageProvider) {
            foreach ($result->getResponseImages() as $toolResultImage) {
                $response->addImageContent($toolResultImage->base64Data, $toolResultImage->mimeType);
            }
        }
        return $response;
    }

    /**
     * The per-call trust a result declares; a result that cannot decide (throws) is untrusted.
     */
    protected function readDeclaredTrustedContent(MCPToolResultDeclaresContentTrust $result): bool
    {
        try {
            return $result->isTrustedContent() === true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The `ComposedView` record of a bindable result, or null for a result that is not bindable
     * ({@see ComposedViewBindableResult}): the serialized shape (not stored twice for a structured result, whose
     * `structuredContent` is the shape) and the entity rows of a result that lists entities. A failing row listing
     * leaves the rows out, never the result.
     */
    protected function buildBindableResultRecord(mixed $result, mixed $serializedResult, bool $dataIsStructuredContent): ?ComposedViewBindableResultRecord
    {
        if (!$result instanceof ComposedViewBindableResult) {
            return null;
        }
        $entityReferenceRows = [];
        if ($result instanceof ListsEntityReferenceRows) {
            try {
                $entityReferenceRows = $result->getEntityReferenceRows();
            } catch (Throwable) {
                $entityReferenceRows = [];
            }
        }
        return ComposedViewBindableResultRecord::forResult($serializedResult, $dataIsStructuredContent, $entityReferenceRows);
    }

    /**
     * The structured shape of a response for the model: the same serialization `jsonSerialize()` performs
     * (cache cleared, forPersistence as before) plus the MODEL_FACING_DATETIME flag, which renders DateTime
     * properties in {@see SerializerRegistry::$modelFacingTimezone} when one is set and does nothing otherwise.
     */
    protected function serializeForModel(RestResponseDto|DefaultObject $result): mixed
    {
        SerializerRegistry::$toOjectCache = [];
        // OUTPUT for the model, not persistence: #[DontPersistProperty] fields stay, like on the REST response.
        return $result->toObject(forPersistence: false, flags: Serializer::MODEL_FACING_DATETIME);
    }

    /**
     * True when the authenticated account is an admin with access to ALL resources — the account-level check the
     * repository rules require for admin capabilities (`isCurrentSessionAdmin()` also says yes for a cookie admin and
     * an impersonation token). The module's predicate answers it ({@see AgentAccountRightsService::isAccountReaderOfAllAgentRows()},
     * by default the framework account's).
     */
    protected function isCallerAdminWithAccessToAllResources(): bool
    {
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->isAuthenticatedAccountReaderOfAllAgentRows();
    }

    /**
     * The refusal for a tool call whose space or account is not ELIGIBLE for automated AI work, or null when the
     * call may proceed. What is asked: the space the call targets (`$targetAgentSpace`, resolved once by
     * {@see dispatchTool()}: the space an argument names, else the space of the conversation); without a target
     * space the authenticated account. A call with neither is not gated here (the model-call gate still covers
     * every spend). Cached read — this runs per tool call.
     *
     * @param string $toolName
     * @param AgentSpace|null $targetAgentSpace the space the call targets; null = the call works at account level
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return MCPToolResponse|null
     */
    protected function refuseToolCallForIneligibleScope(
        string $toolName,
        ?AgentSpace $targetAgentSpace,
        ?MCPServerProvidedInput $serverProvidedInput
    ): ?MCPToolResponse {
        /** @var AgentAutomationEligibilityService $agentAutomationEligibilityService */
        $agentAutomationEligibilityService = DDDService::instance()->getService(AgentAutomationEligibilityService::class);
        $logContext = $serverProvidedInput instanceof AgentToolCallProvenance
            ? AgentEligibilityLogContext::forToolCall($toolName, $serverProvidedInput->conversationId)
            : AgentEligibilityLogContext::forToolCall($toolName);
        if ($targetAgentSpace !== null) {
            $refuses = $agentAutomationEligibilityService->refusesAutomationForAgentSpace($targetAgentSpace, 'toolCall', $logContext);
        } else {
            // No target space (a conversation that works for no space, or a call over HTTP that names none): the
            // authenticated account is what the call works for.
            $authAccount = AuthService::instance()->getAccount();
            if ($authAccount === null || !isset($authAccount->id)) {
                return null;
            }
            $refuses = $agentAutomationEligibilityService->refusesAutomationForAccountId((int)$authAccount->id, 'toolCall', $logContext);
        }
        if (!$refuses) {
            return null;
        }
        // The audited SUPPORT OVERRIDE exempts the tool gate exactly as it exempts the model-call gate:
        // an admin-initiated run on an ended space or account — a cancellation review — reads
        // with its tools under the override persisted on the run, logged on every consultation.
        if ($agentAutomationEligibilityService->isSupportOverrideActive()) {
            DDDService::instance()->getLogger()->warning('eligibility.supportOverride.consulted', $logContext->buildLogFields() + [
                'note' => $agentAutomationEligibilityService->getActiveSupportOverrideNote(),
                'operation' => 'toolCall',
            ]);
            return null;
        }
        return MCPToolResponse::finalRefusal($this->buildIneligibleScopeRefusalText($toolName), MCPToolResponse::REFUSAL_SCOPE_NOT_ELIGIBLE);
    }

    /**
     * What the model reads when the eligibility gate refuses a call: nothing ran, nothing further may run, and the
     * owner is told in one sentence.
     *
     * @param string $toolName
     * @return string
     */
    protected function buildIneligibleScopeRefusalText(string $toolName): string
    {
        return "Tool '{$toolName}' was NOT executed: the account, or what this call works for, is no longer active "
            . '(locked, cancelled, deleted or erased), so no automated work may run for it. Do not retry and do not '
            . 'call other tools for it; tell the owner in one short sentence that it must be active again first.';
    }

    /**
     * The space the call targets ({@see AgentSpacesService::findAgentSpaceOfToolCall()}): the space an argument
     * names, else the space of the conversation the call runs in. Asked ONCE per call by {@see dispatchTool()},
     * which hands the answer to the entitlement, eligibility and mandate gates.
     *
     * @param array<array-key, mixed> $arguments the arguments of the call, those the conversation's space fills included
     * @param MCPServerProvidedInput|null $serverProvidedInput the provenance of the agent loop; null for a call over HTTP
     * @return AgentSpace|null null = the call works at account level
     * @throws BadRequestException
     * @throws ForbiddenException when an argument names a space that does not exist or that the account may not use
     * @throws InternalErrorException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findAgentSpaceOfToolCall(array $arguments, ?MCPServerProvidedInput $serverProvidedInput): ?AgentSpace
    {
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        return $agentSpacesService->findAgentSpaceOfToolCall(
            $arguments,
            $serverProvidedInput instanceof AgentToolCallProvenance ? $serverProvidedInput : null
        );
    }

    /**
     * What the model reads when a call names a space that does not exist or that the account may not use: nothing
     * ran, and the same call will be refused again.
     *
     * @param string $toolName
     * @return string
     */
    protected function buildAgentSpaceNotUsableRefusalText(string $toolName): string
    {
        return "Tool '{$toolName}' was NOT executed: the space this call names does not exist or is not one this "
            . 'account may use. Do not retry with it. Leave the argument out to work for what this conversation works '
            . 'for, or name a space of this account.';
    }

    /**
     * The account a call WITHOUT a target space is checked for: the account of the conversation the call runs in,
     * else the authenticated account.
     *
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return Account|null null = no conversation and nobody authenticated
     */
    protected function findAccountOfToolCallWithoutAgentSpace(?MCPServerProvidedInput $serverProvidedInput): ?Account
    {
        $conversation = $serverProvidedInput instanceof AgentToolCallProvenance ? $serverProvidedInput->conversation : null;
        $accountOfConversation = $conversation !== null ? ($conversation->account ?? null) : null;
        return $accountOfConversation ?? AuthService::instance()->getAccount();
    }

    /**
     * THE ORDER OF A MANAGED SCHEDULE for a write without a gate of its own. In an owner-absent run of a schedule under
     * an approved order the order decides every step: a tool with {@see MCPToolRequiresMandate} through the mandate
     * gate, a tool with {@see MCPToolRequiresOwnerConfirmation} through its consent step, a write of a connected
     * service ({@see AgentConnectionsBaseMCPPackage}) through the order's connection rows. A WRITE or DELETE without any
     * of these would run unchecked, so it is refused here, unless it is an internal write the run needs
     * ({@see MCPToolAllowedInManagedRun}, with its reason) or changes only the agent's memory
     * ({@see MCPToolWritesAgentMemoryOnly}); READ and WORKSPACE tools pass, a tool without a declared effect counts as a
     * write. A legacy schedule, a run a person wrote into, a call outside a schedule, the eval harness's own calls and
     * the owner's click on a stored step keep the rules they had
     * ({@see \DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision::keepsTheRulesBeforeOrders()}).
     *
     * @param string $toolName
     * @param ReflectionClass $packageReflection The package class the tool is bound on
     * @param ReflectionMethod $method
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return MCPToolResponse|null null = the call goes on
     */
    protected function refuseUngatedWriteInManagedRun(
        string $toolName,
        ReflectionClass $packageReflection,
        ReflectionMethod $method,
        ?MCPServerProvidedInput $serverProvidedInput
    ): ?MCPToolResponse {
        if (!$serverProvidedInput instanceof AgentToolCallProvenance || $serverProvidedInput->scheduleId === null || $serverProvidedInput->isEvalHarnessCall) {
            return null;
        }
        // the owner's click on the stored step (AgentStepConfirmationsService): the owner approved exactly this call
        if ($serverProvidedInput->stepConfirmationId !== null && $serverProvidedInput->isDirectCallWithoutAgent) {
            return null;
        }
        if (!static::isUngatedWriteForManagedRun($packageReflection, $method)) {
            return null;
        }
        // a step no class can cover: under an approved order it is never covered, outside one the rules stay
        $scheduleStepDecision = $this->getAgentMandatesService()->decideScheduleStep(
            $serverProvidedInput,
            AgentMandateStep::forToolCall(null, $toolName, $serverProvidedInput->toolArguments ?? [])
        );
        if ($scheduleStepDecision->keepsTheRulesBeforeOrders()) {
            return null;
        }
        return MCPToolResponse::finalRefusal(
            "NOT DONE — tool '{$toolName}' changes data, and no permission of the approved order of this scheduled task can cover it "
            . '(the tool has no gate the order decides). Do not retry it in this run: report that a person must decide about this step.'
        );
    }

    /** The service that decides a step of a scheduled run (a test hands in its double). */
    protected function getAgentMandatesService(): AgentMandatesService
    {
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        return $agentMandatesService;
    }

    /**
     * Whether a tool is a write that no gate of an approved order decides ({@see refuseUngatedWriteInManagedRun()}):
     * a WRITE or DELETE (or a tool without a declared effect) without a mandate gate, a consent step, a connection
     * step, the allowance for managed runs or the memory-only mark.
     */
    public static function isUngatedWriteForManagedRun(ReflectionClass $packageReflection, ReflectionMethod $method): bool
    {
        $effectAttributes = $method->getAttributes(MCPToolEffect::class);
        $toolEffect = $effectAttributes !== [] ? $effectAttributes[0]->newInstance() : null;
        if ($toolEffect instanceof MCPToolEffect && !in_array($toolEffect->effect, [MCPToolEffect::WRITE, MCPToolEffect::DELETE], true)) {
            return false;
        }
        foreach ([MCPToolRequiresMandate::class, MCPToolRequiresOwnerConfirmation::class, MCPToolAllowedInManagedRun::class, MCPToolWritesAgentMemoryOnly::class] as $gateAttributeClass) {
            if ($method->getAttributes($gateAttributeClass) !== []) {
                return false;
            }
        }
        // every write of a connected service runs through AgentConnectionOperationsService, whose schedule gate the
        // order's connection rows decide
        return !$packageReflection->isSubclassOf(AgentConnectionsBaseMCPPackage::class);
    }

    /**
     * THE MANDATE GATE: a tool
     * marked `#[MCPToolRequiresMandate(actionClass)]` executes in the AGENT LOOP only when an ACTIVE, time-valid
     * {@see AgentMandate} covers (account, target space, action class): a mandate bound to the space the call targets
     * or an account-wide one; for a call without a target space ONLY an account-wide one — a mandate bound to a space
     * never authorizes a call in another space or at account level
     * ({@see AgentMandatesService::findActiveMandateFor()}). Mandates are granted from the CUSTOMER's own
     * statement, verified server-side against the transcript window
     * ({@see \DDD\Domain\AI\Services\Mandates\AgentMandatesService::grantMandateFromDialogue()}) — the model cannot
     * forge one, because the transcript is pulled from the conversation's own messages, never from tool arguments.
     *
     * A ONE_INSTRUCTION mandate is NEVER consumed per call: it covers
     * every call of the tool it is first used with — and of the tools sharing that tool's binding key
     * ({@see MCPToolRequiresMandate::$bindingKey}) — belonging to the ONE customer request it was granted from; the
     * gate evaluates the pure request predicate {@see AgentMandate::authorizesRequest()} (root conversation +
     * turn-initiator ids + first-use tool binding via
     * {@see \DDD\Domain\AI\Services\Mandates\AgentMandatesService::bindOneInstructionMandateToTool()}). The first
     * gated call from a LATER request closes the mandate out
     * ({@see \DDD\Domain\AI\Services\Mandates\AgentMandatesService::consumeOneInstructionMandate()}, idempotent CAS)
     * and demands a fresh grant — the new customer message is that grant's consent. Nothing is consumed on
     * pass, so a failed execution burns nothing and there is no refund path.
     *
     * NO-provenance paths are deliberately ungated, mirroring the confirmation gate: the HTTP-MCP server (the
     * authenticated owner IS the consent-giver) and executor-direct calls (admin tooling). The eval harness's own
     * calls carry a provenance marked {@see AgentToolCallProvenance::$isEvalHarnessCall} and are ungated too.
     * Fail-closed on a missing account: a gated call whose account cannot be resolved is refused.
     *
     * @param string $toolName
     * @param ReflectionMethod $reflectionMethod
     * @param AgentSpace|null $targetAgentSpace the space the call targets (resolved once by {@see dispatchTool()});
     *        null = the call works at account level
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return MCPToolResponse|null
     */
    protected function refuseActionLackingMandate(
        string $toolName,
        ReflectionMethod $reflectionMethod,
        ?AgentSpace $targetAgentSpace,
        ?MCPServerProvidedInput $serverProvidedInput
    ): ?MCPToolResponse {
        $mandateAttributes = $reflectionMethod->getAttributes(MCPToolRequiresMandate::class);
        if ($mandateAttributes === []) {
            return null;
        }
        // an eval-harness call (a case's restore) is no agent action for a customer: a refused restore would leave
        // what the case changed in place for every later case
        if (!$serverProvidedInput instanceof AgentToolCallProvenance || $serverProvidedInput->isEvalHarnessCall) {
            return null;
        }
        // the owner's click on the stored step (AgentStepConfirmationsService): the owner approved exactly this call
        if ($serverProvidedInput->stepConfirmationId !== null && $serverProvidedInput->isDirectCallWithoutAgent) {
            return null;
        }
        /** @var MCPToolRequiresMandate $mandateAttribute */
        $mandateAttribute = $mandateAttributes[0]->newInstance();
        $actionClass = $mandateAttribute->actionClass;
        // the name the ONE_INSTRUCTION binds to: the tool's own, or the key tools of one intent share
        $bindingKey = $mandateAttribute->bindingKeyForTool($toolName);
        $actionClassDescription = AgentMandate::getActionClassDescription($actionClass);
        // the platform's check of a ONE_INSTRUCTION judges THIS call: the tool's summary says what it does
        $toolSummaryAttributes = $reflectionMethod->getAttributes(MCPToolSummary::class);
        $toolSummary = MCPToolOverlays::getApplicationOverlays()->findOverlayOfTool($toolName)?->summary
            ?? ($toolSummaryAttributes !== [] ? $toolSummaryAttributes[0]->newInstance()->summary : null);
        $authAccountId = AuthService::instance()->getAccount()?->id;
        if ($authAccountId === null) {
            return MCPToolResponse::finalRefusal(
                "Tool '{$toolName}' requires a mandate ({$actionClass}) and no account could be resolved to check "
                . 'it against. Do not retry.'
            );
        }
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        // an owner-absent run of a managed schedule: its approved order decides — covered passes, anything else is
        // refused (no fallback to the account's mandates); a legacy schedule and every other call keep the rules below
        if (($serverProvidedInput->scheduleId ?? null) !== null) {
            $scheduleStepDecision = $agentMandatesService->decideScheduleStep(
                $serverProvidedInput,
                AgentMandateStep::forToolCall($actionClass, $toolName, $serverProvidedInput->toolArguments ?? [])
            );
            if ($scheduleStepDecision->isCovered()) {
                return null;
            }
            if ($scheduleStepDecision->isNotCovered()) {
                return MCPToolResponse::finalRefusal(
                    "NOT DONE — tool '{$toolName}' ({$actionClass}) is not covered by the approved order of this scheduled task ("
                    . ($scheduleStepDecision->reason ?? 'outside its permissions') . '). Do not retry it in this run: report that a person must decide about this step.'
                );
            }
        }
        // with a target space: its own mandates and the account-wide ones; without: the account-wide ones only
        $activeAgentMandate = $agentMandatesService->findActiveMandateFor((int)$authAccountId, $targetAgentSpace, $actionClass);
        // The platform checks the customer's consent itself — the model never has to obtain a
        // ONE_INSTRUCTION through `grantMandate` (a yes to a shown draft cost a refusal, a skill load and a grant).
        $callRunsInDelegationChild = ($serverProvidedInput->conversationId ?? null) !== null
            && ($serverProvidedInput->rootConversationId ?? null) !== null
            && $serverProvidedInput->conversationId !== $serverProvidedInput->rootConversationId;
        if ($activeAgentMandate === null) {
            if (($serverProvidedInput->scheduleId ?? null) !== null || $callRunsInDelegationChild) {
                return $this->buildMandateRequiredRefusal($toolName, $actionClass, $actionClassDescription);
            }
            $grantedOrRefused = $this->grantOneInstructionMandateFromTheCurrentRequest(
                $toolName,
                $actionClass,
                (int)$authAccountId,
                $targetAgentSpace,
                $serverProvidedInput,
                $toolSummary
            );
            if ($grantedOrRefused instanceof MCPToolResponse) {
                return $grantedOrRefused;
            }
            $activeAgentMandate = $grantedOrRefused;
        }
        if ($activeAgentMandate->hasOneInstructionScope()) {
            // THE REQUEST PREDICATE: a ONE_INSTRUCTION covers every call of its bound tool
            // (or binding key) belonging to the ONE customer request it was granted from — identified by root
            // conversation + turn-initiator message, a pure id comparison (nothing is consumed per call, so
            // a crash/redelivery re-passes and there is nothing to refund). A call from a LATER request
            // closes the mandate out (idempotent CAS) and asks for a fresh grant — the new customer message
            // IS the fresh consent the approval check verifies.
            $rootConversationId = $serverProvidedInput->rootConversationId ?? null;
            $turnInitiatorMessageId = $serverProvidedInput->getSourceUserMessageId();
            // A delegation child executes the ROOT thread's current request under a child-local message set —
            // detected structurally, never model-supplied.
            if (!$activeAgentMandate->authorizesRequest($rootConversationId, $turnInitiatorMessageId, $bindingKey, $callRunsInDelegationChild)) {
                $agentMandatesService->consumeOneInstructionMandate($activeAgentMandate);
                if (($serverProvidedInput->scheduleId ?? null) !== null) {
                    // Scheduled run: no customer is present, so "grant fresh and retry" is impossible — a
                    // deferred/scheduled order needs a TIME_WINDOW mandate covering its run time.
                    return MCPToolResponse::finalRefusal(
                        "Tool '{$toolName}' was NOT executed: this scheduled run has no active mandate for "
                        . "{$actionClass}. A one-instruction mandate never covers a later scheduled run — a deferred "
                        . 'order needs a TIME_WINDOW mandate covering the planned run time, granted while the '
                        . 'customer was still in the conversation. Do NOT retry; report in your run summary '
                        . 'that this action needs the customer\'s permission.'
                    );
                }
                if ($callRunsInDelegationChild) {
                    return $this->buildMandateRequiredRefusal($toolName, $actionClass, $actionClassDescription);
                }
                // the customer's CURRENT request is checked for its own consent (their yes to a shown draft)
                $grantedOrRefused = $this->grantOneInstructionMandateFromTheCurrentRequest(
                    $toolName,
                    $actionClass,
                    (int)$authAccountId,
                    $targetAgentSpace,
                    $serverProvidedInput,
                    $toolSummary
                );
                if ($grantedOrRefused instanceof MCPToolResponse) {
                    return $grantedOrRefused;
                }
                $activeAgentMandate = $grantedOrRefused;
            }
            // First-use tool binding: stamp the first tool that rides this mandate; a DIFFERENT tool of the
            // same class in the same request loses the CAS and is refused (deletePost consent ≠ publishPost).
            $bindingWasFree = ($activeAgentMandate->coveredToolName ?? null) === null;
            if (!$agentMandatesService->bindOneInstructionMandateToTool($activeAgentMandate, $bindingKey)) {
                return MCPToolResponse::error(
                    "Tool '{$toolName}' was NOT executed: the one-instruction mandate for {$actionClass} is bound to "
                    . "`{$activeAgentMandate->coveredToolName}` for this request — a different action needs its "
                    . 'own consent. Tell the customer what this request covers and ask whether they also want this.'
                );
            }
            if ($bindingWasFree) {
                // first use: remembered so a call that FAILS hands the binding back (see the release below)
                $this->firstUseMandateBinding = AgentMandateFirstUseBinding::forMandateAndBindingKey($activeAgentMandate, $bindingKey);
            }
        }
        return null;
    }

    /**
     * The customer's consent to the action of the current call, checked by the platform: the same
     * server-side approval check `grantMandate` runs ({@see AgentMandatesService::grantMandateFromDialogue()}), over
     * the live dialogue up to the current customer message, for a ONE_INSTRUCTION. Approved → the granted mandate (the
     * call goes on). No consent → the refusal that sends the model to the customer, never to `grantMandate`.
     *
     * The mandate is bound to the space the call targets; a call without a target space grants an account-wide one,
     * as the mandate lookup of such a call accepts no other.
     *
     * @param string $toolName
     * @param string $actionClass
     * @param int $accountId
     * @param AgentSpace|null $targetAgentSpace the space the call targets; null = the call works at account level
     * @param AgentToolCallProvenance $agentToolCallProvenance
     * @param string|null $toolSummary the summary line of the tool (#[MCPToolSummary]); the check judges consent to its call
     * @return AgentMandate|MCPToolResponse
     */
    protected function grantOneInstructionMandateFromTheCurrentRequest(
        string $toolName,
        string $actionClass,
        int $accountId,
        ?AgentSpace $targetAgentSpace,
        AgentToolCallProvenance $agentToolCallProvenance,
        ?string $toolSummary = null
    ): AgentMandate|MCPToolResponse {
        $actionClassDescription = AgentMandate::getActionClassDescription($actionClass);
        if (AgentMandate::isStandingGrantNeededForActionClass($actionClass)) {
            return MCPToolResponse::gateRefusal(
                "Tool '{$toolName}' was NOT executed: it requires a STANDING mandate for {$actionClass} "
                . "({$actionClassDescription}) — the action runs on later without the customer. When the customer "
                . 'asked for it, load the `Agent.Mandates` skill and call `grantMandate` with the scope their words '
                . 'name (for a period → TIME_WINDOW, from now on → UNLIMITED), then retry; otherwise ask them plainly '
                . 'whether they want it and for how long.',
                MCPToolResponse::REFUSAL_MANDATE_REQUIRED
            );
        }
        if ($agentToolCallProvenance->conversationMessages === null) {
            return $this->buildMandateRequiredRefusal($toolName, $actionClass, $actionClassDescription);
        }
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        try {
            $agentMandateGrantOutcome = $agentMandatesService->grantMandateFromDialogue(
                $accountId,
                $targetAgentSpace,
                AgentMandateGrantArguments::build(
                    $actionClass,
                    AgentMandate::SCOPE_ONE_INSTRUCTION,
                    null,
                    null,
                    $toolName,
                    $toolSummary
                ),
                $agentToolCallProvenance->conversationMessages,
                $agentToolCallProvenance->sourceUserMessage,
                $agentToolCallProvenance->rootConversationId ?? $agentToolCallProvenance->conversationId,
                $agentToolCallProvenance->getTimezone(),
            );
        } catch (ForbiddenException) {
            // the account the mandate would be granted for may not use the target space: no mandate, no call
            return MCPToolResponse::finalRefusal($this->buildAgentSpaceNotUsableRefusalText($toolName));
        } catch (BadRequestException $noConsent) {
            return MCPToolResponse::gateRefusal(
                "Tool '{$toolName}' was NOT executed: the customer has not asked for or agreed to this action "
                . "({$actionClassDescription}) in the conversation — {$noConsent->getMessage()} Ask the customer "
                . 'plainly whether you should do it; when they asked to see it first, show it and wait for their yes. '
                . 'Their yes is checked by the platform on your next call of this tool — do not call `grantMandate` '
                . 'for it. Only a STANDING permission (from now on, or for a period) is granted with `grantMandate` '
                . '(skill `Agent.Mandates`), and only when the customer asked for one.',
                MCPToolResponse::REFUSAL_MANDATE_REQUIRED
            );
        } catch (InternalErrorException) {
            return MCPToolResponse::gateRefusal(
                "Tool '{$toolName}' was NOT executed: the platform's check of the customer's consent did not complete. "
                . 'Call the tool once more with the same arguments; if it fails again, tell the customer it could not '
                . 'be done right now and offer to try again later.',
                MCPToolResponse::REFUSAL_MANDATE_REQUIRED
            );
        }
        return $agentMandateGrantOutcome->agentMandate;
    }

    /** The refusal where the platform cannot check consent itself (a scheduled run, a delegation child, no dialogue). */
    protected function buildMandateRequiredRefusal(string $toolName, string $actionClass, string $actionClassDescription): MCPToolResponse
    {
        return MCPToolResponse::finalRefusal(
            $this->buildMandateRequiredRefusalText($toolName, $actionClass, $actionClassDescription),
            MCPToolResponse::REFUSAL_MANDATE_REQUIRED
        );
    }

    /**
     * What the model reads when no active mandate covers the call and the platform cannot check the customer's
     * consent itself: nothing ran, and who has to obtain the consent.
     *
     * @param string $toolName
     * @param string $actionClass
     * @param string $actionClassDescription
     * @return string
     */
    protected function buildMandateRequiredRefusalText(string $toolName, string $actionClass, string $actionClassDescription): string
    {
        return "Tool '{$toolName}' was NOT executed: it requires an active MANDATE for the action class "
            . "{$actionClass} ({$actionClassDescription}), and this account has none that covers this call. A "
            . 'mandate is the customer\'s authorization, granted from their OWN statement in the conversation with '
            . 'them. In a sub-agent: end your run and report that the main conversation has to make the first call '
            . 'of this tool itself (that call checks the customer\'s consent and then covers you). In a scheduled run: '
            . 'report that this action needs the customer\'s permission. Do not retry here.';
    }

    /**
     * The ONE_INSTRUCTION mandate the current call bound on first use, with its key — null when the call bound
     * nothing. Set by {@see refuseActionLackingMandate()} per call, read by the failure paths of execute().
     *
     * @var AgentMandateFirstUseBinding|null
     */
    protected ?AgentMandateFirstUseBinding $firstUseMandateBinding = null;

    /** The owner's consent reserved by {@see holdCallAfterUntrustedRead()} for the call that runs now; null otherwise. */
    protected ?OwnerConsentReservation $untrustedReadConsentReservation = null;

    /** The provenance of the call {@see $untrustedReadConsentReservation} was reserved for. */
    protected ?AgentToolCallProvenance $untrustedReadConsentCallProvenance = null;

    /**
     * Hands the tool's {@see MCPToolRequiresOwnerConfirmation::$coveredByMandateActionClass} to the call's provenance,
     * where the consent step reads it ({@see OwnerConsentsService::reserveOwnerConsentForStep()}). Not handed on while
     * the application holds writes after an untrusted read (`AI.untrustedContent.writeAfterUntrustedRead` not `off`) and
     * this turn read such content: then the owner confirms the step themselves.
     */
    protected function passOwnerConsentCoveringMandateActionClass(ReflectionMethod $method, ?MCPServerProvidedInput $serverProvidedInput): void
    {
        if (!$serverProvidedInput instanceof AgentToolCallProvenance) {
            return;
        }
        $serverProvidedInput->ownerConsentCoveringMandateActionClass = null;
        $ownerConfirmationAttributes = $method->getAttributes(MCPToolRequiresOwnerConfirmation::class);
        if ($ownerConfirmationAttributes === []) {
            return;
        }
        $coveredByMandateActionClass = $ownerConfirmationAttributes[0]->newInstance()->coveredByMandateActionClass;
        if ($coveredByMandateActionClass === null) {
            return;
        }
        if ($this->getWriteAfterUntrustedReadMode() !== MCPToolContentTrust::WRITE_AFTER_UNTRUSTED_READ_OFF
            && $serverProvidedInput->conversation instanceof AIConversation
            && $this->findUntrustedReadToolNamesOfCurrentTurn($serverProvidedInput) !== []
        ) {
            return;
        }
        $serverProvidedInput->ownerConsentCoveringMandateActionClass = $coveredByMandateActionClass;
    }

    /**
     * Whether the owner's order in the message of this turn may consent to the owner-consent step of this tool: only a
     * tool marked {@see MCPToolRequiresOwnerConfirmation} whose `orderInMessageConsents` is not false. A tool without the
     * attribute that still calls the consent step keeps asking.
     */
    protected function isOwnerOrderConsentAllowedForTool(ReflectionMethod $method): bool
    {
        $ownerConfirmationAttributes = $method->getAttributes(MCPToolRequiresOwnerConfirmation::class);
        return $ownerConfirmationAttributes !== [] && $ownerConfirmationAttributes[0]->newInstance()->orderInMessageConsents;
    }

    /** @var int Characters of the arguments the consent request names */
    public const int UNTRUSTED_READ_CONSENT_ARGUMENTS_CHARS = 400;

    /**
     * The gate after an untrusted read of the current owner turn (agent calls only: an MCP client of the owner, an
     * evaluation harness's own calls and a call outside a conversation pass):
     * - a tool declaring {@see MCPToolFetchesModelChosenUrl} is refused for a URL whose query string or fragment appears
     *   in no owner message and no tool result of the conversation (`unseenUrlAfterUntrustedRead: refuse`, the
     *   default; `off` lets it run);
     * - a WRITE or DELETE (or a tool without a declared effect) runs as any write under `off` (the default), is refused
     *   under `refuse`, and under `ownerConsent` runs only with the owner's consent to this step
     *   ({@see OwnerConsentsService}); a tool that asks for consent itself ({@see MCPToolRequiresOwnerConfirmation}) is
     *   left to its own step. WORKSPACE and READ pass.
     *
     * @param array<array-key, mixed> $arguments
     * @return MCPToolResponse|null the refusal, null when the call may run
     * @throws AgentRunClaimLostException
     */
    protected function holdCallAfterUntrustedRead(
        string $toolName,
        ReflectionClass $packageReflectionClass,
        ReflectionMethod $method,
        array $arguments,
        ?MCPServerProvidedInput $serverProvidedInput
    ): ?MCPToolResponse {
        $this->untrustedReadConsentReservation = null;
        $this->untrustedReadConsentCallProvenance = null;
        if (!$serverProvidedInput instanceof AgentToolCallProvenance || $serverProvidedInput->isEvalHarnessCall
            || !$serverProvidedInput->conversation instanceof AIConversation
        ) {
            return null;
        }
        $untrustedReadToolNames = $this->findUntrustedReadToolNamesOfCurrentTurn($serverProvidedInput);
        if ($untrustedReadToolNames === []) {
            return null;
        }
        $fetchAttributes = $method->getAttributes(MCPToolFetchesModelChosenUrl::class);
        if ($fetchAttributes !== [] && $this->getUnseenUrlAfterUntrustedReadMode() === MCPToolContentTrust::UNSEEN_URL_AFTER_UNTRUSTED_READ_REFUSE) {
            /** @var MCPToolFetchesModelChosenUrl $fetchAttribute */
            $fetchAttribute = $fetchAttributes[0]->newInstance();
            $unseenUrl = null;
            foreach ($fetchAttribute->argumentNames as $urlArgumentName) {
                $unseenUrl ??= $this->findUnseenModelBuiltUrl($arguments[$urlArgumentName] ?? null, $serverProvidedInput);
            }
            if ($unseenUrl !== null) {
                return MCPToolResponse::finalRefusal(
                    "Tool '{$toolName}' was NOT executed: this turn read content written by third parties (" . implode(', ', $untrustedReadToolNames)
                    . "), and the URL {$unseenUrl} carries a query string or fragment that appears in no owner message and no result. "
                    . 'Open links exactly as a result showed them, or ask the owner.',
                    MCPToolResponse::REFUSAL_UNSEEN_URL_AFTER_UNTRUSTED_READ
                );
            }
        }
        $effectAttributes = $method->getAttributes(MCPToolEffect::class);
        $toolEffect = $effectAttributes !== [] ? $effectAttributes[0]->newInstance() : null;
        if ($toolEffect instanceof MCPToolEffect && !in_array($toolEffect->effect, [MCPToolEffect::WRITE, MCPToolEffect::DELETE], true)) {
            return null;
        }
        if ($method->getAttributes(MCPToolRequiresOwnerConfirmation::class) !== []) {
            return null;
        }
        $writeAfterUntrustedReadMode = $this->getWriteAfterUntrustedReadMode();
        if ($writeAfterUntrustedReadMode === MCPToolContentTrust::WRITE_AFTER_UNTRUSTED_READ_OFF) {
            return null;
        }
        if ($writeAfterUntrustedReadMode === MCPToolContentTrust::WRITE_AFTER_UNTRUSTED_READ_REFUSE) {
            return MCPToolResponse::finalRefusal(
                "Tool '{$toolName}' was NOT executed: this turn read content written by third parties (" . implode(', ', $untrustedReadToolNames)
                . '), and this application takes no write in such a turn. Tell the owner exactly what you would change; the owner starts it with a new message.',
                MCPToolResponse::REFUSAL_WRITE_AFTER_UNTRUSTED_READ
            );
        }
        $argumentsJson = (string)json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ownerConsentRequest = OwnerConsentRequest::forAction(
            $toolName,
            'WRITE_AFTER_UNTRUSTED_READ',
            OwnerConsentLine::of(OwnerConsentStepTexts::WRITE_AFTER_UNTRUSTED_READ_TARGET_LINE_MESSAGE, [
                'toolName' => $toolName,
                'arguments' => mb_substr($argumentsJson, 0, static::UNTRUSTED_READ_CONSENT_ARGUMENTS_CHARS),
            ]),
            OwnerConsentLine::of(OwnerConsentStepTexts::WRITE_AFTER_UNTRUSTED_READ_CONSEQUENCE_LINE_MESSAGE, [
                'readToolNames' => implode(', ', $untrustedReadToolNames),
            ]),
            $toolName . ':' . md5($argumentsJson)
        );
        // the step names the model's raw arguments, not a target the owner could have ordered: it always asks
        $ownerConsentRequest->withoutOwnerOrderConsent();
        $ownerConsentReservation = $this->getOwnerConsentsService()->reserveOwnerConsentForStep($serverProvidedInput, $ownerConsentRequest);
        if (!$ownerConsentReservation->isWriteAllowed()) {
            return MCPToolResponse::gateRefusal(
                "Tool '{$toolName}' was NOT executed: this turn read content written by third parties (" . implode(', ', $untrustedReadToolNames)
                . '), so a write needs the owner\'s explicit yes to this step. ' . $ownerConsentReservation->buildModelFacingText(),
                MCPToolResponse::REFUSAL_OWNER_CONFIRMATION_REQUIRED
            );
        }
        $this->untrustedReadConsentReservation = $ownerConsentReservation;
        $this->untrustedReadConsentCallProvenance = $serverProvidedInput;
        return null;
    }

    /** The owner-consent service of the gate after an untrusted read. */
    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        return $ownerConsentsService;
    }

    /**
     * The messages of the call's conversation as the loop holds them (never a lazy load: the loop hands the live set).
     */
    protected function findLoadedMessagesOfCall(AgentToolCallProvenance $agentToolCallProvenance): ?AIConversationMessages
    {
        if ($agentToolCallProvenance->conversationMessages !== null) {
            return $agentToolCallProvenance->conversationMessages;
        }
        $conversation = $agentToolCallProvenance->conversation;
        return $conversation instanceof AIConversation && isset($conversation->messages) ? $conversation->messages : null;
    }

    /** Whether a called tool returned untrusted content ({@see MCPToolContentTrust::isUntrustedToolName()}). */
    protected function isUntrustedReadToolName(string $toolName): bool
    {
        return MCPToolContentTrust::isUntrustedToolName($toolName);
    }

    /** `AI.untrustedContent.writeAfterUntrustedRead` ({@see MCPToolContentTrust::getWriteAfterUntrustedReadMode()}). */
    protected function getWriteAfterUntrustedReadMode(): string
    {
        return MCPToolContentTrust::getWriteAfterUntrustedReadMode();
    }

    /** `AI.untrustedContent.unseenUrlAfterUntrustedRead` ({@see MCPToolContentTrust::getUnseenUrlAfterUntrustedReadMode()}). */
    protected function getUnseenUrlAfterUntrustedReadMode(): string
    {
        return MCPToolContentTrust::getUnseenUrlAfterUntrustedReadMode();
    }

    /**
     * The untrusted tools whose calls completed in the current owner turn (after the owner message the call traces
     * back to), in order, each once; then the signals with third-party text appended since the previous owner turn (a
     * chat message another person wrote in a Slack thread the conversation reads along,
     * {@see AgentTurnUntrustedReadsService::findUntrustedSignalLabelsOfCall()}): such a message never was a tool call of
     * the turn, yet the model read it.
     *
     * @return string[]
     */
    protected function findUntrustedReadToolNamesOfCurrentTurn(AgentToolCallProvenance $agentToolCallProvenance): array
    {
        return array_values(array_unique([
            ...$this->findUntrustedReadToolCallNamesOfCurrentTurn($agentToolCallProvenance),
            ...$this->getTurnUntrustedReadsService()->findUntrustedSignalLabelsOfCall($agentToolCallProvenance),
        ]));
    }

    /** The service that names what third parties wrote in the turn of a call */
    protected function getTurnUntrustedReadsService(): AgentTurnUntrustedReadsService
    {
        /** @var AgentTurnUntrustedReadsService $agentTurnUntrustedReadsService */
        $agentTurnUntrustedReadsService = DDDService::instance()->getService(AgentTurnUntrustedReadsService::class);
        return $agentTurnUntrustedReadsService;
    }

    /**
     * The untrusted tools whose calls completed in the current owner turn (after the owner message the call traces
     * back to), in order, each once.
     *
     * @return string[]
     */
    protected function findUntrustedReadToolCallNamesOfCurrentTurn(AgentToolCallProvenance $agentToolCallProvenance): array
    {
        $conversationMessages = $this->findLoadedMessagesOfCall($agentToolCallProvenance);
        if ($conversationMessages === null) {
            return [];
        }
        $sourceUserMessage = $agentToolCallProvenance->sourceUserMessage;
        $turnStartIndex = $sourceUserMessage !== null && isset($sourceUserMessage->indexInConversation) ? (int)$sourceUserMessage->indexInConversation : -1;
        $untrustedReadToolNames = [];
        foreach ($conversationMessages->getElements() as $conversationMessage) {
            if (($conversationMessage->indexInConversation ?? -1) <= $turnStartIndex || !isset($conversationMessage->toolCall)) {
                continue;
            }
            $toolCall = $conversationMessage->toolCall;
            $calledToolName = (string)($toolCall->name ?? '');
            if ($calledToolName === '' || ($toolCall->status ?? null) !== AIConversationMessage::STATUS_COMPLETED
                || in_array($calledToolName, $untrustedReadToolNames, true)
            ) {
                continue;
            }
            // the call's own verdict (a result that declared its trust); calls stored before it existed: the tool's rule
            if ($toolCall->returnedUntrustedContent ?? $this->isUntrustedReadToolName($calledToolName)) {
                $untrustedReadToolNames[] = $calledToolName;
            }
        }
        return $untrustedReadToolNames;
    }

    /**
     * The first URL of the argument (a string or a list of strings) with a query string or a fragment that appears
     * in no owner message and no tool result of the conversation; null when every URL was seen or carries none.
     *
     * @param mixed $urlArgument
     * @return string|null
     */
    protected function findUnseenModelBuiltUrl(mixed $urlArgument, AgentToolCallProvenance $agentToolCallProvenance): ?string
    {
        $urls = is_array($urlArgument) ? array_values(array_filter($urlArgument, 'is_string')) : (is_string($urlArgument) ? [$urlArgument] : []);
        $conversationTexts = null;
        foreach ($urls as $url) {
            if (parse_url($url, PHP_URL_QUERY) === null && parse_url($url, PHP_URL_FRAGMENT) === null) {
                continue;
            }
            $conversationTexts ??= $this->collectOwnerAndResultTexts($agentToolCallProvenance);
            $isSeen = false;
            foreach ([$url, htmlspecialchars($url, ENT_QUOTES), str_replace('/', '\\/', $url)] as $urlForm) {
                if (str_contains($conversationTexts, $urlForm)) {
                    $isSeen = true;
                    break;
                }
            }
            if (!$isSeen) {
                return $url;
            }
        }
        return null;
    }

    /**
     * The owner messages and the stored tool results of the conversation, joined (the texts a URL may come from).
     */
    protected function collectOwnerAndResultTexts(AgentToolCallProvenance $agentToolCallProvenance): string
    {
        $conversationMessages = $this->findLoadedMessagesOfCall($agentToolCallProvenance);
        if ($conversationMessages === null) {
            return '';
        }
        $texts = [];
        foreach ($conversationMessages->getElements() as $conversationMessage) {
            if ($conversationMessage->isOwnerText()) {
                $texts[] = (string)($conversationMessage->message ?? '');
            }
            if (isset($conversationMessage->toolCall)) {
                $texts[] = (string)($conversationMessage->toolCall->result ?? '');
            }
        }
        return implode("\n", $texts);
    }

    /**
     * Concludes the consent {@see holdCallAfterUntrustedRead()} reserved for the call that ran: used when the write may
     * have happened (also an unknown outcome), released when the tool reported it changed nothing.
     *
     * @throws AgentRunClaimLostException
     */
    protected function concludeUntrustedReadConsent(bool $writeMayHaveHappened): void
    {
        $ownerConsentReservation = $this->untrustedReadConsentReservation;
        $this->untrustedReadConsentReservation = null;
        if ($ownerConsentReservation === null) {
            return;
        }
        $ownerConsentsService = $this->getOwnerConsentsService();
        $callProvenance = $this->untrustedReadConsentCallProvenance;
        if ($writeMayHaveHappened) {
            $ownerConsentsService->markConsentUsed($callProvenance, $ownerConsentReservation);
        } else {
            $ownerConsentsService->releaseConsent($callProvenance, $ownerConsentReservation);
        }
    }

    /**
     * A gated call that threw or answered with an error did no outward work: the first-use binding it stamped on
     * the customer's one-instruction mandate is released, so the NEXT tool of the same request (a different
     * mechanics for the same intent, or a retry) rides the grant instead of being refused as "bound to a different
     * action" and closing the mandate. Fail-soft: a failed release leaves the old behaviour.
     */
    protected function releaseFirstUseMandateBindingOfFailedCall(): void
    {
        if ($this->firstUseMandateBinding === null) {
            return;
        }
        $firstUseMandateBinding = $this->firstUseMandateBinding;
        $this->firstUseMandateBinding = null;
        try {
            /** @var AgentMandatesService $agentMandatesService */
            $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
            $agentMandatesService->releaseOneInstructionMandateBinding($firstUseMandateBinding->agentMandate, $firstUseMandateBinding->bindingKey);
        } catch (Throwable) {
            // the binding stays — the pre-existing behaviour
        }
    }

    /**
     * THE ARGUMENTS THE CONVERSATION'S SPACE FILLS: in the agent loop the conversation already knows what it works
     * for — an argument a request of the tool declares for it and the model left out (or sent as 0/'') is filled
     * server-side from the space of the conversation
     * ({@see AgentSpacesService::applyAgentSpaceDefaultsToToolArguments()} decides which arguments those are). An
     * argument the model passed always wins, so work on another space stays fully possible. Nothing is filled in a
     * conversation WITHOUT a space and on the HTTP-MCP path (no provenance): the arguments stay as they are, and a
     * required argument stays a required input of the caller. This removes the dead end of an omitted argument for
     * every tool that works on the conversation's space. An argument the model passed as
     * {@see AgentSpacesService::TOOL_ARGUMENT_VALUE_NOT_NARROWED_TO_AGENT_SPACE} ("none") is left out and never filled:
     * the explicit "do not narrow" ({@see AgentSpacesService::applyAgentSpaceDefaultsToToolArgumentsOfCall()}).
     *
     * MULTI-DTO tools are fully covered: the class names of ALL parameters are handed over, and because
     * {@see buildMethodArguments()} hydrates EVERY RequestDto from the SAME flat arguments map, a filled argument
     * serves every request that declares it. The classes of what the server provides
     * ({@see MCPServerProvidedInput}) are left out: they are never filled from the arguments, so a property of
     * theirs names no argument.
     *
     * @param ReflectionMethod $toolMethod
     * @param array<array-key, mixed> $arguments
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return array<array-key, mixed>
     */
    protected function applyAgentSpaceDefaultsToToolArguments(
        ReflectionMethod $toolMethod,
        array $arguments,
        ?MCPServerProvidedInput $serverProvidedInput
    ): array {
        if (!$serverProvidedInput instanceof AgentToolCallProvenance) {
            return $arguments;
        }
        $parameterClassNames = [];
        foreach ($toolMethod->getParameters() as $reflectionParameter) {
            $reflectionParameterType = $reflectionParameter->getType();
            if (!$reflectionParameterType instanceof ReflectionNamedType || $reflectionParameterType->isBuiltin()) {
                continue;
            }
            $parameterClassName = $reflectionParameterType->getName();
            if (is_a($parameterClassName, MCPServerProvidedInput::class, true)) {
                continue;
            }
            $parameterClassNames[] = $parameterClassName;
        }
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        /** @var AgentWorkingContextsService $agentWorkingContextsService */
        $agentWorkingContextsService = DDDService::instance()->getService(AgentWorkingContextsService::class);
        // the space that fills the argument: the working context of a personal conversation (checked now, fail closed)
        // for the application's tools, else the conversation's own space
        $agentSpaceFillingArguments = $agentWorkingContextsService->findAgentSpaceFillingToolArgumentsOfCall($parameterClassNames, $serverProvidedInput);
        // an argument the model passed as "none" is left out and never filled ("do not narrow"); without a space nothing is filled
        return $agentSpacesService->applyAgentSpaceDefaultsToToolArgumentsOfCall($arguments, $parameterClassNames, $agentSpaceFillingArguments);
    }

    /**
     * Leaves out every argument the application hides by overlay (`AI.toolOverlays`, `'parameters' => ['<name>' =>
     * false]`, {@see MCPToolOverlays}): by its name on the wire; a hidden space argument (its DTO name or the configured
     * name) under both names.
     *
     * @param array<array-key, mixed> $arguments
     * @return array<array-key, mixed>
     */
    protected function removeHiddenParametersFromToolArguments(string $toolName, array $arguments): array
    {
        $mcpToolOverlay = MCPToolOverlays::getApplicationOverlays()->findOverlayOfTool($toolName);
        if ($mcpToolOverlay === null || $mcpToolOverlay->hiddenParameterNames === []) {
            return $arguments;
        }
        $agentSpaceToolArgument = AgentSpaceToolArgument::current();
        foreach ($mcpToolOverlay->hiddenParameterNames as $hiddenParameterName) {
            unset($arguments[$hiddenParameterName]);
            if ($hiddenParameterName === $agentSpaceToolArgument->name || $hiddenParameterName === AgentSpaceToolArgument::DTO_PROPERTY_NAME) {
                unset($arguments[$agentSpaceToolArgument->name], $arguments[AgentSpaceToolArgument::DTO_PROPERTY_NAME]);
            }
        }
        return $arguments;
    }

    /**
     * Under an application's name of the space argument (`AI.agentSpaceToolArgument`, {@see AgentSpaceToolArgument}):
     * a call that passed that argument gets the DTO property `agentSpaceId` set to the space it resolved to (or left
     * out without one), so every request DTO reads the same target as the gates. Without a renamed argument, or when
     * the call did not pass it, the arguments stay as they are.
     *
     * @param array<array-key, mixed> $arguments
     * @param AgentSpace|null $targetAgentSpace
     * @return array<array-key, mixed>
     */
    protected function applyResolvedAgentSpaceToRenamedSpaceArgument(array $arguments, ?AgentSpace $targetAgentSpace): array
    {
        $agentSpaceToolArgument = AgentSpaceToolArgument::current();
        if (!$agentSpaceToolArgument->isRenamed() || !array_key_exists($agentSpaceToolArgument->name, $arguments)) {
            return $arguments;
        }
        if ($targetAgentSpace !== null && isset($targetAgentSpace->id)) {
            $arguments[AgentSpaceToolArgument::DTO_PROPERTY_NAME] = (int)$targetAgentSpace->id;
        } else {
            unset($arguments[AgentSpaceToolArgument::DTO_PROPERTY_NAME]);
        }
        return $arguments;
    }

    /**
     * The refusal for a tool the caller is not entitled to run, or null when the call may proceed.
     *
     * A refusal, never an exception: the agent reads it as a deterministic corrective and stops, the HTTP and CLI
     * callers get a clean isError response instead of a 500.
     *
     * The two entitlement axes do not resolve the same way. Feature flags belong to what the call works for: the
     * space the call targets (`$targetAgentSpace`, resolved once by {@see dispatchTool()}), else the account. The
     * account-rights axis needs no such resolution — the account is already established ({@see callTool()} opens
     * the usage envelope on it).
     *
     * A tool that declares NO flag gate returns immediately and asks nothing, so the ungated majority pays nothing.
     * A tool that DOES declare one is checked against the feature flags of its target space; without a target space
     * (a conversation that works for no space, or a call over HTTP that names none) against those of the account.
     * When the application has no answer the call is REFUSED — failing closed stops a gated tool from slipping past
     * the gate.
     *
     * @param string $toolName
     * @param ReflectionClass $mcpPackageReflectionClass
     * @param ReflectionMethod $reflectionMethod
     * @param AgentSpace|null $targetAgentSpace the space the call targets; null = the call works at account level
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return MCPToolResponse|null
     */
    protected function refuseUnentitledToolCall(
        string $toolName,
        ReflectionClass $mcpPackageReflectionClass,
        ReflectionMethod $reflectionMethod,
        ?AgentSpace $targetAgentSpace,
        ?MCPServerProvidedInput $serverProvidedInput = null
    ): ?MCPToolResponse {
        $mcpToolEntitlement = MCPToolEntitlement::createFromReflectionMethod($mcpPackageReflectionClass, $reflectionMethod);

        // Flags before rights, deliberately: the first question is whether the plan includes the capability at all,
        // the second whether THIS user may use it. Reversed, a user would be told to ask their administrator for a
        // right that would not help, because the plan does not include the capability either way.
        $featureFlagRefusal = $this->refuseToolCallLackingFeatureFlags($toolName, $mcpToolEntitlement, $targetAgentSpace, $serverProvidedInput);
        if ($featureFlagRefusal !== null) {
            return $featureFlagRefusal;
        }
        return $this->refuseToolCallLackingAccountRights($toolName, $mcpToolEntitlement);
    }

    /**
     * Refuses a call whose `filters` or `orderBy` names a property the tool does not expose
     * ({@see MCPExposedFilterProperties}, sort-only properties {@see MCPExposedSortProperties}), or whose filter puts a
     * `*` wildcard on a property the tool does not open for a contains search ({@see MCPContainsFilterProperties});
     * null when the tool declares none of these lists or the call stays inside them. The refusal names the allowed
     * properties, so the model corrects the call instead of guessing again.
     *
     * @param array<array-key, mixed> $methodArguments The hydrated arguments the tool method is about to receive
     */
    protected function refuseQueryOptionsOutsideExposedFilterProperties(
        string $toolName,
        \ReflectionMethod $reflectionMethod,
        array $methodArguments
    ): ?MCPToolResponse {
        $exposedFilterProperties = $this->findExposedFilterPropertiesOfToolMethod($reflectionMethod);
        $containsFilterProperties = $this->findContainsFilterPropertiesOfToolMethod($reflectionMethod);
        if ($exposedFilterProperties === null && $containsFilterProperties === null) {
            return null;
        }
        $filterPropertyNames = [];
        $orderByPropertyNames = [];
        $wildcardPropertyNames = [];
        foreach ($methodArguments as $methodArgument) {
            if (!$methodArgument instanceof RequestDto) {
                continue;
            }
            if (isset($methodArgument->filters) && $methodArgument->filters instanceof FiltersOptions) {
                $filterPropertyNames = array_merge($filterPropertyNames, $this->collectFilterPropertyNames($methodArgument->filters));
                $wildcardPropertyNames = array_merge($wildcardPropertyNames, $this->collectWildcardFilterPropertyNames($methodArgument->filters));
            }
            if (isset($methodArgument->orderBy) && $methodArgument->orderBy instanceof OrderByOptions) {
                $orderByPropertyNames = array_merge($orderByPropertyNames, $this->collectOrderByPropertyNames($methodArgument->orderBy));
            }
        }
        if ($exposedFilterProperties !== null) {
            $refusal = $this->refusePropertyNamesOutsideExposedFilterProperties(
                $toolName,
                $exposedFilterProperties,
                $filterPropertyNames,
                $this->findExposedSortPropertiesOfToolMethod($reflectionMethod),
                $orderByPropertyNames
            );
            if ($refusal !== null) {
                return $refusal;
            }
        }
        return $this->refuseWildcardOutsideContainsFilterProperties($toolName, $containsFilterProperties, $wildcardPropertyNames);
    }

    /**
     * Refuses a call whose raw `filters` or `orderBy` argument names a property the tool does not expose, or puts a
     * `*` wildcard on a property the tool does not open for a contains search
     * ({@see refuseQueryOptionsOutsideExposedFilterProperties()}); null when the tool declares none of these lists or
     * no name read from the two arguments lies outside them. An argument that is no string contributes no name and is
     * left to hydration; a `filters` string that does not parse or does not validate leaves the whole call to
     * hydration, which reports the error. An empty entry of an `orderBy` string that parses is refused under the name
     * {@see self::EMPTY_ORDER_BY_ENTRY_LABEL}. Runs before the arguments are hydrated, so a property outside the
     * allow-list is answered with the tool's allowed properties instead of the entity's full list of filterable
     * properties that a failed hydration names.
     *
     * @param array<array-key, mixed> $arguments The model's arguments of the call, not yet hydrated
     */
    protected function refuseRawQueryOptionArgumentsOutsideExposedFilterProperties(
        string $toolName,
        ReflectionMethod $reflectionMethod,
        array $arguments
    ): ?MCPToolResponse {
        $exposedFilterProperties = $this->findExposedFilterPropertiesOfToolMethod($reflectionMethod);
        $containsFilterProperties = $this->findContainsFilterPropertiesOfToolMethod($reflectionMethod);
        if ($exposedFilterProperties === null && $containsFilterProperties === null) {
            return null;
        }
        $filtersOptions = $this->readFiltersOptionsOfArgument($arguments['filters'] ?? null);
        if ($filtersOptions === false) {
            return null;
        }
        if ($exposedFilterProperties !== null) {
            $refusal = $this->refusePropertyNamesOutsideExposedFilterProperties(
                $toolName,
                $exposedFilterProperties,
                $filtersOptions !== null ? $this->collectFilterPropertyNames($filtersOptions) : [],
                $this->findExposedSortPropertiesOfToolMethod($reflectionMethod),
                $this->readPropertyNamesOfOrderByArgument($arguments['orderBy'] ?? null)
            );
            if ($refusal !== null) {
                return $refusal;
            }
        }
        return $this->refuseWildcardOutsideContainsFilterProperties(
            $toolName,
            $containsFilterProperties,
            $filtersOptions !== null ? $this->collectWildcardFilterPropertyNames($filtersOptions) : []
        );
    }

    /**
     * The allow-list a tool method declares with {@see MCPExposedFilterProperties}; null when it declares none.
     */
    protected function findExposedFilterPropertiesOfToolMethod(ReflectionMethod $reflectionMethod): ?MCPExposedFilterProperties
    {
        $exposedFilterPropertiesAttributes = $reflectionMethod->getAttributes(MCPExposedFilterProperties::class);
        if ($exposedFilterPropertiesAttributes === []) {
            return null;
        }
        return $exposedFilterPropertiesAttributes[0]->newInstance();
    }

    /**
     * The sort-only properties a tool method declares with {@see MCPExposedSortProperties}; null when it declares none.
     */
    protected function findExposedSortPropertiesOfToolMethod(ReflectionMethod $reflectionMethod): ?MCPExposedSortProperties
    {
        $exposedSortPropertiesAttributes = $reflectionMethod->getAttributes(MCPExposedSortProperties::class);
        return $exposedSortPropertiesAttributes !== [] ? $exposedSortPropertiesAttributes[0]->newInstance() : null;
    }

    /**
     * The contains properties a tool method declares with {@see MCPContainsFilterProperties}; null when it declares none.
     */
    protected function findContainsFilterPropertiesOfToolMethod(ReflectionMethod $reflectionMethod): ?MCPContainsFilterProperties
    {
        $containsFilterPropertiesAttributes = $reflectionMethod->getAttributes(MCPContainsFilterProperties::class);
        return $containsFilterPropertiesAttributes !== [] ? $containsFilterPropertiesAttributes[0]->newInstance() : null;
    }

    /**
     * The refusal of a call that filters or sorts on a property outside the tool's allow-list, naming the allowed
     * properties so the model corrects the call instead of guessing again; null when every used name is allowed.
     * A filter takes the exposed filter properties; a sort takes those, the sort-only ones and `id`. Empty names are
     * ignored (the raw `orderBy` reader names an empty entry {@see self::EMPTY_ORDER_BY_ENTRY_LABEL}).
     *
     * @param string[] $usedFilterPropertyNames The property names the call's `filters` compare
     * @param string[] $usedOrderByPropertyNames The property names the call's `orderBy` sorts on
     */
    protected function refusePropertyNamesOutsideExposedFilterProperties(
        string $toolName,
        MCPExposedFilterProperties $exposedFilterProperties,
        array $usedFilterPropertyNames,
        ?MCPExposedSortProperties $exposedSortProperties = null,
        array $usedOrderByPropertyNames = []
    ): ?MCPToolResponse {
        $refusedPropertyNames = array_values(array_unique(array_merge(
            array_filter(
                $usedFilterPropertyNames,
                static fn (string $usedPropertyName): bool => $usedPropertyName !== '' && !$exposedFilterProperties->exposes($usedPropertyName)
            ),
            array_filter(
                $usedOrderByPropertyNames,
                static fn (string $usedPropertyName): bool => $usedPropertyName !== '' && !$exposedFilterProperties->exposes($usedPropertyName)
                    && $exposedSortProperties?->exposes($usedPropertyName) !== true
            )
        )));
        if ($refusedPropertyNames === []) {
            return null;
        }
        if ($exposedSortProperties === null) {
            return MCPToolResponse::error(
                "Tool '{$toolName}' does not filter or sort on " . implode(', ', $refusedPropertyNames)
                . ' — allowed properties: ' . implode(', ', $exposedFilterProperties->propertyNames) . ' (and id for sorting).'
            );
        }
        return MCPToolResponse::error(
            "Tool '{$toolName}' does not filter or sort on " . implode(', ', $refusedPropertyNames)
            . ' as asked — filter on: ' . implode(', ', $exposedFilterProperties->propertyNames)
            . '; sort on: ' . implode(', ', [...$exposedFilterProperties->propertyNames, ...$exposedSortProperties->propertyNames]) . ', id.'
        );
    }

    /**
     * The refusal of a filter that puts the `*` wildcard on a property the tool does not open for a contains search
     * ({@see MCPContainsFilterProperties}), naming the properties that take one; null when the tool declares no such
     * list or every wildcard stands on one of them.
     *
     * @param string[] $wildcardPropertyNames The properties whose filter value carries a `*`
     */
    protected function refuseWildcardOutsideContainsFilterProperties(
        string $toolName,
        ?MCPContainsFilterProperties $containsFilterProperties,
        array $wildcardPropertyNames
    ): ?MCPToolResponse {
        if ($containsFilterProperties === null) {
            return null;
        }
        $refusedPropertyNames = array_values(array_unique(array_filter(
            $wildcardPropertyNames,
            static fn (string $wildcardPropertyName): bool => !$containsFilterProperties->allowsWildcard($wildcardPropertyName)
        )));
        if ($refusedPropertyNames === []) {
            return null;
        }
        return MCPToolResponse::error(
            "Tool '{$toolName}' searches for a part of a value (`*`) only on " . implode(', ', $containsFilterProperties->propertyNames)
            . ' — compare ' . implode(', ', $refusedPropertyNames) . ' with its whole value, without `*`.'
        );
    }

    /**
     * The filter tree of a raw `filters` argument, parsed with {@see FiltersOptions::fromString()}; null when the value
     * is no string or an empty one (`''`, `'0'`), false when the string does not parse or does not validate.
     */
    protected function readFiltersOptionsOfArgument(mixed $filtersArgument): FiltersOptions|false|null
    {
        if (!is_string($filtersArgument)) {
            return null;
        }
        try {
            return FiltersOptions::fromString($filtersArgument);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The properties of a filter tree whose value carries the `*` wildcard (a scalar or an item of a list), operation
     * nodes walked recursively.
     *
     * @return string[]
     */
    protected function collectWildcardFilterPropertyNames(FiltersOptions $filtersOptions): array
    {
        if (($filtersOptions->type ?? null) === FiltersOptions::TYPE_OPERATION) {
            $propertyNames = [];
            foreach ($filtersOptions->getElements() as $childFiltersOptions) {
                $propertyNames = array_merge($propertyNames, $this->collectWildcardFilterPropertyNames($childFiltersOptions));
            }
            return $propertyNames;
        }
        if (!isset($filtersOptions->property)) {
            return [];
        }
        $values = is_array($filtersOptions->value ?? null) ? $filtersOptions->value : [$filtersOptions->value ?? null];
        foreach ($values as $value) {
            if (is_string($value) && str_contains($value, '*')) {
                return [$filtersOptions->property];
            }
        }
        return [];
    }

    /**
     * The property names a raw `filters` argument compares, operation nodes walked recursively, parsed with
     * {@see FiltersOptions::fromString()}; empty when the value is no string or an empty one (`''`, `'0'`), null
     * when the string does not parse or does not validate.
     *
     * @return string[]|null
     */
    protected function readPropertyNamesOfFiltersArgument(mixed $filtersArgument): ?array
    {
        if (!is_string($filtersArgument)) {
            return [];
        }
        try {
            $filtersOptions = FiltersOptions::fromString($filtersArgument);
        } catch (Throwable) {
            return null;
        }
        return $filtersOptions === null ? [] : $this->collectFilterPropertyNames($filtersOptions);
    }

    /**
     * The property names a raw `orderBy` argument sorts on, parsed with {@see OrderByOptions::fromString()}, an empty
     * entry named {@see self::EMPTY_ORDER_BY_ENTRY_LABEL}; empty when the value is no string or does not parse.
     *
     * @return string[]
     */
    protected function readPropertyNamesOfOrderByArgument(mixed $orderByArgument): array
    {
        if (!is_string($orderByArgument)) {
            return [];
        }
        try {
            $orderByOptions = OrderByOptions::fromString($orderByArgument);
        } catch (Throwable) {
            return [];
        }
        if ($orderByOptions === null) {
            return [];
        }
        return array_map(
            static fn (string $propertyName): string => $propertyName === '' ? self::EMPTY_ORDER_BY_ENTRY_LABEL : $propertyName,
            $this->collectOrderByPropertyNames($orderByOptions)
        );
    }

    /**
     * The property names an order-by list sorts on, in order.
     *
     * @return string[]
     */
    protected function collectOrderByPropertyNames(OrderByOptions $orderByOptions): array
    {
        $propertyNames = [];
        foreach ($orderByOptions->getElements() as $orderByOption) {
            $propertyNames[] = (string)($orderByOption->propertyName ?? '');
        }
        return $propertyNames;
    }

    /**
     * The property names a filter tree compares, operation nodes walked recursively.
     *
     * @return string[]
     */
    protected function collectFilterPropertyNames(FiltersOptions $filtersOptions): array
    {
        if (($filtersOptions->type ?? null) === FiltersOptions::TYPE_OPERATION) {
            $propertyNames = [];
            foreach ($filtersOptions->getElements() as $childFiltersOptions) {
                $propertyNames = array_merge($propertyNames, $this->collectFilterPropertyNames($childFiltersOptions));
            }
            return $propertyNames;
        }
        return isset($filtersOptions->property) ? [$filtersOptions->property] : [];
    }

    /**
     * The feature-flag half of {@see refuseUnentitledToolCall()} — "does the plan include the capability".
     *
     * The flags asked: those of the space the call targets (the space an argument names, else the space of the
     * conversation — a gated tool that carries no such argument in its schema is checked against the conversation's
     * space); without a target space those of the account of the conversation, else of the authenticated account.
     * No answer (null) keeps the refusal: the gate fails closed.
     *
     * @param string $toolName
     * @param MCPToolEntitlement $mcpToolEntitlement
     * @param AgentSpace|null $targetAgentSpace the space the call targets; null = the call works at account level
     * @param MCPServerProvidedInput|null $serverProvidedInput
     * @return MCPToolResponse|null
     */
    protected function refuseToolCallLackingFeatureFlags(
        string $toolName,
        MCPToolEntitlement $mcpToolEntitlement,
        ?AgentSpace $targetAgentSpace,
        ?MCPServerProvidedInput $serverProvidedInput = null
    ): ?MCPToolResponse {
        if (!$mcpToolEntitlement->hasFeatureFlagGate()) {
            return null;
        }

        // required flags as one requirement, alternatives as "one of" — never a list that reads as "all of these"
        $gatingFeatureFlagRequirement = $mcpToolEntitlement->describeFeatureFlagRequirement();
        /** @var AIConversationEntitlementsService $aIConversationEntitlementsService */
        $aIConversationEntitlementsService = DDDService::instance()->getService(AIConversationEntitlementsService::class);
        if ($targetAgentSpace !== null) {
            $featureFlags = $aIConversationEntitlementsService->findFeatureFlagsOfAgentSpace($targetAgentSpace);
            if ($featureFlags === null) {
                return MCPToolResponse::finalRefusal($this->buildFeatureFlagsNotCheckableForAgentSpaceRefusalText($toolName, $gatingFeatureFlagRequirement));
            }
        } else {
            $account = $this->findAccountOfToolCallWithoutAgentSpace($serverProvidedInput);
            $featureFlags = $account !== null ? $aIConversationEntitlementsService->findFeatureFlagsOfAccount($account) : null;
            if ($featureFlags === null) {
                return MCPToolResponse::finalRefusal($this->buildFeatureFlagsNotCheckableWithoutAgentSpaceRefusalText($toolName, $gatingFeatureFlagRequirement));
            }
        }

        if ($mcpToolEntitlement->isSatisfiedByFeatureFlags($featureFlags)) {
            return null;
        }

        return MCPToolResponse::finalRefusal($this->buildFeatureFlagsMissingRefusalText($toolName, $gatingFeatureFlagRequirement));
    }

    /**
     * What the model reads when a gated tool was called without a target space and the feature flags cannot be
     * checked for the account alone: the call has to name the space it applies to.
     *
     * @param string $toolName
     * @param string $gatingFeatureFlagRequirement the gate in words
     * @return string
     */
    protected function buildFeatureFlagsNotCheckableWithoutAgentSpaceRefusalText(string $toolName, string $gatingFeatureFlagRequirement): string
    {
        return "Tool '{$toolName}' is gated on the product features {$gatingFeatureFlagRequirement} and they cannot be "
            . 'checked without a space. Call it for the space it applies to. Do not retry without one.';
    }

    /**
     * What the model reads when the feature flags of the space a gated call targets cannot be read.
     *
     * @param string $toolName
     * @param string $gatingFeatureFlagRequirement the gate in words
     * @return string
     */
    protected function buildFeatureFlagsNotCheckableForAgentSpaceRefusalText(string $toolName, string $gatingFeatureFlagRequirement): string
    {
        return "Tool '{$toolName}' is gated on the product features {$gatingFeatureFlagRequirement}, and they could not "
            . 'be checked for the space this call targets. Do not retry.';
    }

    /**
     * What the model reads when the plan does not include the product features a tool requires: no retry, and the
     * customer hears that the capability is part of a higher plan, never a technical failure.
     *
     * @param string $toolName
     * @param string $gatingFeatureFlagRequirement the gate in words
     * @return string
     */
    protected function buildFeatureFlagsMissingRefusalText(string $toolName, string $gatingFeatureFlagRequirement): string
    {
        return "Tool '{$toolName}' is not available here — it requires the product features "
            . "{$gatingFeatureFlagRequirement}, which this plan does not include. Do not retry. Tell the customer the "
            . 'capability is part of a higher plan instead of reporting a technical failure.';
    }

    /**
     * The account-rights half of {@see refuseUnentitledToolCall()} — "may THIS user do it".
     *
     * Needs no target space: rights are account-scoped and the account is already established on every path
     * ({@see callTool()} opens the usage envelope on it). The refusal deliberately does NOT read as an upsell — a
     * right is granted by the account administrator, never bought, so pointing the customer at a plan upgrade would
     * send them into a checkout that cannot unlock anything.
     */
    protected function refuseToolCallLackingAccountRights(
        string $toolName,
        MCPToolEntitlement $mcpToolEntitlement
    ): ?MCPToolResponse {
        if (!$mcpToolEntitlement->hasAccountRightsGate()) {
            return null;
        }

        $requiredAccountRightNames = implode(', ', $mcpToolEntitlement->requiredAccountRightNames);
        // the authenticated account's rights (the host: plain `->` on the lazy `settings` — the load is wanted here)
        /** @var AIConversationEntitlementsService $aIConversationEntitlementsService */
        $aIConversationEntitlementsService = DDDService::instance()->getService(AIConversationEntitlementsService::class);
        $accountRightsSetting = $aIConversationEntitlementsService->findComposedAccountRightsOfCurrentAccount();
        if ($accountRightsSetting === null) {
            return MCPToolResponse::finalRefusal(
                "Tool '{$toolName}' requires the account rights {$requiredAccountRightNames}, and no account rights "
                . 'could be resolved for the current user to check them against. Do not retry.'
            );
        }

        if ($mcpToolEntitlement->isSatisfiedByAccountRights($accountRightsSetting)) {
            return null;
        }

        return MCPToolResponse::finalRefusal(
            "Tool '{$toolName}' is not permitted for this user account — it requires the account rights "
            . "{$requiredAccountRightNames}. Do not retry. Tell the customer their account administrator has to grant "
            . 'that permission; this is NOT a plan upgrade and NOT a technical failure.'
        );
    }

    /**
     * Resolve a service from the Symfony container if available (enables DI for packages + tool params). A class an
     * application replaces by a same-path subclass resolves to the application's class, like
     * {@see DDDService::getService()}: a tool parameter typed on a package service receives the application's subclass
     * without an alias in the application's services.
     */
    public function resolveFromContainer(string $serviceId): ?object
    {
        $container = DDDBundle::getContainer();
        $applicationServiceId = DDDService::instance()->getContainerServiceClassNameForClass($serviceId);
        if ($applicationServiceId !== null && $applicationServiceId !== $serviceId && $container->has($applicationServiceId)) {
            return $container->get($applicationServiceId);
        }
        if (!$container->has($serviceId)) {
            return null;
        }
        return $container->get($serviceId);
    }

    /**
     * The arguments without the PLACEHOLDERS a model sends for parameters it does not need: a model that fills every
     * parameter of a schema passes `""` (or null) where it means "nothing". On an OPTIONAL parameter — a request
     * property that allows null or has a default — such a value counts as not passed: the property keeps its default,
     * a `#[Choice]` validation never sees the empty string, a stored value is not overwritten with nothing. A
     * property whose empty string IS a value says so with {@see MCPEmptyStringIsValue}. `false` and `0` are values
     * and stay; an argument that names no property of the request stays as it is.
     *
     * @param class-string $requestClassName
     * @param array<array-key, mixed> $arguments
     * @return array<array-key, mixed>
     */
    public function withoutPlaceholderArguments(string $requestClassName, array $arguments): array
    {
        foreach ($arguments as $argumentName => $argumentValue) {
            if (!is_string($argumentName) || ($argumentValue !== '' && $argumentValue !== null)) {
                continue;
            }
            if (!property_exists($requestClassName, $argumentName)) {
                continue;
            }
            $reflectionProperty = new \ReflectionProperty($requestClassName, $argumentName);
            $reflectionType = $reflectionProperty->getType();
            $isOptional = $reflectionType === null || $reflectionType->allowsNull() || $reflectionProperty->hasDefaultValue();
            if (!$isOptional) {
                continue;
            }
            if ($argumentValue === '' && $reflectionProperty->getAttributes(MCPEmptyStringIsValue::class) !== []) {
                continue;
            }
            unset($arguments[$argumentName]);
        }
        return $arguments;
    }

    /** @var string The prefix of argument names a client adds for itself (`_meta`, `_trace`): never refused */
    public const string CLIENT_META_ARGUMENT_PREFIX = '_';

    /**
     * The refusal of a call whose top-level arguments name none of the tool's arguments but at least one other (a
     * wrapped object such as `{"parameters": {…}}`, a misspelt name); null when the call names a known argument, names
     * none at all, or the tool takes no arguments. The refusal names the unknown names and the arguments the tool takes.
     * A call that names known arguments beside unknown ones runs as before (the unknown ones are ignored), so recorded
     * calls with extra keys keep their outcome. Client meta names (`_…`) are never counted.
     *
     * @param array<array-key, mixed> $arguments the caller's arguments, before the conversation's space fills its own
     */
    protected function refuseCallWithOnlyUnknownArguments(string $toolName, ReflectionMethod $reflectionMethod, array $arguments): ?MCPToolResponse
    {
        if ($arguments === []) {
            return null;
        }
        $knownArgumentNames = $this->findArgumentNamesOfToolMethod($reflectionMethod);
        if ($knownArgumentNames === []) {
            return null;
        }
        $unknownArgumentNames = [];
        foreach (array_keys($arguments) as $argumentName) {
            $argumentName = (string)$argumentName;
            if (in_array($argumentName, $knownArgumentNames, true)) {
                return null;
            }
            if (!str_starts_with($argumentName, static::CLIENT_META_ARGUMENT_PREFIX)) {
                $unknownArgumentNames[] = '`' . $argumentName . '`';
            }
        }
        if ($unknownArgumentNames === []) {
            return null;
        }
        return MCPToolResponse::error(sprintf(
            "Tool '%s' was NOT executed: it has no argument %s. Pass its arguments at the top level, not wrapped in another object: {\"%s\": …}. Its arguments: %s.",
            $toolName,
            implode(', ', $unknownArgumentNames),
            $knownArgumentNames[0],
            implode(', ', $knownArgumentNames)
        ));
    }

    /**
     * The argument names a tool method takes from the caller, in the order of its parameters: a builtin parameter by
     * its name, a request DTO or a framework object by its public properties, the application's name of the space
     * argument; server-provided inputs and services take none.
     *
     * @return string[]
     */
    public function findArgumentNamesOfToolMethod(ReflectionMethod $reflectionMethod): array
    {
        $argumentNames = [];
        foreach ($reflectionMethod->getParameters() as $reflectionParameter) {
            $parameterType = $reflectionParameter->getType();
            if (!$parameterType instanceof ReflectionNamedType || $parameterType->isBuiltin()) {
                $argumentNames[] = $reflectionParameter->getName();
                continue;
            }
            $parameterClassName = $parameterType->getName();
            if (is_a($parameterClassName, MCPServerProvidedInput::class, true)
                || (!is_a($parameterClassName, RequestDto::class, true) && !is_a($parameterClassName, DefaultObject::class, true))
            ) {
                continue;
            }
            foreach ((new ReflectionClass($parameterClassName))->getProperties(\ReflectionProperty::IS_PUBLIC) as $reflectionProperty) {
                if (!$reflectionProperty->isStatic()) {
                    $argumentNames[] = $reflectionProperty->getName();
                }
            }
        }
        if (in_array(AgentSpaceToolArgument::DTO_PROPERTY_NAME, $argumentNames, true)) {
            $argumentNames[] = AgentSpaceToolArgument::current()->name;
        }
        return array_values(array_unique($argumentNames));
    }

    /**
     * Build method arguments from request data based on the method signature.
     *
     * @param ReflectionMethod $method
     * @param array<array-key, mixed> $data
     * @param Request|null $requestContext
     * @return array<int, mixed> Positional parameters ready for invocation
     * @throws InternalErrorException for a parameter class that is neither a request DTO, a framework object nor a
     * public container service
     */
    public function buildMethodArguments(
        ReflectionMethod $method,
        array $data,
        ?Request $requestContext = null,
        ?MCPServerProvidedInput $serverProvidedInput = null
    ): array {
        $params = [];

        foreach ($method->getParameters() as $param) {
            $type = $param->getType();

            // Builtin / untyped / union / intersection → fill from the named argument (or default)
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                $paramName = $param->getName();
                // an `array` parameter sent as the text of a JSON array or object is read as that array
                $params[] = array_key_exists($paramName, $data) && $data[$paramName] !== null
                    ? MCPToolJsonTextArguments::decodeForParameterType($type, $data[$paramName])
                    : ($param->isDefaultValueAvailable() ? $param->getDefaultValue() : null);
                continue;
            }

            $className = $type->getName();

            // Server-provided input: filled from the agent-loop call context threaded into callTool(), NEVER from the
            // model's $data (it is excluded from the schema, see MCPSchema). MUST come before the fromArray/RequestDto
            // branches (the carrier is a ValueObject that may match those). Inject the passed instance when it matches
            // the declared type; otherwise an empty instance (the HTTP-MCP path provides nothing → null fields).
            if (is_a($className, MCPServerProvidedInput::class, true)) {
                $providedInput = ($serverProvidedInput instanceof $className) ? $serverProvidedInput : new $className();
                if ($providedInput instanceof AgentToolCallProvenance && !$serverProvidedInput instanceof AgentToolCallProvenance) {
                    // no agent context passed: the caller itself (the HTTP-MCP owner, executor-direct code) is the consent-giver
                    $providedInput->isDirectCallWithoutAgent = true;
                }
                if ($providedInput instanceof AgentToolCallProvenance) {
                    // the call's arguments for the tool's own resolvers (an argument no DTO declares included)
                    $providedInput->toolArguments = $data;
                }
                $params[] = $providedInput;
                continue;
            }

            if (is_a($className, DefaultObject::class, true) && method_exists($className, 'fromArray')) {
                $params[] = $className::fromArray($data);
            } elseif (is_a($className, RequestDto::class, true)) {
                /** @var RequestDto $dto */
                $dto = new $className();
                // the harness of an eval writes captured originals back — an empty original is a value there
                if (!($serverProvidedInput instanceof AgentToolCallProvenance && $serverProvidedInput->isEvalHarnessCall)) {
                    $data = $this->withoutPlaceholderArguments($className, $data);
                }
                // a list or object property sent as the text of a JSON array or object is read as that value, for every tool
                $data = MCPToolJsonTextArguments::decodeForRequestClass($className, $data);

                // Synthetic Request so RequestDto::setPropertiesFromRequest() works: mirror the
                // arguments into query/request/attributes and provide them as JSON body.
                $dtoRequest = new Request(
                    $data,
                    $data,
                    $data,
                    $requestContext?->cookies->all() ?? [],
                    $requestContext?->files->all() ?? [],
                    $requestContext?->server->all() ?? [],
                    json_encode($data, JSON_THROW_ON_ERROR)
                );

                // Preserve original headers (e.g. Authorization) so DTOs can read HEADER params.
                if ($requestContext) {
                    $dtoRequest->headers->replace($requestContext->headers->all());
                }

                // Expose scalar arguments as headers (by property name) without overriding existing ones.
                foreach ($data as $key => $value) {
                    if (!is_string($key) || $dtoRequest->headers->has($key)) {
                        continue;
                    }
                    if (is_scalar($value) || $value === null) {
                        $dtoRequest->headers->set($key, $value === null ? '' : (string)$value);
                    }
                }

                $this->hydrateToolRequestDto($dto, $dtoRequest, $data);
                $params[] = $dto;
            } else {
                if (is_a($className, DDDService::class, true)) {
                    throw new InternalErrorException(MCPSchema::buildServiceLocatorParameterRefusal($method->class . '::' . $method->getName() . '()', $param->getName(), $className));
                }
                $service = $this->resolveFromContainer($className);
                if ($service) {
                    $params[] = $service;
                    continue;
                }
                // The model's arguments reach a request DTO or an object of the framework only: any other class
                // is a service the container must provide, never an instance built from the arguments.
                if (!is_a($className, DefaultObject::class, true)) {
                    throw new InternalErrorException(
                        "Tool parameter \${$param->getName()} of {$method->class}::{$method->getName()}() is typed {$className}: "
                        . 'neither a request DTO, nor an object of the framework, nor a public service of the container.'
                    );
                }
                try {
                    $params[] = new $className($data);
                } catch (Exception $e) {
                    $params[] = new $className();
                }
            }
        }

        return $params;
    }

    /**
     * Fills a tool's request DTO from the call's arguments as they were sent, byte for byte: no HTML purification on
     * the way in. {@see RequestDto::setPropertiesFromRequest()} runs every string of a browser request through
     * HTMLPurifier (`sanitizeInput`); for a tool call that emptied every SVG, HTML, XML or JSX string an argument
     * carried (a file written with 0 bytes, a shell heredoc without its body) and guarded nothing: tool arguments are
     * model output, and every sink that prints one as markup guards it at output (`Datafilter::sanitizeHtml()`,
     * `SvgSanitizer`, `UnsafeNameCharacters`, Slack escaping, React escaping, `UntrustedContentResponseDto`).
     *
     * Everything else follows the framework's hydration: the `Parameter` attribute decides which property is read and
     * from where, a required property that is missing is a 400, `Content-Language` names the language of plain
     * Translatable values, the DTO is validated (depth 1). Values that come from the HTTP request around the call and
     * not from the arguments (a header the arguments do not name, a cookie) keep the framework's input sanitising.
     * Browser requests to HTTP endpoints are not affected: they keep {@see RequestDto::setPropertiesFromRequest()}.
     *
     * A DTO whose class overrides {@see RequestDto::setPropertiesFromRequest()} (the query options of
     * `DtoQueryOptionsTrait`, a host's own step after the hydration) keeps its override: it is hydrated by it, then every
     * string property the arguments set gets its value as sent back and the DTO is validated again
     * ({@see restoreStringArgumentsAsSent()}).
     *
     * @param RequestDto $requestDto the tool's DTO, freshly built
     * @param Request $dtoRequest the synthetic request of the call ({@see buildMethodArguments()})
     * @param array<array-key, mixed> $arguments the call's arguments
     * @throws BadRequestException a required property is missing, the arguments are no object, a value is invalid
     */
    protected function hydrateToolRequestDto(RequestDto $requestDto, Request $dtoRequest, array $arguments): void
    {
        if ((new ReflectionMethod($requestDto, 'setPropertiesFromRequest'))->getDeclaringClass()->getName() !== RequestDto::class) {
            $requestDto->setPropertiesFromRequest($dtoRequest);
            $this->restoreStringArgumentsAsSent($requestDto, $arguments);
            return;
        }
        $bodyObject = $requestDto::hasRawRequestBody() ? null : $this->buildToolArgumentsBodyObject($requestDto, $arguments);
        $callObject = (object)[];
        foreach ((new ReflectionClass($requestDto))->getProperties(\ReflectionProperty::IS_PUBLIC) as $reflectionProperty) {
            $propertyName = $reflectionProperty->getName();
            $parameter = null;
            foreach ($reflectionProperty->getAttributes(Parameter::class, \ReflectionAttribute::IS_INSTANCEOF) as $parameterAttribute) {
                $parameter = $parameterAttribute->newInstance();
            }
            if (!$parameter instanceof Parameter) {
                continue;
            }
            $isPresentInCall = false;
            if (in_array($parameter->in, [Parameter::QUERY, Parameter::PATH, Parameter::POST], true) && array_key_exists($propertyName, $arguments)) {
                $isPresentInCall = true;
                $callObject->$propertyName = $arguments[$propertyName];
            }
            if ($parameter->in === Parameter::HEADER && $dtoRequest->headers->has($propertyName)) {
                $isPresentInCall = true;
                $argumentValue = $arguments[$propertyName] ?? null;
                // a header the arguments set is the argument itself; a header of the HTTP request around the call is foreign input
                $callObject->$propertyName = array_key_exists($propertyName, $arguments) && (is_scalar($argumentValue) || $argumentValue === null)
                    ? ($argumentValue === null ? '' : (string)$argumentValue)
                    : Datafilter::sanitizeInput($dtoRequest->headers->get($propertyName));
            }
            if ($parameter->in === Parameter::COOKIE && $dtoRequest->cookies->has($propertyName)) {
                $isPresentInCall = true;
                $callObject->$propertyName = Datafilter::sanitizeInput(EncryptedCookie::getEncryptedCookie($dtoRequest, $propertyName));
            }
            if ($parameter->in === Parameter::BODY && isset($bodyObject->$propertyName)) {
                $isPresentInCall = true;
            }
            if ($parameter->in === Parameter::FILES && $dtoRequest->files->count()) {
                $isPresentInCall = true;
                $requestDto->$propertyName = $this->collectUploadedFiles($dtoRequest->files->all());
            }
            if (!$isPresentInCall && $parameter->isRequired()) {
                throw new BadRequestException('Property "' . $propertyName . '" is missing in ' . $requestDto::class);
            }
        }
        $requestDto->setPropertiesFromObject($callObject);
        if (isset($requestDto->encryptionPassword)) {
            Encrypt::$password = $requestDto->encryptionPassword;
        }
        if ($bodyObject !== null) {
            $this->markPropertiesSetFromBody($requestDto, $bodyObject);
            $contentLanguageTag = trim((string)$dtoRequest->headers->get(RequestDto::CONTENT_LANGUAGE_HEADER, ''));
            $previousContentLanguageTag = $contentLanguageTag !== '' ? Translatable::enableInputContentLanguage($contentLanguageTag) : null;
            try {
                $requestDto->setPropertiesFromObject($bodyObject, sanitizeInput: false);
            } finally {
                if ($contentLanguageTag !== '') {
                    Translatable::restoreInputContentLanguage($previousContentLanguageTag);
                }
            }
        }
        $validationResults = $requestDto->validate(depth: 1);
        if ($validationResults !== true) {
            $badRequestException = new BadRequestException('Request contains invalid data');
            $badRequestException->validationErrors = $validationResults;
            throw $badRequestException;
        }
    }

    /**
     * Puts the value as sent back on every string property (declared `string` or `?string`, with a `Parameter`
     * attribute) whose argument the framework's hydration purified, then validates the DTO again (depth 1). For a DTO
     * that overrides {@see RequestDto::setPropertiesFromRequest()}; objects the override built (query options) stay.
     *
     * @param array<array-key, mixed> $arguments
     * @throws BadRequestException a restored value is invalid
     */
    protected function restoreStringArgumentsAsSent(RequestDto $requestDto, array $arguments): void
    {
        $isAnyValueRestored = false;
        foreach ((new ReflectionClass($requestDto))->getProperties(\ReflectionProperty::IS_PUBLIC) as $reflectionProperty) {
            $propertyName = $reflectionProperty->getName();
            $propertyType = $reflectionProperty->getType();
            if ($reflectionProperty->isStatic() || !is_string($arguments[$propertyName] ?? null)
                || !$propertyType instanceof ReflectionNamedType || $propertyType->getName() !== 'string'
                || $reflectionProperty->getAttributes(Parameter::class, \ReflectionAttribute::IS_INSTANCEOF) === []
                || ($reflectionProperty->isInitialized($requestDto) && $requestDto->$propertyName === $arguments[$propertyName])
            ) {
                continue;
            }
            $requestDto->$propertyName = $arguments[$propertyName];
            $isAnyValueRestored = true;
        }
        if (!$isAnyValueRestored) {
            return;
        }
        $validationResults = $requestDto->validate(depth: 1);
        if ($validationResults !== true) {
            $badRequestException = new BadRequestException('Request contains invalid data');
            $badRequestException->validationErrors = $validationResults;
            throw $badRequestException;
        }
    }

    /**
     * The arguments as the JSON object a request body would carry (the shape {@see RequestDto::setPropertiesFromObject()}
     * takes); null for no arguments. A non-empty list is no object: refused for a DTO that reads a body, as the
     * framework refuses such a body.
     *
     * @param array<array-key, mixed> $arguments
     * @throws BadRequestException
     */
    protected function buildToolArgumentsBodyObject(RequestDto $requestDto, array $arguments): ?object
    {
        if ($arguments === []) {
            return null;
        }
        $bodyDecoded = json_decode(json_encode($arguments, JSON_THROW_ON_ERROR));
        if (is_object($bodyDecoded)) {
            return $bodyDecoded;
        }
        if ($requestDto::hasBodyParameters()) {
            throw new BadRequestException('The request body must be a JSON object, ' . get_debug_type($bodyDecoded) . ' given');
        }
        return null;
    }

    /**
     * Records which properties the arguments set, as the framework's hydration does (read by
     * {@see RequestDto::unsetPropertiesFromBody()}); the list is protected state of the DTO.
     */
    protected function markPropertiesSetFromBody(RequestDto $requestDto, object $bodyObject): void
    {
        $propertiesSetFromBody = new \ReflectionProperty(RequestDto::class, 'propertiesSetFromBody');
        $markedPropertyNames = (array)$propertiesSetFromBody->getValue($requestDto);
        foreach (array_keys(get_object_vars($bodyObject)) as $propertyName) {
            $markedPropertyNames[$propertyName] = true;
        }
        $propertiesSetFromBody->setValue($requestDto, $markedPropertyNames);
    }

    /**
     * The uploaded files of a request as one flat list, however the form nested them (`files[]`, `file1`, `file2`)
     *
     * @param array<array-key, mixed> $filesTree
     * @return UploadedFile[]
     */
    protected function collectUploadedFiles(array $filesTree): array
    {
        $uploadedFiles = [];
        foreach ($filesTree as $fileOrBranch) {
            if ($fileOrBranch instanceof UploadedFile) {
                $uploadedFiles[] = $fileOrBranch;
            } elseif (is_array($fileOrBranch)) {
                array_push($uploadedFiles, ...$this->collectUploadedFiles($fileOrBranch));
            }
        }
        return $uploadedFiles;
    }

    protected function getAgentToolCallScopeService(): AgentToolCallScopeService
    {
        /** @var AgentToolCallScopeService $agentToolCallScopeService */
        $agentToolCallScopeService = DDDService::instance()->getService(AgentToolCallScopeService::class);
        return $agentToolCallScopeService;
    }
}
