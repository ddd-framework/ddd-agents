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
use Google\Service\Exception as GoogleServiceException;
use Google\Service\PeopleService as GooglePeopleService;

/**
 * The contacts side of the Google adapter ({@see \DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter}):
 * People API contacts, other contacts, the directory and contact groups. The read masks and directory sources are the
 * using class's constants (`CONTACT_READ_MASK`, `OTHER_CONTACT_READ_MASK`, `DIRECTORY_SOURCES`); it provides
 * `getAuthorizedClient()`.
 */
trait GoogleContactsAgentConnectionAdapterTrait
{
    /** @var array<string, bool> Google's contact search reads a lazy cache: one empty query per source and process warms it */
    protected static array $warmedUpContactSources = [];

    public function searchContacts(string $query, int $maximumResults, ?AgentConnectionContactsScope $contactsScope = null): AgentConnectionContacts
    {
        $contactsScope ??= AgentConnectionContactsScope::newInstance();
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        $contacts = AgentConnectionContacts::newInstance();
        $maximumResults = max(1, min(30, $maximumResults));
        foreach ($contactsScope->allowedSources as $source) {
            if ($source === AgentConnectionContact::SOURCE_CONTACTS && $contactsScope->hasLabelAllowlist()) {
                // with a label allowlist the provider's search cannot filter: list the allowed labels' members instead
                $sourceContacts = $this->filterContactsLocally($this->listMembersOfLabels($peopleService, (array)$contactsScope->allowedLabels, 1000), $query);
            } else {
                $sourceContacts = $this->searchSourceWarmedUp($peopleService, $source, $query, $maximumResults);
            }
            foreach ($sourceContacts->getElements() as $contact) {
                if (!$contactsScope->allowsContact($contact)) {
                    continue;
                }
                $contacts->add($contact);
                if ($contacts->count() >= $maximumResults) {
                    return $contacts;
                }
            }
        }
        return $contacts;
    }

    public function findContactsByDomainOrOrganization(string $term, int $maximumResults, AgentConnectionContactsScope $contactsScope): AgentConnectionContacts
    {
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        $contacts = AgentConnectionContacts::newInstance();
        $normalizedTerm = mb_strtolower(ltrim(trim($term), '@'));
        foreach ($contactsScope->allowedSources as $source) {
            $pageToken = null;
            do {
                $pagePeople = [];
                if ($source === AgentConnectionContact::SOURCE_CONTACTS) {
                    $listAnswer = $peopleService->people_connections->listPeopleConnections('people/me', array_filter(['personFields' => static::CONTACT_READ_MASK, 'pageSize' => 1000, 'pageToken' => $pageToken]));
                    $pagePeople = $listAnswer->getConnections() ?? [];
                } elseif ($source === AgentConnectionContact::SOURCE_OTHER_CONTACTS) {
                    $listAnswer = $peopleService->otherContacts->listOtherContacts(array_filter(['readMask' => static::OTHER_CONTACT_READ_MASK, 'pageSize' => 1000, 'pageToken' => $pageToken]));
                    $pagePeople = $listAnswer->getOtherContacts() ?? [];
                } else {
                    $listAnswer = $peopleService->people->listDirectoryPeople(array_filter(['readMask' => static::CONTACT_READ_MASK, 'sources' => static::DIRECTORY_SOURCES, 'pageSize' => 1000, 'pageToken' => $pageToken]));
                    $pagePeople = $listAnswer->getPeople() ?? [];
                }
                $pageToken = $listAnswer->getNextPageToken();
                foreach ($pagePeople as $person) {
                    $contact = $this->toContact($person, $source);
                    if ($contact === null || !$contactsScope->allowsContact($contact) || !static::matchesDomainOrOrganization($contact, $normalizedTerm)) {
                        continue;
                    }
                    $contacts->add($contact);
                    if ($contacts->count() >= $maximumResults) {
                        return $contacts;
                    }
                }
            } while ($pageToken !== null && $pageToken !== '');
        }
        return $contacts;
    }

