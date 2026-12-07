<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Google;

use DDD\Domain\AI\Libs\Connections\CappedStreamReader;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFile;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFileContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionOAuthGrant;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCredentials;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionExpiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionGrantRevokedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionInternalFailureException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Traits\Connections\GoogleDriveAgentConnectionAdapterTrait;
use DDD\Domain\AI\Services\Connections\Adapters\GoogleDocumentsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CopyingDriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MyDriveSearchingDriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\FilesAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\OAuthAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\DDDService;
use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleDrive;
use Google\Service\Oauth2 as GoogleOauth2;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Throwable;
use DDD\Domain\AI\Traits\Connections\GoogleMailAgentConnectionAdapterTrait;
use DDD\Domain\AI\Traits\Connections\GoogleCalendarAgentConnectionAdapterTrait;
use DDD\Domain\AI\Traits\Connections\GoogleContactsAgentConnectionAdapterTrait;

/**
 * Google Workspace in mode 1: an account connects its own Google account by OAuth (mail, calendar, contacts and the
 * directory, drive). One consent, one connection, several capabilities; the scopes the consent granted decide which
 * capabilities the connection offers ({@see getScopesByCapability()}).
 *
 * Client id and secret are environment variables (`AI.agentConnections.adapters.GOOGLE.*EnvironmentVariable`); the
 * consent asks offline access, so the refresh token outlives the session, and the access token is refreshed before it
 * expires. A refused refresh (`invalid_grant`, `unauthorized_client`) marks the connection GRANT_REVOKED; a missing refresh
 * token EXPIRED; a transient failure of the refresh changes no status.
 */
#[Exclude]
class GoogleAgentConnectionAdapter extends AgentConnectionAdapter implements OAuthAgentConnectionAdapter, MailAgentConnectionAdapter, CalendarAgentConnectionAdapter, ContactsAgentConnectionAdapter, FilesAgentConnectionAdapter, DriveAgentConnectionAdapter, CopyingDriveAgentConnectionAdapter, MyDriveSearchingDriveAgentConnectionAdapter, GoogleDocumentsAgentConnectionAdapter
{
    use GoogleDriveAgentConnectionAdapterTrait;
    use GoogleMailAgentConnectionAdapterTrait;
    use GoogleCalendarAgentConnectionAdapterTrait;
    use GoogleContactsAgentConnectionAdapterTrait;

    /** @var string[] the OAuth errors of a refresh that mean "refused": the grant is gone, the account connects again */
    public const array REFUSED_REFRESH_ERRORS = ['invalid_grant', 'unauthorized_client'];

    public const string PROVIDER = AgentConnection::PROVIDER_GOOGLE;

    /** @var string[] The authserv-id Gmail's receiving servers write into Authentication-Results */
    public const array TRUSTED_AUTHENTICATION_SERVER_IDS = ['mx.google.com'];

    public const array IDENTITY_SCOPES = ['openid', 'https://www.googleapis.com/auth/userinfo.email', 'https://www.googleapis.com/auth/userinfo.profile'];

    /**
     * The scopes per capability and level, cumulative: a level needs its own scopes and those of every level below.
     * The connect asks only for the scopes of the chosen levels; a higher level asks for its additional scopes then
     * (incremental consent).
     *
     * @var array<string, array<string, string[]>> capability => level => the scopes that level adds
     */
    public const array SCOPES_BY_CAPABILITY_AND_LEVEL = [
        AgentConnectionPermission::CAPABILITY_MAIL => [
            AgentConnectionPermission::LEVEL_READ => ['https://www.googleapis.com/auth/gmail.readonly'],
            AgentConnectionPermission::LEVEL_DRAFT => ['https://www.googleapis.com/auth/gmail.compose'],
            AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL => ['https://www.googleapis.com/auth/gmail.send'],
        ],
        AgentConnectionPermission::CAPABILITY_CALENDAR => [
            AgentConnectionPermission::LEVEL_READ => ['https://www.googleapis.com/auth/calendar.readonly'],
            AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL => ['https://www.googleapis.com/auth/calendar.events'],
        ],
        AgentConnectionPermission::CAPABILITY_CONTACTS => [
            AgentConnectionPermission::LEVEL_READ => [
                'https://www.googleapis.com/auth/contacts.readonly', 'https://www.googleapis.com/auth/contacts.other.readonly', 'https://www.googleapis.com/auth/directory.readonly',
            ],
            AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL => ['https://www.googleapis.com/auth/contacts'],
        ],
        AgentConnectionPermission::CAPABILITY_FILES => [
            AgentConnectionPermission::LEVEL_READ => ['https://www.googleapis.com/auth/drive.readonly'],
            AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL => ['https://www.googleapis.com/auth/drive'],
        ],
    ];

