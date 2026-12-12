<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Evals;

use RuntimeException;

/**
 * A record reference of an evaluation case (`{{ref:<kind>:<name>}}`) does not resolve in the case's scope: the
 * application answered null for it, read in the name of the case's account
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunnerService::resolveRecordReferencesOfCase()}). The fixture names a
 * record the scope does not have (a wrong name, a record that was deleted, a kind the application does not know), so
 * the case FAILS with a message naming the reference — never a not-applicable case, which would hide a broken fixture.
 *
 * Deliberately no subclass of {@see AgentEvalPreconditionNotEstablishedException}: a caller that turns that exception
 * into a not-applicable case does not catch this one, its generic error path fails the case.
 */
class AgentEvalRecordReferenceNotResolvedException extends RuntimeException
{
}
