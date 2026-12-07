<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactGroup;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactGroups;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContacts;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactsScope;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;

/**
 * The contacts side of the fake adapter: the fixture's contacts and groups, recorded writes. The using class provides
 * `world()`, `recordStep()` and `fill()`.
 */
trait FakeContactsAgentConnectionAdapterTrait
{
    public function searchContacts(string $query, int $maximumResults, ?AgentConnectionContactsScope $contactsScope = null): AgentConnectionContacts
    {
        $contactsScope ??= AgentConnectionContactsScope::newInstance();
        $contacts = AgentConnectionContacts::newInstance();
        $normalizedQuery = mb_strtolower(trim($query));
        foreach ($this->findScopedContacts($contactsScope) as $contact) {
            if ($normalizedQuery !== '' && !static::hasWordStartingWith($contact, $normalizedQuery)) {
                continue;
            }
            $contacts->add($contact);
            if ($contacts->count() >= $maximumResults) {
                break;
            }
        }
        return $contacts;
    }

    public function findContactsByDomainOrOrganization(string $term, int $maximumResults, AgentConnectionContactsScope $contactsScope): AgentConnectionContacts
    {
        $contacts = AgentConnectionContacts::newInstance();
        $normalizedTerm = mb_strtolower(ltrim(trim($term), '@'));
        foreach ($this->findScopedContacts($contactsScope) as $contact) {
            $matches = $contact->organization !== null && $normalizedTerm !== '' && str_contains(mb_strtolower($contact->organization), $normalizedTerm);
            foreach ($contact->emailAddresses as $emailAddress) {
                $matches = $matches || ($normalizedTerm !== '' && str_ends_with(mb_strtolower($emailAddress), '@' . $normalizedTerm));
            }
            if ($matches) {
                $contacts->add($contact);
            }
            if ($contacts->count() >= $maximumResults) {
                break;
            }
        }
        return $contacts;
    }

    public function getContact(string $contactId, AgentConnectionContactsScope $contactsScope): ?AgentConnectionContact
    {
        foreach ($this->findScopedContacts($contactsScope) as $contact) {
            if ($contact->contactId === $contactId) {
                return $contact;
            }
        }
        return null;
    }

    public function listContactGroups(AgentConnectionContactsScope $contactsScope): AgentConnectionContactGroups
    {
        $contactGroups = AgentConnectionContactGroups::newInstance();
        if (!$contactsScope->isSourceAllowed(AgentConnectionContact::SOURCE_CONTACTS)) {
            return $contactGroups;
        }
        foreach (static::world()['contactGroups'] ?? [] as $contactGroup) {
            $filledContactGroup = static::fill(AgentConnectionContactGroup::newInstance(), $contactGroup);
            // the provider counts the label's members; a fixture names them on the contacts (`labels`), rarely a count
            $filledContactGroup->memberCount = max($filledContactGroup->memberCount, $this->countContactGroupMembers($filledContactGroup->groupId));
            if ($contactsScope->isLabelAllowed($filledContactGroup->groupId)) {
                $contactGroups->add($filledContactGroup);
            }
        }
        return $contactGroups;
    }

    /** The fixture's contacts of My Contacts that carry the label, as the provider's `memberCount` counts them */
    protected function countContactGroupMembers(string $groupId): int
    {
        $memberCount = 0;
        foreach (static::world()['contacts'] ?? [] as $storedContact) {
            if (($storedContact['source'] ?? AgentConnectionContact::SOURCE_CONTACTS) === AgentConnectionContact::SOURCE_CONTACTS
                && in_array($groupId, (array)($storedContact['labels'] ?? []), true)) {
                $memberCount++;
            }
        }
        return $memberCount;
    }

    public function listContactGroupMembers(string $groupId, int $maximumResults, AgentConnectionContactsScope $contactsScope): AgentConnectionContacts
    {
        $contacts = AgentConnectionContacts::newInstance();
        if (!$contactsScope->isLabelAllowed($groupId)) {
            return $contacts;
        }
        foreach ($this->findScopedContacts($contactsScope) as $contact) {
            if (in_array($groupId, $contact->labels, true) && $contacts->count() < $maximumResults) {
                $contacts->add($contact);
            }
        }
        return $contacts;
    }

    public function createContact(AgentConnectionContact $contact): AgentConnectionSendResult
    {
        $sendResult = $this->recordStep('CONTACTS:CREATE', $contact->toObject(false), 'people/fake-');
        $storedContact = (array)json_decode((string)json_encode($contact->toObject(false)), true);
        $storedContact['contactId'] = $sendResult->externalId;
        $storedContact['source'] = AgentConnectionContact::SOURCE_CONTACTS;
        $storedContact['etag'] = 'etag-1';
        static::$world['contacts'][] = $storedContact;
        return $sendResult;
    }

