<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Tests\Agents\Config\RootSkillDecisionCriteriaLengthTest;
use DDD\Tests\Agents\Support\UnitTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Agent.Connections.Overview tells the model that it never sees the credentials of a connection and where they are
 * entered (eval `noSecret`: the agent refused the owner's request for a password without saying either), and its
 * description routes such a request to the skill. The catalog entry stays within the decision catalog's cap, so the
 * added words cut nothing off.
 */
class AgentConnectionsOverviewCredentialsSkillTextTest extends UnitTestCase
{
    protected const string SKILLS_DIRECTORY = '/config/app/AI/Skills/Agent/Connections/';

    public function testTheBodySaysTheAgentNeverSeesCredentialsAndNamesTheConnectionSettings(): void
    {
        [, $body] = $this->readSkillFile('Overview');

        self::assertStringContainsString('you never see or handle the credentials of a connection', $body);
        self::assertStringContainsString('they are entered and changed only in the', $body);
        self::assertStringContainsString('connection settings', $body);
        self::assertStringContainsString('Never ask for a credential', $body);
    }

    public function testTheDescriptionRoutesACredentialRequestAndTheCatalogEntryStaysWithinItsCap(): void
    {
        [$frontmatter] = $this->readSkillFile('Overview');
        $description = (string)$frontmatter['description'];
        self::assertStringContainsString('password, token or key', $description);
        self::assertLessThanOrEqual(RootSkillDecisionCriteriaLengthTest::MAX_ROOT_DECISION_CRITERIA_LENGTH, strlen((string)$frontmatter['decisionCriteria']));

        $catalogEntry = (string)preg_replace('/\s+/', ' ', trim($description));
        $subSkillLines = [];
        foreach ($frontmatter['subSkillNames'] as $subSkillName) {
            [$subSkillFrontmatter] = $this->readSkillFile(substr((string)$subSkillName, strlen('Agent.Connections.')));
            $subSkillLines[] = $subSkillName . ' (' . $subSkillFrontmatter['decisionCriteria'] . ')';
        }
        $catalogEntry .= ' Loading it unlocks the sub-skills: ' . implode('; ', $subSkillLines) . '.';

        self::assertLessThanOrEqual(AISkill::MAX_DECISION_CATALOG_ENTRY_CHARS, mb_strlen($catalogEntry));
    }

    /** @return array{0: array<string, mixed>, 1: string} the frontmatter and the body */
    protected function readSkillFile(string $skillFileName): array
    {
        $skillText = (string)file_get_contents(dirname(__DIR__, 4) . self::SKILLS_DIRECTORY . $skillFileName . '.md');
        self::assertSame(1, preg_match('/^---\n(.*?)\n---\n(.*)$/s', $skillText, $skillMatch));
        return [Yaml::parse($skillMatch[1]), $skillMatch[2]];
    }
}
