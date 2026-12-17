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
 *
 * `showFiles.maxFilesPerCard` (default 50, at most 100: what the card renders): the files one `showFiles` card shows.
 * `copyFiles.maxItems` (default 200): files and empty folders one `copyFiles` call copies over all its targets;
 * `copyFiles.maxTargets` (default 10): targets of one call (`copies`); `copyFiles.maxFolderDepth` (default 12): folder
 * levels a copied folder is walked down. A copy into a connected drive keeps its own cap
 * (`AI.agentConnections.operationLimits.driveCopyMaxParts`).
 *
 * `copyFiles.backgroundAboveItems` (default 5; 0 = never): a copy of more files than this into our own drive spaces is
 * handed to a background job after the owner's yes (the turn answers at once; progress on the job's line, the result
 * as a notification). `copyFiles.backgroundLimitSeconds` (default 1800, at most `AI.backgroundJobs.maxRunSeconds`): the
 * limit of that job. `copyFiles.parallelTransfers` (default 4, 1 … 8): files the job copies at once, each slice in a
 * console process of its own (the console script of `AI.agentToolCallChildProcess`; without it one after the other).
 *
 * `findFiles.defaultSources` (default `all`): what `findFiles` searches when the call names neither `sources` nor
 * `spaces`: `all` = every place, connected drives (Google Drive) included; `own` = our drive only (the own drive and
 * every mounted space). `findFiles.mountDeadlineSeconds` (default 8): when one call searches several places side by
 * side, each must answer within these seconds; a place that does not is named in the answer as not (completely)
 * searched, the hits of the others still return. A call over one place has no deadline. `findFiles.logTimings`
 * (default false): logs where the time of every `findFiles` call went (`AgentDriveFindAnswer::$searchTimings`, also
 * kept with the stored search) at level info.
 */
return [
    'outwardWritesNeedConsent' => true,
    'showFiles' => [
        'maxFilesPerCard' => 50,
    ],
    'copyFiles' => [
        'maxItems' => 200,
        'maxTargets' => 10,
        'maxFolderDepth' => 12,
        'backgroundAboveItems' => 5,
        'backgroundLimitSeconds' => 1800,
        'parallelTransfers' => 4,
    ],
    'findFiles' => [
        'defaultSources' => 'all',
        'mountDeadlineSeconds' => 8,
        'logTimings' => false,
    ],
];
