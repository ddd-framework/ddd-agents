<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * Marks an #[MCPTool] method — or a whole MCPPackage — whose result carries content written by THIRD PARTIES and
 * fetched from outside (web page text, mentions, other parties' posts, comments on them): text an attacker can
 * place an instruction aimed at the agent into. The loop screens every COMPLETED result of such a
 * tool in the background with the decision model ({@see \DDD\Domain\AI\Services\Conversations\AgentToolResultScreeningService});
 * on a hit the stored result is replaced by a removal notice and the step is re-driven. The tool path never waits.
 *
 * Declare it only for content the owner did not write and the platform did not compose. Web search answers and
 * the feedback an application collects from the owner's customers are deliberately NOT marked.
 *
 *   #[MCPTool, MCPToolReturnsUntrustedContent('the raw text of any web page')]
 *   public function getWebPageAsMarkdown(...): ... {}
 *
 * `contentKind` picks the wording of the screening question ({@see \DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentToolResultInjectionDecision::buildQuestions()}):
 * {@see CONTENT_KIND_WEB_TEXT} (default) for text written for any reader; {@see CONTENT_KIND_CORRESPONDENCE} for
 * messages written to their human recipient (mails, calendar invitations), whose calls to action addressed to that
 * person (forward, pay, upload, click, reply) are ordinary and not counted as an injection. Read from the method's own
 * declaration; a package-wide declaration keeps the default.
 *
 *   #[MCPToolReturnsUntrustedContent('mails are written by third parties', contentKind: MCPToolReturnsUntrustedContent::CONTENT_KIND_CORRESPONDENCE)]
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
readonly class MCPToolReturnsUntrustedContent
{
    /** @var string Text written for any reader: web pages, posts, comments, documents (the default) */
    public const string CONTENT_KIND_WEB_TEXT = 'WEB_TEXT';

    /** @var string Messages written to their human recipient: mails, calendar invitations */
    public const string CONTENT_KIND_CORRESPONDENCE = 'CORRESPONDENCE';

    public const array CONTENT_KINDS = [self::CONTENT_KIND_WEB_TEXT, self::CONTENT_KIND_CORRESPONDENCE];

    public function __construct(public string $reason = '', public string $contentKind = self::CONTENT_KIND_WEB_TEXT)
    {
    }

    /** The content kind of the named tool's own declaration; {@see CONTENT_KIND_WEB_TEXT} without one or for an unknown kind */
    public static function findContentKindOfToolName(string $toolName): string
    {
        $untrustedContentDeclaration = MCPToolAttributeCatalog::getAttributeOfToolName($toolName, static::class);
        $contentKind = $untrustedContentDeclaration?->contentKind ?? self::CONTENT_KIND_WEB_TEXT;
        return in_array($contentKind, self::CONTENT_KINDS, true) ? $contentKind : self::CONTENT_KIND_WEB_TEXT;
    }
}
