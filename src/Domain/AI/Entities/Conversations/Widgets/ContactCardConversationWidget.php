<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\AgentConnection;

/**
 * One person of a contacts connection as `getContact` read it: name, job and organization, e-mails, numbers,
 * addresses, birthday, websites, notes, labels by name, the source (My Contacts, Other contacts, the directory) and the
 * provider's page. A snapshot ({@see ConnectionSnapshotConversationWidget}): written by `getContact` once per call and
 * contact in an attended run, never by the model, never read again by a client route. The photo never leaves the
 * backend: the widget shows initials ({@see $contact}`.hasPhoto` only says one exists).
 */
class ContactCardConversationWidget extends ConnectionSnapshotConversationWidget
{
    public const string WIDGET_TYPE = 'ContactCard';

    public const string SUMMARY = 'One person of a connected address book as it was read: name, organization, e-mails, numbers, addresses, birthday, websites, notes, labels and the source.';

    public const string WHEN_TO_USE = 'Written by `getContact` only (the owner sees the person it read): write one short line about the person, never the fields again.';

    /** @var int The most values of one list field (e-mails, numbers) the widget carries */
    public const int MAX_VALUES_PER_FIELD = 10;

    /** @var int The most postal addresses and websites the widget carries */
    public const int MAX_ADDRESSES = 5;

    /** @var int The most labels the widget names */
    public const int MAX_GROUPS = 20;

    /** @var int The longest notes text the widget carries (characters) */
    public const int MAX_NOTES_CHARACTERS = 1000;

    /** @var string[] Label resource names every own contact carries: never shown as a label */
    public const array HIDDEN_GROUP_IDS = ['contactGroups/myContacts', 'contactGroups/all'];

    /**
     * @var array<string, mixed>|null The person: `{contactId, name, emailAddresses?, emailAddressTypes?, phoneNumbers?,
     *     phoneNumberTypes?, organization?, jobTitle?, addresses?, addressTypes?, birthday?, websites?, notes?, groups?,
     *     source, webLink?, hasPhoto}`; a `…Types` list holds the type of each value by index ('' = none)
     */
    public ?array $contact = null;

    /**
     * The card of one person read through `$agentConnection`, stamped now.
     *
     * @param array<string, string> $groupNamesById label resource name => display name (labels without a name are left out)
     */
    public static function forContact(AgentConnection $agentConnection, AgentConnectionContact $contact, array $groupNamesById = []): static
    {
        $contactCardWidget = new static();
        $contactCardWidget->applyConnection($agentConnection);
        $contactCardWidget->setContact($contact, $groupNamesById);
        $contactCardWidget->stampReadAt();
        return $contactCardWidget;
    }

    /**
     * Sets the person, cut to the widget's limits.
     *
     * @param array<string, string> $groupNamesById
     */
    public function setContact(AgentConnectionContact $contact, array $groupNamesById = []): static
    {
        $this->contact = static::buildContactFields($contact, $groupNamesById);
        return $this;
    }

    /**
     * The fields of one person as the contact widgets carry them (also the `contact` of a create or delete proposal):
     * empty lists and null values left out, lists and notes cut to the limits, labels by name.
     *
     * @param array<string, string> $groupNamesById
     * @return array<string, mixed>
     */
    public static function buildContactFields(AgentConnectionContact $contact, array $groupNamesById = []): array
    {
        $notes = $contact->notes !== null ? trim($contact->notes) : '';
        return static::withoutNullWidgetFields([
            'contactId' => $contact->contactId !== '' ? $contact->contactId : null,
            'name' => $contact->name,
            ...static::buildTypedListFields($contact, 'emailAddresses', self::MAX_VALUES_PER_FIELD),
            ...static::buildTypedListFields($contact, 'phoneNumbers', self::MAX_VALUES_PER_FIELD),
            'organization' => $contact->organization,
            'jobTitle' => $contact->jobTitle,
            ...static::buildTypedListFields($contact, 'addresses', self::MAX_ADDRESSES),
            'birthday' => $contact->birthday,
            'websites' => static::listOrNull($contact->websites, self::MAX_ADDRESSES),
            'notes' => $notes !== '' ? mb_substr($notes, 0, self::MAX_NOTES_CHARACTERS) : null,
            'groups' => static::listOrNull(static::findGroupNames($contact->labels, $groupNamesById), self::MAX_GROUPS),
            'source' => $contact->source,
            'webLink' => $contact->webLink,
            'hasPhoto' => $contact->hasPhoto,
        ]);
    }

    /**
     * The display names of the labels, in the person's order; a label without a known name and the labels every own
     * contact carries are left out.
     *
     * @param string[] $groupIds
     * @param array<string, string> $groupNamesById
     * @return string[]
     */
    public static function findGroupNames(array $groupIds, array $groupNamesById): array
    {
        $groupNames = [];
        foreach ($groupIds as $groupId) {
            $groupName = trim($groupNamesById[$groupId] ?? '');
            if ($groupName === '' || in_array($groupId, self::HIDDEN_GROUP_IDS, true) || in_array($groupName, $groupNames, true)) {
                continue;
            }
            $groupNames[] = $groupName;
        }
        return $groupNames;
    }

    /**
     * One typed list ({@see AgentConnectionContact::TYPED_VALUE_FIELDS}) and its types, both cut the same way: the
     * non-empty values, at most `$maximumCount`, each with its type ('' = none); the types are left out when no kept
     * value has one, the values when there are none.
     *
     * @return array<string, string[]|null> `[<values field> => values, <types field> => types]`
     */
    public static function buildTypedListFields(AgentConnectionContact $contact, string $valuesFieldName, int $maximumCount): array
    {
        $typesFieldName = AgentConnectionContact::TYPED_VALUE_FIELDS[$valuesFieldName];
        $keptValues = [];
        $keptTypes = [];
        foreach (array_values($contact->{$valuesFieldName}) as $index => $value) {
            $trimmedValue = trim((string)$value);
            if ($trimmedValue === '' || count($keptValues) >= $maximumCount) {
                continue;
            }
            $keptValues[] = $trimmedValue;
            $keptTypes[] = $contact->findValueType($valuesFieldName, $index);
        }
        return [
            $valuesFieldName => $keptValues !== [] ? $keptValues : null,
            $typesFieldName => array_filter($keptTypes, 'strlen') !== [] ? $keptTypes : null,
        ];
    }

    /**
     * @param string[] $values
     * @return string[]|null the non-empty values, at most `$maximumCount`; null when none
     */
    protected static function listOrNull(array $values, int $maximumCount): ?array
    {
        $keptValues = [];
        foreach ($values as $value) {
            $trimmedValue = trim((string)$value);
            if ($trimmedValue !== '' && count($keptValues) < $maximumCount) {
                $keptValues[] = $trimmedValue;
            }
        }
        return $keptValues !== [] ? $keptValues : null;
    }

    protected function getSnapshotFields(): array
    {
        return ['contact' => $this->contact];
    }
}