    public function getContact(string $contactId, AgentConnectionContactsScope $contactsScope): ?AgentConnectionContact
    {
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        $source = static::sourceOfResourceName($contactId);
        if (!$contactsScope->isSourceAllowed($source)) {
            return null;
        }
        $person = $source === AgentConnectionContact::SOURCE_OTHER_CONTACTS
            ? $this->findOtherContact($peopleService, $contactId)
            : $peopleService->people->get($contactId, ['personFields' => static::CONTACT_READ_MASK]);
        $contact = $person !== null ? $this->toContact($person, $source) : null;
        return $contact !== null && $contactsScope->allowsContact($contact) ? $contact : null;
    }

    public function listContactGroups(AgentConnectionContactsScope $contactsScope): AgentConnectionContactGroups
    {
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        $contactGroups = AgentConnectionContactGroups::newInstance();
        if (!$contactsScope->isSourceAllowed(AgentConnectionContact::SOURCE_CONTACTS)) {
            return $contactGroups;
        }
        foreach ($peopleService->contactGroups->listContactGroups(['pageSize' => 1000])->getContactGroups() ?? [] as $googleContactGroup) {
            if (!$contactsScope->isLabelAllowed((string)$googleContactGroup->getResourceName())) {
                continue;
            }
            $contactGroup = AgentConnectionContactGroup::newInstance();
            $contactGroup->groupId = (string)$googleContactGroup->getResourceName();
            $contactGroup->name = (string)($googleContactGroup->getFormattedName() ?: $googleContactGroup->getName());
            $contactGroup->groupType = (string)$googleContactGroup->getGroupType();
            $contactGroup->memberCount = (int)$googleContactGroup->getMemberCount();
            $contactGroups->add($contactGroup);
        }
        return $contactGroups;
    }

    public function listContactGroupMembers(string $groupId, int $maximumResults, AgentConnectionContactsScope $contactsScope): AgentConnectionContacts
    {
        if (!$contactsScope->isSourceAllowed(AgentConnectionContact::SOURCE_CONTACTS) || !$contactsScope->isLabelAllowed($groupId)) {
            return AgentConnectionContacts::newInstance();
        }
        return $this->listMembersOfLabels(new GooglePeopleService($this->getAuthorizedClient()), [$groupId], max(1, min(1000, $maximumResults)));
    }

    public function createContact(AgentConnectionContact $contact): AgentConnectionSendResult
    {
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        $sendResult = AgentConnectionSendResult::newInstance();
        if (str_starts_with($contact->contactId, 'otherContacts/')) {
            // a person of Other contacts is copied into My Contacts (the API's own way), then labelled
            $copyRequest = new GooglePeopleService\CopyOtherContactToMyContactsGroupRequest();
            $copyRequest->setCopyMask('names,emailAddresses,phoneNumbers');
            $sendResult->externalId = (string)$peopleService->otherContacts->copyOtherContactToMyContactsGroup($contact->contactId, $copyRequest)->getResourceName();
        } else {
            $sendResult->externalId = (string)$peopleService->people->createContact($this->toPerson($contact), ['personFields' => 'names'])->getResourceName();
        }
        foreach ($contact->labels as $groupId) {
            $this->modifyGroupMembers($peopleService, $groupId, [$sendResult->externalId], []);
        }
        return $sendResult;
    }

    public function updateContact(AgentConnectionContact $contact, array $fieldNames): AgentConnectionSendResult
    {
        $allowedFieldNames = array_values(array_intersect($fieldNames, ['names', 'emailAddresses', 'phoneNumbers', 'organizations', 'biographies']));
        if ($allowedFieldNames === [] || $contact->etag === null) {
            throw new AgentConnectionRefusedException('An update names the changed fields and carries the etag of a fresh read (getContact).');
        }
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        $person = $this->toPerson($contact);
        $person->setEtag($contact->etag);
        try {
            $updatedPerson = $peopleService->people->updateContact($contact->contactId, $person, ['updatePersonFields' => implode(',', $allowedFieldNames), 'personFields' => 'names']);
        } catch (GoogleServiceException $updateFailure) {
            // a stale etag: the model must read again and show a new difference, never retry blindly
            if ($updateFailure->getCode() === 400 && str_contains(mb_strtolower($updateFailure->getMessage()), 'etag')) {
                throw new AgentConnectionRefusedException('The contact changed since it was read: read it again (getContact), show the new difference and ask again. No blind retry.');
            }
            throw $updateFailure;
        }
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$updatedPerson->getResourceName();
        return $sendResult;
    }

