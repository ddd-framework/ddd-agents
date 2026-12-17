<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations;

use RuntimeException;
use Throwable;

/**
 * Thrown by the agent loop's alarm when a tool runs longer than its execution timeout. It arrives INSIDE whatever
 * the tool is doing at that moment, so code that catches every error of a remote call must let this one pass:
 * caught there, the tool would carry on without any limit.
 */
class AgentToolExecutionTimeoutException extends RuntimeException
{
    public function __construct(string $toolName, int $timeoutSeconds)
    {
        parent::__construct(sprintf(
            "tool '%s' exceeded the %ds execution timeout and was aborted — the underlying call (likely a stuck "
            . 'external API) did not return.',
            $toolName,
            $timeoutSeconds
        ));
    }

    /**
     * The timeout itself, or the first one along the `getPrevious()` chain of an exception that wrapped it (an adapter's
     * catch-all around a remote call); null when the chain holds none. A catch-all on a tool path rethrows what this
     * finds instead of its own wrapper, so the loop answers the timeout text and never "internal error".
     */
    public static function findInChain(Throwable $throwable): ?self
    {
        for ($current = $throwable; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof self) {
                return $current;
            }
        }
        return null;
    }

    /** @var int The most characters of the result a body returned after its abort that the failure keeps */
    public const int RESULT_AFTER_ABORT_MAX_CHARACTERS = 1500;

    /**
     * The failure of a call whose body swallowed the abort and still returned a result: the limit stands, and what the
     * body reported is kept as what it did before it stopped (it may have changed things; the caller checks).
     */
    public static function afterTheBodyWentOn(string $toolName, int $timeoutSeconds, string $resultOfTheBody): static
    {
        $timeoutException = new static($toolName, $timeoutSeconds);
        $resultOfTheBody = trim($resultOfTheBody);
        $timeoutException->message = sprintf(
            "tool '%s' exceeded the %ds execution timeout and was aborted; it went on for a moment after the abort, so what it did may persist — check before you repeat it.",
            $toolName,
            $timeoutSeconds
        ) . ($resultOfTheBody !== ''
            ? ' What it reported before it stopped: ' . mb_substr($resultOfTheBody, 0, static::RESULT_AFTER_ABORT_MAX_CHARACTERS)
                . (mb_strlen($resultOfTheBody) > static::RESULT_AFTER_ABORT_MAX_CHARACTERS ? ' …' : '')
            : '');
        return $timeoutException;
    }
}
