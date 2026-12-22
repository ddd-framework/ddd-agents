<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposePreset;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;

/**
 * The configuration of AgentConnections as one typed object (`AI.agentConnections`,
 * config/app/AI/agentConnections.php). Read through {@see self::current()}; nothing is cached across processes.
 */
class AgentConnectionsConfiguration extends ValueObject
{
    public const string CONFIG_KEY = 'AI.agentConnections';

    public const string DEFAULT_STAGE = 'local';

    public const string SLACK_INBOUND_EVENTS_API = 'EVENTS_API';
    public const string SLACK_INBOUND_SOCKET_MODE = 'SOCKET_MODE';

    /** @var string The environment variable of the key the credentials are encrypted with, when the config names none (a secret) */
    public const string DEFAULT_CREDENTIALS_KEY_ENVIRONMENT_VARIABLE = 'AI_AGENT_CONNECTIONS_ENCRYPTION_KEY';

    /** @var string The environment variable of the public base URL, when the config names none (a platform value) */
    public const string DEFAULT_PUBLIC_BASE_URL_ENVIRONMENT_VARIABLE = 'APP_PUBLIC_URL';

    /** @var string The tabs of an account's page ({@see buildConnectionPageUrl()}) */
    public const string CONNECTION_PAGE_TAB_RIGHTS = 'rights';
    public const string CONNECTION_PAGE_TAB_CHANNELS = 'channels';
    public const string CONNECTION_PAGE_TAB_PEOPLE = 'people';
    public const string CONNECTION_PAGE_TAB_FOLDERS = 'folders';
    public const string CONNECTION_PAGE_TAB_SIGNATURE = 'signature';
    public const string CONNECTION_PAGE_TAB_HISTORY = 'history';

    /** @var array<string, mixed> The raw configuration */
    protected array $configuration = [];

    public static function current(): static
    {
        $agentConnectionsConfiguration = new static();
        $configuration = Config::get(self::CONFIG_KEY);
        $agentConnectionsConfiguration->configuration = is_array($configuration) ? $configuration : [];
        return $agentConnectionsConfiguration;
    }

    /** @param array<string, mixed> $configuration a configuration of a test */
    public static function fromArray(array $configuration): static
    {
        $agentConnectionsConfiguration = new static();
        $agentConnectionsConfiguration->configuration = $configuration;
        return $agentConnectionsConfiguration;
    }

    public function isEnabled(): bool
    {
        return (bool)($this->configuration['enabled'] ?? false);
    }

    public function isAdapterEnabled(string $provider): bool
    {
        // the test double never runs in production, whatever the configuration says
        if ($provider === AgentConnection::PROVIDER_FAKE && $this->isProductionStage()) {
            return false;
        }
        return $this->isEnabled() && (bool)($this->configuration['adapters'][$provider]['enabled'] ?? false);
    }

    public function getAdapterSettings(string $provider): AgentConnectionAdapterSettings
    {
        $configuredSettings = $this->configuration['adapters'][$provider] ?? [];
        return AgentConnectionAdapterSettings::fromConfiguration(is_array($configuredSettings) ? $configuredSettings : []);
    }

    /** @return array<string, class-string> provider => adapter class */
    public function getAdapterClasses(): array
    {
        $adapterClasses = $this->configuration['adapters']['classes'] ?? [];
        return is_array($adapterClasses) ? $adapterClasses : [];
    }

    /** @return string[] the providers whose adapter is switched on */
    public function getEnabledProviders(): array
    {
        $enabledProviders = [];
        foreach (array_keys($this->getAdapterClasses()) as $provider) {
            if ($this->isAdapterEnabled((string)$provider)) {
                $enabledProviders[] = (string)$provider;
            }
        }
        return $enabledProviders;
    }

    /**
     * The stage this process runs in: the process environment first, then the env files, then the server variables
     * (`$_SERVER`, where PHP-FPM and Symfony's runtime may put the variable without `getenv()` or `$_ENV` seeing it;
     * Core's `Config::getStage()` reads them too, so the stage files and the connections agree)
     */
    public function getCurrentStage(): string
    {
        $variableName = (string)($this->configuration['stageEnvironmentVariable'] ?? 'APP_STAGE');
        $stage = static::readEnvironmentValue($variableName);
        if (($stage === null || $stage === '') && $variableName !== '' && is_scalar($_SERVER[$variableName] ?? null)) {
            $stage = trim((string)$_SERVER[$variableName]);
        }
        return $stage !== null && $stage !== '' ? $stage : self::DEFAULT_STAGE;
    }

