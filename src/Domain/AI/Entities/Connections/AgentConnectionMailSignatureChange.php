<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * The step "set a mail signature" as the owner confirms it (the arguments of a MAIL UPDATE step,
 * {@see AgentConnectionStepArguments::$mailSignatureChange}): the address, where it is stored, the new HTML and text
 * form, or the older version a revert restores. Hashed with the step: a changed signature is a new question. Since 0.41.0.
 */
class AgentConnectionMailSignatureChange extends ValueObject
{
    /** @var string The send-as address, lower case */
    public string $address = '';

    /** @var string GMAIL or MANAGED */
    #[Choice(choices: AgentConnectionMailSignature::SOURCES)]
    public string $source = AgentConnectionMailSignature::SOURCE_MANAGED;

    public string $html = '';

    public string $text = '';

    /** @var string The origin of the new version (DERIVED_FROM_SENT_MAILS, DESIGNED, EDITED_BY_HAND, REVERTED, READ_FROM_PROVIDER) */
    #[Choice(choices: AgentConnectionMailSignatureVersion::ORIGINS)]
    public string $origin = AgentConnectionMailSignatureVersion::ORIGIN_DESIGNED;

    public ?string $layout = null;

    public ?string $logoFileReference = null;

    public ?string $logoPublicUrl = null;

    /** @var int|null A revert: the version it restores */
    public ?int $revertToVersionId = null;

    /** @var AgentConnectionMailSignatureEvidence|null A derived signature: what it rests on */
    public ?AgentConnectionMailSignatureEvidence $evidence = null;

    /** @var string|null The current text before the change (for the before / after of the step) */
    public ?string $previousText = null;

    /** The step as a person reads it: where, before, after */
    public function describeForApproval(): string
    {
        $lines = [
            'Signature of ' . $this->address . ' (' . ($this->source === AgentConnectionMailSignature::SOURCE_GMAIL ? 'stored in Gmail' : 'stored with the connection') . ')',
            'Before: ' . ($this->previousText !== null && trim($this->previousText) !== '' ? str_replace("\n", ' | ', trim($this->previousText)) : '(none)'),
            'After: ' . str_replace("\n", ' | ', trim($this->text)),
        ];
        if ($this->revertToVersionId !== null) {
            $lines[] = 'Restores an earlier version.';
        }
        $lines[] = 'It is appended once to every mail the agent writes from this address, above a forwarded mail; the way back is the previous version.';
        return implode("\n", $lines);
    }
}