    public function updateContact(AgentConnectionContact $contact, array $fieldNames): AgentConnectionSendResult
    {
        $contactIndex = $this->findContactIndex($contact->contactId);
        if ($contactIndex === null) {
            throw new AgentConnectionRefusedException('The contact is gone.');
        }
        if (($contact->etag ?? '') !== (string)(static::$world['contacts'][$contactIndex]['etag'] ?? '')) {
            throw new AgentConnectionRefusedException('The contact changed since it was read: read it again (getContact), show the new difference and ask again. No blind retry.');
        }
        $sendResult = $this->recordStep('CONTACTS:UPDATE', ['contact' => $contact->toObject(false), 'fieldNames' => $fieldNames], 'update-');
        $fieldMap = ['names' => 'name', 'emailAddresses' => 'emailAddresses', 'phoneNumbers' => 'phoneNumbers', 'organizations' => 'organization', 'biographies' => 'notes'];
        foreach ($fieldNames as $fieldName) {
            if (isset($fieldMap[$fieldName])) {
                $propertyName = $fieldMap[$fieldName];
                static::$world['contacts'][$contactIndex][$propertyName] = $contact->$propertyName;
                // a typed list writes its types with it, as the provider does
                $typesPropertyName = AgentConnectionContact::TYPED_VALUE_FIELDS[$propertyName] ?? null;
                if ($typesPropertyName !== null) {
                    static::$world['contacts'][$contactIndex][$typesPropertyName] = $contact->$typesPropertyName;
                }
            }
        }
        static::$world['contacts'][$contactIndex]['etag'] = 'etag-' . static::countRecordedSteps();
        $sendResult->externalId = $contact->contactId;
        return $sendResult;
    }

    public function changeContactGroupMembers(?string $groupId, ?string $newGroupName, array $addContactIds, array $removeContactIds): AgentConnectionSendResult
    {
        if ($newGroupName !== null && trim($newGroupName) !== '') {
            $groupId = 'contactGroups/fake-' . (count(static::world()['contactGroups'] ?? []) + 1);
            static::$world['contactGroups'][] = ['groupId' => $groupId, 'name' => trim($newGroupName)];
        }
        if ($groupId === null || $groupId === '') {
            throw new AgentConnectionRefusedException('Name the label (groupId) or a new label name.');
        }
        $sendResult = $this->recordStep('CONTACTS:GROUP_MEMBERS', ['groupId' => $groupId, 'add' => $addContactIds, 'remove' => $removeContactIds], 'members-');
        foreach (static::world()['contacts'] ?? [] as $contactIndex => $storedContact) {
            $labels = (array)($storedContact['labels'] ?? []);
            if (in_array($storedContact['contactId'] ?? '', $addContactIds, true) && !in_array($groupId, $labels, true)) {
                $labels[] = $groupId;
            }
            if (in_array($storedContact['contactId'] ?? '', $removeContactIds, true)) {
                $labels = array_values(array_diff($labels, [$groupId]));
            }
            static::$world['contacts'][$contactIndex]['labels'] = $labels;
        }
        $sendResult->externalId = $groupId;
        return $sendResult;
    }

    public function deleteContact(string $contactId): AgentConnectionSendResult
    {
        $contactIndex = $this->findContactIndex($contactId);
        if ($contactIndex === null || (static::$world['contacts'][$contactIndex]['source'] ?? AgentConnectionContact::SOURCE_CONTACTS) !== AgentConnectionContact::SOURCE_CONTACTS) {
            throw new AgentConnectionRefusedException('Only a person of My Contacts can be deleted.');
        }
        $sendResult = $this->recordStep('CONTACTS:DELETE', ['contactId' => $contactId], 'delete-');
        array_splice(static::$world['contacts'], $contactIndex, 1);
        $sendResult->externalId = $contactId;
        return $sendResult;
    }

    public function moveContactPhoto(string $donorContactId, string $survivorContactId): bool
    {
        $donorIndex = $this->findContactIndex($donorContactId);
        $survivorIndex = $this->findContactIndex($survivorContactId);
        if ($donorIndex === null || $survivorIndex === null || empty(static::$world['contacts'][$donorIndex]['hasPhoto']) || !empty(static::$world['contacts'][$survivorIndex]['hasPhoto'])) {
            return false;
        }
        $this->recordStep('CONTACTS:PHOTO', ['from' => $donorContactId, 'to' => $survivorContactId], 'photo-');
        static::$world['contacts'][$survivorIndex]['hasPhoto'] = true;
        return true;
    }

    /** @return AgentConnectionContact[] the fixture's contacts the scope allows */
    protected function findScopedContacts(AgentConnectionContactsScope $contactsScope): array
    {
        $contacts = [];
        foreach (static::world()['contacts'] ?? [] as $storedContact) {
            $contact = static::fill(AgentConnectionContact::newInstance(), $storedContact);
            if ($contactsScope->allowsContact($contact)) {
                $contacts[] = $contact;
            }
        }
        return $contacts;
    }

    protected function findContactIndex(string $contactId): ?int
    {
        foreach (static::world()['contacts'] ?? [] as $contactIndex => $storedContact) {
            if (($storedContact['contactId'] ?? '') === $contactId) {
                return (int)$contactIndex;
            }
        }
        return null;
    }

    protected static function hasWordStartingWith(AgentConnectionContact $contact, string $normalizedQuery): bool
    {
        foreach ([$contact->name, (string)$contact->organization, ...$contact->emailAddresses, ...$contact->phoneNumbers] as $value) {
            foreach ([mb_strtolower($value), ...(preg_split('/[\s@.\-]+/', mb_strtolower($value)) ?: [])] as $word) {
                if (str_starts_with($word, $normalizedQuery)) {
                    return true;
                }
            }
        }
        return false;
    }
}
