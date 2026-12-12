<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Files;

use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The port through which a tool keeps a file it MADE (a generated image, an export) in the own drive of the
 * conversation's agent space: a file store module implements it (ddd-clouddrive:
 * `CloudDriveAgentFileSinkService`), {@see AgentFileSinksService} hands out the first one of the tag.
 *
 * The sink writes as the context's operator (the scratch drive of an eval case's workspace as the system), with origin
 * AGENT, into the folder the file names (created when missing), under a free name; the drive's ingest runs as for every
 * upload (type policy, quota, malware scan). It waits up to the file's `scanWaitSeconds` for the scan, records the
 * description, the tags and the AI mark, and answers what happened; a file the drive did not take is a refused answer,
 * never an exception. A failing drive throws.
 *
 * Files kept here are visible and permanent (no system folder, no expiry), unlike the browser's `.agent/` downloads.
 */
#[AutoconfigureTag(AgentFileSink::TAG)]
interface AgentFileSink
{
    public const string TAG = 'ai.agent_file_sink';

    /** Keeps the file in the context's drive; a refused answer when the drive did not take it */
    public function storeFile(AgentFileToStore $agentFileToStore, AgentFileSinkContext $agentFileSinkContext): AgentStoredFile;
}
