<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\WebSearch;

use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\AI\Entities\WebSearch\WebPageExtract;
use DDD\Domain\AI\Entities\WebSearch\WebPageMarkdown;
use DDD\Domain\AI\Repo\Argus\WebSearch\ArgusWebPageExtract;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A page read for an extraction whose redirects led to another page: the reading, the label of its facts and the
 * extractor's SOURCE lines name the address the text was read from, inside the marks; an unread text names none.
 */
class WebPageExtractRedirectTargetTest extends UnitTestCase
{
    public function testAReadingOfARedirectedPageNamesTheAddressItWasReadFromInsideTheMarks(): void
    {
        $argusWebPageExtract = ArgusWebPageExtract::newInstance();
        $argusWebPageExtract->url = 'https://shortener.example/x';
        $argusWebPageExtract->extractionTask = 'the price';
        $argusWebPageExtract->applyTitleAndReadAddressOfPage($this->buildRedirectedPage(), true);
        $argusWebPageExtract->status = WebPageExtract::STATUS_FOUND;

        self::assertSame('Target', $argusWebPageExtract->title);
        self::assertSame('https://other.example/page', $argusWebPageExtract->readFromUrl);
        self::assertSame('other.example, Reading 1', $argusWebPageExtract->buildSourceLabel(1));
        $markedText = implode("\n", ToolResultUntrustedSegments::findSegmentsInText($argusWebPageExtract->buildLlmMarkdownBlock(1, 2400)));
        self::assertStringContainsString('Reading 1: Target — https://shortener.example/x (read from https://other.example/page, the address redirected there)', $markedText);
        self::assertStringContainsString("SOURCE: https://shortener.example/x\nREAD FROM: https://other.example/page", (string)$argusWebPageExtract->getUserContent());
    }

    public function testAPageWhoseTextIsNotReadNamesNoRedirectTarget(): void
    {
        $webPageExtract = WebPageExtract::fromUnreadablePage('https://shortener.example/x', null, 'blocked');

        $webPageExtract->applyTitleAndReadAddressOfPage($this->buildRedirectedPage(), false);

        self::assertNull($webPageExtract->readFromUrl);
        self::assertSame('shortener.example, Reading 1', $webPageExtract->buildSourceLabel(1));
    }

    protected function buildRedirectedPage(): WebPageMarkdown
    {
        $webPageMarkdown = new WebPageMarkdown();
        $webPageMarkdown->url = 'https://shortener.example/x';
        $webPageMarkdown->finalUrl = 'https://other.example/page';
        $webPageMarkdown->ok = true;
        $webPageMarkdown->title = 'Target';
        $webPageMarkdown->markdown = 'Price 10 €.';
        return $webPageMarkdown;
    }
}
