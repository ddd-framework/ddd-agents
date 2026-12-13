<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use PHPUnit\Framework\TestCase;

/**
 * A content search's hit shows how it matched, the page and the passage on its line, compact and quoted as data; a
 * name hit and a file without passage keep their plain line.
 */
class AgentDriveFileMatchLineTest extends TestCase
{
    public function testAMeaningHitShowsThePageAndThePassageQuoted(): void
    {
        $agentDriveFile = $this->buildFile();
        $agentDriveFile->matchedBy = AgentDriveFile::MATCHED_BY_MEANING;
        $agentDriveFile->matchedPage = 3;
        $agentDriveFile->matchedPassage = "The tenant may end the lease\n with three months' \"notice\".";

        self::assertSame(
            'contracts/lease.pdf · 2 KB · drive/812 · matched by meaning, p. 3: "The tenant may end the lease with three months\' \'notice\'."',
            $agentDriveFile->buildLlmLine()
        );
    }

    public function testAWordsHitWithoutPageAndAnOverlongPassageIsCut(): void
    {
        $agentDriveFile = $this->buildFile();
        $agentDriveFile->matchedBy = AgentDriveFile::MATCHED_BY_WORDS;
        $agentDriveFile->matchedPassage = str_repeat('Kündigungsfrist ', 40);

        $matchLine = (string)$agentDriveFile->buildMatchLine();
        self::assertStringStartsWith('words found: "Kündigungsfrist', $matchLine);
        self::assertStringEndsWith('…"', $matchLine);
        self::assertLessThanOrEqual(AgentDriveFile::MAX_MATCHED_PASSAGE_LINE_CHARACTERS + strlen('words found: ""'), mb_strlen($matchLine));
    }

    public function testTextDirectionCharactersOfThePassageAreEscaped(): void
    {
        $agentDriveFile = $this->buildFile();
        $agentDriveFile->matchedBy = AgentDriveFile::MATCHED_BY_WORDS;
        $agentDriveFile->matchedPassage = "invoice\u{202E}fdp.exe";

        self::assertSame('words found: "invoice<U+202E>fdp.exe"', $agentDriveFile->buildMatchLine());
    }

    public function testANameHitAndAFileWithoutPassageKeepTheirPlainLine(): void
    {
        $nameHit = $this->buildFile();
        $nameHit->matchedBy = AgentDriveFile::MATCHED_BY_NAME;
        $nameHit->matchedPassage = 'ignored';

        self::assertNull($nameHit->buildMatchLine());
        self::assertSame('contracts/lease.pdf · 2 KB · drive/812', $nameHit->buildLlmLine());
        self::assertSame('contracts/lease.pdf · 2 KB · drive/812', $this->buildFile()->buildLlmLine());
    }

    protected function buildFile(): AgentDriveFile
    {
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->path = 'contracts/lease.pdf';
        $agentDriveFile->name = 'lease.pdf';
        $agentDriveFile->sizeBytes = 2048;
        $agentDriveFile->reference = 'drive/812';
        return $agentDriveFile;
    }
}