    public function changeContactGroupMembers(?string $groupId, ?string $newGroupName, array $addContactIds, array $removeContactIds): AgentConnectionSendResult
    {
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        if ($newGroupName !== null && trim($newGroupName) !== '') {
            $googleContactGroup = new GooglePeopleService\ContactGroup();
            $googleContactGroup->setName(trim($newGroupName));
            $createRequest = new GooglePeopleService\CreateContactGroupRequest();
            $createRequest->setContactGroup($googleContactGroup);
            $groupId = (string)$peopleService->contactGroups->create($createRequest)->getResourceName();
        }
        if ($groupId === null || $groupId === '') {
            throw new AgentConnectionRefusedException('Name the label (groupId) or a new label name.');
        }
        $this->modifyGroupMembers($peopleService, $groupId, $addContactIds, $removeContactIds);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = $groupId;
        return $sendResult;
    }

    public function deleteContact(string $contactId): AgentConnectionSendResult
    {
        if (!str_starts_with($contactId, 'people/')) {
            throw new AgentConnectionRefusedException('Only a person of My Contacts can be deleted.');
        }
        (new GooglePeopleService($this->getAuthorizedClient()))->people->deleteContact($contactId);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = $contactId;
        return $sendResult;
    }

    public function moveContactPhoto(string $donorContactId, string $survivorContactId): bool
    {
        $peopleService = new GooglePeopleService($this->getAuthorizedClient());
        if (static::findOwnPhotoUrl($peopleService->people->get($survivorContactId, ['personFields' => 'photos'])) !== null) {
            return false;
        }
        $donorPhotoUrl = static::findOwnPhotoUrl($peopleService->people->get($donorContactId, ['personFields' => 'photos']));
        if ($donorPhotoUrl === null) {
            return false;
        }
        // the photo bytes pass only through this backend, never a client
        $photoBytes = (string)$this->getAuthorizedClient()->authorize()->request('GET', $donorPhotoUrl)->getBody();
        $photoRequest = new GooglePeopleService\UpdateContactPhotoRequest();
        $photoRequest->setPhotoBytes(base64_encode($photoBytes));
        $peopleService->people->updateContactPhoto($survivorContactId, $photoRequest);
        return true;
    }

    /** One source's prefix search; the first search of a source in a process sends the warm-up (an empty query) first */
    protected function searchSourceWarmedUp(GooglePeopleService $peopleService, string $source, string $query, int $maximumResults): AgentConnectionContacts
    {
        $warmUpKey = ($this->agentConnection?->id ?? 0) . ':' . $source;
        if ($source !== AgentConnectionContact::SOURCE_DIRECTORY && !isset(static::$warmedUpContactSources[$warmUpKey])) {
            $this->searchSource($peopleService, $source, '', 1);
            static::$warmedUpContactSources[$warmUpKey] = true;
        }
        return $this->searchSource($peopleService, $source, $query, $maximumResults);
    }

    protected function searchSource(GooglePeopleService $peopleService, string $source, string $query, int $maximumResults): AgentConnectionContacts
    {
        $contacts = AgentConnectionContacts::newInstance();
        $people = [];
        if ($source === AgentConnectionContact::SOURCE_CONTACTS) {
            foreach ($peopleService->people->searchContacts(['query' => $query, 'readMask' => static::CONTACT_READ_MASK, 'pageSize' => $maximumResults])->getResults() ?? [] as $searchResult) {
                $people[] = $searchResult->getPerson();
            }
        } elseif ($source === AgentConnectionContact::SOURCE_OTHER_CONTACTS) {
            foreach ($peopleService->otherContacts->search(['query' => $query, 'readMask' => static::OTHER_CONTACT_READ_MASK, 'pageSize' => $maximumResults])->getResults() ?? [] as $searchResult) {
                $people[] = $searchResult->getPerson();
            }
        } elseif ($source === AgentConnectionContact::SOURCE_DIRECTORY) {
            $people = $peopleService->people->searchDirectoryPeople(['query' => $query, 'readMask' => static::CONTACT_READ_MASK, 'sources' => static::DIRECTORY_SOURCES, 'pageSize' => $maximumResults])->getPeople() ?? [];
        }
        foreach ($people as $person) {
            $contact = $this->toContact($person, $source);
            if ($contact !== null) {
                $contacts->add($contact);
            }
        }
        return $contacts;
    }

