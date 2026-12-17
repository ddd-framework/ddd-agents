<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets\Syntax;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Why the JSON of a widget block does not read, and where: the problem in the words a JSON parser uses ("Expecting ','
 * delimiter") and its place in the block's JSON (line and column from 1, the character offset from 0). A problem the
 * JSON has as a whole (it is no object, it names no `type`, it nests deeper than a block read decodes) carries no
 * place. Built by {@see WidgetBlockJsonScanner}; the repair signal of the loop names it to the model
 * ({@see describe()}).
 */
class WidgetBlockJsonSyntaxError extends ValueObject
{
    public const string PROBLEM_EXPECTING_VALUE = 'Expecting value';

    public const string PROBLEM_EXPECTING_PROPERTY_NAME = 'Expecting property name enclosed in double quotes';

    public const string PROBLEM_EXPECTING_COLON = 'Expecting \':\' delimiter';

    public const string PROBLEM_EXPECTING_COMMA = 'Expecting \',\' delimiter';

    public const string PROBLEM_UNTERMINATED_STRING = 'Unterminated string';

    public const string PROBLEM_INVALID_ESCAPE = 'Invalid \\escape';

    public const string PROBLEM_INVALID_CONTROL_CHARACTER = 'Invalid control character in string';

    public const string PROBLEM_EXTRA_DATA = 'Extra data';

    public const string PROBLEM_NOT_AN_OBJECT = 'The block\'s JSON is not an object';

    public const string PROBLEM_NO_TYPE = 'The block\'s JSON names no string "type"';

    public const string PROBLEM_TOO_DEEP = 'The block\'s JSON nests deeper than a block is read';

    /** @var string The problem, one of the PROBLEM_* texts. */
    public string $problem;

    /** @var int|null The character offset of the problem in the block's JSON, from 0; null for a problem of the whole JSON. */
    public ?int $characterOffset = null;

    /** @var int|null The line of the problem in the block's JSON, from 1. */
    public ?int $lineNumber = null;

    /** @var int|null The column of the problem on its line, from 1. */
    public ?int $columnNumber = null;

    public function __construct(string $problem, ?int $characterOffset = null, ?int $lineNumber = null, ?int $columnNumber = null)
    {
        parent::__construct();
        $this->problem = $problem;
        $this->characterOffset = $characterOffset;
        $this->lineNumber = $lineNumber;
        $this->columnNumber = $columnNumber;
    }

    /** The problem and its place: `Expecting ',' delimiter: line 3 column 17 (char 245)`, or the problem alone. */
    public function describe(): string
    {
        if ($this->characterOffset === null) {
            return $this->problem;
        }
        return $this->problem . ': line ' . $this->lineNumber . ' column ' . $this->columnNumber . ' (char ' . $this->characterOffset . ')';
    }
}
