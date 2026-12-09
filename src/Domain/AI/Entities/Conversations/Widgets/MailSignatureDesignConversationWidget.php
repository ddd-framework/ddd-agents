<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureDesigns;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The layouts `proposeMailSignatureDesign` built from the owner's lines: each variant as a recipient sees it
 * in a light and a dark mail program and as plain text, with its contrast and notes. A snapshot: written by the mail
 * tool only, never by the model; nothing is stored. The HTML is the package's own layout (every value escaped), shown
 * by the frontend in a sandboxed frame. Since 0.43.0.
 */
class MailSignatureDesignConversationWidget extends ConnectionSnapshotConversationWidget
{
    public const string WIDGET_TYPE = 'MailSignatureDesign';

    public const string SUMMARY = 'Mail signature variants as a recipient sees them: light, dark and plain text, with contrast and notes; nothing stored.';

    public const string WHEN_TO_USE = 'Written by the mail tool only (proposeMailSignatureDesign); never write it yourself. When it is shown, name the variants in one line and ask which one to set.';

    /** @var string The send-as address the signature is for */
    public string $address = '';

    /**
     * @var array[] The variants, each `{label, layout, html, text, accentColor?, contrastOnLight?, contrastOnDark?,
     *     readsWithoutPictures, notes: string[]}`; `label` A, B, C … in order
     */
    public array $designs = [];

    /** The widget of the designs built through `$agentConnection`, stamped as read now */
    public static function forDesigns(AgentConnection $agentConnection, string $address, AgentConnectionMailSignatureDesigns $designs, ?DateTime $readAt = null): static
    {
        $designWidget = new static();
        $designWidget->applyConnection($agentConnection);
        $designWidget->address = $address;
        foreach (array_values($designs->getElements()) as $designIndex => $design) {
            $designWidget->designs[] = static::withoutNullWidgetFields([
                'label' => chr(ord('A') + min(25, $designIndex)),
                'layout' => $design->layout,
                'html' => $design->html,
                'text' => $design->text,
                'accentColor' => $design->accentColor,
                'contrastOnLight' => $design->contrastOnLight,
                'contrastOnDark' => $design->contrastOnDark,
                'readsWithoutPictures' => $design->readsWithoutPictures,
                'notes' => array_values($design->notes),
            ]);
        }
        return $designWidget->stampReadAt($readAt);
    }

    protected function getSnapshotFields(): array
    {
        return [
            'address' => $this->address,
            'designs' => $this->designs,
        ];
    }
}
