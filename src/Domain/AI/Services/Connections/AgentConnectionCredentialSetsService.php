<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCredentials;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCredentialSets;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionCredentials;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionCredentialsUnavailableException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Encrypt;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * The credentials of the connections: encrypted at rest with the stage's key, decrypted only inside an adapter call.
 *
 * The key is the environment variable `AI.agentConnections.credentialsKeyEnvironmentVariable`; one per stage, so a
 * production row copied into a dev database cannot be decrypted there (its fingerprint differs and the read refuses).
 * Without a key nothing is stored: a connect fails closed with a named error, never with a plain-text fallback.
 *
 * Every read and write here runs with the rights restrictions switched off: the credentials table is never readable
 * under rights ({@see \DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionCredentials}).
 *
 * @method AgentConnectionCredentials|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentConnectionCredentialSets findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method AgentConnectionCredentials update(AgentConnectionCredentials &$entity)
 */
class AgentConnectionCredentialSetsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnectionCredentials::class;

    public const string MISSING_KEY = 'AgentConnections cannot store credentials: the encryption key %s is not set in this stage. Ask the operators to provide it.';

    public const string SYSTEM_SECRET_NOT_SET = 'The system secret of this connection (%s) is not set in this stage. Set the variable in the environment of this stage.';

    public const string SYSTEM_SECRET_NOT_SET_UNDER_EITHER_NAME = 'The system secret of this connection is not set in this stage: neither %s (the variable the adapter is configured with) nor %s (the name stored when the connection was made) has a value. Set %s in the environment of this stage.';

    /** @var array<string, true> the connections whose legacy variable name was logged in this process, keyed by connection id and name */
    protected array $loggedLegacySystemSecretVariables = [];

    public const string FOREIGN_KEY = 'The credentials of this connection were encrypted in another stage and cannot be read here. Connect it again in this stage.';

    /**
     * Stores the secret payload of a connection, encrypted; replaces what the connection had.
     *
     * @throws AgentConnectionRefusedException when the stage has no key
     */
    public function storeSecrets(
        AgentConnection $agentConnection,
        string $credentialType,
        AgentConnectionSecretPayload $secretPayload,
        ?int $accessTokenExpiresAtUnixTime = null,
        ?string $environmentVariableName = null
    ): AgentConnectionCredentials {
        $encryptionKey = $this->requireEncryptionKey();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionCredentials = $this->findOfConnection($agentConnection) ?? AgentConnectionCredentials::newInstance();
            $agentConnectionCredentials->agentConnectionId = (int)$agentConnection->id;
            $agentConnectionCredentials->credentialType = $credentialType;
            $agentConnectionCredentials->encryptedPayload = (string)Encrypt::encrypt((string)json_encode($secretPayload->toEncryptableArray()), $encryptionKey);
            $agentConnectionCredentials->keyFingerprint = static::fingerprintOfKey($encryptionKey);
            $agentConnectionCredentials->accessTokenExpiresAt = $accessTokenExpiresAtUnixTime !== null ? DateTime::fromTimestamp($accessTokenExpiresAtUnixTime) : null;
            $agentConnectionCredentials->environmentVariableName = $environmentVariableName;
            $agentConnectionCredentials->update();
            return $agentConnectionCredentials;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The decrypted secrets of a connection.
     *
     * @throws AgentConnectionRefusedException no credentials, no key, or a payload of another stage
     */
    public function readSecrets(AgentConnection $agentConnection): AgentConnectionSecretPayload
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionCredentials = $this->findOfConnection($agentConnection);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$agentConnectionCredentials instanceof AgentConnectionCredentials) {
            throw new AgentConnectionCredentialsUnavailableException('This connection has no credentials. Connect it again.');
        }
        if ($agentConnectionCredentials->credentialType === AgentConnectionCredentials::TYPE_ENVIRONMENT_REFERENCE) {
            return new AgentConnectionSecretPayload(['token' => $this->readSystemSecretValue($agentConnection, $agentConnectionCredentials)]);
        }
        $encryptionKey = $this->requireEncryptionKey();
        if ($agentConnectionCredentials->keyFingerprint !== static::fingerprintOfKey($encryptionKey)) {
            throw new AgentConnectionCredentialsUnavailableException(static::FOREIGN_KEY);
        }
        $decryptedPayload = Encrypt::decrypt((string)$agentConnectionCredentials->encryptedPayload, $encryptionKey);
        $values = is_string($decryptedPayload) ? json_decode($decryptedPayload, true) : null;
        if (!is_array($values)) {
            throw new AgentConnectionCredentialsUnavailableException(static::FOREIGN_KEY);
        }
        return new AgentConnectionSecretPayload($values);
    }

    /**
     * The environment variable the adapter of the connection is configured with for its system secret (the Slack bot
     * token); null when its adapter has none. This name, not the one stored in the credentials row, is authoritative.
     */
    public function findConfiguredSystemSecretVariableName(AgentConnection $agentConnection): ?string
    {
        return AgentConnectionsConfiguration::current()->getAdapterSettings((string)$agentConnection->provider)->getSystemSecretEnvironmentVariable();
    }

    /**
     * The variable name stored in the credentials row of a system connection (ENVIRONMENT_REFERENCE) when it was made;
     * null for any other connection or without credentials. Reads the row with the rights restrictions switched off.
     */
    public function findStoredSystemSecretVariableName(AgentConnection $agentConnection): ?string
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionCredentials = $this->findOfConnection($agentConnection);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$agentConnectionCredentials instanceof AgentConnectionCredentials
            || $agentConnectionCredentials->credentialType !== AgentConnectionCredentials::TYPE_ENVIRONMENT_REFERENCE) {
            return null;
        }
        $storedVariableName = trim((string)$agentConnectionCredentials->environmentVariableName);
        return $storedVariableName !== '' ? $storedVariableName : null;
    }

    /**
     * Why the system secret of a system connection cannot be read in this stage (names the variables, never a value);
     * null when it can, and for every connection that is not agent-owned. Cheap: an environment lookup of the configured
     * variable; the credentials row is read only when that variable has no value.
     */
    public function findSystemSecretUnreadableText(AgentConnection $agentConnection): ?string
    {
        if (!$agentConnection->isAgentOwned()) {
            return null;
        }
        $configuredVariableName = $this->findConfiguredSystemSecretVariableName($agentConnection);
        if ($configuredVariableName !== null && static::hasEnvironmentValue($configuredVariableName)) {
            return null;
        }
        try {
            $storedVariableName = $this->findStoredSystemSecretVariableName($agentConnection);
        } catch (Throwable) {
            // the row cannot be read now: unknown, not "missing"; readSecrets() reports the actual failure at use
            return null;
        }
        if ($storedVariableName === null) {
            // no environment reference stored: not a system secret (or no credentials, which readSecrets() names)
            return null;
        }
        if (static::hasEnvironmentValue($storedVariableName)) {
            return null;
        }
        return static::buildSystemSecretNotSetText($configuredVariableName, $storedVariableName);
    }

    /** Whether the system secret of the connection can be read here; true for a connection without one */
    public function isSystemSecretReadable(AgentConnection $agentConnection): bool
    {
        return $this->findSystemSecretUnreadableText($agentConnection) === null;
    }

    /**
     * The value of a system secret: the adapter's configured variable first, then the name stored in the row (a
     * connection made before a rename; logged once per process and connection). The stored name is no longer
     * authoritative, so a renamed variable heals every row without a data step.
     *
     * @throws AgentConnectionCredentialsUnavailableException when neither variable has a value (both named)
     */
    protected function readSystemSecretValue(AgentConnection $agentConnection, AgentConnectionCredentials $agentConnectionCredentials): string
    {
        $configuredVariableName = $this->findConfiguredSystemSecretVariableName($agentConnection);
        $storedVariableName = trim((string)$agentConnectionCredentials->environmentVariableName);
        $storedVariableName = $storedVariableName !== '' ? $storedVariableName : null;
        if ($configuredVariableName !== null) {
            $configuredValue = AgentConnectionsConfiguration::readEnvironmentValue($configuredVariableName);
            if ($configuredValue !== null && $configuredValue !== '') {
                return $configuredValue;
            }
        }
        if ($storedVariableName !== null && $storedVariableName !== $configuredVariableName) {
            $storedValue = AgentConnectionsConfiguration::readEnvironmentValue($storedVariableName);
            if ($storedValue !== null && $storedValue !== '') {
                if ($configuredVariableName !== null) {
                    $this->logLegacySystemSecretVariableOnce($agentConnection, $storedVariableName, $configuredVariableName);
                }
                return $storedValue;
            }
        }
        throw new AgentConnectionCredentialsUnavailableException(static::buildSystemSecretNotSetText($configuredVariableName, $storedVariableName));
    }

    /** One warning per process and connection: the connection still reads its secret under a legacy variable name */
    protected function logLegacySystemSecretVariableOnce(AgentConnection $agentConnection, string $legacyVariableName, string $configuredVariableName): void
    {
        $logKey = $agentConnection->id . ':' . $legacyVariableName;
        if (isset($this->loggedLegacySystemSecretVariables[$logKey])) {
            return;
        }
        $this->loggedLegacySystemSecretVariables[$logKey] = true;
        DDDService::instance()->getLogger()->warning('[AgentConnections] system connection reads its secret under a legacy variable name', [
            'agentConnectionId' => $agentConnection->id,
            'provider' => $agentConnection->provider,
            'legacyVariableName' => $legacyVariableName,
            'configuredVariableName' => $configuredVariableName,
        ]);
    }

    /** The text of a system secret that is not set: one name, or both when the configured and the stored name differ */
    public static function buildSystemSecretNotSetText(?string $configuredVariableName, ?string $storedVariableName): string
    {
        if ($configuredVariableName !== null && $storedVariableName !== null && $configuredVariableName !== $storedVariableName) {
            return sprintf(static::SYSTEM_SECRET_NOT_SET_UNDER_EITHER_NAME, $configuredVariableName, $storedVariableName, $configuredVariableName);
        }
        return sprintf(static::SYSTEM_SECRET_NOT_SET, $configuredVariableName ?? $storedVariableName ?? 'no variable named');
    }

    protected static function hasEnvironmentValue(string $variableName): bool
    {
        $value = AgentConnectionsConfiguration::readEnvironmentValue($variableName);
        return $value !== null && $value !== '';
    }

    /** When the stored access token expires; null = unknown or none */
    public function findAccessTokenExpiry(AgentConnection $agentConnection): ?int
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionCredentials = $this->findOfConnection($agentConnection);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionCredentials?->accessTokenExpiresAt?->getTimestamp();
    }

    /** Deletes the credentials of a connection (disconnect); the audit stays */
    public function deleteSecrets(AgentConnection $agentConnection): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $this->findOfConnection($agentConnection)?->delete();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    public function hasEncryptionKey(): bool
    {
        $encryptionKey = AgentConnectionsConfiguration::readEnvironmentValue(AgentConnectionsConfiguration::current()->getCredentialsKeyEnvironmentVariable());
        return $encryptionKey !== null && strlen($encryptionKey) >= 16;
    }

    protected function findOfConnection(AgentConnection $agentConnection): ?AgentConnectionCredentials
    {
        $repository = AgentConnectionCredentials::getRepoClassInstance();
        $alias = $repository::getBaseModelAlias();
        $queryBuilder = $repository::createQueryBuilder(true);
        $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
        $agentConnectionCredentials = $repository->find($queryBuilder, false);
        return $agentConnectionCredentials instanceof AgentConnectionCredentials ? $agentConnectionCredentials : null;
    }

    /** @throws AgentConnectionRefusedException */
    /** The key of stored secrets (and of the PKCE verifier in an OAuth state); refuses without one */
    public function requireEncryptionKey(): string
    {
        $variableName = AgentConnectionsConfiguration::current()->getCredentialsKeyEnvironmentVariable();
        $encryptionKey = AgentConnectionsConfiguration::readEnvironmentValue($variableName);
        if ($encryptionKey === null || strlen($encryptionKey) < 16) {
            throw new AgentConnectionCredentialsUnavailableException(sprintf(static::MISSING_KEY, $variableName));
        }
        return $encryptionKey;
    }

    public static function fingerprintOfKey(string $encryptionKey): string
    {
        return substr(hash('sha256', 'agent-connections|' . $encryptionKey), 0, 32);
    }
}
