<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\AgentConnection;

/**
 * One contact write exactly as it will run, for the owner's Run / Discard ({@see StepProposalConversationWidget}):
 * a new contact (CREATE), the changed fields before and after (UPDATE), the person deleted (DELETE), the merge of a
 * donor into a survivor with what it gains and loses (MERGE), or the people added to or removed from a label (LINK /
 * UNLINK). Built by the contact write tools (`createContact`, `updateContact`, `deleteContact`, `mergeContacts`,
 * `changeContactGroupMembers`) and handed to the gate through `AgentConnectionOperation::$stepProposalWidget`; the gate
 * writes it bound to the stored step (attended) or to the approval request (unattended). Never written by the model.
 */
class ContactChangeProposalConversationWidget extends StepProposalConversationWidget
{
    public const string WIDGET_TYPE = 'ContactChangeProposal';

    public const string SUMMARY = 'One contact write as it will run — a new contact, changed fields before and after, a delete, a merge with what is lost, or label members — with Run and Discard.';

    public const string WHEN_TO_USE = 'Written by the connection gate only, for a contact write that needs the owner\'s yes (createContact, updateContact, deleteContact, mergeContacts, changeContactGroupMembers): the owner runs or discards it on the widget.';

    public const string CHANGE_KIND_CREATE = 'CREATE';
    public const string CHANGE_KIND_UPDATE = 'UPDATE';
    public const string CHANGE_KIND_DELETE = 'DELETE';
    public const string CHANGE_KIND_MERGE = 'MERGE';
    public const string CHANGE_KIND_LINK = 'LINK';
    public const string CHANGE_KIND_UNLINK = 'UNLINK';

    /** @var string[] */
    public const array CHANGE_KINDS = [
        self::CHANGE_KIND_CREATE, self::CHANGE_KIND_UPDATE, self::CHANGE_KIND_DELETE, self::CHANGE_KIND_MERGE,
        self::CHANGE_KIND_LINK, self::CHANGE_KIND_UNLINK,
    ];

    /** @var array<string, string[]> The provider field names of an update and the widget fields each one shows */
    public const array UPDATE_FIELDS = [
        'names' => ['name'],
        'emailAddresses' => ['emailAddresses'],
        'phoneNumbers' => ['phoneNumbers'],
        'organizations' => ['organization', 'jobTitle'],
        'biographies' => ['notes'],
    ];

    /** @var int The longest value of one change (characters) */
    public const int MAX_VALUE_CHARACTERS = 1000;

    /** @var int The most people one label change names per direction (added, removed) */
    public const int MAX_MEMBERS = 25;

    /** @var int The longest reason line (characters) */
    public const int MAX_REASON_CHARACTERS = 200;

    /** @var string|null The connection's name as the owner knows it (the chip in the head) */
    public ?string $connection = null;

    /** @var string|null The connection's address (the chip's second line) */
    public ?string $connectionAddress = null;

    /** @var string|null The connection's provider (the chip's product mark) */
    public ?string $provider = null;

    /** @var string|null The agent's one line why this change (the write tool's `reason`), plain text, at most {@see MAX_REASON_CHARACTERS} */
    public ?string $reason = null;

    /** @var string|null The person the change is about (the survivor of a merge) */
    public ?string $contactName = null;

    /** @var string|null The person's resource name; null for a new contact */
    public ?string $contactId = null;

    /**
     * @var array[] UPDATE: `{field, before, after}` per changed field, values as text (a list joined with ", "); a typed
     *     list whose values carry a type adds `beforeValues`, `beforeTypes`, `afterValues`, `afterTypes` (by index, '' = none)
     */
    public array $changes = [];

    /** @var array<string, mixed>|null CREATE: the new contact; DELETE: the contact deleted (the ContactCard fields) */
    public ?array $contact = null;

    /** @var array<string, mixed>|null MERGE: the donor, deleted afterwards `{contactId, name, emailAddresses?, emailAddressTypes?, phoneNumbers?, phoneNumberTypes?, organization?}` */
    public ?array $donor = null;

    /** @var array<string, mixed>|null MERGE: the survivor `{contactId, name, emailAddresses?, phoneNumbers?, organization?, gains?}`; `gains` = `{field, value}` it takes over */
    public ?array $survivor = null;

    /** @var array[] MERGE: what the merge loses, `{field, value}` (name, organization, photo) */
    public array $losses = [];

    /** @var array<string, mixed>|null LINK / UNLINK: the label `{groupId?, name, isNew}` */
    public ?array $group = null;

    /** @var array[] LINK: the people added to the label, `{contactId, name}`, at most {@see MAX_MEMBERS} */
    public array $addContacts = [];

    /** @var array[] LINK / UNLINK: the people removed from the label, `{contactId, name}`, at most {@see MAX_MEMBERS} */
    public array $removeContacts = [];

    /** @var int People of the change past {@see MAX_MEMBERS} in either direction, not named */
    public int $unnamedMemberCount = 0;

