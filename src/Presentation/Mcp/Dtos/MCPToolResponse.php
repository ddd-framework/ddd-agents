<?php
declare(strict_types=1);

namespace DDD\Presentation\Mcp\Dtos;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewBindableResultRecord;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * MCP Tool Call Response
 * Encapsulates tool execution results in MCP format with content and structured data
 *
 * @phpstan-consistent-constructor
 */
class MCPToolResponse extends ValueObject
{
    /** @var array Content array with text/image/resource entries */
    public array $content = [];

    /** @var object|array|null Structured content payload for programmatic access */
    public object|array|null $structuredContent = null;

    /** @var bool Whether this response represents an error */
    public bool $isError = false;

    /** @var string The mandate gate refused: no active mandate for the action class (grant one, then call again). */
    public const string REFUSAL_MANDATE_REQUIRED = 'MANDATE_REQUIRED';

    /** @var string The owner-confirmation gate refused: the widget was not clicked yet (emit it, wait, call again). */
    public const string REFUSAL_OWNER_CONFIRMATION_REQUIRED = 'OWNER_CONFIRMATION_REQUIRED';

    /** The space or account the call works for is not eligible for automated AI work — locked, cancelled, deleted or erased. */
    public const string REFUSAL_SCOPE_NOT_ELIGIBLE = 'SCOPE_NOT_ELIGIBLE';

    /** A tool of the admin audience was called by an account that is not an admin with access to all resources. */
    public const string REFUSAL_ADMIN_ACCESS_REQUIRED = 'ADMIN_ACCESS_REQUIRED';

    /** The environment-wide write lock refused a tool that is no declared read (the process must not change data). */
    public const string REFUSAL_ENVIRONMENT_WRITE_LOCKED = 'ENVIRONMENT_WRITE_LOCKED';

    /** A write after an untrusted read of the same turn, refused for the turn (`writeAfterUntrustedRead: refuse`). */
    public const string REFUSAL_WRITE_AFTER_UNTRUSTED_READ = 'WRITE_AFTER_UNTRUSTED_READ';

    /** A fetch of a model-built URL (an unseen query string or fragment) after an untrusted read of the same turn. */
    public const string REFUSAL_UNSEEN_URL_AFTER_UNTRUSTED_READ = 'UNSEEN_URL_AFTER_UNTRUSTED_READ';

    /**
     * @var string|null Set when the executor's GATE refused the call BEFORE it ran (one of the REFUSAL_* consts).
     *      A gate refusal is a sanctioned "call again once the gate opens" — the loop's repeat guards must not count
     *      it as a no-progress repeat (a mandate refusal, a confirmation refusal and the authorized call made three
     *      identical calls and the guard swallowed the real one). Null for a real tool error and for success.
     */
    public ?string $refusalKind = null;

    /**
     * Whether this response is a FINAL refusal: the same call with the same arguments is refused the same way again (a
     * plan without the feature, a missing account right, a mandate a sub-agent or a scheduled run cannot obtain). The
     * agent loop answers an identical repeat of such a write in the same turn without running it and lets the next step
     * answer without tools. PROTECTED like the platform note: a platform fact for the loop, never part of the HTTP MCP
     * response.
     */
    protected bool $refusalIsFinal = false;

    public function isFinalRefusal(): bool
    {
        return $this->refusalIsFinal;
    }

    /**
     * Whether this response is a TEMPORARY refusal: nothing was run, and the same call can run later, once what refused
     * it changed (a limit of running work, a busy resource). The agent loop notes on such a call what the plan item it
     * belongs to owes ({@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationTaskPlanRecordService::appendPlanNoteToTemporarilyRefusedToolCall()})
     * and the checked stop names it. PROTECTED like the platform note: a platform fact for the loop, never part of the
     * HTTP MCP response. The repeat guards do not read it.
     */
    protected bool $refusalIsTemporary = false;

    public function isTemporaryRefusal(): bool
    {
        return $this->refusalIsTemporary;
    }

    /**
     * The seconds a temporary refusal named before the same call may run again (a busy service's `Retry-After`); null
     * for any other response. PROTECTED like {@see $refusalIsTemporary}: a platform fact for the loop.
     */
    protected ?int $refusalRetryAfterSeconds = null;

    /** The retry time a temporary refusal named ({@see $refusalRetryAfterSeconds}); null without one. */
    public function getRefusalRetryAfterSeconds(): ?int
    {
        return $this->refusalRetryAfterSeconds;
    }

