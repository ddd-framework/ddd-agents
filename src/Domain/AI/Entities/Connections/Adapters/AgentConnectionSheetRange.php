<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A range of a spreadsheet with its typed values as the user entered them (formulas included): rows of cells, each a
 * string, number, bool or null. Read before a write and compared with what the agent read (a difference refuses).
 */
class AgentConnectionSheetRange extends ValueObject
{
    public string $range = '';
    /** @var array<int, array<int, string|int|float|bool|null>> */
    public array $rows = [];

    public function getFingerprint(): string
    {
        return hash('sha256', (string)json_encode($this->rows));
    }

    /**
     * The A1 notation of a range as one key, the way the provider reads it: `'Sheet1'!A1:C3`, `Sheet1!A1:C3` and
     * `Sheet1!$a$1:$c$3` are the same range. A quoted sheet name loses its quotes (`''` inside is one `'`), the cells
     * lose their `$` and are upper-cased; a range without `!` (a sheet or a named range) only loses its quotes. Only for
     * comparing ranges: the provider is sent the range as the agent wrote it (a name with spaces needs its quotes).
     */
    public static function buildA1ComparisonKey(string $range): string
    {
        $range = trim($range);
        $separatorPosition = strrpos($range, '!');
        $sheetName = $separatorPosition === false ? $range : substr($range, 0, $separatorPosition);
        if (strlen($sheetName) >= 2 && str_starts_with($sheetName, "'") && str_ends_with($sheetName, "'")) {
            $sheetName = str_replace("''", "'", substr($sheetName, 1, -1));
        }
        if ($separatorPosition === false) {
            return $sheetName;
        }
        return $sheetName . '!' . strtoupper(str_replace('$', '', substr($range, $separatorPosition + 1)));
    }
}