    /**
     * A new contact in My Contacts (or a copy of a person of Other contacts).
     *
     * @param array<string, string> $groupNamesById label resource name => display name
     */
    public static function forCreate(AgentConnectionContact $contact, array $groupNamesById = []): static
    {
        $proposalWidget = static::ofKind(self::CHANGE_KIND_CREATE, $contact->name, null);
        $proposalWidget->contact = ContactCardConversationWidget::buildContactFields($contact, $groupNamesById);
        return $proposalWidget;
    }

    /**
     * The fields an update changes, before (as read with its etag) and after.
     *
     * @param string[] $fieldNames the provider field names of the update (names, emailAddresses, phoneNumbers, organizations, biographies)
     */
    public static function forUpdate(AgentConnectionContact $currentContact, AgentConnectionContact $changedContact, array $fieldNames): static
    {
        $proposalWidget = static::ofKind(self::CHANGE_KIND_UPDATE, $currentContact->name, $currentContact->contactId);
        foreach ($fieldNames as $fieldName) {
            foreach (self::UPDATE_FIELDS[$fieldName] ?? [] as $widgetFieldName) {
                $before = static::readFieldText($currentContact, $widgetFieldName);
                $after = static::readFieldText($changedContact, $widgetFieldName);
                // an organization change names only the part that changes (organization or job title)
                if ($fieldName === 'organizations' && $before === $after) {
                    continue;
                }
                $proposalWidget->addChange($widgetFieldName, $before, $after);
                if (isset(AgentConnectionContact::TYPED_VALUE_FIELDS[$widgetFieldName])) {
                    $proposalWidget->addTypedValuesToLastChange($currentContact, $changedContact, $widgetFieldName);
                }
            }
        }
        return $proposalWidget->stampReadAt();
    }

    /** The person a delete removes, as it was read. */
    public static function forDelete(AgentConnectionContact $contact): static
    {
        $proposalWidget = static::ofKind(self::CHANGE_KIND_DELETE, $contact->name, $contact->contactId);
        $proposalWidget->contact = ContactCardConversationWidget::buildContactFields($contact);
        return $proposalWidget->stampReadAt();
    }

    /**
     * The merge of `$donor` into `$survivor` (both as read for the plan): the donor is deleted, the survivor gains
     * `$gains` and the merge loses `$losses` ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionContactMergesService::findMergeGains()},
     * {@see \DDD\Domain\AI\Services\Connections\AgentConnectionContactMergesService::findMergeLosses()}).
     *
     * @param array<int, array{field: string, value: string}> $gains
     * @param array<int, array{field: string, value: string}> $losses
     */
    public static function forMerge(AgentConnectionContact $survivor, AgentConnectionContact $donor, array $gains, array $losses): static
    {
        $proposalWidget = static::ofKind(self::CHANGE_KIND_MERGE, $survivor->name, $survivor->contactId);
        $proposalWidget->donor = static::buildMergeSide($donor);
        $proposalWidget->survivor = static::buildMergeSide($survivor);
        $survivorGains = [];
        foreach ($gains as $gain) {
            $survivorGains[] = ['field' => (string)$gain['field'], 'value' => static::cutValue((string)$gain['value'])];
        }
        if ($survivorGains !== []) {
            $proposalWidget->survivor['gains'] = $survivorGains;
        }
        foreach ($losses as $loss) {
            $proposalWidget->losses[] = ['field' => (string)$loss['field'], 'value' => static::cutValue((string)$loss['value'])];
        }
        return $proposalWidget->stampReadAt();
    }

    /**
     * A change of a label's members (LINK: people added or a new label; UNLINK: people removed only); the people are
     * added with {@see addMember()}.
     */
    public static function forGroupMembers(string $changeKind, ?string $groupId, string $groupName, bool $isNewGroup): static
    {
        $proposalWidget = static::ofKind($changeKind === self::CHANGE_KIND_UNLINK ? self::CHANGE_KIND_UNLINK : self::CHANGE_KIND_LINK, null, null);
        $proposalWidget->group = static::withoutNullWidgetFields([
            'groupId' => $groupId !== null && $groupId !== '' ? $groupId : null,
            'name' => $groupName,
            'isNew' => $isNewGroup,
        ]);
        return $proposalWidget;
    }

    /** Names the connection the step runs through (the chip in the head of the widget). */
    public function applyConnection(AgentConnection $agentConnection): static
    {
        $this->connection = $agentConnection->getLabel();
        $this->connectionAddress = $agentConnection->externalAddress !== null && trim($agentConnection->externalAddress) !== '' ? trim($agentConnection->externalAddress) : null;
        $this->provider = $agentConnection->provider;
        return $this;
    }

    /**
     * The agent's one line why this change, as the owner reads it on the proposal: plain text on one line, at most
     * {@see MAX_REASON_CHARACTERS}; blank = none.
     */
    public function withReason(?string $reason): static
    {
        $oneLineReason = trim((string)preg_replace('/\s+/u', ' ', (string)$reason));
        $this->reason = $oneLineReason !== '' ? mb_substr($oneLineReason, 0, self::MAX_REASON_CHARACTERS) : null;
        return $this;
    }