    /**
     * @var array<string, int|float|string>|null The FACTS of a markdown-rendered result, extracted by the platform
     *      from the result's serialized shape: every number and state the result carries, keyed by path. PERSISTED
     *      with the result so the application's account record can preserve what a tool read, verbatim; NEVER on the
     *      model wire ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::toOpenAiToolResultArray()}
     *      strips it) — the model reads the markdown. Null when the result is structured already (it carries everything)
     *      or a plain text.
     */
    public ?array $preservedFacts = null;

    /**
     * @var array<array-key, mixed>|null The IDS of a markdown-rendered result at their paths
     *      ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolResultIdentifiers}: `entityId`, `note.id`). PERSISTED
     *      with the result, so a reader that addresses the result by path (the evaluation harness's `path`
     *      extractions) finds the ids the markdown names; NEVER on the model wire (stripped with `preservedFacts`).
     *      Null when the result is structured already (its `structuredContent` carries them) or carries no id.
     */
    public ?array $resultIdentifiers = null;

    /**
     * The tool's platform note for the model ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider}).
     * PROTECTED on purpose: the serializer writes only public fields into the stored result, and the note must never
     * be part of it (the injection screening reads the result).
     */
    protected ?string $platformNoteForModel = null;

    public function setPlatformNoteForModel(?string $platformNoteForModel): void
    {
        $this->platformNoteForModel = $platformNoteForModel !== null && trim($platformNoteForModel) !== '' ? $platformNoteForModel : null;
    }

    public function getPlatformNoteForModel(): ?string
    {
        return $this->platformNoteForModel;
    }

    /**
     * The widget type the tool's note dictates without a condition ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseDictatedWidgetTypeProvider}).
     * PROTECTED like the platform note: a platform fact for the agent loop, never part of the HTTP MCP response.
     */
    protected ?string $dictatedWidgetType = null;

    public function setDictatedWidgetType(?string $dictatedWidgetType): void
    {
        $this->dictatedWidgetType = $dictatedWidgetType !== null && $dictatedWidgetType !== '' ? $dictatedWidgetType : null;
    }

    public function getDictatedWidgetType(): ?string
    {
        return $this->dictatedWidgetType;
    }

    /**
     * @var string[] The file references of pictures this call made for the owner that it could not show itself (a call
     * in a child process beside the other calls of its response, a tool run of a delegate wave): the platform shows
     * them, with those of the other calls, in ONE picture gallery ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$galleryFileReferences}).
     * PROTECTED like the platform note.
     */
    protected array $galleryFileReferences = [];

    /** The title of that gallery as the call would have written it; null = the platform's */
    protected ?string $galleryTitle = null;

    /**
     * The pictures the turn shows for this call in the response's ONE gallery
     *
     * @param string[] $galleryFileReferences
     */
    public function setGalleryContribution(array $galleryFileReferences, ?string $galleryTitle = null): void
    {
        $this->galleryFileReferences = array_values(array_filter($galleryFileReferences, static fn (mixed $fileReference): bool => is_string($fileReference) && $fileReference !== ''));
        $this->galleryTitle = $galleryTitle !== null && trim($galleryTitle) !== '' ? trim($galleryTitle) : null;
    }

    /** @return string[] */
    public function getGalleryFileReferences(): array
    {
        return $this->galleryFileReferences;
    }

    public function getGalleryTitle(): ?string
    {
        return $this->galleryTitle;
    }

    /**
     * The trust the result declared for this call ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolResultDeclaresContentTrust});
     * null when it declared none (the tool's static rule applies). PROTECTED like the platform note.
     */
    protected ?bool $declaredTrustedContent = null;

    public function setDeclaredTrustedContent(?bool $declaredTrustedContent): void
    {
        $this->declaredTrustedContent = $declaredTrustedContent;
    }

    public function getDeclaredTrustedContent(): ?bool
    {
        return $this->declaredTrustedContent;
    }

    /**
     * What a bindable result keeps for a `ComposedView`
     * ({@see \DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewBindableResultRecord}).
     * PROTECTED like the platform note: the HTTP MCP response never carries it; the agent path folds it into the
     * persisted result ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService}).
     */
    protected ?ComposedViewBindableResultRecord $bindableResultRecord = null;

    public function setBindableResultRecord(?ComposedViewBindableResultRecord $bindableResultRecord): void
    {
        $this->bindableResultRecord = $bindableResultRecord;
    }

    public function getBindableResultRecord(): ?ComposedViewBindableResultRecord
    {
        return $this->bindableResultRecord;
    }

    /**
     * What the call did as typed facts for a reader ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseOutcomeProvider}).
     * PROTECTED like the platform note: the HTTP MCP response never carries it; the agent path stores it on the call.
     */
    protected ?ToolCallOutcome $toolCallOutcome = null;

