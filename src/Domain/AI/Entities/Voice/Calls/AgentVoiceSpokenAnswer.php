<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Voice\Calls;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Entities\Voice\Prompts\AgentVoiceAIPromptNames;
use DDD\Domain\AI\Entities\Voice\Prompts\AgentVoicePromptText;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The text a voice model may say for one backend answer of a call. A widget block and a code block (a fenced block of
 * any language: a code sample, a table of data, a widget fence with broken JSON) are never handed to the voice (the
 * stored chat row keeps them): the blocks are removed, and when nothing or only lead-in headings are left ("Here's the
 * weather:"), the voice says where the content is instead: in the chat on the caller's screen. English like every
 * hand-over to the voice; the voice model says it in the call language.
 *
 * The session worker passes the answer text and the medium of the call ({@see AgentVoiceCall::getChannelType()}).
 *
 * Override point of an application's subclass at the same path: where the caller finds the content on a further
 * medium of the application ({@see getShownOnlyInTheChatPromptName()}).
 */
class AgentVoiceSpokenAnswer extends ValueObject
{
    /** @var string The lead-in when a widget-only answer has none of its own. */
    public const string DEFAULT_LEAD_IN_LINE = 'Here it is';

    /** @var string The text handed to the voice model. */
    public string $spokenText;

    /** @var bool The answer's content is in widget blocks only: {@see $spokenText} says where the caller finds it. */
    public bool $isShownOnlyInTheChat;

    public function __construct(string $spokenText, bool $isShownOnlyInTheChat = false)
    {
        parent::__construct();
        $this->spokenText = $spokenText;
        $this->isShownOnlyInTheChat = $isShownOnlyInTheChat;
    }

    /**
     * The spoken answer of a backend answer text: its {@see AIConversationMessage::PRE_CALL_MESSAGE_MARKER}, widget
     * blocks and code blocks removed, or the "shown in the chat" sentence when nothing or only lead-in lines remain once
     * they are gone.
     */
    public static function fromAnswerText(string $answerText, string $channelType): static
    {
        // the loop's status marker is protocol, never speech
        $answerWidgetBlocks = WidgetBlocks::fromMarkdown(AIConversationMessage::stripPreCallMessageMarker($answerText));
        // the backticks a widget block's JSON ran into go with the block: left behind they would open a code fence
        $textWithoutWidgetBlocks = $answerWidgetBlocks->buildMarkdownWithoutBlocksAndTheirGluedClosers();
        $textWithoutBlocks = static::buildTextWithoutCodeBlocks($textWithoutWidgetBlocks);
        $answerCarriedBlocks = $answerWidgetBlocks->getWidgetJsons() !== [] || $textWithoutBlocks !== $textWithoutWidgetBlocks;
        $spokenText = trim($textWithoutBlocks);
        $leadInLines = $answerCarriedBlocks ? static::findLeadInLines($textWithoutBlocks) : [];
        if ($answerCarriedBlocks && ($spokenText === '' || $leadInLines !== [])) {
            return new static(
                static::buildSentenceShownOnlyInTheChat($leadInLines[0] ?? static::DEFAULT_LEAD_IN_LINE, $channelType),
                isShownOnlyInTheChat: true
            );
        }

        return new static($spokenText);
    }

    /**
     * `$text` without its fenced code blocks (CommonMark: an opener of three or more backticks or tildes with at most
     * three spaces of indent, closed by a line of at least as many of the same character; an unclosed fence runs to the
     * end), each block's lines replaced by one line break. A block is shown in the chat, never read aloud.
     */
    public static function buildTextWithoutCodeBlocks(string $text): string
    {
        if (!str_contains($text, '```') && !str_contains($text, '~~~')) {
            return $text;
        }
        $keptLines = [];
        $openFence = null;
        // split at line feeds only: a text without a fence comes back byte for byte
        foreach (explode("\n", $text) as $line) {
            if ($openFence === null) {
                if (preg_match('/^ {0,3}(`{3,}|~{3,})([^\r\n]*)\r?$/', $line, $fenceOpener) === 1
                    && !($fenceOpener[1][0] === '`' && str_contains($fenceOpener[2], '`'))
                ) {
                    $openFence = $fenceOpener[1];
                    $keptLines[] = '';
                    continue;
                }
                $keptLines[] = $line;
                continue;
            }
            if (preg_match('/^ {0,3}' . preg_quote($openFence[0], '/') . '{' . strlen($openFence) . ',}[ \t]*\r?$/', $line) === 1) {
                $openFence = null;
            }
        }
        return implode("\n", $keptLines);
    }

    /**
     * The lines of the prose left beside the blocks when they only lead into them: every non-empty line ends with a
     * colon ("Here's the weather in New Rochelle:", also as `**…:**` or a `#` heading), repeats left out; a line of
     * fence backticks a block left behind is no prose. Empty when a line says more.
     *
     * @return string[]
     */
    protected static function findLeadInLines(string $proseWithoutBlocks): array
    {
        $leadInLines = [];
        foreach (preg_split('/\R/u', $proseWithoutBlocks) ?: [] as $proseLine) {
            $proseLine = trim(trim(ltrim(trim($proseLine), '# ')), '*_ ');
            if ($proseLine === '' || trim($proseLine, '`') === '') {
                continue;
            }
            if (!str_ends_with($proseLine, ':')) {
                return [];
            }
            $leadInLines[$proseLine] = $proseLine;
        }
        return array_values($leadInLines);
    }

    /** The lead-in without its colon, then where the caller finds the content. */
    protected static function buildSentenceShownOnlyInTheChat(string $leadInLine, string $channelType): string
    {
        return AgentVoicePromptText::forName(
            static::getShownOnlyInTheChatPromptName($channelType),
            ['LEAD_IN' => rtrim($leadInLine, " :")]
        );
    }

    /**
     * The prompt of the sentence for an answer that is shown in the chat only. The base knows the application's
     * window, where the chat is on the caller's screen; an application with a further medium names its own prompt
     * for that medium here.
     */
    protected static function getShownOnlyInTheChatPromptName(string $channelType): string
    {
        return AgentVoiceAIPromptNames::APP_AI_VOICE_ANSWER_SHOWN_IN_THE_CHAT;
    }
}
