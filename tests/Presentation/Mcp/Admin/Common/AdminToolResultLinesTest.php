<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\Admin\Common;

use DDD\Presentation\Mcp\Admin\Common\AdminToolResultLines;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The window line of the admin agent's lists: the total first, then the rows shown, and further rows as an option the
 * admin may want, never as the next step (worded "Next page: skip N." it made the model page through every row of a
 * list to answer a count question).
 */
class AdminToolResultLinesTest extends UnitTestCase
{
    public function testAPageWithMoreRowsLeadsWithTheTotalAndOffersMoreRowsAsAnOption(): void
    {
        self::assertSame(
            '689 rows in all. Rows 1–25 shown, newest first. More rows: skip 25 (only if the admin wants them).',
            AdminToolResultLines::windowLine(0, 25, 689, 'newest first')
        );
        self::assertStringNotContainsString('Next page', AdminToolResultLines::windowLine(25, 25, 689, 'newest first'));
    }

    public function testTheLastPageEndsTheListAndOneRowIsSingular(): void
    {
        self::assertSame('30 rows in all. Rows 26–30 shown, newest first. End of the list.', AdminToolResultLines::windowLine(25, 5, 30, 'newest first'));
        self::assertSame('1 row in all. Rows 1–1 shown, by name. End of the list.', AdminToolResultLines::windowLine(0, 1, 1, 'by name'));
    }

    public function testASkipBeyondTheEndNamesTheTotal(): void
    {
        self::assertSame('No rows from skip 40 on: the list has 30 rows. End of the list.', AdminToolResultLines::windowLine(40, 0, 30, 'newest first'));
    }
}