    /** @param string[] $groupIds */
    protected function listMembersOfLabels(GooglePeopleService $peopleService, array $groupIds, int $maximumMembers): AgentConnectionContacts
    {
        $memberResourceNames = [];
        foreach ($groupIds as $groupId) {
            foreach ($peopleService->contactGroups->get($groupId, ['maxMembers' => $maximumMembers])->getMemberResourceNames() ?? [] as $memberResourceName) {
                $memberResourceNames[$memberResourceName] = true;
            }
        }
        $contacts = AgentConnectionContacts::newInstance();
        foreach (array_chunk(array_keys($memberResourceNames), 200) as $resourceNameChunk) {
            foreach ($peopleService->people->getBatchGet(['resourceNames' => $resourceNameChunk, 'personFields' => static::CONTACT_READ_MASK])->getResponses() ?? [] as $personResponse) {
                $contact = $this->toContact($personResponse->getPerson(), AgentConnectionContact::SOURCE_CONTACTS);
                if ($contact !== null) {
                    $contacts->add($contact);
                }
            }
        }
        return $contacts;
    }

    /** Prefix match on every word of name, organization, e-mails and phones (the provider's search rule, applied locally) */
    protected function filterContactsLocally(AgentConnectionContacts $contacts, string $query): AgentConnectionContacts
    {
        $normalizedQuery = mb_strtolower(trim($query));
        $matchingContacts = AgentConnectionContacts::newInstance();
        foreach ($contacts->getElements() as $contact) {
            if ($normalizedQuery === '' || static::hasWordStartingWith($contact, $normalizedQuery)) {
                $matchingContacts->add($contact);
            }
        }
        return $matchingContacts;
    }