    public function isProductionStage(): bool
    {
        return $this->getCurrentStage() === (string)($this->configuration['productionStage'] ?? 'prod');
    }

    /**
     * Whether a send outside production may reach every recipient (the setting `nonProductionAllowsEveryRecipient`,
     * default false): the stage's recipient guard is then not applied, as in production. Only an explicit `true` counts.
     */
    public function isEveryRecipientAllowedOutsideProduction(): bool
    {
        return ($this->configuration['nonProductionAllowsEveryRecipient'] ?? false) === true;
    }

    /** @return string[] lower-case addresses that may receive sends outside production (the setting `nonProductionAllowedRecipients`) */
    public function getNonProductionAllowedRecipients(): array
    {
        $configuredRecipients = $this->configuration['nonProductionAllowedRecipients'] ?? [];
        $allowedRecipients = [];
        foreach (is_array($configuredRecipients) ? $configuredRecipients : [] as $configuredRecipient) {
            $allowedRecipient = mb_strtolower(trim($configuredRecipient));
            if ($allowedRecipient !== '') {
                $allowedRecipients[] = $allowedRecipient;
            }
        }
        return $allowedRecipients;
    }

    public function getCredentialsKeyEnvironmentVariable(): string
    {
        return (string)($this->configuration['credentialsKeyEnvironmentVariable'] ?? self::DEFAULT_CREDENTIALS_KEY_ENVIRONMENT_VARIABLE);
    }

    /** The committed `publicBaseUrl` when set, else the value of `publicBaseUrlEnvironmentVariable`; without a trailing slash */
    public function getPublicBaseUrl(): string
    {
        $configuredBaseUrl = trim((string)($this->configuration['publicBaseUrl'] ?? ''));
        if ($configuredBaseUrl !== '') {
            return rtrim($configuredBaseUrl, '/');
        }
        $variableName = (string)($this->configuration['publicBaseUrlEnvironmentVariable'] ?? self::DEFAULT_PUBLIC_BASE_URL_ENVIRONMENT_VARIABLE);
        return rtrim((string)static::readEnvironmentValue($variableName), '/');
    }

    /**
     * The path of the OAuth callback route, `%s` = the provider in lower case (`oAuthCallbackPath`, default
     * {@see \DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService::CALLBACK_PATH}): set it when the
     * application mounts the connections routes under another prefix. It must match the mounted route exactly; the
     * provider's console registers the resulting redirect URI.
     */
    public function getOAuthCallbackPath(string $fallbackPath): string
    {
        $configuredPath = trim((string)($this->configuration['oAuthCallbackPath'] ?? ''));
        return $configuredPath !== '' && str_starts_with($configuredPath, '/') && substr_count($configuredPath, '%s') === 1 ? $configuredPath : $fallbackPath;
    }

    /**
     * The cache group of the locks and counters of the connections (`lockCacheGroup`: the token refresh lock, the
     * generation counter of the read cache): a group every web and worker process shares and that takes locks and
     * counters (`'redis'`: Redis or Valkey). Null when not set ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService}
     * then takes the `redis` group when configured, else Core's default group).
     */
    public function getLockCacheGroup(): ?string
    {
        $cacheGroup = trim((string)($this->configuration['lockCacheGroup'] ?? ''));
        return $cacheGroup !== '' ? $cacheGroup : null;
    }

    public function getSettingsPagePath(): string
    {
        return (string)($this->configuration['settingsPagePath'] ?? '/');
    }

    /**
     * The absolute URL of one account's page: `<public base URL><settingsPagePath>/<connectionId>/<tab>` with
     * `$queryParameters` (since the connections redesign; the host routes the page and redirects its older
     * `?profile=<id>` links)
     *
     * @param array<string, string|int> $queryParameters
     */
    public function buildConnectionPageUrl(int $agentConnectionId, string $tab = self::CONNECTION_PAGE_TAB_RIGHTS, array $queryParameters = []): string
    {
        return rtrim($this->getPublicBaseUrl(), '/') . rtrim($this->getSettingsPagePath(), '/') . '/' . $agentConnectionId . '/' . rawurlencode($tab)
            . ($queryParameters !== [] ? '?' . http_build_query($queryParameters) : '');
    }

    /** @var int The default of `mailAttachmentMaxBytes`: 25 MiB, the largest attachment a common mailbox accepts */
    public const int DEFAULT_MAIL_ATTACHMENT_MAX_BYTES = 26_214_400;

