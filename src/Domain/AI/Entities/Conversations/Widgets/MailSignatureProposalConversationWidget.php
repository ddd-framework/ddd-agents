<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVariant;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The signature found in the owner's sent mails (`deriveMailSignature`, RB AV-28): the proposed variant line by line
 * with how many mails carry it, the other variants with their differences, what no mail carries ("not found") and the
 * provider's own signature. A snapshot ({@see ConnectionSnapshotConversationWidget}): written by the mail tool only, once
 * per owner message and address, never by the model. Every line is a line of a sent mail: plain text. Since 0.41.0.
 */
class MailSignatureProposalConversationWidget extends ConnectionSnapshotConversationWidget
{
    public const string WIDGET_TYPE = 'MailSignatureProposal';

    public const string SUMMARY = 'The mail signature found in the owner\'s sent mails: the proposed lines with their evidence, the other variants and their differences, what no mail carries.';

    public const string WHEN_TO_USE = 'Written by the mail tool only (deriveMailSignature); never write it yourself. When it is shown, name the differences in one or two lines and do not repeat the lines.';

    /** @var int The most variants shown */
    public const int MAXIMUM_VARIANTS = 5;

    /** @var string The send-as address the signature belongs to */
    public string $address = '';

    /** @var int How many sent mails the owner wrote were read */
    public int $mailsRead = 0;

    /**
     * @var array[] The variants, the proposed one first, each `{lines: string[], isProposed, mailsCarryingIt,
     *     firstUsedAt?, lastUsedAt?, differences: string[], exampleSubjects: string[]}`
     */
    public array $variants = [];

    /** @var string[] Parts no sent mail carries (phone, web address …): asked, never filled in */
    public array $notFound = [];

    /** @var string|null The provider's own signature (its text form); null: none or a mailbox without one */
    public ?string $providerSignatureText = null;

    /** @var string|null The signature set now (its text form); null: none */
    public ?string $currentSignatureText = null;

    /**
     * The widget of one derivation through `$agentConnection`, stamped as read now.
     *
     * @param AgentConnectionMailSignatureVariant[] $variants
     * @param string[] $notFound
     */
    public static function forDerivation(AgentConnection $agentConnection, string $address, array $variants, array $notFound, ?string $providerSignatureText, ?string $currentSignatureText, ?DateTime $readAt = null): static
    {
        $proposalWidget = new static();
        $proposalWidget->applyConnection($agentConnection);
        $proposalWidget->address = $address;
        $proposalWidget->notFound = array_values(array_map('strval', $notFound));
        $proposalWidget->providerSignatureText = $providerSignatureText !== null && trim($providerSignatureText) !== '' ? trim($providerSignatureText) : null;
        $proposalWidget->currentSignatureText = $currentSignatureText !== null && trim($currentSignatureText) !== '' ? trim($currentSignatureText) : null;
        $proposedVariants = [];
        $otherVariants = [];
        foreach ($variants as $variant) {
            $proposalWidget->mailsRead = max($proposalWidget->mailsRead, $variant->evidence->mailsRead);
            if ($variant->isProposed) {
                $proposedVariants[] = $variant;
            } else {
                $otherVariants[] = $variant;
            }
        }
        foreach (array_slice(array_merge($proposedVariants, $otherVariants), 0, static::MAXIMUM_VARIANTS) as $variant) {
            $proposalWidget->variants[] = static::withoutNullWidgetFields([
                'lines' => array_values($variant->lines),
                'isProposed' => $variant->isProposed,
                'mailsCarryingIt' => $variant->evidence->mailsCarryingIt,
                'firstUsedAt' => $variant->evidence->firstUsedAt?->format(DateTime::ATOM),
                'lastUsedAt' => $variant->evidence->lastUsedAt?->format(DateTime::ATOM),
                'differences' => array_values($variant->differencesToProposed),
                'exampleSubjects' => array_values(array_slice($variant->evidence->exampleSubjects, 0, 3)),
            ]);
        }
        return $proposalWidget->stampReadAt($readAt);
    }

    protected function getSnapshotFields(): array
    {
        return [
            'address' => $this->address,
            'mailsRead' => $this->mailsRead,
            'variants' => $this->variants,
            'notFound' => $this->notFound === [] ? null : $this->notFound,
            'providerSignatureText' => $this->providerSignatureText,
            'currentSignatureText' => $this->currentSignatureText,
        ];
    }
}
