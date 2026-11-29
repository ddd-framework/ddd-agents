<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Tests\Agents\Support\UnitTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The decision criteria of Agent.Connections.Documents name a Google Doc or Sheet named in the question, so the
 * sub-skill pass of the base skill Agent.Files offers it for "Welchen Preis nennt das Google Doc Angebot …"
 * (jev namedDoc 2026-11-29: 0.59 against none 0.41, just refused).
 */
class AgentConnectionsDocumentsSkillTextTest extends UnitTestCase
{
    public function testTheCriteriaNameADocOrSheetNamedInTheQuestion(): void
    {
        $skillText = (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/Connections/Documents.md');
        self::assertSame(1, preg_match('/^---\n(.*?)\n---\n/s', $skillText, $frontmatterMatch));
        $frontmatter = Yaml::parse($frontmatterMatch[1]);
        $decisionCriteria = (string)$frontmatter['decisionCriteria'];

        self::assertStringStartsWith('Read, create or change Google Docs, Sheets or Slides, or comment on them.', $decisionCriteria, 'the measured first sentence stays');
        self::assertStringContainsString('A Google Doc or Sheet named in the question ("das Google Doc Angebot …", "im Pipeline-Sheet"): read it, or a price, figure or row from it.', $decisionCriteria);
    }
}
