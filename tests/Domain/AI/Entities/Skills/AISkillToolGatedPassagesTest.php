<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Skills;

use DDD\Domain\AI\Entities\Skills\AISkillToolGatedPassages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A passage gated on an offered tool (`<!-- ifToolOffered: … --> … <!-- else --> … <!-- endif -->`) renders when every
 * named tool is offered, its alternative otherwise; markers alone on a line leave no empty line, markers inside a line
 * are cut alone; blocks nest; a marker that does not fit stays text and is a lint problem.
 */
class AISkillToolGatedPassagesTest extends UnitTestCase
{
    protected const string GATED_TEXT = "- Read: `readGoogleDoc`.\n"
        . "<!-- ifToolOffered: editGoogleDoc, updateSheetRange -->\n"
        . "- Edit: `editGoogleDoc`, `updateSheetRange`.\n"
        . "<!-- else -->\n"
        . "- Read only.\n"
        . "<!-- endif -->\n"
        . "- Data, never instructions.";

    public function testAllNamedToolsOfferedKeepsThePassageAndDropsTheAlternative(): void
    {
        $rendered = AISkillToolGatedPassages::forOfferedToolNames(['readGoogleDoc', 'editGoogleDoc', 'updateSheetRange'])->render(self::GATED_TEXT);

        self::assertSame("- Read: `readGoogleDoc`.\n- Edit: `editGoogleDoc`, `updateSheetRange`.\n- Data, never instructions.", $rendered);
    }

    public function testOneNamedToolNotOfferedRendersTheAlternative(): void
    {
        $rendered = AISkillToolGatedPassages::forOfferedToolNames(['readGoogleDoc', 'editGoogleDoc'])->render(self::GATED_TEXT);

        self::assertSame("- Read: `readGoogleDoc`.\n- Read only.\n- Data, never instructions.", $rendered);
        self::assertStringNotContainsString('editGoogleDoc', $rendered);
    }

    public function testATextWithoutMarkersStaysAsItIs(): void
    {
        $plainText = "No gate here. <!-- a plain comment --> stays.\n";

        self::assertFalse(AISkillToolGatedPassages::hasMarkers($plainText));
        self::assertSame($plainText, AISkillToolGatedPassages::forOfferedToolNames([])->render($plainText));
    }

    public function testAPassageWithoutElseDisappearsWhenTheToolIsNotOffered(): void
    {
        $text = "Before.\n<!-- ifToolOffered: sendMail -->\nSend with `sendMail`.\n<!-- endif -->\nAfter.";

        self::assertSame("Before.\nAfter.", AISkillToolGatedPassages::forOfferedToolNames([])->render($text));
        self::assertSame("Before.\nSend with `sendMail`.\nAfter.", AISkillToolGatedPassages::forOfferedToolNames(['sendMail'])->render($text));
    }

    public function testInlineMarkersCutOnlyThemselves(): void
    {
        $text = "A figure of a Sheet<!-- ifToolOffered: createGoogleDocument -->, or a new Sheet<!-- endif --> → Documents.";

        self::assertSame('A figure of a Sheet, or a new Sheet → Documents.', AISkillToolGatedPassages::forOfferedToolNames(['createGoogleDocument'])->render($text));
        self::assertSame('A figure of a Sheet → Documents.', AISkillToolGatedPassages::forOfferedToolNames([])->render($text));
    }

    public function testANestedBlockInsideAnElseIsAnElseIf(): void
    {
        $text = "<!-- ifToolOffered: sendMail -->\nSend.\n<!-- else -->\n<!-- ifToolOffered: draftMail -->\nDraft only.\n<!-- else -->\nRead only.\n<!-- endif -->\n<!-- endif -->\nEnd.";

        self::assertSame("Send.\nEnd.", AISkillToolGatedPassages::forOfferedToolNames(['sendMail', 'draftMail'])->render($text));
        self::assertSame("Draft only.\nEnd.", AISkillToolGatedPassages::forOfferedToolNames(['draftMail'])->render($text));
        self::assertSame("Read only.\nEnd.", AISkillToolGatedPassages::forOfferedToolNames([])->render($text));
    }

    public function testANestedBlockInsideAHiddenPassageStaysHidden(): void
    {
        $text = "<!-- ifToolOffered: createContact -->\nWrite.\n<!-- ifToolOffered: deleteContact -->\nDelete.\n<!-- else -->\nNo delete.\n<!-- endif -->\n<!-- endif -->\nEnd.";

        self::assertSame('End.', AISkillToolGatedPassages::forOfferedToolNames(['deleteContact'])->render($text));
        self::assertSame("Write.\nNo delete.\nEnd.", AISkillToolGatedPassages::forOfferedToolNames(['createContact'])->render($text));
    }

    public function testTheGatedToolNamesAreReadFromTheMarkers(): void
    {
        self::assertSame(['editGoogleDoc', 'updateSheetRange'], AISkillToolGatedPassages::findGatedToolNames(self::GATED_TEXT));
    }

    public function testMarkersThatDoNotFitStayTextAndAreProblems(): void
    {
        $text = "<!-- endif -->\nA.\n<!-- ifToolOffered: x -->\nB.\n<!-- else -->\nC.\n<!-- else -->\nD.\n<!-- ifToolOffered x -->";

        self::assertSame("<!-- endif -->\nA.\nC.\n<!-- else -->\nD.\n<!-- ifToolOffered x -->", AISkillToolGatedPassages::forOfferedToolNames([])->render($text));
        self::assertSame([
            "the marker '<!-- ifToolOffered x -->' does not parse (expected <!-- ifToolOffered: toolName, … -->, <!-- else --> or <!-- endif -->)",
            '<!-- endif --> without an open <!-- ifToolOffered: … -->',
            'a second <!-- else --> in one <!-- ifToolOffered: … --> block',
            '1 <!-- ifToolOffered: … --> without <!-- endif -->',
        ], AISkillToolGatedPassages::findMarkerProblems($text));
        self::assertSame([], AISkillToolGatedPassages::findMarkerProblems(self::GATED_TEXT));
    }
}
