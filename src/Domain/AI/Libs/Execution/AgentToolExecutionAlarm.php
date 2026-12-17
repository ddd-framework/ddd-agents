<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Execution;

use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;

/**
 * The time limit of one tool call as a SIGALRM (workers and console; without pcntl the call runs unbounded). When the
 * limit is reached it throws {@see AgentToolExecutionTimeoutException} INSIDE whatever the tool is doing, and keeps
 * throwing it every {@see REPEAT_SECONDS} until the body of the tool has ended: a tool that swallowed the first throw
 * (a `catch (Throwable)` around one target of a loop) is hit again in its next step, so an aborted call really stops
 * instead of running on without any limit. The executor ends the repetition once the body returned or threw to it
 * ({@see stopRepeatingAfterTheBodyEnded()}); {@see hasFired()} tells the caller that the limit was reached even when the
 * body still returned a result.
 *
 * One instance per guarded call: {@see arm()} before it, {@see disarm()} in `finally` (the previous handler and signal
 * mode are put back). The instance that guards the running call is kept for the executor's hook; nested guards
 * restore the outer one.
 */
class AgentToolExecutionAlarm
{
    /** @var int Seconds between two throws once the limit was reached and the body still runs */
    public const int REPEAT_SECONDS = 1;

    /** @var AgentToolExecutionAlarm|null The alarm guarding the call that runs now in this process */
    protected static ?AgentToolExecutionAlarm $guardingAlarm = null;

    protected string $toolName = '';

    protected int $timeoutSeconds = 0;

    protected bool $isArmed = false;

    protected bool $hasFired = false;

    protected bool $isRepeating = true;

    protected bool $previousAsyncSignals = false;

    /** @var callable|int|null The SIGALRM handler before {@see arm()} */
    protected mixed $previousHandler = null;

    protected ?AgentToolExecutionAlarm $outerAlarm = null;

    /** Whether this process can raise the alarm (pcntl with async signals) */
    public static function isSupported(): bool
    {
        return function_exists('pcntl_async_signals') && function_exists('pcntl_alarm') && function_exists('pcntl_signal');
    }

    /** Arms the limit for one call; a no-op without pcntl */
    public function arm(string $toolName, int $timeoutSeconds): void
    {
        if (!static::isSupported()) {
            return;
        }
        $this->toolName = $toolName;
        $this->timeoutSeconds = max(1, $timeoutSeconds);
        $this->hasFired = false;
        $this->isRepeating = true;
        $this->previousAsyncSignals = pcntl_async_signals(true);
        $this->previousHandler = pcntl_signal_get_handler(SIGALRM);
        $this->outerAlarm = static::$guardingAlarm;
        static::$guardingAlarm = $this;
        $this->isArmed = true;
        pcntl_signal(SIGALRM, [$this, 'abortExecutionOnAlarm']);
        pcntl_alarm($this->timeoutSeconds);
    }

    /**
     * The SIGALRM handler: marks the limit as reached, schedules the next throw while the body may still run, throws.
     *
     * @throws AgentToolExecutionTimeoutException while the call is guarded
     */
    public function abortExecutionOnAlarm(): void
    {
        if (!$this->isArmed) {
            return;
        }
        $this->hasFired = true;
        if ($this->isRepeating) {
            pcntl_alarm(static::REPEAT_SECONDS);
        }
        throw new AgentToolExecutionTimeoutException($this->toolName, $this->timeoutSeconds);
    }

    /** Clears the alarm and puts back the previous handler and signal mode; safe to call twice */
    public function disarm(): void
    {
        if (!$this->isArmed) {
            return;
        }
        $this->isArmed = false;
        pcntl_alarm(0);
        pcntl_signal(SIGALRM, $this->previousHandler ?? SIG_DFL);
        pcntl_async_signals($this->previousAsyncSignals);
        if (static::$guardingAlarm === $this) {
            static::$guardingAlarm = $this->outerAlarm;
        }
        $this->outerAlarm = null;
    }

    /** Whether the limit was reached while the call ran (also when the body swallowed the throw and returned) */
    public function hasFired(): bool
    {
        return $this->hasFired;
    }

    public function getToolName(): string
    {
        return $this->toolName;
    }

    public function getTimeoutSeconds(): int
    {
        return $this->timeoutSeconds;
    }

    /**
     * Called by the executor once the tool's body returned or threw to it: a limit that was reached stops repeating
     * (the platform's own work after the body — the failure answer, the records — must not be hit by it). A limit not
     * reached yet keeps guarding the rest of the call.
     */
    public static function stopRepeatingAfterTheBodyEnded(): void
    {
        $guardingAlarm = static::$guardingAlarm;
        if ($guardingAlarm === null || !$guardingAlarm->isArmed || !$guardingAlarm->hasFired) {
            return;
        }
        $guardingAlarm->isRepeating = false;
        pcntl_alarm(0);
    }

    /** The alarm guarding the call that runs now in this process; null outside a guarded call */
    public static function findGuardingAlarm(): ?AgentToolExecutionAlarm
    {
        return static::$guardingAlarm;
    }
}
