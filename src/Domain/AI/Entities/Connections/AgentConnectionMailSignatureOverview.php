<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One send-as address of a mail connection as the admin section "Signature" shows it: where its signature lives, the
 * current version, every version (newest first) and the provider's own signature. Since 0.43.0.
 */
class AgentConnectionMailSignatureOverview extends ValueObject
{
    public string $address = '';

    public ?string $displayName = null;

    public bool $isPrimary = false;

    /** @var string|null GMAIL or MANAGED; null = no signature yet */
    public ?string $source = null;

    /** @var bool The package appends the current version to the agent's mails (false while none is set) */
    public bool $isAutoAppendEnabled = false;

    /** @var int|null The current version's id */
    public ?int $currentVersionId = null;

    /** @var AgentConnectionMailSignatureVersions|null Newest first; null without a stored signature */
    public ?AgentConnectionMailSignatureVersions $versions = null;

    /** @var string|null The provider's own signature (sanitised HTML); null: none or a mailbox without provider signatures */
    public ?string $providerSignatureHtml = null;

    /** @var bool The signature can be stored in the provider (Gmail with gmail.settings.basic) */
    public bool $canSetAtProvider = false;

    /** @var bool A Google connection that still needs the signature permission to store it in Gmail */
    public bool $needsProviderSignaturePermission = false;

    /** @var bool The mailbox keeps signatures at its provider at all (false for IMAP: MANAGED only) */
    public bool $hasProviderSignatures = false;
}
