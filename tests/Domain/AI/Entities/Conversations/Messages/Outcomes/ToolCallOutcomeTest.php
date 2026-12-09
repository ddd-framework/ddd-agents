<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeFileReference;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeIssue;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeTarget;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeText;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallPhase;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The structured result of a tool call: keys only, no sentences; caps per part; addresses
 * without query; secrets never stored; the attempt key rule; the stored form survives the JSON column.
 */
class ToolCallOutcomeTest extends UnitTestCase
{
    public function testEveryPartIsCappedAndFilesBeyondTheCapAreCounted(): void
    {
        $toolCallOutcome = ToolCallOutcome::of('web.assetsExported');
        for ($index = 0; $index < 10; $index++) {
            $toolCallOutcome->addCount('unit' . $index, $index);
            $toolCallOutcome->addIssue('logo', 'Logo ' . $index, 'NOT_FOUND');
            $toolCallOutcome->addNote('web.redirected', ['from' => 'a', 'to' => 'b']);
            $toolCallOutcome->addOrderFact('web.address', 'https://example.org/' . $index, true);
            $toolCallOutcome->addPhase(ToolCallPhase::start('capture' . $index));
        }
        for ($index = 0; $index < ToolCallOutcome::MAX_FILE_REFERENCES + 7; $index++) {
            $toolCallOutcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/file-' . $index . '.png', 'image'));
        }

        self::assertSame(ToolCallOutcome::MAX_COUNTS, $toolCallOutcome->counts->count());
        self::assertSame(ToolCallOutcome::MAX_ISSUES, $toolCallOutcome->issues->count());
        self::assertSame(ToolCallOutcome::MAX_NOTES, $toolCallOutcome->notes->count());
        self::assertSame(ToolCallOutcome::MAX_ORDER_FACTS, $toolCallOutcome->order->count());
        self::assertSame(ToolCallOutcome::MAX_PHASES, $toolCallOutcome->phases->count());
        self::assertSame(ToolCallOutcome::MAX_FILE_REFERENCES, $toolCallOutcome->fileReferences->count());
        self::assertSame(7, $toolCallOutcome->omittedFileReferenceCount);
    }

    public function testAnAddressKeepsHostAndPathOnlyAndASecretIsNeverStored(): void
    {
        self::assertSame('example.org/shop/logo.png', ToolCallOutcomeText::shortenAddress('https://user:pass@www.Example.org/shop/logo.png?token=abc#top'));
        $target = ToolCallOutcomeTarget::url('https://example.org/login?session=secret-value');
        self::assertSame(ToolCallOutcomeTarget::KIND_URL, $target->kind);
        self::assertStringNotContainsString('secret-value', (string)json_encode($target->toObject()));

        $shortenedLabel = ToolCallOutcomeText::shorten('Authorization: Bearer sk-abcdefghijklmnopqrstuvwxyz0123456789');
        self::assertStringNotContainsString('sk-abcdefghijklmnopqrstuvwxyz0123456789', (string)$shortenedLabel);
    }

    public function testKeysAreCheckedAndAWrongKeyIsDropped(): void
    {
        self::assertSame('files.copied', ToolCallOutcomeText::normalizeKey(' files.copied '));
        self::assertNull(ToolCallOutcomeText::normalizeKey('Files were copied.'));
        self::assertNull(ToolCallOutcomeText::normalizeKey(str_repeat('a', ToolCallOutcomeText::KEY_MAX_CHARS + 1)));
        self::assertSame('', ToolCallOutcome::of('a sentence, not a key')->actionKey);
    }

    public function testTheAttemptKeyIsWhatAtTheHostInLowerCase(): void
    {
        self::assertSame('logo@example.org', ToolCallOutcome::buildAttemptKey('Logo', 'https://www.Example.org/about?x=1'));
        self::assertSame('invoice@4711', ToolCallOutcome::buildAttemptKey('invoice', '4711'));
    }

    public function testTheStatusDecidesWhetherTheCallWasUnsuccessful(): void
    {
        self::assertFalse(ToolCallOutcome::of('files.copied')->isUnsuccessful());
        foreach (ToolCallOutcome::UNSUCCESSFUL_STATUSES as $status) {
            self::assertTrue(ToolCallOutcome::of('files.copied', $status)->isUnsuccessful(), $status);
        }
        self::assertSame(ToolCallOutcome::STATUS_DONE, ToolCallOutcome::of('files.copied', 'SOMETHING')->status);
    }

    public function testTheStoredFormComesBackWhole(): void
    {
        $toolCallOutcome = ToolCallOutcome::of('web.pageSaved', ToolCallOutcome::STATUS_PARTIAL, ToolCallOutcomeTarget::url('https://example.org/'));
        $toolCallOutcome->addCount('files', 3)->addIssue('logo', 'Logo', 'NOT_FOUND', ToolCallOutcomeIssue::SEVERITY_WARNING)->setAttemptKey('logo@example.org');
        $toolCallOutcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/page.html', 'pageText', 1200, 'text/html', 77, 'own'));

        $storedForm = json_decode((string)json_encode($toolCallOutcome->toObject()));
        $restoredOutcome = ToolCallOutcome::fromStoredForm($storedForm);

        self::assertInstanceOf(ToolCallOutcome::class, $restoredOutcome);
        self::assertSame('web.pageSaved', $restoredOutcome->actionKey);
        self::assertSame(ToolCallOutcome::STATUS_PARTIAL, $restoredOutcome->status);
        self::assertSame(3, $restoredOutcome->findCountOfUnit('files'));
        self::assertSame('NOT_FOUND', $restoredOutcome->issues->first()?->reasonCode);
        self::assertSame('logo@example.org', $restoredOutcome->attemptKey);
        self::assertSame(77, $restoredOutcome->fileReferences->first()?->driveNodeId);
        self::assertSame('example.org', $restoredOutcome->target?->label);
    }
}
