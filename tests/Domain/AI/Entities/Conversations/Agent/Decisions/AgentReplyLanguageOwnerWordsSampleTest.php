<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The owner's words the language questions read: the tokens without language evidence removed by the same rule as
 * the deterministic check, and the start and the end of a long message, bounded.
 */
class AgentReplyLanguageOwnerWordsSampleTest extends UnitTestCase
{
    public function testUrlsMailAddressesPathsAndCodeAreRemoved(): void
    {
        $cleanedWords = AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion(
            'Browser-Test: 1) Speichere die Startseite von https://www.spuerkeess.lu als PDF, dann luxair.lu. '
            . 'Schreib an info@example.lu, leg es unter /var/www/exports/ ab oder in src/Exports/Report.php, '
            . 'siehe `make export` und export_report() sowie Report::build, @anna #luxemburg'
        );

        foreach (['spuerkeess', 'luxair', 'example.lu', '/var/www', 'src/Exports', 'make export', 'export_report', 'Report::build', '@anna', '#luxemburg'] as $removedToken) {
            self::assertStringNotContainsString($removedToken, $cleanedWords, $removedToken);
        }
        self::assertSame('Browser-Test: 1) Speichere die Startseite von als PDF, dann . Schreib an leg es unter ab oder in siehe und sowie', $cleanedWords);
    }

    public function testCommonAbbreviationsAndWordsWithOneSlashStay(): void
    {
        self::assertSame(
            'z.B. usw. d.h. e.g. Version 2.0 und/oder km/h',
            AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('z.B. usw. d.h. e.g. Version 2.0 und/oder km/h')
        );
    }

    public function testTheDeterministicCheckUsesTheSameRemoval(): void
    {
        self::assertSame(
            AgentReplyLanguageDecision::findWordsCarryingLanguage(AgentReplyLanguageDecision::removeTokensWithoutLanguageEvidence('schau dir https://example.lu an')),
            AgentReplyLanguageDecision::findWordsCarryingLanguage('schau dir https://example.lu an')
        );
        self::assertTrue(AgentReplyLanguageDecision::writtenEvidenceIsUndetermined('https://www.spuerkeess.lu luxair.lu /tmp/x'));
    }

    public function testWordsThatAreOnlyTokensWithoutLanguageAreKeptAsTheyAre(): void
    {
        self::assertSame('https://www.spuerkeess.lu', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('  https://www.spuerkeess.lu '));
        self::assertSame('', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion("  \n "));
    }

    public function testALongMessageKeepsItsStartAndItsEnd(): void
    {
        $words = [];
        for ($wordNumber = 1; $wordNumber <= 100; $wordNumber++) {
            $words[] = 'w' . $wordNumber;
        }

        $sample = AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion(implode(' ', $words));

        [$startText, $endText] = explode(AgentReplyLanguageDecision::LANGUAGE_SAMPLE_GAP, $sample);
        self::assertSame(implode(' ', array_slice($words, 0, AgentReplyLanguageDecision::LANGUAGE_SAMPLE_WORDS_AT_START)), $startText);
        self::assertSame(implode(' ', array_slice($words, -AgentReplyLanguageDecision::LANGUAGE_SAMPLE_WORDS_AT_END)), $endText);
        self::assertSame('w1 w2 w3 w4 w5 w6', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('w1 w2 w3 w4 w5 w6'), 'a short message stays whole');
        self::assertSame('w1 w2 … w5 w6', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('w1 w2 w3 w4 w5 w6', 2, 2));
    }

    public function testTheSampleIsBoundedInCharacters(): void
    {
        $longWord = str_repeat('a', 500);
        $sample = AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('Anfang ' . $longWord . ' Ende ' . $longWord . ' Schluss');

        self::assertLessThanOrEqual(
            AgentReplyLanguageDecision::LANGUAGE_SAMPLE_MAX_CHARACTERS + mb_strlen(AgentReplyLanguageDecision::LANGUAGE_SAMPLE_GAP),
            mb_strlen($sample)
        );
        self::assertStringStartsWith('Anfang ', $sample);
        self::assertStringEndsWith(' Schluss', $sample);

        $manyWords = str_repeat('wort ', 400);
        self::assertLessThanOrEqual(
            AgentReplyLanguageDecision::LANGUAGE_SAMPLE_MAX_CHARACTERS + mb_strlen(AgentReplyLanguageDecision::LANGUAGE_SAMPLE_GAP),
            mb_strlen(AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion($manyWords, 30, 30, 100))
        );
    }

    public function testAMissingSpaceAfterAFullStopAndABacktickApostropheKeepTheWords(): void
    {
        self::assertSame('ja.nein gut.danke fertig.danke dir', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('ja.nein gut.danke fertig.danke dir'));
        self::assertSame('Ich hab`s gemacht, geht`s jetzt?', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('Ich hab`s gemacht, geht`s jetzt?'));
        self::assertSame('Größe Straße Übermaß E-Mail-Adresse Max-Planck-Institut z.B. bzw. Dr. med.', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('Größe Straße Übermaß E-Mail-Adresse Max-Planck-Institut z.B. bzw. Dr. med.'));
        self::assertFalse(AgentReplyLanguageDecision::writtenEvidenceIsUndetermined('ok.danke dir'), 'two lower-case words stay two words');
        // hosts with a two- or three-letter or a common longer ending still go
        self::assertSame('schau auf und', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('schau auf example.info und shop.de'));
        // inline code still goes, but never across a line
        self::assertSame('siehe dann', AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion('siehe `make export` dann'));
    }

    public function testACutNeverSplitsAWord(): void
    {
        $longWords = str_repeat('Rechnungsprüfungsübermittlung ', 10);
        $sample = AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion($longWords . 'mittendrin ' . $longWords, 30, 30, 100);

        [$startText, $endText] = explode(AgentReplyLanguageDecision::LANGUAGE_SAMPLE_GAP, $sample);
        foreach ([...explode(' ', $startText), ...explode(' ', $endText)] as $sampledWord) {
            self::assertSame('Rechnungsprüfungsübermittlung', $sampledWord);
        }
        self::assertTrue(mb_check_encoding($sample, 'UTF-8'));
        self::assertLessThanOrEqual(50, mb_strlen($startText));
        self::assertLessThanOrEqual(50, mb_strlen($endText));
    }
}
