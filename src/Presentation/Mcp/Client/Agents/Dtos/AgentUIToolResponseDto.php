<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\ClientTools\AgentScreenPicture;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseImageProvider;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResultDeclaresContentTrust;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of a UI tool of `Agent.UI`: lines written by the server (trusted), the client's content wrapped as
 * untrusted, and the closing lines. The content is cut at
 * {@see self::MAX_CONTENT_CHARS}, so no screen can flood the context.
 *
 * A result of server lines only (a refusal, a client that did not answer, a cap reached) declares itself trusted
 * ({@see isTrustedContent()}): its lines carry the next move for the model ("Take a key from listScreens", "Tell the
 * user to save or discard them"), which the tool-result screening would score as an instruction aimed at an AI and
 * remove — the whole result is screened when nothing in it is marked. A result with the client's screen text or a
 * picture of the screen keeps the tool's rule.
 */
class AgentUIToolResponseDto extends RestResponseDto implements LlmMarkdownRenderable, MCPToolResponsePlatformNoteProvider, MCPToolResponseImageProvider, MCPToolResultDeclaresContentTrust
{
    /** @var string The outcome codes a trusted line-only result may carry (the client's codes are upper-case words) */
    public const string TRUSTED_OUTCOME_PATTERN = '/^[A-Z][A-Z_]{0,63}$/';

    /**
     * @var int The most characters of client content in one result: half the answer's cap
     * ({@see \DDD\Domain\AI\Entities\ClientTools\AgentClientToolRequest::getMaxAnswerTextChars()}), the client's
     * `MAX_SCREEN_CHARS` (a contract spec compares them)
     */
    public const int MAX_CONTENT_CHARS = 12000;

    /** @var string The line that ends a cut content */
    public const string CONTENT_CUT_LINE = '… (cut at %d of %d characters; read one part with getCurrentScreen focus)';

    /** @var string[] Lines before the content, written by the server */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $lines = [];

    /** @var string|null What the client answered; wrapped as untrusted when it holds screen text */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $screenText = null;

    /** @var bool Whether the content is screen text (untrusted) or the application's own text */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $contentIsUntrusted = true;

    /** @var string[] Lines after the content, written by the server */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $closingLines = [];

    /** @var string|null The outcome (`OK`, `NO_BROWSER`, `UNSAVED_CHANGES`, …) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $outcome = null;

    /** @var AgentScreenPicture|null A picture of the screen (getCurrentScreen with format picture); rides as an image part, never in the text */
    protected ?AgentScreenPicture $screenPicture = null;

    public function setScreenPicture(?AgentScreenPicture $screenPicture): void
    {
        $this->screenPicture = $screenPicture;
    }

    public function getScreenPicture(): ?AgentScreenPicture
    {
        return $this->screenPicture;
    }

    /** @return ToolResultImage[] the screen picture as an inline tool picture; none without one */
    public function getResponseImages(): array
    {
        if ($this->screenPicture === null) {
            return [];
        }
        $toolResultImage = new ToolResultImage();
        $toolResultImage->base64Data = $this->screenPicture->base64Data;
        $toolResultImage->mimeType = $this->screenPicture->mimeType;
        $toolResultImage->width = $this->screenPicture->width;
        $toolResultImage->height = $this->screenPicture->height;
        $toolResultImage->byteSize = $this->screenPicture->byteSize;
        return [$toolResultImage];
    }

    /**
     * @return string
     */
    public function toLlmMarkdown(): string
    {
        $parts = $this->lines;
        $content = $this->screenText ?? '';
        if (trim($content) !== '') {
            $contentChars = mb_strlen($content);
            if ($contentChars > static::MAX_CONTENT_CHARS) {
                $content = mb_substr($content, 0, static::MAX_CONTENT_CHARS) . "\n" . sprintf(static::CONTENT_CUT_LINE, static::MAX_CONTENT_CHARS, $contentChars);
            }
            $parts[] = $this->contentIsUntrusted ? ToolResultUntrustedSegments::wrap('the user\'s screen', $content) : $content;
        }
        foreach ($this->closingLines as $closingLine) {
            $parts[] = $closingLine;
        }
        return implode("\n", $parts);
    }

    /**
     * @return string|null The reading rule when the result carries screen text
     */
    public function buildPlatformNoteForModel(): ?string
    {
        return $this->contentIsUntrusted && trim($this->screenText ?? '') !== '' ? ToolResultUntrustedSegments::READING_RULE : null;
    }

    /**
     * Trusted when the result holds the server's lines only: no screen text, no picture of the screen, and an outcome
     * code (named in a refusal line) of the client's code shape. With screen text the content's own flag decides
     * (`listScreens` answers the application's catalogue, `getCurrentScreen` the user's screen); a picture is untrusted.
     */
    public function isTrustedContent(): bool
    {
        if ($this->screenPicture !== null) {
            return false;
        }
        if (trim($this->screenText ?? '') !== '') {
            return !$this->contentIsUntrusted;
        }
        return $this->outcome === null || preg_match(static::TRUSTED_OUTCOME_PATTERN, $this->outcome) === 1;
    }
}
