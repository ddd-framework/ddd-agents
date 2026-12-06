<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One target of a `copyFiles` call with several targets (`copies`): the files and folders to copy and the folder they
 * go into, as the model wrote them.
 */
class AgentDriveCopyOrder extends ValueObject
{
    /** @var string[] The files and folders to copy into `to`: workspace paths or references (`drive/<id>`, `images/901`) */
    public array $paths = [];

    /** @var string The target folder: `drivespaces/<space>/<folder>` or a folder of the own drive */
    public string $to = '';

    /**
     * @param string[] $paths
     * @param string $to
     * @return static
     */
    public static function of(array $paths, string $to): static
    {
        $agentDriveCopyOrder = new static();
        $agentDriveCopyOrder->paths = array_values(array_map('strval', $paths));
        $agentDriveCopyOrder->to = $to;
        return $agentDriveCopyOrder;
    }

    /**
     * The target as two orders of one call compare it: trimmed, repeated slashes collapsed, no leading or trailing
     * slash (`drivespaces/a/Plans/` and `drivespaces/a//Plans` are one target). '' when the order names no target.
     */
    public function getNormalizedTarget(): string
    {
        return trim((string)preg_replace('#/+#', '/', trim($this->to)), '/');
    }

    /**
     * The order as a tool argument (`{paths, to}`): what a stored step of the call carries for this target.
     *
     * @return array<string, mixed>
     */
    public function toToolArgument(): array
    {
        return ['paths' => $this->paths, 'to' => $this->to];
    }

    /** Two orders with the same paths and target are two orders: every target keeps its own result. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
