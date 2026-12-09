<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One address a mailbox sends as (Gmail "Send mail as": the primary address and its aliases) with the signature the
 * provider keeps for it. Since 0.43.0.
 */
class AgentConnectionMailSendAsAddress extends ValueObject
{
    /** @var string The address, lower case */
    public string $address = '';

    public ?string $displayName = null;

    public bool $isPrimary = false;

    /** @var bool The address a new mail in the provider's own client goes out from */
    public bool $isDefault = false;

    /** @var string|null The provider's signature (HTML, the provider's own words; untrusted until sanitised); null = none */
    public ?string $signatureHtml = null;

    public static function of(string $address, ?string $displayName = null, bool $isPrimary = false, bool $isDefault = false, ?string $signatureHtml = null): static
    {
        $sendAsAddress = new static();
        $sendAsAddress->address = mb_strtolower(trim($address));
        $sendAsAddress->displayName = $displayName !== null && trim($displayName) !== '' ? trim($displayName) : null;
        $sendAsAddress->isPrimary = $isPrimary;
        $sendAsAddress->isDefault = $isDefault;
        $sendAsAddress->signatureHtml = $signatureHtml !== null && trim($signatureHtml) !== '' ? $signatureHtml : null;
        return $sendAsAddress;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->address);
    }
}
