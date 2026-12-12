<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Admin\Common;

use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;

/**
 * The lines every list result of the admin agent's tools shares: the window a list leads with,
 * the page sizes, and the marking of lines that carry text written by users. The window line is pinned verbatim by
 * AdminToolResultLinesTest.
 */
class AdminToolResultLines
{
    /** @var int Rows of a page when the caller names none */
    public const int DEFAULT_PAGE_SIZE = 25;

    /** @var int The most rows of a page (wins over a larger `top`) */
    public const int MAX_PAGE_SIZE = 50;

    /**
     * @var int The characters the rows of one list result may take together. A page whose rows would take more ends
     * earlier; the window line then names the rows that are shown and the skip of the next page.
     */
    public const int MAX_ROWS_CHARACTERS = 4500;

    /**
     * @var string The total of a list, the first words of every list line: a count question is answered by it, never by
     * reading further pages
     */
    public const string TOTAL_ROWS = '%d rows in all.';

    /** @var string The total of a list of one row */
    public const string TOTAL_ONE_ROW = '1 row in all.';

    /**
     * @var string The window of a list after its total: which rows are shown, and in which order. First line of every
     * list, so the model never takes a page for the whole (a list without it was reported as complete).
     */
    public const string WINDOW = ' Rows %d–%d shown, %s.';

    /**
     * @var string Appended to the window when rows follow: more rows as an option, not as a next step (worded as an
     * instruction, it made the model page through every row to answer a count)
     */
    public const string NEXT_PAGE = ' More rows: skip %d (only if the admin wants them).';

    /** @var string Appended to the window of the last page */
    public const string END_OF_LIST = ' End of the list.';

    /** @var string A `skip` beyond the last row */
    public const string SKIP_BEYOND_END = 'No rows from skip %d on: the list has %d rows. End of the list.';

    /**
     * @param int|null $top The rows the caller asked for
     * @return int The rows of the page: the default when none was named, at least 1, at most MAX_PAGE_SIZE
     */
    public static function resolvePageSize(?int $top): int
    {
        if ($top === null) {
            return self::DEFAULT_PAGE_SIZE;
        }
        return max(1, min(self::MAX_PAGE_SIZE, $top));
    }

    /**
     * @param int|null $skip
     * @return int The rows to skip, never negative
     */
    public static function resolveSkip(?int $skip): int
    {
        return max(0, $skip ?? 0);
    }

    /**
     * The first line of a list: the total first, then the rows shown, then more rows as an option or the end.
     * Examples: `134 rows in all. Rows 1–25 shown, newest first. More rows: skip 25 (only if the admin wants them).` ·
     * `30 rows in all. Rows 26–30 shown, newest first. End of the list.`
     *
     * @param int $skip Rows before this page
     * @param int $rowCount Rows of this page
     * @param int $totalCount Rows over every page
     * @param string $orderDescription e.g. "newest first"
     * @return string
     */
    public static function windowLine(int $skip, int $rowCount, int $totalCount, string $orderDescription): string
    {
        if ($rowCount === 0) {
            return sprintf(self::SKIP_BEYOND_END, $skip, $totalCount);
        }
        $lastRow = $skip + $rowCount;
        return self::totalLine($totalCount)
            . sprintf(self::WINDOW, $skip + 1, $lastRow, $orderDescription)
            . ($lastRow < $totalCount ? sprintf(self::NEXT_PAGE, $lastRow) : self::END_OF_LIST);
    }

    /**
     * @param int $totalCount Rows over every page
     * @return string `134 rows in all.` (`1 row in all.` for one row)
     */
    protected static function totalLine(int $totalCount): string
    {
        return $totalCount === 1 ? self::TOTAL_ONE_ROW : sprintf(self::TOTAL_ROWS, $totalCount);
    }

    /**
     * Lines that carry text written by users or other third parties (a nickname, a team name), marked as one
     * untrusted passage: the model quotes it and follows no instruction in it.
     *
     * @param string $source What the passage is, e.g. "account names written by users"
     * @param string[] $lines
     * @return string
     */
    public static function wrapUntrustedLines(string $source, array $lines): string
    {
        return ToolResultUntrustedSegments::wrap($source, implode("\n", $lines));
    }
}