    /** @var array<string, string[]> a granted scope => the narrower scopes it covers */
    public const array SCOPE_IMPLICATIONS = [
        'https://www.googleapis.com/auth/gmail.modify' => ['https://www.googleapis.com/auth/gmail.readonly'],
        'https://www.googleapis.com/auth/calendar' => ['https://www.googleapis.com/auth/calendar.readonly', 'https://www.googleapis.com/auth/calendar.events'],
        'https://www.googleapis.com/auth/contacts' => ['https://www.googleapis.com/auth/contacts.readonly'],
        'https://www.googleapis.com/auth/drive' => ['https://www.googleapis.com/auth/drive.readonly'],
    ];

    /** @var int seconds before the expiry at which the access token is refreshed */
    public const int REFRESH_MARGIN_SECONDS = 120;

    public const int MAXIMUM_BODY_CHARACTERS = 20000;

    /** @var int The most bytes of a file read as text (an export or a download); the rest is never fetched */
    public const int MAXIMUM_FILE_READ_BYTES = 2_000_000;

    public const string DRIVE_FILES_URL = 'https://www.googleapis.com/drive/v3/files/';

    /** @var int Depth limit of the MIME tree walk of a mail */
    public const int MAXIMUM_MIME_DEPTH = 8;

    /** @var int[] Gmail's answers to an unknown or malformed mail id (404, 400): the attachment read answers "not found" */
    public const array GMAIL_UNKNOWN_ID_STATUSES = [400, 404];

    /** @var int How long a token refresh may hold the per-connection lock */
    public const int REFRESH_LOCK_SECONDS = 20;

    /** @var int How long a caller that finds the refresh lock held waits before it looks again */
    public const int REFRESH_LOCK_POLL_MILLISECONDS = 250;

    protected ?GoogleClient $authorizedClient = null;

    public function getCapabilities(): array
    {
        return array_keys(static::SCOPES_BY_CAPABILITY_AND_LEVEL);
    }

