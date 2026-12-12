<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\WebSearch;

use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\AI\Repo\Argus\WebSearch\ArgusWebPageMarkdown;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The url-to-markdown answer names the address the page was read from after its redirects (`finalUrl`): a page behind
 * a redirect to another page names that address inside the marks, never only the address asked for.
 */
class ArgusWebPageMarkdownFinalUrlTest extends UnitTestCase
{
    public function testAPageBehindARedirectNamesTheAddressItWasReadFromInsideTheMarks(): void
    {
        $argusWebPageMarkdown = new ArgusWebPageMarkdown();
        $argusWebPageMarkdown->url = 'https://shortener.example/x';
        $callResponseData = json_decode('{"status":"OK","data":{"page":{"url":"https://shortener.example/x","ok":true,"title":"Other","markdown":"Text of another site.","finalUrl":"https://other.example/page"}}}');
        $argusWebPageMarkdown->handleLoadResponse($callResponseData);

        self::assertSame('https://other.example/page', $argusWebPageMarkdown->finalUrl);
        self::assertSame('https://other.example/page', $argusWebPageMarkdown->findRedirectTargetUrl());
        $markedText = implode("\n", ToolResultUntrustedSegments::findSegmentsInText($argusWebPageMarkdown->buildLlmMarkdown(1000)));
        self::assertStringContainsString("# Other — https://shortener.example/x\nRead from https://other.example/page (the address redirected there)", $markedText);
    }

    public function testThePageItselfOrAnAnswerWithoutFinalUrlNamesNoRedirect(): void
    {
        $samePage = new ArgusWebPageMarkdown();
        $samePageResponse = json_decode('{"status":"OK","data":{"page":{"url":"https://example.com/a","ok":true,"title":"A","markdown":"Text.","finalUrl":"https://www.example.com/a/"}}}');
        $samePage->handleLoadResponse($samePageResponse);
        $withoutFinalUrl = new ArgusWebPageMarkdown();
        $withoutFinalUrlResponse = json_decode('{"status":"OK","data":{"page":{"url":"https://example.com/a","ok":true,"title":"A","markdown":"Text."}}}');
        $withoutFinalUrl->handleLoadResponse($withoutFinalUrlResponse);

        self::assertNull($samePage->findRedirectTargetUrl(), 'another spelling of the same page is no redirect');
        self::assertStringNotContainsString('Read from', $samePage->buildLlmMarkdown(1000));
        self::assertNull($withoutFinalUrl->finalUrl);
        self::assertNull($withoutFinalUrl->findRedirectTargetUrl());
    }
}
