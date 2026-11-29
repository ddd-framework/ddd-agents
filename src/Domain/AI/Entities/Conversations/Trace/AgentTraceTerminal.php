<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A shell command of a tool call as a terminal block: the command, where it ran, how it ended. Set by the package that
 * owns the tool ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentTraceStepEnricher}), from the stored call and
 * the result that package wrote itself. The output is built at the DEBUG level only.
 */
class AgentTraceTerminal extends ValueObject
{
    /** @var string|null The command line */
    public ?string $command = null;

    /** @var string|null The working directory after the command */
    public ?string $cwd = null;

    /** @var int|null The exit code; null while it runs or when the shell reported none */
    public ?int $exitCode = null;

    /** @var int|null How long the command ran */
    public ?int $durationMs = null;

    /** @var string|null DEBUG: the standard output as stored (head and tail when it was long) */
    public ?string $output = null;

    /** @var string|null DEBUG: the error output as stored */
    public ?string $errorOutput = null;

    /** @var bool Whether the stored output leaves a part out */
    public bool $isTruncated = false;

    /** @var bool Whether the command was started as a background job, or the call asked for the state of one */
    public bool $isBackground = false;

    /** @var string|null The id of the background job */
    public ?string $jobId = null;

    /** @var string|null The state of a background job the call asked for (`running`, `finished`, …) */
    public ?string $jobState = null;

    /** @var bool Whether the command was killed at its time limit */
    public bool $timedOut = false;
}
