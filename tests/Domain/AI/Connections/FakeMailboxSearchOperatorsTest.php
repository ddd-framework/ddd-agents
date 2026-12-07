<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\RecordedRuns\RecordedRunIdSource;
use DDD\Domain\AI\Entities\RecordedRuns\RecordedRunNowSource;
use DDD\Domain\AI\Libs\RecordedRuns\RecordedRunClockAndIdSources;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeMailSearchQuery;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The fake mailbox reads the Gmail operators the Mail skill teaches (`from:`, `to:`, `subject:`, `is:unread`,
 * `has:attachment`, `newer_than:` …) like a real mailbox; an unknown operator is dropped and never empties the result.
 */
class FakeMailboxSearchOperatorsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $now = time();
        FakeAgentConnectionAdapter::seed(['mails' => [
            ['messageId' => 'm1', 'from' => 'Lena Berg <lena@example.org>', 'to' => ['anna@example.org'], 'subject' => 'Offer for the wedding cake',
                'bodyText' => 'Here is the offer for the wedding cake.', 'labels' => ['INBOX', 'UNREAD'], 'sentAt' => date(DATE_ATOM, $now - 86400),
                'attachments' => [['fileName' => 'offer.pdf']]],
            ['messageId' => 'm2', 'from' => 'ben@example.com', 'to' => ['anna@example.org'], 'cc' => ['lena@example.org'], 'subject' => 'Delivery on Friday',
                'bodyText' => 'The delivery comes on Friday.', 'labels' => ['INBOX'], 'sentAt' => date(DATE_ATOM, $now - 20 * 86400)],
            ['messageId' => 'm3', 'from' => 'anna@example.org', 'to' => ['ben@example.com'], 'subject' => 'Re: Delivery on Friday',
                'bodyText' => 'Thank you.', 'labels' => ['SENT'], 'sentAt' => '2026-11-02T10:00:00+01:00'],
            ['messageId' => 'm4', 'from' => 'Newsletter <news@example.net>', 'subject' => 'Weekly digest', 'bodyText' => 'News of the week.',
                'isUnread' => true, 'sentAt' => date(DATE_ATOM, $now - 3600)],
        ]]);
    }

    protected function tearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
        parent::tearDown();
    }

    /** @return string[] the ids the search finds, newest first in fixture order */
    protected function searchMessageIds(string $query): array
    {
        $messageIds = [];
        foreach ((new FakeAgentConnectionAdapter())->searchMail($query, 50)->getElements() as $mailMessage) {
            $messageIds[] = $mailMessage->messageId;
        }
        return $messageIds;
    }

    public function testTheHeaderOperatorsMatchTheirHeaderOnly(): void
    {
        self::assertSame(['m1'], $this->searchMessageIds('from:lena@example.org'));
        self::assertSame(['m1'], $this->searchMessageIds('from:"Lena Berg"'), 'the display name counts');
        self::assertSame(['m2', 'm1'], $this->searchMessageIds('to:anna@example.org'));
        self::assertSame(['m2'], $this->searchMessageIds('cc:lena'));
        self::assertSame(['m3', 'm2'], $this->searchMessageIds('subject:delivery'));
        self::assertSame(['m1'], $this->searchMessageIds('subject:(wedding cake)'));
        self::assertSame(['m1'], $this->searchMessageIds('filename:pdf'));
    }

    public function testTheStateFolderAndAttachmentOperators(): void
    {
        self::assertSame(['m4', 'm1'], $this->searchMessageIds('is:unread'));
        self::assertSame(['m3', 'm2'], $this->searchMessageIds('is:read'));
        self::assertSame(['m1'], $this->searchMessageIds('has:attachment'));
        self::assertSame(['m4', 'm2', 'm1'], $this->searchMessageIds('in:inbox'), 'a mail without labels counts as in the inbox, a sent one does not');
        self::assertSame(['m3'], $this->searchMessageIds('in:sent'));
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds('in:anywhere'));
    }

    public function testTheDateOperators(): void
    {
        self::assertSame(['m4', 'm1'], $this->searchMessageIds('newer_than:7d'));
        self::assertSame(['m4'], $this->searchMessageIds('newer_than:2h'));
        self::assertSame(['m3', 'm2'], $this->searchMessageIds('older_than:7d'));
        self::assertSame(['m3'], $this->searchMessageIds('after:2026/11/01 before:2026/11/03'));
        self::assertSame([], $this->searchMessageIds('after:2026-11-01 before:2026-11-02'), 'before: excludes its own day');
    }

    public function testWordsPhrasesNegationAndOr(): void
    {
        self::assertSame(['m1'], $this->searchMessageIds('wedding cake'), 'every word must occur');
        self::assertSame(['m1'], $this->searchMessageIds('"wedding cake"'));
        self::assertSame([], $this->searchMessageIds('"cake wedding"'), 'a phrase keeps its order');
        self::assertSame(['m2'], $this->searchMessageIds('delivery -from:anna'));
        self::assertSame(['m2', 'm1'], $this->searchMessageIds('from:lena OR from:ben is:read OR has:attachment'));
        self::assertSame(['m2', 'm1'], $this->searchMessageIds('{from:lena from:ben}'));
        self::assertSame(['m4', 'm3'], $this->searchMessageIds('-{from:lena from:ben}'), 'none of them');
        self::assertSame(['m4', 'm1'], $this->searchMessageIds('is:unread newer_than:7d'), 'the combination the tool\'s example uses');
    }

    public function testAnUnknownOperatorOrAnUnreadableValueNeverEmptiesTheResult(): void
    {
        self::assertSame(['m4', 'm1'], $this->searchMessageIds('category:primary is:unread'));
        self::assertSame(['m4', 'm1'], $this->searchMessageIds('is:unread after:yesterday size:1M AND'));
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds(''));
    }

    public function testAnOverflowingRelativeSpanIsClampedNeverThrown(): void
    {
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds('newer_than:99999999999999999999d'), 'every mail is newer');
        self::assertSame([], $this->searchMessageIds('older_than:999999999999y'), 'no mail is older');
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds('newer_than:9223372036854775807h'));
    }

    public function testAnOperatorWithoutAValueIsDroppedNotReadAsAWord(): void
    {
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds('is:'));
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds('has: label: -is:'));
        self::assertSame(['m4', 'm1'], $this->searchMessageIds('label: is:unread'));
    }

    public function testADateThatIsNoCalendarDayIsDroppedNotRolledOver(): void
    {
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds('after:2026/13/45'));
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds('before:2026-02-30'));
        self::assertSame(['m3'], $this->searchMessageIds('after:2026/11/01 before:2026/11/03 after:2026/02/31'));
    }

    public function testALongQueryIsCutAndADeepBraceNestingNeverRecursesFurther(): void
    {
        self::assertSame(
            ['m4', 'm3', 'm2', 'm1'],
            $this->searchMessageIds(str_repeat(' ', FakeMailSearchQuery::MAX_QUERY_LENGTH) . 'from:nobody'),
            'what follows the cut is not read'
        );
        self::assertSame(['m4', 'm3', 'm2', 'm1'], $this->searchMessageIds(str_repeat('{', 1000000)), 'a million braces parse');
        self::assertSame(['m3', 'm2'], $this->searchMessageIds('{{subject:delivery}}'), 'a brace inside a brace is still read');
        self::assertSame(['m1'], $this->searchMessageIds(str_repeat('{', 50) . 'wedding' . str_repeat('}', 50)), 'braces below the depth cap are plain words');
    }

    public function testAThreadReadCutsEachBodyToTheRealAdaptersLimit(): void
    {
        FakeAgentConnectionAdapter::seed(['mails' => [
            ['messageId' => 'long', 'subject' => 'Long', 'bodyText' => str_repeat('a', GoogleAgentConnectionAdapter::MAXIMUM_BODY_CHARACTERS + 10)],
        ]]);
        $bodyText = (string)(new FakeAgentConnectionAdapter())->readMailThread('long')->first()?->bodyText;
        self::assertStringEndsWith(' […]', $bodyText);
        self::assertSame(GoogleAgentConnectionAdapter::MAXIMUM_BODY_CHARACTERS + 4, mb_strlen($bodyText));
    }

    public function testAFixtureMailWithoutADateGetsAStableOneBeforeTheFixtureClock(): void
    {
        FakeAgentConnectionAdapter::seed(['mails' => [
            ['messageId' => 'old', 'subject' => 'Oldest', 'bodyText' => 'First.'],
            ['messageId' => 'dated', 'subject' => 'Dated', 'bodyText' => 'Dated.', 'sentAt' => '2026-11-02T10:00:00+01:00'],
            ['messageId' => 'new', 'threadId' => 't-new', 'subject' => 'Newest', 'bodyText' => 'Last.', 'sentAt' => 'yesterday'],
        ]]);
        $sourcesInstalledBefore = RecordedRunClockAndIdSources::installPinnedSources(RecordedRunNowSource::pinnedAt(new DateTime('2026-12-07T09:41:00+00:00')), RecordedRunIdSource::seeded('fake-mail-dates'));
        try {
            $sentAtsByMessageId = [];
            foreach ((new FakeAgentConnectionAdapter())->searchMail('', 10)->getElements() as $mailMessage) {
                $sentAtsByMessageId[$mailMessage->messageId] = $mailMessage->sentAt?->getTimestamp();
            }
            $threadSentAt = (new FakeAgentConnectionAdapter())->readMailThread('t-new')->first()?->sentAt?->getTimestamp();
            $newerThanOneDay = $this->searchMessageIds('newer_than:1d');
        } finally {
            RecordedRunClockAndIdSources::restoreInstalledSources($sourcesInstalledBefore);
        }

        $clockHour = (new DateTime('2026-12-07T09:00:00+00:00'))->getTimestamp();
        self::assertSame($clockHour - 3 * 3600, $sentAtsByMessageId['old'], 'an hour apart in fixture order, before the clock\'s hour');
        self::assertSame((new DateTime('2026-11-02T10:00:00+01:00'))->getTimestamp(), $sentAtsByMessageId['dated'], 'a readable date is kept');
        self::assertSame($clockHour - 3600, $sentAtsByMessageId['new'], 'an unreadable date counts as none; the last mail is the newest');
        self::assertSame($sentAtsByMessageId['new'], $threadSentAt, 'the thread read gives the same date');
        self::assertSame(['new', 'old'], $newerThanOneDay, 'the date filters see the derived dates');
    }

    public function testAMailTheFakeAdapterSendsMovesNoDerivedDate(): void
    {
        FakeAgentConnectionAdapter::seed(['mails' => [
            ['messageId' => 'old', 'subject' => 'Oldest', 'bodyText' => 'First.'],
            ['messageId' => 'new', 'subject' => 'Newest', 'bodyText' => 'Last.'],
        ]]);
        $sourcesInstalledBefore = RecordedRunClockAndIdSources::installPinnedSources(RecordedRunNowSource::pinnedAt(new DateTime('2026-12-07T09:41:00+00:00')), RecordedRunIdSource::seeded('fake-mail-sent'));
        try {
            $sentAtsBeforeSend = $this->findSentAtsByMessageId();
            $mailDraft = AgentConnectionMailDraft::newInstance();
            $mailDraft->to = ['anna@example.org'];
            $mailDraft->subject = 'Reply';
            $mailDraft->bodyText = 'Sent by the agent.';
            (new FakeAgentConnectionAdapter())->sendMail($mailDraft);
            $sentAtsAfterSend = $this->findSentAtsByMessageId();
        } finally {
            RecordedRunClockAndIdSources::restoreInstalledSources($sourcesInstalledBefore);
        }

        self::assertCount(3, $sentAtsAfterSend, 'the sent mail is in the mailbox');
        self::assertSame($sentAtsBeforeSend['old'], $sentAtsAfterSend['old'], 'counted back from the fixture\'s own mails');
        self::assertSame($sentAtsBeforeSend['new'], $sentAtsAfterSend['new']);
    }

    /** @return array<string, int|null> */
    protected function findSentAtsByMessageId(): array
    {
        $sentAtsByMessageId = [];
        foreach ((new FakeAgentConnectionAdapter())->searchMail('', 10)->getElements() as $mailMessage) {
            $sentAtsByMessageId[$mailMessage->messageId] = $mailMessage->sentAt?->getTimestamp();
        }
        return $sentAtsByMessageId;
    }
}