    /**
     * The most bytes of one mail attachment the agent reads (`mailAttachmentMaxBytes`): a larger one is refused before
     * its bytes are fetched, never cut. A caller's own cap (a drive's import, a picture view) can only lower it.
     */
    public function getMailAttachmentMaxBytes(): int
    {
        $configuredMaxBytes = $this->configuration['mailAttachmentMaxBytes'] ?? null;
        return is_int($configuredMaxBytes) && $configuredMaxBytes > 0 ? $configuredMaxBytes : self::DEFAULT_MAIL_ATTACHMENT_MAX_BYTES;
    }

    public function getLimit(string $limitName, int $fallback): int
    {
        return (int)($this->configuration['limits'][$limitName] ?? $fallback);
    }

    /**
     * The highest level the application allows for `$capability` (`capabilityLevelCeilings`), lowered further by the
     * provider's own `adapters.<PROVIDER>.capabilityLevelCeilings` when `$provider` is named: OFF = the capability is
     * not offered; the highest level when neither names one. An unknown configured value counts as OFF (fails closed).
     */
    public function getCapabilityLevelCeiling(string $capability, ?string $provider = null): string
    {
        $ceiling = static::readCapabilityLevelCeiling($this->configuration['capabilityLevelCeilings'] ?? [], $capability);
        if ($provider !== null) {
            $adapterCeiling = static::readCapabilityLevelCeiling($this->configuration['adapters'][$provider]['capabilityLevelCeilings'] ?? [], $capability);
            $ceiling = AgentConnectionPermission::lowerLevel($ceiling, $adapterCeiling);
        }
        return $ceiling;
    }

    /**
     * @var array<string, array<string, mixed>> The package's presets per purpose (`purposePresets` of
     * `AI.agentConnections` replaces one purpose whole): levels per capability, places, whether a released space follows
     * the connection, approver rule, main connection, the switch "on your explicit request". The
     * defaults: the account "for the agent" is the standard way for spaces (wide,
     * the asker approves, main connection once released); a personal account gives no space anything (its owner
     * approves, the switch on); a team account its space (the asker approves).
     */
    public const array DEFAULT_PURPOSE_PRESETS = [
        AgentConnection::PURPOSE_AGENT => [
            'levels' => ['MAIL' => 'SEND_BY_RULE', 'CALENDAR' => 'SEND_WITH_APPROVAL', 'CONTACTS' => 'READ', 'FILES' => 'SEND_WITH_APPROVAL', 'CHAT' => 'SEND_WITH_APPROVAL'],
            'places' => AgentConnectionPurposePreset::PLACES_SHAREABLE_SPACES,
            'releaseFollowsConnection' => true,
            'approverRule' => AgentConnection::APPROVER_ASKER,
            'becomesMain' => AgentConnectionPurposePreset::MAIN_ALWAYS,
            'ownerRequestAllowed' => false,
        ],
        AgentConnection::PURPOSE_PERSONAL => [
            'levels' => ['MAIL' => 'SEND_WITH_APPROVAL', 'CALENDAR' => 'SEND_WITH_APPROVAL', 'CONTACTS' => 'READ', 'FILES' => 'READ', 'CHAT' => 'READ'],
            'places' => AgentConnectionPurposePreset::PLACES_NONE,
            'releaseFollowsConnection' => false,
            'approverRule' => AgentConnection::APPROVER_OWNER,
            'becomesMain' => AgentConnectionPurposePreset::MAIN_NEVER,
            'ownerRequestAllowed' => true,
        ],
        AgentConnection::PURPOSE_TEAM => [
            'levels' => ['MAIL' => 'SEND_WITH_APPROVAL', 'CALENDAR' => 'READ', 'CONTACTS' => 'READ', 'FILES' => 'READ', 'CHAT' => 'SEND_WITH_APPROVAL'],
            'places' => AgentConnectionPurposePreset::PLACES_OWNING_SPACE,
            'releaseFollowsConnection' => true,
            'approverRule' => AgentConnection::APPROVER_ASKER,
            'becomesMain' => AgentConnectionPurposePreset::MAIN_IF_NO_AGENT_MAIN,
            'ownerRequestAllowed' => false,
        ],
    ];

