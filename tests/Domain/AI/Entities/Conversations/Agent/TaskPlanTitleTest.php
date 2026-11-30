<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The title a plan keeps: the owner's request, shortened at a word boundary and marked with "…" when it is longer than
 * {@see TaskPlan::TITLE_MAX_CHARS}, never cut mid-word without a mark.
 */
class TaskPlanTitleTest extends UnitTestCase
{
    public function testKeepsAShortTitleAndCollapsesWhitespace(): void
    {
        $this->assertSame('Prüfe die Fahrten von Meerkatze', TaskPlan::shortenTitle("  Prüfe die   Fahrten\nvon Meerkatze "));
    }

    public function testShortensALongTitleAtAWordBoundaryWithAnEllipsis(): void
    {
        $request = 'Bereite bitte in der Sandbox die Logos aus meinem Drive auf, nach deinen Logo-Rezepten: '
            . 'web/example.com/logo-original.png und web/example.com/logo.png, beide als PNG und SVG';
        $title = TaskPlan::shortenTitle($request);

        $this->assertLessThanOrEqual(TaskPlan::TITLE_MAX_CHARS, mb_strlen($title));
        $this->assertStringEndsWith('…', $title);
        // the long path is the next word: the cut falls before it, the colon goes, "…" marks the cut
        $this->assertSame('Bereite bitte in der Sandbox die Logos aus meinem Drive auf, nach deinen Logo-Rezepten…', $title);
    }

    public function testCutsOneLongWordMidWordButMarksIt(): void
    {
        $title = TaskPlan::shortenTitle(str_repeat('ä', 200));

        $this->assertSame(TaskPlan::TITLE_MAX_CHARS, mb_strlen($title));
        $this->assertSame(str_repeat('ä', TaskPlan::TITLE_MAX_CHARS - 1) . '…', $title);
    }

    public function testDropsTrailingPunctuationBeforeTheMark(): void
    {
        $title = TaskPlan::shortenTitle(str_repeat('wort ', 20) . 'ende, ' . str_repeat('x', 60));

        $this->assertStringEndsWith('ende…', $title);
    }

    public function testRetireStampsTheShortenedRequestAsTitle(): void
    {
        $taskPlan = new TaskPlan();
        $taskPlan->retire(7, '2026-11-30 10:00:00', str_repeat('Fahrt ', 40));

        $this->assertStringEndsWith('Fahrt…', $taskPlan->title);
        $this->assertLessThanOrEqual(TaskPlan::TITLE_MAX_CHARS, mb_strlen($taskPlan->title));
    }

    public function testMarksATitleStoredWithTheOldHardCut(): void
    {
        $request = 'Bereite bitte in der Sandbox die Logos aus meinem Drive auf, nach deinen Logo-Rezepten: '
            . 'web/example.com/logo-original.png und mehr';
        $storedTitle = mb_substr($request, 0, TaskPlan::TITLE_MAX_CHARS);

        $this->assertSame('Bereite bitte in der Sandbox die Logos aus meinem Drive auf, nach deinen Logo-Rezepten…', TaskPlan::readShownTitle($storedTitle));
        $this->assertSame('Prüfe die Fahrten', TaskPlan::readShownTitle('Prüfe die Fahrten'));
        $this->assertNull(TaskPlan::readShownTitle(null));
        $shortened = TaskPlan::shortenTitle(str_repeat('ä', 200));
        $this->assertSame($shortened, TaskPlan::readShownTitle($shortened));
    }
}
