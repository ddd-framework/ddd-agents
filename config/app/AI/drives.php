<?php

declare(strict_types=1);

/**
 * The agent and the mounted drive spaces (`AgentDriveMount`) — read per key as a setting
 * (`Config::getSetting('AI.drives.<key>')`): an application's own `config/app/AI/drives.php` (or its stage file) wins
 * for the keys it names, every other key keeps the default below.
 *
 * `outwardWritesNeedConsent`: whether a write into a READ_WRITE mount of a space that people outside the staff see
 * (`AgentDriveMount::$isOutwardVisible`, e.g. a space shared with partners) asks the owner first. true (default): such
 * a write runs only after the owner's consent. false: it runs like any READ_WRITE write; the mount still says who sees
 * the space, so the agent knows and tells the owner. An explicit WRITE_WITH_CONSENT mode of a mount, READ_ONLY mounts
 * and connected (external) drives are not affected. An application decides per mount or space by overriding
 * `AgentDriveStoresService::isOutwardWriteConsentRequired()`.
 */
return [
    'outwardWritesNeedConsent' => true,
];
