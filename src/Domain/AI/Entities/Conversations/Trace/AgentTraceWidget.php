<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A widget shown in the conversation, as the trace shows it: its type and who wrote it (a tool, the platform or the
 * model in its own text). The payload is built at the DEBUG level only; the chat renders the widget from the message.
 */
class AgentTraceWidget extends ValueObject
{
    /** @var string The model wrote the widget block into its own text */
    public const string EMITTED_BY_MODEL = 'model';

    /** @var int Characters of a widget payload in the trace */
    public const int PAYLOAD_MAX_CHARS = 8000;

    /** @var string[] The fields of a widget read as its title, in this order */
    public const array TITLE_FIELD_NAMES = ['title', 'headline', 'label', 'name', 'question'];

    /** @var string[] The fields of a widget read as its summary, in this order */
    public const array SUMMARY_FIELD_NAMES = ['summary', 'subtitle', 'description', 'text'];

    /** @var int Characters of the title of a widget in the trace */
    public const int TITLE_MAX_CHARS = 160;

    /** @var int Characters of the summary of a widget in the trace */
    public const int SUMMARY_MAX_CHARS = 300;

    /** @var int Field names of one widget in the trace at most */
    public const int MAX_FIELD_NAMES = 30;

    /** @var string|null The type of the widget as written */
    public ?string $type = null;

    /** @var int|null The message whose text holds the widget */
    public ?int $messageId = null;

    /** @var string|null The id of the WIDGET step of the widget ({@see AgentTraceStep::$stepId}) */
    public ?string $stepId = null;

    /** @var string|null Who wrote the widget: the name of the tool, the platform's reason, or {@see self::EMITTED_BY_MODEL} */
    public ?string $emittedBy = null;

    /** @var int The position of the block among the widget blocks of its message, from 0 */
    public int $ordinal = 0;

    /** @var bool Whether the block is a readable widget (false: malformed or of an unsupported syntax) */
    public bool $isValid = true;

    /** @var string|null The title of the widget: the first of its own fields `title`, `headline`, `label`, `name`, `question` that holds a text */
    public ?string $title = null;

    /** @var string|null What the widget says in short: the first of its own fields `summary`, `subtitle`, `description`, `text` that holds a text */
    public ?string $summary = null;

    /** @var string[]|null The names of the top-level fields of the block */
    public ?array $fieldNames = null;

    /** @var string|null DEBUG: the fields of the widget as JSON */
    public ?string $payloadJson = null;

    /** @var bool|null DEBUG: whether {@see $payloadJson} was cut */
    public ?bool $isPayloadCut = null;
}
