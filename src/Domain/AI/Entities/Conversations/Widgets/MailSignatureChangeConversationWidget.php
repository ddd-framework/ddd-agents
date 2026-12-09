<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureChange;

/**
 * The signature step as it will run (`setMailSignature`, RB AV-30): before and after, the address, where it is stored
 * (Gmail and here, or only here), that it is appended once to the agent's mails, the way back. A proposal
 * ({@see StepProposalConversationWidget}, kinds SET and REVERT): the connection gate binds it to the stored step that
 * waits for the owner's click (Run "Set the signature", Discard) or, unattended, to the approval request. Written by the
 * mail tool only. The after-HTML is the package's own layout or a sanitised version; the frontend shows it in a
 * sandboxed frame. Since 0.41.0.
 */
class MailSignatureChangeConversationWidget extends StepProposalConversationWidget
{
    public const string WIDGET_TYPE = 'MailSignatureChange';

    public const string SUMMARY = 'A mail signature change as it will run: before and after, where it is stored, when it is appended, the way back; Run and Discard.';

    public const string WHEN_TO_USE = 'Written by the mail tool only (setMailSignature) for the owner\'s yes; never write it yourself.';

    public const string CHANGE_KIND_SET = 'SET';
    public const string CHANGE_KIND_REVERT = 'REVERT';

    public const array CHANGE_KINDS = [self::CHANGE_KIND_SET, self::CHANGE_KIND_REVERT];

    /** @var int The longest text kept per side */
    public const int MAXIMUM_TEXT_CHARACTERS = 2000;

    /** @var int The longest HTML kept */
    public const int MAXIMUM_HTML_CHARACTERS = 20000;

    public ?int $connectionId = null;

    /** @var string|null The connection's name as the owner knows it (chip) */
    public ?string $connection = null;

    public ?string $connectionAddress = null;

    public ?string $provider = null;

    /** @var string The send-as address */
    public string $address = '';

    /** @var string GMAIL (in Gmail and here) or MANAGED (only here) */
    public string $source = AgentConnectionMailSignature::SOURCE_MANAGED;

    /** @var string|null The signature before (text form); null: none */
    public ?string $beforeText = null;

    /** @var string The signature after (text form) */
    public string $afterText = '';

    /** @var string|null The signature after (HTML) */
    public ?string $afterHtml = null;

    /** @var string|null PLAIN, LOGO_LEFT, COLOR_BAR (a designed one) */
    public ?string $layout = null;

    /** @var string|null The logo file of the drive (named, not loaded) */
    public ?string $logoFileReference = null;

    public static function forChange(AgentConnection $agentConnection, AgentConnectionMailSignatureChange $signatureChange): static
    {
        $changeWidget = new static();
        $changeWidget->changeKind = $signatureChange->revertToVersionId !== null ? self::CHANGE_KIND_REVERT : self::CHANGE_KIND_SET;
        $changeWidget->connectionId = isset($agentConnection->id) ? (int)$agentConnection->id : null;
        $changeWidget->connection = $agentConnection->getLabel();
        $changeWidget->connectionAddress = $agentConnection->externalAddress;
        $changeWidget->provider = $agentConnection->provider;
        $changeWidget->address = $signatureChange->address;
        $changeWidget->source = $signatureChange->source;
        $changeWidget->beforeText = $signatureChange->previousText !== null && trim($signatureChange->previousText) !== ''
            ? mb_substr(trim($signatureChange->previousText), 0, static::MAXIMUM_TEXT_CHARACTERS)
            : null;
        $changeWidget->afterText = mb_substr(trim($signatureChange->text), 0, static::MAXIMUM_TEXT_CHARACTERS);
        $changeWidget->afterHtml = trim($signatureChange->html) !== '' && mb_strlen($signatureChange->html) <= static::MAXIMUM_HTML_CHARACTERS ? $signatureChange->html : null;
        $changeWidget->layout = $signatureChange->layout;
        $changeWidget->logoFileReference = $signatureChange->logoFileReference;
        return $changeWidget;
    }

    protected function getProposalFields(): array
    {
        return [
            'connectionId' => $this->connectionId,
            'connection' => $this->connection,
            'connectionAddress' => $this->connectionAddress,
            'provider' => $this->provider,
            'address' => $this->address,
            'source' => $this->source,
            'beforeText' => $this->beforeText,
            'afterText' => $this->afterText,
            'afterHtml' => $this->afterHtml,
            'layout' => $this->layout,
            'logoFileReference' => $this->logoFileReference,
        ];
    }

    /** The change as the owner reads it, for the consent decision's dialogue */
    public function buildReadableText(): string
    {
        return 'Signature of ' . $this->address . ' (' . ($this->source === AgentConnectionMailSignature::SOURCE_GMAIL ? 'in Gmail and here' : 'only here') . ")\n"
            . 'Before: ' . ($this->beforeText !== null ? str_replace("\n", ' | ', $this->beforeText) : '(none)') . "\n"
            . 'After: ' . str_replace("\n", ' | ', $this->afterText);
    }
}