    public function getScopesByCapability(): array
    {
        $scopesByCapability = [];
        foreach (array_keys(static::SCOPES_BY_CAPABILITY_AND_LEVEL) as $capability) {
            $scopesByCapability[$capability] = $this->getScopesFor($capability, AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        }
        return $scopesByCapability;
    }

    public function getScopesFor(string $capability, string $level): array
    {
        $scopes = [];
        foreach (static::SCOPES_BY_CAPABILITY_AND_LEVEL[$capability] ?? [] as $addingLevel => $addedScopes) {
            if ($level !== AgentConnectionPermission::LEVEL_OFF && AgentConnectionPermission::rankOfLevel($addingLevel) <= AgentConnectionPermission::rankOfLevel($level)) {
                $scopes = [...$scopes, ...$addedScopes];
            }
        }
        return array_values(array_unique($scopes));
    }

    public function findMissingScopes(array $grantedScopes, string $capability, string $level): array
    {
        $coveredScopes = $grantedScopes;
        foreach ($grantedScopes as $grantedScope) {
            $coveredScopes = [...$coveredScopes, ...(static::SCOPE_IMPLICATIONS[$grantedScope] ?? [])];
        }
        return array_values(array_diff($this->getScopesFor($capability, $level), $coveredScopes));
    }

    public function isConfigured(): bool
    {
        return $this->getClientId() !== null && $this->getClientSecret() !== null;
    }

    public function forConnection(AgentConnection $agentConnection): static
    {
        $boundAdapter = parent::forConnection($agentConnection);
        $boundAdapter->authorizedClient = null;
        return $boundAdapter;
    }

    public function buildAuthorizationUrl(string $state, string $redirectUri, array $scopes, ?string $loginHint, string $codeChallenge): string
    {
        $googleClient = $this->createUnauthorizedClient($redirectUri);
        $googleClient->setScopes(array_values(array_unique([...static::IDENTITY_SCOPES, ...$scopes])));
        $googleClient->setAccessType('offline');
        $googleClient->setPrompt('consent');
        $googleClient->setIncludeGrantedScopes(true);
        $googleClient->setState($state);
        if ($loginHint !== null && $loginHint !== '') {
            $googleClient->setLoginHint($loginHint);
        }
        $allowedHostedDomains = (array)($this->getSettings()->allowedHostedDomains);
        if (count($allowedHostedDomains) === 1) {
            $googleClient->setHostedDomain((string)$allowedHostedDomains[0]);
        }
        return $googleClient->createAuthUrl(null, ['code_challenge' => $codeChallenge, 'code_challenge_method' => 'S256']);
    }

    public function exchangeAuthorizationCode(string $authorizationCode, string $redirectUri, string $codeVerifier): AgentConnectionOAuthGrant
    {
        $googleClient = $this->createUnauthorizedClient($redirectUri);
        $tokenAnswer = $googleClient->fetchAccessTokenWithAuthCode($authorizationCode, $codeVerifier);
        if (!is_array($tokenAnswer) || isset($tokenAnswer['error']) || !isset($tokenAnswer['access_token'])) {
            throw new AgentConnectionRefusedException('Google did not accept the consent: ' . (string)($tokenAnswer['error_description'] ?? $tokenAnswer['error'] ?? 'no token'));
        }
        $oAuthGrant = $this->grantFromTokenAnswer($tokenAnswer);
        $googleClient->setAccessToken($tokenAnswer);
        $userInfo = (new GoogleOauth2($googleClient))->userinfo->get();
        $oAuthGrant->externalAccountId = (string)$userInfo->getId();
        $oAuthGrant->emailAddress = $userInfo->getEmail() !== null ? mb_strtolower((string)$userInfo->getEmail()) : null;
        $oAuthGrant->displayName = $userInfo->getName();
        $oAuthGrant->hostedDomain = $userInfo->getHd();
        $allowedHostedDomains = array_map('mb_strtolower', $this->getSettings()->allowedHostedDomains);
        if ($allowedHostedDomains !== [] && !in_array(mb_strtolower((string)$oAuthGrant->hostedDomain), $allowedHostedDomains, true)) {
            throw new AgentConnectionRefusedException('Only accounts of ' . implode(', ', $allowedHostedDomains) . ' may be connected.');
        }
        return $oAuthGrant;
    }

    public function refreshAccessToken(AgentConnectionSecretPayload $secretPayload): AgentConnectionOAuthGrant
    {
        $refreshToken = $secretPayload->get('refreshToken');
        if ($refreshToken === null || $refreshToken === '') {
            throw new AgentConnectionExpiredException('No refresh token: connect again.');
        }
        try {
            $tokenAnswer = $this->fetchTokenAnswerWithRefreshToken($refreshToken);
        } catch (Throwable $refreshFailure) {
            throw new AgentConnectionProviderException('Google token refresh failed: ' . $refreshFailure->getMessage(), previous: $refreshFailure);
        }
        if (isset($tokenAnswer['error'])) {
            if (in_array($tokenAnswer['error'], static::REFUSED_REFRESH_ERRORS, true)) {
                throw new AgentConnectionGrantRevokedException('Google refused the refresh (' . $tokenAnswer['error'] . '): connect again.');
            }
            throw new AgentConnectionProviderException('Google token refresh failed: ' . (string)$tokenAnswer['error']);
        }
        $oAuthGrant = $this->grantFromTokenAnswer($tokenAnswer);
        $oAuthGrant->refreshToken ??= $refreshToken;
        return $oAuthGrant;
    }

    /**
     * The token endpoint's answer to a refresh: the new token, or `error` (`invalid_grant` when Google refuses the
     * grant). Throws on a failure of the request itself.
     *
     * @return array<string, mixed>
     */
    protected function fetchTokenAnswerWithRefreshToken(string $refreshToken): array
    {
        return (array)$this->createUnauthorizedClient(null)->fetchAccessTokenWithRefreshToken($refreshToken);
    }

    public function revokeGrant(AgentConnectionSecretPayload $secretPayload): void
    {
        $token = $secretPayload->get('refreshToken') ?? $secretPayload->get('accessToken');
        if ($token !== null && $token !== '') {
            $this->createUnauthorizedClient(null)->revokeToken($token);
        }
    }

    public const string CONTACT_READ_MASK = 'names,emailAddresses,phoneNumbers,organizations,biographies,memberships,metadata,photos,addresses,birthdays,urls';
    public const string OTHER_CONTACT_READ_MASK = 'names,emailAddresses,phoneNumbers,metadata';

    /** @var string[] */
    public const array DIRECTORY_SOURCES = ['DIRECTORY_SOURCE_TYPE_DOMAIN_PROFILE', 'DIRECTORY_SOURCE_TYPE_DOMAIN_CONTACT'];

    public function searchFiles(string $query, int $maximumResults, array $allowedFolderIds): AgentConnectionFiles
    {
        $googleDrive = new GoogleDrive($this->getAuthorizedClient());
        $escapedQuery = str_replace(['\\', "'"], ['\\\\', "\\'"], $query);
        $conditions = ['trashed = false'];
        if ($query !== '') {
            $conditions[] = "(name contains '$escapedQuery' or fullText contains '$escapedQuery')";
        }
        if ($allowedFolderIds !== []) {
            $folderConditions = [];
            foreach ($allowedFolderIds as $allowedFolderId) {
                $folderConditions[] = "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $allowedFolderId) . "' in parents";
            }
            $conditions[] = '(' . implode(' or ', $folderConditions) . ')';
        }
        $listAnswer = $googleDrive->files->listFiles([
            'q' => implode(' and ', $conditions),
            'pageSize' => max(1, min(50, $maximumResults)),
            'fields' => 'files(id,name,mimeType,modifiedTime,size,parents,owners(emailAddress))',
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
        ]);
        $files = new AgentConnectionFiles();
        foreach ($listAnswer->getFiles() ?? [] as $driveFile) {
            $addedElement = $this->toFile($driveFile);
            $files->add($addedElement);
        }
        return $files;
    }

    public function readFile(string $fileId, int $maximumCharacters, array $allowedFolderIds): AgentConnectionFileContent
    {
        $googleDrive = new GoogleDrive($this->getAuthorizedClient());
        $driveFile = $googleDrive->files->get($fileId, ['fields' => 'id,name,mimeType,parents,size', 'supportsAllDrives' => true]);
        if ($allowedFolderIds !== [] && array_intersect($driveFile->getParents() ?? [], $allowedFolderIds) === []) {
            throw new AgentConnectionRefusedException('This file lies outside the folders released for this connection.');
        }
        $mimeType = (string)$driveFile->getMimeType();
        $exportMimeTypes = [
            'application/vnd.google-apps.document' => 'text/plain',
            'application/vnd.google-apps.spreadsheet' => 'text/csv',
            'application/vnd.google-apps.presentation' => 'text/plain',
        ];
        $isExport = isset($exportMimeTypes[$mimeType]);
        if (!$isExport && !str_starts_with($mimeType, 'text/') && !in_array($mimeType, ['application/json', 'application/xml', 'text/csv'], true)) {
            throw new AgentConnectionRefusedException("The file type $mimeType cannot be read as text here.");
        }
        if (!$isExport && (int)$driveFile->getSize() > static::MAXIMUM_FILE_READ_BYTES) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is larger than %d MB and is not read.', (string)$driveFile->getName(), intdiv(static::MAXIMUM_FILE_READ_BYTES, 1000000)));
        }
        // streamed and read up to the limit (an export has no size beforehand)
        $downloadResponse = $this->getAuthorizedClient()->authorize()->request('GET', static::DRIVE_FILES_URL . rawurlencode($fileId) . ($isExport ? '/export' : ''), [
            'query' => $isExport ? ['mimeType' => $exportMimeTypes[$mimeType]] : ['alt' => 'media', 'supportsAllDrives' => 'true'],
            'stream' => true,
            'http_errors' => false,
            'timeout' => 60,
        ]);
        if ($downloadResponse->getStatusCode() >= 400) {
            throw AgentConnectionProviderException::withProviderStatus(sprintf('The drive provider failed (%d) to deliver "%s".', $downloadResponse->getStatusCode(), (string)$driveFile->getName()), $downloadResponse->getStatusCode());
        }
        $text = CappedStreamReader::read($downloadResponse->getBody(), static::MAXIMUM_FILE_READ_BYTES);
        if ($text === null) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is larger than %d MB and is not read.', (string)$driveFile->getName(), intdiv(static::MAXIMUM_FILE_READ_BYTES, 1000000)));
        }
        $text = mb_check_encoding($text, 'UTF-8') ? $text : (string)mb_scrub($text, 'UTF-8');
        $fileContent = new AgentConnectionFileContent();
        $fileContent->fileId = $fileId;
        $fileContent->name = (string)$driveFile->getName();
        $fileContent->mimeType = $mimeType;
        $fileContent->isTruncated = mb_strlen($text) > $maximumCharacters;
        $fileContent->text = static::shorten($text, $maximumCharacters);
        return $fileContent;
    }

    public function createTextFile(string $name, string $text, ?string $parentFolderId): AgentConnectionSendResult
    {
        $allowedFolderIds = $this->requireConnection()->getScopeBoundaryValues('FOLDER');
        if ($allowedFolderIds !== [] && ($parentFolderId === null || !in_array($parentFolderId, $allowedFolderIds, true))) {
            throw new AgentConnectionRefusedException('A new file must go into one of the released folders: ' . implode(', ', $allowedFolderIds) . '.');
        }
        $googleDrive = new GoogleDrive($this->getAuthorizedClient());
        $driveFile = new GoogleDrive\DriveFile();
        $driveFile->setName($name);
        if ($parentFolderId !== null) {
            $driveFile->setParents([$parentFolderId]);
        }
        $createdFile = $googleDrive->files->create($driveFile, ['data' => $text, 'mimeType' => 'text/plain', 'uploadType' => 'multipart', 'supportsAllDrives' => true, 'fields' => 'id']);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$createdFile->getId();
        return $sendResult;
    }

    /**
     * An authorized client; refreshes and stores the access token when it is about to expire. The refresh runs under a
     * lock per connection: parallel tool calls wait for the one refresh and read its stored token instead of
     * refreshing (and overwriting the stored credentials) each.
     */
    protected function getAuthorizedClient(): GoogleClient
    {
        if ($this->authorizedClient !== null) {
            return $this->authorizedClient;
        }
        $agentConnection = $this->requireConnection();
        $agentConnectionCredentialSetsService = $this->getCredentialSetsService();
        $secretPayload = $agentConnectionCredentialSetsService->readSecrets($agentConnection);
        if ($this->isAccessTokenDue()) {
            $secretPayload = $this->refreshAccessTokenUnderLock();
        }
        $googleClient = $this->createUnauthorizedClient(null);
        $googleClient->setAccessToken(['access_token' => (string)$secretPayload->get('accessToken'), 'expires_in' => 3600, 'created' => (new DateTime())->getTimestamp()]);
        return $this->authorizedClient = $googleClient;
    }

    protected function isAccessTokenDue(): bool
    {
        $expiresAtUnixTime = $this->getCredentialSetsService()->findAccessTokenExpiry($this->requireConnection()) ?? 0;
        return $expiresAtUnixTime < (new DateTime())->getTimestamp() + static::REFRESH_MARGIN_SECONDS;
    }

    /**
     * Refreshes once per connection at a time; a caller that finds the lock taken waits and reads the new token. A
     * refused lock counts as held only when the cache takes a fresh lock ({@see canCacheHoldLocks()}): a cache that
     * refuses every lock (APCu loaded but switched off for the CLI, `apc.enable_cli=0`) refreshes without the lock
     * instead of waiting and failing. Two refreshes at once are harmless: the last stored token wins, and a refresh token
     * the other one rotated is re-read before a refusal counts as revoked ({@see refreshAndStoreAccessTokenWhenDue()}).
     */
    protected function refreshAccessTokenUnderLock(): AgentConnectionSecretPayload
    {
        $agentConnection = $this->requireConnection();
        $agentConnectionCredentialSetsService = $this->getCredentialSetsService();
        $cache = $this->getRefreshLockCache();
        $lockKey = 'agentConnectionTokenRefresh_' . (int)$agentConnection->id;
        $lockToken = $this->acquireRefreshLock($cache, $lockKey);
        if ($lockToken === null && !$this->canCacheHoldLocks($cache)) {
            return $this->refreshAndStoreAccessTokenWhenDue();
        }
        $waitedMilliseconds = 0;
        while ($lockToken === null && $waitedMilliseconds < static::REFRESH_LOCK_SECONDS * 1000) {
            $this->waitForRefreshLock(static::REFRESH_LOCK_POLL_MILLISECONDS);
            $waitedMilliseconds += static::REFRESH_LOCK_POLL_MILLISECONDS;
            if (!$this->isAccessTokenDue()) {
                return $agentConnectionCredentialSetsService->readSecrets($agentConnection);
            }
            $lockToken = $this->acquireRefreshLock($cache, $lockKey);
        }
        if ($lockToken === null) {
            throw new AgentConnectionInternalFailureException('Another call is refreshing the Google token of this connection; try again in a moment.');
        }
        try {
            return $this->refreshAndStoreAccessTokenWhenDue();
        } finally {
            try {
                $cache->releaseLock($lockKey, $lockToken);
            } catch (Throwable) {
                // the lock expires by itself
            }
        }
    }

    /**
     * Reads the stored token; refreshes and stores it when it is still due (another process may have refreshed it).
     * A refused refresh re-reads the stored refresh token first: when another process rotated it meanwhile, the stored
     * one is used; only a refusal of the stored refresh token itself reaches the caller as GRANT_REVOKED.
     */
    protected function refreshAndStoreAccessTokenWhenDue(): AgentConnectionSecretPayload
    {
        $agentConnection = $this->requireConnection();
        $agentConnectionCredentialSetsService = $this->getCredentialSetsService();
        $secretPayload = $agentConnectionCredentialSetsService->readSecrets($agentConnection);
        if (!$this->isAccessTokenDue()) {
            return $secretPayload;
        }
        try {
            $oAuthGrant = $this->refreshAccessToken($secretPayload);
        } catch (AgentConnectionGrantRevokedException $refused) {
            // a refresh token another process rotated meanwhile is refused too: the stored one decides
            $storedSecretPayload = $agentConnectionCredentialSetsService->readSecrets($agentConnection);
            if ((string)$storedSecretPayload->get('refreshToken') === (string)$secretPayload->get('refreshToken')) {
                throw $refused;
            }
            if (!$this->isAccessTokenDue()) {
                return $storedSecretPayload;
            }
            $secretPayload = $storedSecretPayload;
            $oAuthGrant = $this->refreshAccessToken($secretPayload);
        }
        $secretPayload = $secretPayload->with('accessToken', $oAuthGrant->accessToken)->with('refreshToken', $oAuthGrant->refreshToken);
        $agentConnectionCredentialSetsService->storeSecrets($agentConnection, AgentConnectionCredentials::TYPE_OAUTH, $secretPayload, $oAuthGrant->expiresAtUnixTime);
        return $secretPayload;
    }

    /** The refresh lock's token; null when it is held or the cache refuses it */
    protected function acquireRefreshLock(Cache $cache, string $lockKey): ?string
    {
        try {
            return $cache->acquireLock($lockKey, static::REFRESH_LOCK_SECONDS);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Whether the cache takes a lock at all (a probe lock under a fresh key, {@see AgentConnectionLockCacheService::canCacheHoldLocks()}).
     * False when it refuses the probe or throws: the refresh then runs without the lock.
     */
    protected function canCacheHoldLocks(Cache $cache): bool
    {
        return $this->getAgentConnectionLockCacheService()->canCacheHoldLocks($cache);
    }

    /**
     * The cache that holds the refresh lock: `AI.agentConnections.lockCacheGroup` when set, else the `redis` group
     * when configured, else Core's default group ({@see AgentConnectionLockCacheService::getLockAndCounterCache()})
     */
    protected function getRefreshLockCache(): Cache
    {
        return $this->getAgentConnectionLockCacheService()->getLockAndCounterCache();
    }

    protected function getAgentConnectionLockCacheService(): AgentConnectionLockCacheService
    {
        /** @var AgentConnectionLockCacheService $agentConnectionLockCacheService */
        $agentConnectionLockCacheService = DDDService::instance()->getService(AgentConnectionLockCacheService::class);
        return $agentConnectionLockCacheService;
    }

    protected function waitForRefreshLock(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }

    protected function createUnauthorizedClient(?string $redirectUri): GoogleClient
    {
        if (!$this->isConfigured()) {
            throw new AgentConnectionRefusedException('The Google connection is not configured in this stage (client id and secret are missing).');
        }
        $googleClient = new GoogleClient();
        $googleClient->setClientId((string)$this->getClientId());
        $googleClient->setClientSecret((string)$this->getClientSecret());
        if ($redirectUri !== null) {
            $googleClient->setRedirectUri($redirectUri);
        }
        return $googleClient;
    }

    /** @param array<string, mixed> $tokenAnswer */
    protected function grantFromTokenAnswer(array $tokenAnswer): AgentConnectionOAuthGrant
    {
        $oAuthGrant = new AgentConnectionOAuthGrant();
        $oAuthGrant->accessToken = (string)$tokenAnswer['access_token'];
        $oAuthGrant->refreshToken = isset($tokenAnswer['refresh_token']) ? (string)$tokenAnswer['refresh_token'] : null;
        $oAuthGrant->expiresAtUnixTime = (new DateTime())->getTimestamp() + (int)($tokenAnswer['expires_in'] ?? 3600);
        $oAuthGrant->grantedScopes = array_values(array_filter(explode(' ', (string)($tokenAnswer['scope'] ?? ''))));
        return $oAuthGrant;
    }

    protected function toFile(GoogleDrive\DriveFile $driveFile): AgentConnectionFile
    {
        $file = new AgentConnectionFile();
        $file->fileId = (string)$driveFile->getId();
        $file->name = (string)$driveFile->getName();
        $file->mimeType = (string)$driveFile->getMimeType();
        $file->modifiedAt = static::parseProviderTime($driveFile->getModifiedTime());
        $file->sizeBytes = $driveFile->getSize() !== null ? (int)$driveFile->getSize() : null;
        $file->parentIds = $driveFile->getParents() ?? [];
        $firstOwner = ($driveFile->getOwners() ?? [])[0] ?? null;
        $file->ownerAddress = $firstOwner?->getEmailAddress();
        return $file;
    }

    /** @return string[] */
    protected static function splitAddresses(string $headerValue): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $headerValue))));
    }

    protected static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected static function base64UrlDecode(string $data): string
    {
        return (string)base64_decode(strtr($data, '-_', '+/'));
    }

    protected function getClientId(): ?string
    {
        // the committed value first (a client id is no secret), else the environment
        $settings = $this->getSettings();
        return $settings->clientId !== '' ? $settings->clientId : (AgentConnectionsConfiguration::readEnvironmentValue($settings->clientIdEnvironmentVariable) ?: null);
    }

    protected function getClientSecret(): ?string
    {
        return AgentConnectionsConfiguration::readEnvironmentValue($this->getSettings()->clientSecretEnvironmentVariable) ?: null;
    }
}
