<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * A message of a turn as the trace carries it: the message that started the turn, or a text the assistant wrote in
 * it. The text is the stored one — widget blocks and line breaks kept, only the status-line marker of the model
 * removed — with credentials shortened ({@see RequestSnapshot::shortenSecretsInText()}) and cut at
 * {@see self::TEXT_MAX_CHARS} characters; a cut text says so ({@see $isTextCut}) and the whole text is read with the
 * per-message read of the audience. Built at the STEPS and at the DEBUG level alike: the owner of a conversation
 * reads these texts in the chat anyway.
 *
 * @phpstan-consistent-constructor
 */
class AgentTraceMessage extends ValueObject
{
    /** @var int Characters of one message text in the trace */
    public const int TEXT_MAX_CHARS = 20000;

    /** @var int Widget types of one message in the trace at most */
    public const int MAX_WIDGET_TYPES = 20;

    /** @var string The assistant wrote the text (the model, or the platform in the agent's name — see {@see $signalSource}) */
    public const string AUTHOR_KIND_ASSISTANT = 'ASSISTANT';

    /** @var int|null The id of the message */
    public ?int $messageId = null;

    /** @var int|null The position of the message (`indexInConversation`) */
    public ?int $messageIndex = null;

    /**
     * @var string|null Who wrote the message: one of the {@see AgentTurnTrace} INITIATOR_AUTHOR_* constants for the
     *     message that started a turn, {@see self::AUTHOR_KIND_ASSISTANT} for a text of the assistant
     */
    public ?string $authorKind = null;

    /** @var string The text as stored, credentials shortened, at most {@see self::TEXT_MAX_CHARS} characters */
    public string $text = '';

    /** @var int Characters of the whole text (after the credentials were shortened) */
    public int $textChars = 0;

    /** @var bool Whether {@see $text} was cut */
    public bool $isTextCut = false;

    /** @var DateTime|null When the message was written */
    public ?DateTime $createdAt = null;

    /**
     * @var string|null What marks the message: the source of a signal that started the turn, or the marker of a text
     *     the platform wrote in the agent's name (the text of a stopped turn, an owner report); null for a plain message
     */
    public ?string $signalSource = null;

    /**
     * @var bool|null A text of the assistant only: whether the model call that wrote it also issued tool calls — an
     *     interim text between two steps, not the answer of the turn
     */
    public ?bool $isInterim = null;

    /** @var string|null A text of the assistant only: the model that wrote it, in words */
    public ?string $modelLabel = null;

    /** @var string|null DEBUG, a text of the assistant only: the name of the model that wrote it */
    public ?string $modelName = null;

    /** @var string[]|null The types of the widget blocks the text holds, in order (an uploaded image, a marked element, a shown widget) */
    public ?array $widgetTypes = null;

    /**
     * @var AgentTraceWidgets|null An answer only: the widgets it shows, in order, each with its type, its title and
     *     its message; the payload at the DEBUG level only (cut, credentials shortened)
     */
    public ?AgentTraceWidgets $widgets = null;

    /**
     * @var bool|null An owner message only: true when it arrived while a turn ran ({@see $arrivedDuringTurnNumber}), so
     *     it started no turn of its own at that moment
     */
    public ?bool $isQueuedDuringRun = null;

    /** @var int|null An owner message that arrived while a turn ran: the number of that turn */
    public ?int $arrivedDuringTurnNumber = null;

    /**
     * @var int|null An owner message that arrived while a turn ran: the number of the turn that took it up: the turn
     *     it arrived in, or the next one when the loop started a turn for it. Null while no turn has taken it up yet.
     */
    public ?int $handledInTurnNumber = null;

    /** @var int|null An owner message that arrived while a turn ran: the note of the platform that handed it to the model */
    public ?int $foldSignalMessageId = null;

    /**
     * @var AgentTraceChatDelivery|null For an answer of a conversation that runs in a chat channel: whether and when it
     *      reached the channel; null outside a channel
     */
    public ?AgentTraceChatDelivery $chatDelivery = null;

    /**
     * The message as the trace carries it, without the author and the model (the caller knows them).
     *
     * @param AIConversationMessage $message
     * @param int|null $maxChars Characters of the text at most; null = the whole text
     * @return static
     */
    public static function fromMessage(AIConversationMessage $message, ?int $maxChars = self::TEXT_MAX_CHARS): static
    {
        $agentTraceMessage = new static();
        $agentTraceMessage->messageId = $message->id ?? null;
        $agentTraceMessage->messageIndex = $message->indexInConversation ?? null;
        $agentTraceMessage->createdAt = $message->getCreatedTime();
        $agentTraceMessage->signalSource = $message->signalSource ?? null;
        $shownText = self::buildShownText((string)($message->message ?? ''), $maxChars);
        $agentTraceMessage->text = $shownText->text;
        $agentTraceMessage->textChars = $shownText->textChars;
        $agentTraceMessage->isTextCut = $shownText->isTextCut;
        if ($agentTraceMessage->text !== '') {
            $widgetTypes = $message->buildWidgetBlocks()->getWrittenWidgetTypes();
            $agentTraceMessage->widgetTypes = $widgetTypes !== [] ? array_slice($widgetTypes, 0, self::MAX_WIDGET_TYPES) : null;
        }
        return $agentTraceMessage;
    }

    /**
     * A stored text as the trace shows it: the status-line marker of the model removed, credentials shortened, cut at
     * `$maxChars` characters. Pure.
     *
     * @param string $storedText
     * @param int|null $maxChars null = never cut
     * @return AgentTraceShownText the shown text, the characters of the whole text, whether it was cut
     */
    public static function buildShownText(string $storedText, ?int $maxChars = self::TEXT_MAX_CHARS): AgentTraceShownText
    {
        if ($storedText === '') {
            return AgentTraceShownText::of('', 0, false);
        }
        $shownText = RequestSnapshot::shortenSecretsInText(AIConversationMessage::stripPreCallMessageMarker($storedText));
        $textChars = mb_strlen($shownText);
        $isTextCut = $maxChars !== null && $textChars > $maxChars;
        return AgentTraceShownText::of($isTextCut ? mb_substr($shownText, 0, $maxChars) : $shownText, $textChars, $isTextCut);
    }
}
