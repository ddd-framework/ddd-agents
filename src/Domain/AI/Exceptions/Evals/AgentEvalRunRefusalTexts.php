<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Evals;

/**
 * The sentences a client shows when an eval run cannot start or a follow-up names nothing to run, next to the code it
 * branches on (the refusal code of
 * {@see \DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException} and
 * {@see \DDD\Domain\AI\Exceptions\Evals\AgentEvalRunAlreadyRunningException}, the code of an estimate's blocker). A client
 * translates them by their English text: they are listed in `i18n/server-messages.json`.
 */
class AgentEvalRunRefusalTexts
{
    public const string SCHEMA_MISSING_MESSAGE = 'Eval runs cannot be started here yet: the database lacks the columns of the run record.';

    public const string USAGE_LOG_OFF_MESSAGE = 'Eval runs cannot be started here: the AI usage log is switched off, so their cost can be neither measured nor capped.';

    public const string CAP_MISSING_MESSAGE = 'Set a cost cap before you start the eval run.';

    public const string CAP_BELOW_ESTIMATE_MESSAGE = 'The cost cap is below the estimate of this eval run: raise the cap or select fewer cases.';

    public const string CAP_ABOVE_MAXIMUM_MESSAGE = 'The cost cap is above the highest cap allowed here: choose a lower cap.';

    public const string ESTIMATE_ABOVE_MAXIMUM_CAP_MESSAGE = 'The estimate of this eval run is above the highest cost cap allowed here: select fewer cases.';

    public const string ESTIMATE_CHANGED_MESSAGE = 'The estimate of this eval run changed since it was shown: check the new estimate and confirm again.';

    public const string NOTHING_TO_RUN_MESSAGE = 'This selection plans no case that can run here.';

    public const string UNKNOWN_SUITE_MESSAGE = 'The selection names a suite this application does not define.';

    public const string UNKNOWN_MODEL_MESSAGE = 'The selection names a model the model catalog does not know.';

    public const string ALREADY_RUNNING_MESSAGE = 'Another eval run is still running here: wait until it ends or stop it first.';

    public const string FOLLOW_UP_KIND_INVALID_MESSAGE = 'The kind of a follow-up run must be REST or REPEAT.';

    public const string FOLLOW_UP_NOTHING_LEFT_MESSAGE = 'Every case run of this eval run has run: there is no rest left to run.';

    public const string FOLLOW_UP_NO_CASES_MESSAGE = 'This eval run stored no case runs: there is nothing to repeat.';

    public const string FOLLOW_UP_CASES_WITHOUT_SUITE_MESSAGE = 'No case run of this eval run can be repeated: none names its suite, and no single configured suite holds its fixture or case.';
}
