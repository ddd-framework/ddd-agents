<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One choice the host offers on the channel form of a chat connection: an account right a person needs to be answered
 * in a channel (`requiredAccountRight`), the purpose a new conversation of the channel starts (`purposeName`), or an
 * account a chat user may be linked to. The host's list, never the package's
 * ({@see \DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionsTrait::findAddressRightChoices()}).
 */
class AgentConnectionAddressChoice extends ValueObject
{
    /** @var string What is stored: the right's name, the purpose's name, the account id as text */
    public string $value = '';

    /** @var string What a person reads (already in the host's words and language) */
    public string $label = '';

    /** @var string|null One line under the label; null = none */
    public ?string $description = null;

    public static function of(string $value, string $label, ?string $description = null): static
    {
        $agentConnectionAddressChoice = static::newInstance();
        $agentConnectionAddressChoice->value = $value;
        $agentConnectionAddressChoice->label = $label;
        $agentConnectionAddressChoice->description = $description;
        return $agentConnectionAddressChoice;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->value);
    }
}