    /**
     * Adds the values of a typed list with their types, before and after, to the last change, when a value on either
     * side carries a type (a kept value keeps its type; the owner sees one the change would drop).
     */
    public function addTypedValuesToLastChange(AgentConnectionContact $currentContact, AgentConnectionContact $changedContact, string $valuesFieldName): static
    {
        $lastChangeIndex = array_key_last($this->changes);
        if ($lastChangeIndex === null) {
            return $this;
        }
        $typesFieldName = AgentConnectionContact::TYPED_VALUE_FIELDS[$valuesFieldName];
        $beforeFields = ContactCardConversationWidget::buildTypedListFields($currentContact, $valuesFieldName, ContactCardConversationWidget::MAX_VALUES_PER_FIELD);
        $afterFields = ContactCardConversationWidget::buildTypedListFields($changedContact, $valuesFieldName, ContactCardConversationWidget::MAX_VALUES_PER_FIELD);
        if ($beforeFields[$typesFieldName] === null && $afterFields[$typesFieldName] === null) {
            return $this;
        }
        $this->changes[$lastChangeIndex] += [
            'beforeValues' => $beforeFields[$valuesFieldName] ?? [],
            'beforeTypes' => $beforeFields[$typesFieldName] ?? array_fill(0, count($beforeFields[$valuesFieldName] ?? []), ''),
            'afterValues' => $afterFields[$valuesFieldName] ?? [],
            'afterTypes' => $afterFields[$typesFieldName] ?? array_fill(0, count($afterFields[$valuesFieldName] ?? []), ''),
        ];
        return $this;
    }

    /** Adds one changed field, values cut to {@see MAX_VALUE_CHARACTERS}; '' = no value. */
    public function addChange(string $fieldName, string $before, string $after): static
    {
        $this->changes[] = ['field' => $fieldName, 'before' => static::cutValue($before), 'after' => static::cutValue($after)];
        return $this;
    }

    /**
     * Names one person a label change adds or removes; past {@see MAX_MEMBERS} per direction it is only counted.
     *
     * @return bool Whether the person was named
     */
    public function addMember(bool $isAdded, string $contactId, string $name): bool
    {
        $members = $isAdded ? $this->addContacts : $this->removeContacts;
        if (count($members) >= self::MAX_MEMBERS) {
            $this->unnamedMemberCount++;
            return false;
        }
        $members[] = ['contactId' => $contactId, 'name' => trim($name) !== '' ? trim($name) : $contactId];
        if ($isAdded) {
            $this->addContacts = $members;
        } else {
            $this->removeContacts = $members;
        }
        return true;
    }

    protected static function ofKind(string $changeKind, ?string $contactName, ?string $contactId): static
    {
        $proposalWidget = new static();
        $proposalWidget->changeKind = $changeKind;
        $proposalWidget->contactName = $contactName !== null && trim($contactName) !== '' ? trim($contactName) : null;
        $proposalWidget->contactId = $contactId !== null && $contactId !== '' ? $contactId : null;
        return $proposalWidget;
    }

    /** One widget field of a person as text: a list joined with ", " */
    protected static function readFieldText(AgentConnectionContact $contact, string $widgetFieldName): string
    {
        return match ($widgetFieldName) {
            'name' => $contact->name,
            'emailAddresses' => implode(', ', $contact->emailAddresses),
            'phoneNumbers' => implode(', ', $contact->phoneNumbers),
            'organization' => (string)$contact->organization,
            'jobTitle' => (string)$contact->jobTitle,
            'notes' => trim((string)$contact->notes),
            default => '',
        };
    }

    /** @return array<string, mixed> */
    protected static function buildMergeSide(AgentConnectionContact $contact): array
    {
        $contactFields = ContactCardConversationWidget::buildContactFields($contact);
        return array_intersect_key($contactFields, array_flip(['contactId', 'name', 'emailAddresses', 'emailAddressTypes', 'phoneNumbers', 'phoneNumberTypes', 'organization']));
    }

    protected static function cutValue(string $value): string
    {
        return mb_substr(trim($value), 0, self::MAX_VALUE_CHARACTERS);
    }

    protected function getProposalFields(): array
    {
        return [
            'connection' => $this->connection,
            'connectionAddress' => $this->connectionAddress,
            'provider' => $this->provider,
            'contactName' => $this->contactName,
            'contactId' => $this->contactId,
            'reason' => $this->reason,
            'changes' => $this->changes !== [] ? $this->changes : null,
            'contact' => $this->contact,
            'donor' => $this->donor,
            'survivor' => $this->survivor,
            'losses' => $this->losses !== [] ? $this->losses : null,
            'group' => $this->group,
            'addContacts' => $this->addContacts !== [] ? $this->addContacts : null,
            'removeContacts' => $this->removeContacts !== [] ? $this->removeContacts : null,
            'unnamedMemberCount' => $this->unnamedMemberCount > 0 ? $this->unnamedMemberCount : null,
        ];
    }
}
