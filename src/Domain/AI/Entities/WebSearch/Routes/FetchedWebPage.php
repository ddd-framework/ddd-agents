<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\AI\Entities\WebSearch\WebPageMarkdown;
use DDD\Domain\Base\Entities\ValueObject;
use stdClass;

/**
 * ONE web page as the page route of a host (`POST …/web/urlToMarkdown`,
 * {@see \DDD\Presentation\Api\Agents\WebSearch\Controller\WebResearchRoutesTrait}) answers it: its main content as
 * markdown, or why it could not be read. A failed page is an answer with `ok` false and its reason, never an HTTP
 * error. The reasons are the client's ({@see WebPageMarkdown}), so the agent reads them as it reads every other page.
 * The markdown is foreign text: the client marks it as untrusted when it hands it to the model
 * ({@see WebPageMarkdown::buildLlmMarkdown()}).
 */
class FetchedWebPage extends ValueObject
{
    /** The page was read. */
    public const string REASON_OK = 'OK';

    /** The URL is no public http(s) address (malformed, not http(s), private, loopback, internal): nothing was fetched. */
    public const string REASON_BLOCKED = WebPageMarkdown::REASON_BLOCKED;

    /** The host has no DNS record: no such website, or a typo. */
    public const string REASON_UNRESOLVABLE = WebPageMarkdown::REASON_UNRESOLVABLE;

    /** The page loaded but holds no readable text (a script-only page, a consent wall). */
    public const string REASON_NO_CONTENT = WebPageMarkdown::REASON_NO_CONTENT;

    /** The page did not answer within the time limit. */
    public const string REASON_TIMEOUT = WebPageMarkdown::REASON_TIMEOUT;

    /** The site is unreachable, answered with an error status, redirected too often or refused the reader. */
    public const string REASON_FETCH_FAILED = WebPageMarkdown::REASON_FETCH_FAILED;

    /** The address is no HTML or text page (a PDF, an image, a download). */
    public const string REASON_UNSUPPORTED_TYPE = WebPageMarkdown::REASON_UNSUPPORTED_TYPE;

    /** @var string[] Outcomes that hold for the cache time: the same request gives the same answer */
    public const array STABLE_REASONS = [self::REASON_OK, self::REASON_BLOCKED, self::REASON_UNRESOLVABLE, self::REASON_NO_CONTENT, self::REASON_UNSUPPORTED_TYPE];

    /** The line under a markdown that was cut at the page cap (or whose page was longer than the body cap). */
    public const string TRUNCATION_LINE = '[Page truncated at %s characters — the page continues beyond this point.]';

    /** @var string The URL as asked */
    public string $url = '';

    /** @var bool Whether the page was fetched and converted */
    public bool $ok = false;

    /** @var string One of the REASON_* constants */
    public string $reason = self::REASON_FETCH_FAILED;

    /** @var string|null The page title (one line of escaped markdown text); only on success */
    public ?string $title = null;

    /** @var string|null The main content as markdown, at most the page cap plus the truncation line; only on success */
    public ?string $markdown = null;

    /** @var string|null The URL that answered after the redirects and meta refreshes */
    public ?string $finalUrl = null;

    /** @var int|null The HTTP status of the final answer; null without an answer */
    public ?int $statusCode = null;

    /** @var bool Whether the markdown was cut (page cap, body cap or the converter's caps) */
    public bool $truncated = false;

    /** @var bool Whether the answer came from the route's own cache */
    public bool $cached = false;

    /**
     * @param string $url The URL asked
     * @param string $reason One of the REASON_* constants of a failure
     * @param int|null $statusCode The HTTP status of the answer, if any
     * @return static A page that could not be read
     */
    public static function fromFailure(string $url, string $reason, ?int $statusCode = null): static
    {
        $fetchedWebPage = new static();
        $fetchedWebPage->url = $url;
        $fetchedWebPage->ok = false;
        $fetchedWebPage->reason = $reason;
        $fetchedWebPage->statusCode = $statusCode;
        return $fetchedWebPage;
    }

    /**
     * @param stdClass $answerObject A page as {@see toAnswerObject()} wrote it (the route's cache)
     * @param string $url The URL as asked now
     * @return static|null The page marked as cached; null when the object is no page
     */
    public static function fromCachedAnswerObject(stdClass $answerObject, string $url): ?static
    {
        if (!is_string($answerObject->reason ?? null)) {
            return null;
        }
        $fetchedWebPage = new static();
        $fetchedWebPage->url = $url;
        $fetchedWebPage->ok = (bool)($answerObject->ok ?? false);
        $fetchedWebPage->reason = $answerObject->reason;
        $fetchedWebPage->title = is_string($answerObject->title ?? null) ? $answerObject->title : null;
        $fetchedWebPage->markdown = is_string($answerObject->markdown ?? null) ? $answerObject->markdown : null;
        $fetchedWebPage->finalUrl = is_string($answerObject->finalUrl ?? null) ? $answerObject->finalUrl : null;
        $fetchedWebPage->statusCode = is_int($answerObject->statusCode ?? null) ? $answerObject->statusCode : null;
        $fetchedWebPage->truncated = (bool)($answerObject->truncated ?? false);
        $fetchedWebPage->cached = true;
        return $fetchedWebPage;
    }

    /**
     * @return bool Whether the outcome may be cached
     */
    public function isStableOutcome(): bool
    {
        return in_array($this->reason, static::STABLE_REASONS, true);
    }

    /**
     * @return stdClass The page on the wire: `{url, ok, title, markdown, reason, finalUrl, statusCode, truncated, cached}`
     */
    public function toAnswerObject(): stdClass
    {
        $answerObject = new stdClass();
        $answerObject->url = $this->url;
        $answerObject->ok = $this->ok;
        $answerObject->title = $this->title;
        $answerObject->markdown = $this->markdown;
        $answerObject->reason = $this->reason;
        $answerObject->finalUrl = $this->finalUrl;
        $answerObject->statusCode = $this->statusCode;
        $answerObject->truncated = $this->truncated;
        $answerObject->cached = $this->cached;
        return $answerObject;
    }
}