    protected static function hasWordStartingWith(AgentConnectionContact $contact, string $normalizedQuery): bool
    {
        foreach ([$contact->name, (string)$contact->organization, ...$contact->emailAddresses, ...$contact->phoneNumbers] as $value) {
            $normalizedValue = mb_strtolower($value);
            if (str_starts_with($normalizedValue, $normalizedQuery)) {
                return true;
            }
            foreach (preg_split('/[\s@.\-]+/', $normalizedValue) ?: [] as $word) {
                if (str_starts_with($word, $normalizedQuery)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Other contacts have no get: read the list (paged) and pick the person */
    protected function findOtherContact(GooglePeopleService $peopleService, string $contactId): ?GooglePeopleService\Person
    {
        $pageToken = null;
        do {
            $listAnswer = $peopleService->otherContacts->listOtherContacts(array_filter(['readMask' => static::OTHER_CONTACT_READ_MASK, 'pageSize' => 1000, 'pageToken' => $pageToken]));
            foreach ($listAnswer->getOtherContacts() ?? [] as $person) {
                if ($person->getResourceName() === $contactId) {
                    return $person;
                }
            }
            $pageToken = $listAnswer->getNextPageToken();
        } while ($pageToken !== null && $pageToken !== '');
        return null;
    }

    /**
     * @param string[] $addContactIds
     * @param string[] $removeContactIds
     */
    protected function modifyGroupMembers(GooglePeopleService $peopleService, string $groupId, array $addContactIds, array $removeContactIds): void
    {
        if ($addContactIds === [] && $removeContactIds === []) {
            return;
        }
        $modifyRequest = new GooglePeopleService\ModifyContactGroupMembersRequest();
        $modifyRequest->setResourceNamesToAdd(array_values($addContactIds));
        $modifyRequest->setResourceNamesToRemove(array_values($removeContactIds));
        $peopleService->contactGroups_members->modify($groupId, $modifyRequest);
    }

    protected function toContact(?GooglePeopleService\Person $person, string $source): ?AgentConnectionContact
    {
        if ($person === null || $person->getMetadata()?->getDeleted()) {
            return null;
        }
        $contact = AgentConnectionContact::newInstance();
        $contact->contactId = (string)$person->getResourceName();
        $contact->etag = $person->getEtag();
        $firstSource = ($person->getMetadata()?->getSources() ?? [])[0] ?? null;
        $contact->sourceId = $firstSource?->getId();
        $firstName = ($person->getNames() ?? [])[0] ?? null;
        $contact->name = (string)($firstName?->getDisplayName() ?? '');
        $emailAddressTypes = [];
        foreach ($person->getEmailAddresses() ?? [] as $emailAddress) {
            if ($emailAddress->getValue()) {
                $contact->emailAddresses[] = (string)$emailAddress->getValue();
                $emailAddressTypes[] = static::readValueType($emailAddress->getType(), $emailAddress->getFormattedType());
            }
        }
        $contact->emailAddressTypes = array_filter($emailAddressTypes, 'strlen') !== [] ? $emailAddressTypes : [];
        $phoneNumberTypes = [];
        foreach ($person->getPhoneNumbers() ?? [] as $phoneNumber) {
            if ($phoneNumber->getValue()) {
                $contact->phoneNumbers[] = (string)$phoneNumber->getValue();
                $phoneNumberTypes[] = static::readValueType($phoneNumber->getType(), $phoneNumber->getFormattedType());
            }
        }
        $contact->phoneNumberTypes = array_filter($phoneNumberTypes, 'strlen') !== [] ? $phoneNumberTypes : [];
        $firstOrganization = ($person->getOrganizations() ?? [])[0] ?? null;
        $contact->organization = $firstOrganization?->getName();
        $contact->jobTitle = $firstOrganization?->getTitle();
        $biography = ($person->getBiographies() ?? [])[0] ?? null;
        $contact->notes = $biography !== null ? static::shorten((string)$biography->getValue(), 1000) : null;
        foreach ($person->getMemberships() ?? [] as $membership) {
            $groupResourceName = $membership->getContactGroupMembership()?->getContactGroupResourceName();
            if ($groupResourceName) {
                $contact->labels[] = (string)$groupResourceName;
            }
        }
        $addressTypes = [];
        foreach ($person->getAddresses() ?? [] as $address) {
            $formattedAddress = static::formatAddress($address);
            if ($formattedAddress !== '') {
                $contact->addresses[] = $formattedAddress;
                $addressTypes[] = static::readValueType($address->getType(), $address->getFormattedType());
            }
        }
        $contact->addressTypes = array_filter($addressTypes, 'strlen') !== [] ? $addressTypes : [];
        $contact->birthday = static::formatBirthday(($person->getBirthdays() ?? [])[0] ?? null);
        foreach ($person->getUrls() ?? [] as $url) {
            if ($url->getValue()) {
                $contact->websites[] = (string)$url->getValue();
            }
        }
        $contact->hasPhoto = static::findOwnPhotoUrl($person) !== null;
        $contact->source = $source;
        $contact->webLink = static::buildContactWebLink($contact);
        return $contact;
    }

    /**
     * The type of one value: the provider's `type` (`work`, `mobile` … or the owner's own label, which Google keeps in
     * `type` too), else its `formattedType`; '' without either.
     */
    protected static function readValueType(?string $type, ?string $formattedType): string
    {
        $type = trim((string)$type);
        return mb_substr($type !== '' ? $type : trim((string)$formattedType), 0, 60);
    }

    /** One postal address as one line: the provider's formatted value (its line breaks joined), else its parts */
    protected static function formatAddress(GooglePeopleService\Address $address): string
    {
        $formattedValue = trim((string)$address->getFormattedValue());
        if ($formattedValue !== '') {
            return implode(', ', array_filter(array_map('trim', preg_split('/\R/u', $formattedValue) ?: []), static fn(string $line): bool => $line !== ''));
        }
        $cityLine = trim(trim((string)$address->getPostalCode()) . ' ' . trim((string)$address->getCity()));
        return implode(', ', array_filter(
            [trim((string)$address->getStreetAddress()), trim((string)$address->getExtendedAddress()), $cityLine, trim((string)$address->getRegion()), trim((string)$address->getCountry())],
            static fn(string $part): bool => $part !== ''
        ));
    }

    /** The birthday as `Y-m-d`, or `--m-d` without a year; null without a complete month and day (a text-only birthday) */
    protected static function formatBirthday(?GooglePeopleService\Birthday $birthday): ?string
    {
        $date = $birthday?->getDate();
        $month = (int)($date?->getMonth() ?? 0);
        $day = (int)($date?->getDay() ?? 0);
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }
        $year = (int)($date?->getYear() ?? 0);
        return $year > 0 ? sprintf('%04d-%02d-%02d', $year, $month, $day) : sprintf('--%02d-%02d', $month, $day);
    }

    /** The person's page in Google Contacts, for a person of My Contacts only (other contacts and the directory have none) */
    protected static function buildContactWebLink(AgentConnectionContact $contact): ?string
    {
        if ($contact->source !== AgentConnectionContact::SOURCE_CONTACTS || !preg_match('#^people/(c[0-9]+)$#', $contact->contactId, $idMatch)) {
            return null;
        }
        return 'https://contacts.google.com/person/' . $idMatch[1];
    }

    protected function toPerson(AgentConnectionContact $contact): GooglePeopleService\Person
    {
        $person = new GooglePeopleService\Person();
        $name = new GooglePeopleService\Name();
        $name->setUnstructuredName($contact->name);
        $person->setNames([$name]);
        $emailAddresses = [];
        foreach (array_values($contact->emailAddresses) as $index => $address) {
            $emailAddress = new GooglePeopleService\EmailAddress();
            $emailAddress->setValue($address);
            // the type travels with the value, so a write never drops the owner's "work" or "home"
            $emailAddressType = $contact->findValueType('emailAddresses', $index);
            if ($emailAddressType !== '') {
                $emailAddress->setType($emailAddressType);
            }
            $emailAddresses[] = $emailAddress;
        }
        $person->setEmailAddresses($emailAddresses);
        $phoneNumbers = [];
        foreach (array_values($contact->phoneNumbers) as $index => $number) {
            $phoneNumber = new GooglePeopleService\PhoneNumber();
            $phoneNumber->setValue($number);
            $phoneNumberType = $contact->findValueType('phoneNumbers', $index);
            if ($phoneNumberType !== '') {
                $phoneNumber->setType($phoneNumberType);
            }
            $phoneNumbers[] = $phoneNumber;
        }
        $person->setPhoneNumbers($phoneNumbers);
        if ($contact->organization !== null || $contact->jobTitle !== null) {
            $organization = new GooglePeopleService\Organization();
            $organization->setName($contact->organization);
            $organization->setTitle($contact->jobTitle);
            $person->setOrganizations([$organization]);
        }
        if ($contact->notes !== null) {
            $biography = new GooglePeopleService\Biography();
            $biography->setValue($contact->notes);
            $person->setBiographies([$biography]);
        }
        return $person;
    }

    protected static function findOwnPhotoUrl(GooglePeopleService\Person $person): ?string
    {
        foreach ($person->getPhotos() ?? [] as $photo) {
            if (!$photo->getDefault() && $photo->getUrl()) {
                return (string)$photo->getUrl();
            }
        }
        return null;
    }

    protected static function sourceOfResourceName(string $contactId): string
    {
        return str_starts_with($contactId, 'otherContacts/') ? AgentConnectionContact::SOURCE_OTHER_CONTACTS : AgentConnectionContact::SOURCE_CONTACTS;
    }

    protected static function matchesDomainOrOrganization(AgentConnectionContact $contact, string $normalizedTerm): bool
    {
        if ($normalizedTerm === '') {
            return false;
        }
        foreach ($contact->emailAddresses as $emailAddress) {
            $normalizedAddress = mb_strtolower($emailAddress);
            if (str_ends_with($normalizedAddress, '@' . $normalizedTerm) || str_ends_with($normalizedAddress, '.' . $normalizedTerm)) {
                return true;
            }
        }
        return $contact->organization !== null && str_contains(mb_strtolower($contact->organization), $normalizedTerm);
    }
}
