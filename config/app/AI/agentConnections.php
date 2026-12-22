<?php

declare(strict_types=1);

use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Imap\ImapSmtpAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;

/**
 * AgentConnections (read as `AI.agentConnections`): an account connects its own services (mode 1, ACCOUNT_GRANTED),
 * and the agent takes part with an identity of its own (mode 2, AGENT_OWNED). An application replaces this file as a
 * whole. No secret is written here: every secret is named by the environment variable that holds it.
 *
 * Switched off (`enabled` false): no tool, no skill, no required table, and every route answers 403
 * feature_not_available. Every adapter is off by default as well.
 */
return [
    'enabled' => false,
    // the stage this process runs in; a connection created in another stage is inert here (a production row copied
    // into a dev database can neither read nor send). The value of this environment variable, else 'local'.
    'stageEnvironmentVariable' => 'APP_STAGE',
    // the stage in which sends to EXTERNAL recipients leave without the allow-list
    'productionStage' => 'prod',
    // outside production a send goes only to these addresses (any case) and fails closed; a value per stage goes into
    // a stage file (config/app/@stages/<APP_STAGE>/AI/agentConnections.php)
    'nonProductionAllowedRecipients' => [],
    // outside production: true lets every recipient through (mail and message addresses, shares, chat channels) as in
    // production, for a test workspace whose sends may reach anyone; set it in that stage's file only. false (default) =
    // the allow-list above applies. No effect in production; the eval guard (AI.evalOutboundRecipients) still applies
    'nonProductionAllowsEveryRecipient' => false,
    // the environment variable of the key the credentials are encrypted with at rest (AES-256-CBC through
    // DDD\Infrastructure\Libs\Encrypt); one key per stage, so a copied row cannot even be decrypted
    'credentialsKeyEnvironmentVariable' => 'AI_AGENT_CONNECTIONS_ENCRYPTION_KEY',
    // the public base URL the OAuth redirect URIs are built on (…/api/admin/agent-connections/oauth/<provider>/callback):
    // the committed 'publicBaseUrl' when set (no secret), else the value of the environment variable
    'publicBaseUrl' => '',
    'publicBaseUrlEnvironmentVariable' => 'APP_PUBLIC_URL',
    // the path of the OAuth callback route when the application mounts the connections routes under another prefix
    // (`%s` = the provider in lower case); empty = /api/admin/agent-connections/oauth/%s/callback
    'oAuthCallbackPath' => '',
    // the cache group of the locks and counters of the connections (the token refresh lock, the generation counter of
    // the read cache): a group every web and worker process shares and that takes locks and counters ('redis': Redis or
    // Valkey). null = the 'redis' group when it is configured, else Core's default group. A group that refuses locks
    // (APCu loaded but switched off for the CLI) makes the refresh run without the lock; one that cannot count makes
    // provider reads bypass the read cache.
    'lockCacheGroup' => null,
    // where the browser lands after a connect (relative to the public base URL), and the base of the account pages the
    // package links to (<path>/<connectionId>/<tab>, the host routes them)
    'settingsPagePath' => '/admin/agent/connections',
    // recipients of these e-mail domains count as the team (a standing rule may reach them without a yes); empty = none
    'internalEmailDomains' => [],
    // the highest level the application allows per capability (AgentConnectionPermission::CAPABILITIES) on every
    // connection: no level above it can be set, consented to or released, and a stored higher level counts as this one.
    // OFF = the capability is not offered. Not named = no limit. Example: ['FILES' => 'READ']. An adapter lowers it
    // further with its own 'capabilityLevelCeilings' (below, per provider); it never raises it. A connection tool that
    // needs more than this application-wide ceiling is not offered at all (no tool, no skill line, no restricted line);
    // an adapter's ceiling only refuses at run time.
    'capabilityLevelCeilings' => [],
    // the starting profile per purpose ("What is this account for?": PERSONAL, AGENT, TEAM; since the permissions release). A purpose named
    // here replaces the package's default of that purpose whole (AgentConnectionsConfiguration::DEFAULT_PURPOSE_PRESETS);
    // empty = the package's defaults. A preset never exceeds the ceilings above or the provider's consent.
    'purposePresets' => [],
    /** env-file values starting with one of these prefixes are unresolved secret references and count as unset */
    'unresolvedSecretReferencePrefixes' => [],
    'adapters' => [
        // provider => class; an application registers further adapters here
        'classes' => [
            'GOOGLE' => GoogleAgentConnectionAdapter::class,
            'IMAP' => ImapSmtpAgentConnectionAdapter::class,
            'SLACK' => SlackAgentConnectionAdapter::class,
            'FAKE' => FakeAgentConnectionAdapter::class,
        ],
        'GOOGLE' => [
            'enabled' => false,
            // the OAuth client id is no secret and outlives its secret: a setting (a value per stage in a stage file)
            'clientId' => '',
            'clientSecretEnvironmentVariable' => 'AI_AGENT_CONNECTIONS_GOOGLE_CLIENT_SECRET',
            // the account's Google Workspace domains that may connect; empty = any
            'allowedHostedDomains' => [],
        ],
        'IMAP' => [
            'enabled' => false,
        ],
        'SLACK' => [
            'enabled' => false,
            // read by every system connection, also one made under another name (that name is only the fallback)
            'botTokenEnvironmentVariable' => 'AI_AGENT_CONNECTIONS_SLACK_BOT_TOKEN',
            'signingSecretEnvironmentVariable' => 'AI_AGENT_CONNECTIONS_SLACK_SIGNING_SECRET',
            // the app-level token (xapp-…) of Socket Mode; only locally and on dev
            'appTokenEnvironmentVariable' => 'AI_AGENT_CONNECTIONS_SLACK_APP_TOKEN',
            // EVENTS_API (production: HTTPS endpoint) or SOCKET_MODE (local and dev: a long-running command)
            'inboundMode' => 'EVENTS_API',
            // the one fixed line an unknown Slack user gets; no model call
            'unknownUserLine' => 'Hi! I only talk to linked team members. Please ask an admin to link your Slack user.',
            // the one fixed line a linked author gets once per hour when inboundRunsPerSenderPerHour is reached
            'hourlyLimitLine' => 'That is a lot of questions this hour. I will answer again in a while.',
        ],
        // the test double of evals and unit tests; never reaches a provider
        'FAKE' => [
            'enabled' => false,
        ],
    ],
    // the most bytes of one mail attachment the agent reads (copyFiles, readDocument, viewImages on `mail/<id>`); a larger
    // one is refused before its bytes are fetched, never cut
    'mailAttachmentMaxBytes' => 26_214_400,
    // the limits of operations of every connection, read per key as settings (a host file without a key keeps the
    // default here); they raise or lower a limit, never the protocol caps of IMAP or MIME
    'operationLimits' => [
        // files of one chat post (`postChatMessage` files); Slack shows 10 per message, more follow in the thread
        'chatPostMaxFiles' => 20,
        // bytes of all files of one chat post together
        'chatPostMaxTotalBytes' => 104_857_600,
        // bytes of one IMAP message the mail reader fetches (attachments beyond are cut; 64 KB … 50 MB)
        'imapMessageMaxBytes' => 10_485_760,
        // files of one outgoing mail (draftMail / sendMail files and a forwarded mail's files)
        'mailMaxFiles' => 10,
        // bytes of all files of one outgoing mail together, as their sources state them (Gmail takes 25 MB)
        'mailFilesMaxBytes' => 26_214_400,
        // sent mails deriveMailSignature reads (5 … 100)
        'mailSignatureDerivationMailCount' => 40,
        // files of one Slack message that are taken; every further file is a WARNING of the issues log
        'slackMaxFilesPerMessage' => 10,
        // top-level messages readChatThread reads of a channel's history when no threadId is given (at most 100)
        'chatChannelHistoryMaxMessages' => 30,
        // channel messages before its first message a new top-level chat conversation reads as context (linked people
        // and the agent's own posts as trusted text, the others as untrusted read-along text; at most 30, 0 = none),
        // their characters together (500 … 20,000) and how far back, in minutes
        'chatChannelContextMessages' => 8,
        'chatChannelContextMaxCharacters' => 4000,
        'chatChannelContextMaxAgeMinutes' => 1440,
        // files one batch copy into or within a connected drive takes
        'driveCopyMaxParts' => 50,
        // bytes of one file a connected-drive copy moves by download and upload
        'driveCopyMaxPartBytes' => 104_857_600,
        // the roles a drive root may be shared with the agent's identity (a subset of these four; never organizer)
        'driveShareRoles' => ['reader', 'commenter', 'writer', 'fileOrganizer'],
        // days one free-slot search of a calendar walks
        'calendarFreeSlotsMaxDays' => 62,
        // calendars one agenda reads (at most 50)
        'calendarAgendaMaxCalendars' => 20,
    ],
    // the defaults of a new connection ; each connection may lower them
    'limits' => [
        'sendsPerHour' => 20,
        'sendsPerDay' => 100,
        'sendsPerRecipientPerDay' => 10,
        'inboundRunsPerSenderPerHour' => 5,
        // consecutive provider errors after which a connection pauses itself
        'pauseAfterConsecutiveErrors' => 5,
    ],
];