    public function setToolCallOutcome(?ToolCallOutcome $toolCallOutcome): void
    {
        $this->toolCallOutcome = $toolCallOutcome;
    }

    public function getToolCallOutcome(): ?ToolCallOutcome
    {
        return $this->toolCallOutcome;
    }

    /**
     * @param array|string $content Content array or single text message
     * @param object|array|null $structuredContent Structured data payload
     * @param bool $isError Whether this is an error response
     */
    public function __construct(
        array|string $content = [],
        object|array|null $structuredContent = null,
        bool $isError = false
    )
    {
        parent::__construct();
        // If content is a string, wrap it in standard format
        if (is_string($content)) {
            $this->content = [
                ['type' => 'text', 'text' => $content]
            ];
        } else {
            $this->content = $content;
        }
        
        $this->structuredContent = $structuredContent;
        $this->isError = $isError;
    }

    /**
     * Create a successful tool response with data
     */
    public static function success(string $message, object|array|null $structuredContent = null): static
    {
        return new static(
            content: [
                ['type' => 'text', 'text' => $message],
            ],
            structuredContent: $structuredContent,
            isError: false
        );
    }

    /**
     * Create an ERROR tool response — a text message with the error flag set.
     */
    /** A GATE refusal: an error response the loop recognizes as "not executed, call again when the gate opens". */
    public static function gateRefusal(string $message, string $refusalKind): self
    {
        $response = self::error($message);
        $response->refusalKind = $refusalKind;
        return $response;
    }

    /**
     * A FINAL refusal ({@see isFinalRefusal()}): an error response the same call meets again. With `$refusalKind` it is
     * also a gate refusal ({@see gateRefusal()}) — the repeat guards keep not counting it.
     */
    public static function finalRefusal(string $message, ?string $refusalKind = null): self
    {
        $response = $refusalKind !== null ? self::gateRefusal($message, $refusalKind) : self::error($message);
        $response->refusalIsFinal = true;
        return $response;
    }

    /**
     * A TEMPORARY refusal ({@see isTemporaryRefusal()}): an error response for a call that ran nothing and can run later.
     * The message says what refused it and when it can run; the executor writes it without the failure prefix.
     */
    public static function temporaryRefusal(string $message): self
    {
        $response = self::error($message);
        $response->refusalIsTemporary = true;
        return $response;
    }

    /**
     * A TEMPORARY refusal that names when the same call may run again ({@see getRefusalRetryAfterSeconds()}): the loop
     * refuses an identical retry made sooner without running it.
     */
    public static function temporaryRefusalWithRetryAfter(string $message, int $retryAfterSeconds): self
    {
        $response = self::temporaryRefusal($message);
        $response->refusalRetryAfterSeconds = max(1, $retryAfterSeconds);
        return $response;
    }

    public static function error(string $message): static
    {
        return new static(
            content: [
                ['type' => 'text', 'text' => $message],
            ],
            isError: true
        );
    }

    /**
     * Add a text content item
     */
    public function addTextContent(string $text): self
    {
        $this->content[] = ['type' => 'text', 'text' => $text];
        return $this;
    }

    /**
     * Add an image content item. A DURABLE picture names its `$sourceStore` (the name a
     * {@see \DDD\Domain\AI\Entities\MCPPackages\ToolCallImageStore} package declares) + `$sourceImageId`, so the loop can
     * re-resolve it on later model calls; without them the image is inline — it rides once and is gone. `$isDurable`:
     * the store keeps the picture beyond its caches (the picture store's object store).
     */
    public function addImageContent(string $data, string $mimeType = 'image/png', ?string $sourceStore = null, ?string $sourceImageId = null, bool $isDurable = false): self
    {
        $imagePart = [
            'type' => 'image',
            'data' => $data,
            'mimeType' => $mimeType
        ];
        if ($sourceStore !== null && $sourceStore !== '' && $sourceImageId !== null && $sourceImageId !== '') {
            $imagePart['sourceStore'] = $sourceStore;
            $imagePart['sourceImageId'] = $sourceImageId;
            if ($isDurable) {
                $imagePart['isDurable'] = true;
            }
        }
        $this->content[] = $imagePart;
        return $this;
    }

    /**
     * Add a resource content item
     */
    public function addResourceContent(string $uri, string $mimeType = 'text/plain', ?string $text = null): self
    {
        $resource = [
            'type' => 'resource',
            'resource' => [
                'uri' => $uri,
                'mimeType' => $mimeType
            ]
        ];
        
        if ($text !== null) {
            $resource['resource']['text'] = $text;
        }
        
        $this->content[] = $resource;
        return $this;
    }
}
