<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The application's label of an account or an agent space named in an inspect answer (its name, what it belongs to).
 * The package knows the ids only; the application's controller supplies the labels.
 */
class AgentInspectLabel extends ValueObject
{
    /** @var int The id of the account or the agent space */
    public int $id = 0;

    /** @var string The label */
    public string $label = '';

    /** @var string|null A second line (the kind of the space, the role of the account) */
    public ?string $description = null;

    /**
     * @param int $id
     * @param string $label
     * @param string|null $description
     * @return static
     */
    public static function of(int $id, string $label, ?string $description = null): static
    {
        $agentInspectLabel = new static();
        $agentInspectLabel->id = $id;
        $agentInspectLabel->label = $label;
        $agentInspectLabel->description = $description;
        return $agentInspectLabel;
    }
}
