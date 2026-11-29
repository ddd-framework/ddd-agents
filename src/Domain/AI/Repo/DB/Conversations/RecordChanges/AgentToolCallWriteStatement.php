<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\RecordChanges;

use DDD\Domain\Base\Repo\DB\Doctrine\Audit\DatabaseWriteStatement;
use DDD\Domain\Base\Repo\DB\Doctrine\Audit\DatabaseWriteStatementParameterCursor;
use DDD\Domain\Base\Repo\DB\Doctrine\Audit\DatabaseWriteStatementShape;

/**
 * One write statement of a tool call, read by the record-change capture ({@see AgentToolCallRecordChangeCapture}): the
 * statement audit's parser ({@see DatabaseWriteStatement}) without the normalisation a recorded-run comparison
 * applies, so the shape holds the values exactly as they were bound.
 *
 * @phpstan-consistent-constructor
 */
class AgentToolCallWriteStatement extends DatabaseWriteStatement
{
    /**
     * The statement's table, columns and bound values; null for a statement the parser does not understand.
     *
     * @return DatabaseWriteStatementShape|null
     */
    public function buildBoundShape(): ?DatabaseWriteStatementShape
    {
        $parameterCursor = new DatabaseWriteStatementParameterCursor($this->parameters);
        return match ($this->kind) {
            self::KIND_INSERT, self::KIND_REPLACE => $this->parseInsert($parameterCursor),
            self::KIND_UPDATE => $this->parseUpdate($parameterCursor),
            self::KIND_DELETE => $this->parseDelete($parameterCursor),
            default => null,
        };
    }
}
