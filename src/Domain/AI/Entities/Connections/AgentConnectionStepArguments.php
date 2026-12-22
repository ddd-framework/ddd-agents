<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitationAnswer;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What an outward step runs with, typed: exactly one payload of its kind is set. Stored with an approval request
 * (serialized) and run with exactly these values once a person approved; the content hash is taken over them.
 */
class AgentConnectionStepArguments extends ValueObject
{
    /** @var string The drive step kind (AgentConnectionDriveStepsService::STEP_*); empty for the other capabilities */
    public string $stepKind = '';

    public ?AgentConnectionMailDraft $mailDraft = null;

    public ?AgentConnectionCalendarEvent $calendarEvent = null;

    /**
     * @var AgentConnectionCalendarInvitationAnswer|null A CALENDAR UPDATE step that answers an invitation: the account's
     *     own attendee entry only (accept, tentative, decline). Null for every other step, and then left out of the
     *     stored form, so the content hash of every other step stays as it was
     */
    public ?AgentConnectionCalendarInvitationAnswer $calendarInvitationAnswer = null;

    /** @var AgentConnectionContact|null The contact to create or update, or the survivor of a merge */
    public ?AgentConnectionContact $contact = null;

    public ?AgentConnectionChatPost $chatPost = null;

    /** @var AgentConnectionMailSignatureChange|null A MAIL UPDATE step: set or revert a signature. Since 0.43.0 */
    public ?AgentConnectionMailSignatureChange $mailSignatureChange = null;

    /** @var string[] The fields an update or a merge writes (a contact's, or an event's: AgentConnectionCalendarEvent::CHANGEABLE_FIELDS) */
    public array $fieldNames = [];

    /** @var string|null The contact to delete, or the donor of a merge */
    public ?string $contactId = null;

    /** @var string|null A merge: the etag of the donor as read for the plan (the donor must be unchanged at the run) */
    public ?string $donorEtag = null;

    /** @var string[] Labels the merge survivor is added to */
    public array $labelsToAdd = [];

    /** @var string|null The label whose members change; null with `newGroupName` creates one */
    public ?string $groupId = null;

    public ?string $newGroupName = null;

    /** @var string[] */
    public array $addContactIds = [];

    /** @var string[] */
    public array $removeContactIds = [];

    /** @var string|null A new text file: its name, text and folder */
    public ?string $fileName = null;

    public ?string $fileText = null;

    public ?string $parentFolderId = null;

    /** @var string|null The drive item a drive step works on */
    public ?string $itemId = null;

    /** @var string|null The revision a native edit is locked on */
    public ?string $requiredRevisionId = null;

    /** @var string|null The resolved batchUpdate requests of a native edit, in the provider's wire format (JSON) */
    public ?string $providerRequestsJson = null;

    /** @var string|null A sheet range (A1 notation) and its rows (JSON array of rows, each an array of cells) */
    public ?string $range = null;

    public ?string $rowsJson = null;

    /** @var string|null The fingerprint of the agent's read of the range (an update is refused when it changed) */
    public ?string $readFingerprint = null;

    /** @var string|null A comment or reply, the text it quotes, the comment it answers or resolves */
    public ?string $commentContent = null;

    public ?string $quotedText = null;

    public ?string $commentId = null;

    /**
     * @var string|null An upload or a content replacement: where its bytes come from (e.g. `driveBlob/123`), resolved
     * right before the write by an {@see \DDD\Domain\AI\Listeners\Connections\AgentConnectionStepContentSource}. Never
     * the bytes themselves: these arguments are hashed and stored
     */
    public ?string $contentReference = null;

    /** @var string|null A new native document: AgentConnectionDriveItem::KIND_GOOGLE_DOC, KIND_GOOGLE_SHEET or KIND_GOOGLE_SLIDES */
    public ?string $documentKind = null;

    /**
     * @var string|null A batch copy (STEP_COPY_BATCH): the parts as JSON, each `{name, folderPath, sourceItemId?,
     * sourceRevisionId?, contentReference?, isFolder?}`; `folderPath` is below `parentFolderId` (created when missing);
     * a part with `isFolder` true is the folder `folderPath/name` itself (an empty folder of the source). Hashed and
     * stored like every argument: an approval covers exactly these parts
     */
    public ?string $copyPartsJson = null;

    /**
     * @var bool|null The eval marker of a stored step: null = not opened in an eval run (a null value is left out of the
     * stored form, so the content hash of every other step stays as it was); true = opened in an eval run whose case
     * allows the tool (`allowExternalWrites`) or on a FAKE connection; false = opened in an eval run that does not
     * allow it, refused at the outward call even when the conversation it was opened in cannot be read (a transient
     * run). Set by the gate when it opens an approval request
     * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService::markStepArgumentsWithEvalRun()});
     * hashed and stored with the request, so an approval cannot drop it
     */
    public ?bool $evalRunAllowsExternalWrite = null;

    /** A drive or native-document step (the item is set by the writer) */
    public static function forDriveStep(
        string $stepKind,
        ?string $requiredRevisionId = null,
        ?string $providerRequestsJson = null,
        ?string $range = null,
        ?string $rowsJson = null,
        ?string $readFingerprint = null,
        ?string $commentContent = null,
        ?string $quotedText = null,
        ?string $commentId = null
    ): static {
        $stepArguments = static::newInstance();
        $stepArguments->stepKind = $stepKind;
        $stepArguments->requiredRevisionId = $requiredRevisionId;
        $stepArguments->providerRequestsJson = $providerRequestsJson;
        $stepArguments->range = $range;
        $stepArguments->rowsJson = $rowsJson;
        $stepArguments->readFingerprint = $readFingerprint;
        $stepArguments->commentContent = $commentContent;
        $stepArguments->quotedText = $quotedText;
        $stepArguments->commentId = $commentId;
        return $stepArguments;
    }

    /** @return string[] Every address the step reaches (mail recipients, invitees), lower case */
    public function getRecipients(): array
    {
        $recipients = $this->mailDraft?->getAllRecipients() ?? [];
        // an event step reaches its attendees only when it notifies them (never the connected account itself)
        foreach ($this->calendarEvent?->getNotifiedAddresses() ?? [] as $attendee) {
            $recipients[] = $attendee;
        }
        return array_values(array_unique(array_filter($recipients)));
    }

    /** The stored form (with an approval request), also the base of the content hash */
    public function toStoredJson(): string
    {
        return (string)json_encode($this->toObject(false));
    }

    public static function fromStoredJson(?string $storedJson): static
    {
        $stepArguments = static::newInstance();
        $storedValues = json_decode((string)$storedJson);
        if (is_object($storedValues)) {
            $stepArguments->setPropertiesFromObject($storedValues, false);
        }
        return $stepArguments;
    }
}
