<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One SQL statement of the inspect reads with its parameters, built without a connection so its shape can be tested.
 * Every value is bound under a name of its own ({@see bind()}), so a condition used twice never repeats a placeholder.
 */
class AgentInspectSqlStatement extends ValueObject
{
    /** @var string The statement */
    public string $sql = '';

    /** @var array The bound values by placeholder name (without the colon) */
    public array $parameters = [];

    /** @var array The parameter types of the values that need one (list parameters), by placeholder name */
    public array $parameterTypes = [];

    /**
     * Binds a value under a new name and answers its placeholder.
     *
     * @param string $name the readable part of the name
     * @param mixed $value
     * @param mixed $parameterType the type of a list parameter; null for a scalar
     * @return string the placeholder, colon included
     */
    public function bind(string $name, mixed $value, mixed $parameterType = null): string
    {
        $parameterName = $name . '_' . count($this->parameters);
        $this->parameters[$parameterName] = $value;
        if ($parameterType !== null) {
            $this->parameterTypes[$parameterName] = $parameterType;
        }
        return ':' . $parameterName;
    }
}
