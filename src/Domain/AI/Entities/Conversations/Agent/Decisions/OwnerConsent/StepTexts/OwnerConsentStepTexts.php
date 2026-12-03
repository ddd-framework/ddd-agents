<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\StepTexts;

/**
 * The templates of the consent steps this package asks for itself (the write after an untrusted read, copying files,
 * the status of an issue group): the target and the consequence line of each step as an English text key with
 * `%name%` placeholders ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine}).
 *
 * This folder is the only scan directory of the package's `i18n/server-messages.json` (`ddd-server-messages build`
 * picks up every `…MESSAGE…` constant here), so an application's text export lists these templates as server messages
 * and its owner's screen translates them. An application keeps the templates of its own tools in a class its own export
 * scans.
 */
class OwnerConsentStepTexts
{
    /** The write the agent wants to run in a turn that read content of third parties (`MCPToolExecutorService`) */
    public const string WRITE_AFTER_UNTRUSTED_READ_TARGET_LINE_MESSAGE = 'run %toolName% with %arguments%';

    public const string WRITE_AFTER_UNTRUSTED_READ_CONSEQUENCE_LINE_MESSAGE =
        'the agent read text written by third parties in this turn (%readToolNames%); the step runs only because the owner asked for it';

    /** Copying files into a mounted space (`AgentFilesMCPPackage::copyFiles`) */
    public const string COPY_FILES_TARGET_LINE_MESSAGE = 'copy %sourcePaths% into %targetPath% (%spaceTitle%)';

    /** The space describes who reads it (`AgentDriveMount::$audienceDescription`) */
    public const string COPY_FILES_AUDIENCE_CONSEQUENCE_LINE_MESSAGE = 'afterwards %audience% can open and download the files';

    public const string COPY_FILES_CONSEQUENCE_LINE_MESSAGE = 'afterwards the people of that space can open and download the files';

    /** A new status of an issue group (`SystemIssuesMCPPackage::setIssueGroupStatus`) */
    public const string ISSUE_GROUP_STATUS_TARGET_LINE_MESSAGE = 'set issue group #%issueGroupId% in %environment% to %status%';

    public const string ISSUE_GROUP_RESOLVED_CONSEQUENCE_LINE_MESSAGE = 'RESOLVED: a new event of #%issueGroupId% in %environment% reopens it and alerts again';

    public const string ISSUE_GROUP_IGNORED_CONSEQUENCE_LINE_MESSAGE = 'IGNORED: #%issueGroupId% in %environment% never alerts again';

    public const string ISSUE_GROUP_OPEN_CONSEQUENCE_LINE_MESSAGE = 'OPEN: #%issueGroupId% in %environment% alerts again on its next event';
}
