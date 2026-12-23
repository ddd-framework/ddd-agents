<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;

/**
 * The configuration of the anchored agent spaces as one typed object (`AI.agentSpaceAnchors`,
 * config/app/AI/agentSpaceAnchors.php). Read through {@see self::current()}; nothing is cached across calls, so a test
 * that overrides a setting is read at once. Every kind is off by default.
 */
class AgentSpaceAnchorsConfiguration extends ValueObject
{
    public const string CONFIG_KEY = 'AI.agentSpaceAnchors';

    /** @var string The key of the shared audience when the configuration names none */
    public const string DEFAULT_SHARED_AUDIENCE_KEY = 'INTERNAL_ADMINS';

    /** @var string The name of the shared space when the configuration names none */
    public const string DEFAULT_SHARED_SPACE_NAME = 'Admin team';

    /** @var string The icon of the shared space when the configuration names none */
    public const string DEFAULT_SHARED_SPACE_ICON = 'business';

    /** @var string The name of a personal space when the configuration names none */
    public const string DEFAULT_PERSONAL_SPACE_NAME = 'Personal space';

    /** @var string The icon of a personal space when the configuration names none */
    public const string DEFAULT_PERSONAL_SPACE_ICON = 'user';

    /** @var string The characters a shared audience key consists of */
    public const string SHARED_AUDIENCE_KEY_PATTERN = '/^[A-Za-z0-9_.\-]{1,64}$/';

    /** @var array<string, mixed> The raw configuration */
    protected array $configuration = [];

    public static function current(): static
    {
        $configuration = Config::get(self::CONFIG_KEY);
        return static::fromArray(is_array($configuration) ? $configuration : []);
    }

    /** @param array<string, mixed> $configuration a configuration (a test's) */
    public static function fromArray(array $configuration): static
    {
        $agentSpaceAnchorsConfiguration = new static();
        $agentSpaceAnchorsConfiguration->configuration = $configuration;
        return $agentSpaceAnchorsConfiguration;
    }

    /** Whether the application switched the shared space on */
    public function isSharedEnabled(): bool
    {
        return (bool)($this->findKindSettings(AgentSpaceAnchor::KIND_SHARED)['enabled'] ?? false);
    }

    /** Whether the application switched the personal spaces on */
    public function isPersonalEnabled(): bool
    {
        return (bool)($this->findKindSettings(AgentSpaceAnchor::KIND_PERSONAL)['enabled'] ?? false);
    }

    /**
     * Whether the personal spaces are switched on BESIDE the application's own spaces (`personal.besideApplicationSpaces`):
     * the application anchors its spaces on an entity of its own and offers the personal space next to them. Then a
     * start without a key stays in the application's own space, a personal conversation may carry a working context
     * ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService}) and a conversation moves from an
     * application space into the personal space. False while the personal kind is off.
     */
    public function isPersonalBesideApplicationSpaces(): bool
    {
        return $this->isPersonalEnabled()
            && (bool)($this->findKindSettings(AgentSpaceAnchor::KIND_PERSONAL)['besideApplicationSpaces'] ?? false);
    }

    /**
     * Whether the shared spaces are switched on BESIDE the application's own spaces (`shared.besideApplicationSpaces`):
     * team spaces (e.g. one per customer, {@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService::findSharedAudienceKeysOfAccount()})
     * next to the spaces the application anchors on its own entity. Then a start without a key stays in the
     * application's own space, a shared conversation may carry a working context and a conversation moves between an
     * application space and a shared space (confirmed). False while the shared kind is off.
     */
    public function isSharedBesideApplicationSpaces(): bool
    {
        return $this->isSharedEnabled()
            && (bool)($this->findKindSettings(AgentSpaceAnchor::KIND_SHARED)['besideApplicationSpaces'] ?? false);
    }

    /** Whether any kind runs beside the application's own spaces ({@see self::isPersonalBesideApplicationSpaces()}, {@see self::isSharedBesideApplicationSpaces()}) */
    public function isAnyKindBesideApplicationSpaces(): bool
    {
        return $this->isPersonalBesideApplicationSpaces() || $this->isSharedBesideApplicationSpaces();
    }

    /** Whether the anchored `$kind` runs beside the application's own spaces */
    public function isKindBesideApplicationSpaces(string $kind): bool
    {
        return match ($kind) {
            AgentSpaceAnchor::KIND_SHARED => $this->isSharedBesideApplicationSpaces(),
            AgentSpaceAnchor::KIND_PERSONAL => $this->isPersonalBesideApplicationSpaces(),
            default => false,
        };
    }

    /** Whether `$kind` is switched on; the record kind is reserved and never on in this release */
    public function isKindEnabled(string $kind): bool
    {
        return match ($kind) {
            AgentSpaceAnchor::KIND_SHARED => $this->isSharedEnabled(),
            AgentSpaceAnchor::KIND_PERSONAL => $this->isPersonalEnabled(),
            default => false,
        };
    }

    /** Whether any kind is switched on */
    public function isAnyKindEnabled(): bool
    {
        return $this->isSharedEnabled() || $this->isPersonalEnabled();
    }

    /** Whether `$sharedAudienceKey` is a well-formed audience key ({@see self::SHARED_AUDIENCE_KEY_PATTERN}) */
    public static function isValidSharedAudienceKey(string $sharedAudienceKey): bool
    {
        return preg_match(static::SHARED_AUDIENCE_KEY_PATTERN, $sharedAudienceKey) === 1;
    }

    /** The key of the shared audience; a key that is no valid key falls back to the default */
    public function getSharedAudienceKey(): string
    {
        $sharedAudienceKey = trim((string)($this->findKindSettings(AgentSpaceAnchor::KIND_SHARED)['audienceKey'] ?? ''));
        return preg_match(static::SHARED_AUDIENCE_KEY_PATTERN, $sharedAudienceKey) === 1 ? $sharedAudienceKey : static::DEFAULT_SHARED_AUDIENCE_KEY;
    }

    /** The name the chip and the model read for the shared space */
    public function getSharedSpaceName(): string
    {
        return $this->findText(AgentSpaceAnchor::KIND_SHARED, 'name', static::DEFAULT_SHARED_SPACE_NAME);
    }

    public function getSharedSpaceIcon(): string
    {
        return $this->findText(AgentSpaceAnchor::KIND_SHARED, 'icon', static::DEFAULT_SHARED_SPACE_ICON);
    }

    /** The name the chip and the model read for a personal space */
    public function getPersonalSpaceName(): string
    {
        return $this->findText(AgentSpaceAnchor::KIND_PERSONAL, 'name', static::DEFAULT_PERSONAL_SPACE_NAME);
    }

    public function getPersonalSpaceIcon(): string
    {
        return $this->findText(AgentSpaceAnchor::KIND_PERSONAL, 'icon', static::DEFAULT_PERSONAL_SPACE_ICON);
    }

    /** @return array<string, mixed> the settings of one kind (`shared`, `personal`) */
    protected function findKindSettings(string $kind): array
    {
        $kindSettings = $this->configuration[strtolower($kind)] ?? [];
        return is_array($kindSettings) ? $kindSettings : [];
    }

    protected function findText(string $kind, string $settingName, string $default): string
    {
        $text = trim((string)($this->findKindSettings($kind)[$settingName] ?? ''));
        return $text !== '' ? $text : $default;
    }
}
