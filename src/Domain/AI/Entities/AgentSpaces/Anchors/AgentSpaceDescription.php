<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How one anchored space is named for one account: the label the chip, the list and the model read, its icon and the
 * heading of its group in the list. The answer of the host hook
 * {@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService::describeSharedAgentSpaceOfAccount()} (a team space
 * named after its customer); the default is the configured name and icon of the kind.
 */
class AgentSpaceDescription extends ValueObject
{
    /** @var string The name the owner and the model read ("Admin team", "Team Acme") */
    public string $label = '';

    /** @var string|null The icon name (a package icon of the web client, `AGENTS_ICON_NAMES`); null = the kind's default */
    public ?string $icon = null;

    /** @var string|null The heading of the space's group in the list; null = the configured name of the kind */
    public ?string $groupLabel = null;

    public static function fromLabelAndIcon(string $label, ?string $icon = null, ?string $groupLabel = null): static
    {
        $agentSpaceDescription = new static();
        $agentSpaceDescription->label = $label;
        $agentSpaceDescription->icon = $icon;
        $agentSpaceDescription->groupLabel = $groupLabel;
        return $agentSpaceDescription;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->label . '|' . ($this->icon ?? '') . '|' . ($this->groupLabel ?? ''));
    }
}