    /**
     * The preset of one purpose: the configured one (`purposePresets.<PURPOSE>`, replaces the package's default of that
     * purpose whole), else the package's default. An unknown level in a configured preset counts as READ (fail closed).
     */
    public function getPurposePreset(string $purpose): AgentConnectionPurposePreset
    {
        $configuredPresets = $this->configuration['purposePresets'] ?? [];
        $presetConfiguration = is_array($configuredPresets) && is_array($configuredPresets[$purpose] ?? null)
            ? $configuredPresets[$purpose]
            : (static::DEFAULT_PURPOSE_PRESETS[$purpose] ?? static::DEFAULT_PURPOSE_PRESETS[AgentConnection::PURPOSE_PERSONAL]);
        $purposePreset = AgentConnectionPurposePreset::newInstance();
        $purposePreset->purpose = in_array($purpose, AgentConnection::PURPOSES, true) ? $purpose : AgentConnection::PURPOSE_PERSONAL;
        $levelsByCapability = [];
        foreach ((array)($presetConfiguration['levels'] ?? []) as $capability => $level) {
            $level = strtoupper(trim((string)$level));
            $levelsByCapability[(string)$capability] = in_array($level, AgentConnectionPermission::LEVELS, true) ? $level : AgentConnectionPermission::LEVEL_READ;
        }
        $purposePreset->levels = AgentConnectionCapabilityCeilings::fromLevelsByCapability($levelsByCapability);
        $places = (string)($presetConfiguration['places'] ?? AgentConnectionPurposePreset::PLACES_NONE);
        $purposePreset->places = in_array($places, [AgentConnectionPurposePreset::PLACES_NONE, AgentConnectionPurposePreset::PLACES_SHAREABLE_SPACES, AgentConnectionPurposePreset::PLACES_OWNING_SPACE], true)
            ? $places : AgentConnectionPurposePreset::PLACES_NONE;
        $purposePreset->releaseFollowsConnection = (bool)($presetConfiguration['releaseFollowsConnection'] ?? false);
        $approverRule = (string)($presetConfiguration['approverRule'] ?? AgentConnection::APPROVER_OWNER);
        $purposePreset->approverRule = in_array($approverRule, AgentConnection::APPROVER_RULES, true) ? $approverRule : AgentConnection::APPROVER_OWNER;
        $becomesMain = (string)($presetConfiguration['becomesMain'] ?? AgentConnectionPurposePreset::MAIN_NEVER);
        $purposePreset->becomesMain = in_array($becomesMain, [AgentConnectionPurposePreset::MAIN_NEVER, AgentConnectionPurposePreset::MAIN_ALWAYS, AgentConnectionPurposePreset::MAIN_IF_NO_AGENT_MAIN], true)
            ? $becomesMain : AgentConnectionPurposePreset::MAIN_NEVER;
        // the per-request path exists for personal connections only
        $purposePreset->ownerRequestAllowed = $purposePreset->purpose === AgentConnection::PURPOSE_PERSONAL && (bool)($presetConfiguration['ownerRequestAllowed'] ?? false);
        return $purposePreset;
    }

    /** @param mixed $capabilityLevelCeilings capability => level as configured */
    protected static function readCapabilityLevelCeiling(mixed $capabilityLevelCeilings, string $capability): string
    {
        if (!is_array($capabilityLevelCeilings) || !array_key_exists($capability, $capabilityLevelCeilings)) {
            return AgentConnectionPermission::LEVEL_SEND_BY_RULE;
        }
        $configuredLevel = strtoupper(trim((string)$capabilityLevelCeilings[$capability]));
        return in_array($configuredLevel, AgentConnectionPermission::LEVELS, true) ? $configuredLevel : AgentConnectionPermission::LEVEL_OFF;
    }


    /** The value of an environment variable: the process environment first, then the env files; null when unset */
    public static function readEnvironmentValue(string $variableName): ?string
    {
        if ($variableName === '') {
            return null;
        }
        $processValue = getenv($variableName);
        if ($processValue !== false) {
            return (string)$processValue;
        }
        $fileValue = Config::getEnv($variableName);
        if ($fileValue === null || $fileValue === false) {
            return null;
        }
        $fileValue = (string)$fileValue;
        // an unresolved secret-manager reference (a prefix the application names) is no value
        foreach ((array)(Config::get(static::CONFIG_KEY . '.unresolvedSecretReferencePrefixes') ?? []) as $referencePrefix) {
            if ((string)$referencePrefix !== '' && str_starts_with($fileValue, (string)$referencePrefix)) {
                return null;
            }
        }
        return $fileValue;
    }
}
