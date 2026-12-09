<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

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

    /** @return string[] lower-case addresses that may receive sends outside production */
    public function getNonProductionAllowedRecipients(): array
    {
        $variableName = (string)($this->configuration['nonProductionAllowedRecipientsEnvironmentVariable'] ?? '');
        $allowedRecipients = [];
        foreach (explode(',', (string)static::readEnvironmentValue($variableName)) as $configuredRecipient) {
            $allowedRecipient = mb_strtolower(trim($configuredRecipient));
            if ($allowedRecipient !== '') {
                $allowedRecipients[] = $allowedRecipient;
            }
        }
        return $allowedRecipients;
    }

    public function getCredentialsKeyEnvironmentVariable(): string
    {
        return (string)($this->configuration['credentialsKeyEnvironmentVariable'] ?? 'AGENT_CONNECTIONS_CREDENTIALS_KEY');
    }

    /** The committed `publicBaseUrl` when set, else the value of `publicBaseUrlEnvironmentVariable`; without a trailing slash */
    public function getPublicBaseUrl(): string
    {
        $configuredBaseUrl = trim((string)($this->configuration['publicBaseUrl'] ?? ''));
        if ($configuredBaseUrl !== '') {
            return rtrim($configuredBaseUrl, '/');
        }
        $variableName = (string)($this->configuration['publicBaseUrlEnvironmentVariable'] ?? 'PUBLIC_URL');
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

    /** @var int The default of {@see getMailFilesMaxBytes()}: Gmail's 25 MB of files per message */
    public const int DEFAULT_MAIL_FILES_MAX_BYTES = 26214400;

    /** @var int The default of {@see getMailSignatureDerivationMailCount()} (decision 2026-12-09: 40) */
    public const int DEFAULT_MAIL_SIGNATURE_DERIVATION_MAIL_COUNT = 40;

    /**
     * The most bytes of all files of ONE outgoing mail together (`mailFilesMaxBytes`, default 25 MB, Gmail's limit),
     * measured as the files' stated sizes; the encoded message is about a third larger. Since 0.41.0
     */
    public function getMailFilesMaxBytes(): int
    {
        $configuredMaxBytes = $this->configuration['mailFilesMaxBytes'] ?? null;
        return is_int($configuredMaxBytes) && $configuredMaxBytes > 0 ? $configuredMaxBytes : self::DEFAULT_MAIL_FILES_MAX_BYTES;
    }

    /** How many sent mails deriveMailSignature reads (`mailSignatureDerivationMailCount`, 5 to 100, default 40). Since 0.41.0 */
    public function getMailSignatureDerivationMailCount(): int
    {
        $configuredCount = $this->configuration['mailSignatureDerivationMailCount'] ?? null;
        return is_int($configuredCount) ? max(5, min(100, $configuredCount)) : self::DEFAULT_MAIL_SIGNATURE_DERIVATION_MAIL_COUNT;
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
