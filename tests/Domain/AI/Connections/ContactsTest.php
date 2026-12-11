<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactsScope;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionContactMergesService;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactCardConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactChangeProposalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactsListConversationWidget;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactCreateRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactDeleteRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactGetRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactGroupMembersChangeRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactGroupMembersRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactMergeRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactsSearchRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactUpdateRequestDto;
use DDD\Tests\Agents\Support\Connections\PersonMappingGoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\RecordingContactsMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use Google\Service\PeopleService as GooglePeopleService;

/**
 * Contacts: the scope (sources, label allowlist, fail closed), the merge plan, the fake adapter's etag and label rules;
 * the fields the adapters map (addresses, birthday, websites, the provider's page); the widgets of the tools — a read
 * shows the owner one snapshot per call (never in a run without the owner), a write hands its typed proposal to the
 * gate, which binds it to the stored step.
 */
class ContactsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed($this->buildWorld('e1', 'e2'));
    }

    /** @return array<string, mixed> */
    protected function buildWorld(string $survivorEtag, string $donorEtag): array
    {
        return [
            'contactGroups' => [['groupId' => 'contactGroups/partners', 'name' => 'Partners'], ['groupId' => 'contactGroups/private', 'name' => 'Private']],
            'contacts' => [
                ['contactId' => 'people/c1', 'name' => 'Anna Kaltofen', 'emailAddresses' => ['anna@example.org'], 'organization' => 'Example GmbH', 'labels' => ['contactGroups/partners'], 'etag' => $survivorEtag, 'source' => 'CONTACTS', 'addresses' => ['Hauptstraße 1, 10115 Berlin'], 'birthday' => '1980-04-17', 'websites' => ['https://example.org'], 'webLink' => 'https://contacts.example/person/c1'],
                ['contactId' => 'people/c2', 'name' => 'Anna K.', 'emailAddresses' => ['anna@example.org'], 'emailAddressTypes' => ['home'], 'phoneNumbers' => ['+49 30 1234'], 'phoneNumberTypes' => ['mobile'], 'labels' => ['contactGroups/private'], 'etag' => $donorEtag, 'source' => 'CONTACTS', 'hasPhoto' => true],
                ['contactId' => 'otherContacts/o1', 'name' => 'Otto Other', 'emailAddresses' => ['otto@example.net'], 'source' => 'OTHER_CONTACTS'],
                ['contactId' => 'people/d1', 'name' => 'Dora Directory', 'emailAddresses' => ['dora@example.org'], 'source' => 'DIRECTORY'],
            ],
        ];
    }

    public function testDefaultSourcesLeaveOtherContactsOut(): void
    {
        $contacts = (new FakeAgentConnectionAdapter())->searchContacts('', 10, AgentConnectionContactsScope::newInstance());
        $contactIds = [];
        foreach ($contacts->getElements() as $contact) {
            $contactIds[] = $contact->contactId;
        }
        self::assertSame(['people/c1', 'people/c2', 'people/d1'], $contactIds);
    }

    public function testALabelAllowlistHidesPeopleOutsideIt(): void
    {
        $contactsScope = AgentConnectionContactsScope::fromBoundaryValues(null, ['contactGroups/partners']);
        $contacts = (new FakeAgentConnectionAdapter())->searchContacts('anna', 10, $contactsScope);
        self::assertCount(1, $contacts->getElements());
        self::assertSame('people/c1', $contacts->first()?->contactId);
        self::assertNull((new FakeAgentConnectionAdapter())->getContact('people/c2', $contactsScope));
        self::assertCount(1, (new FakeAgentConnectionAdapter())->listContactGroups($contactsScope)->getElements());
    }

    public function testAnEmptyIntersectionAllowsNothing(): void
    {
        $contactsScope = AgentConnectionContactsScope::fromBoundaryValues([], []);
        self::assertCount(0, (new FakeAgentConnectionAdapter())->searchContacts('', 10, $contactsScope)->getElements());
    }

    public function testTheDomainPathFiltersByEmailDomain(): void
    {
        $contacts = (new FakeAgentConnectionAdapter())->findContactsByDomainOrOrganization('@example.org', 10, AgentConnectionContactsScope::newInstance());
        self::assertCount(3, $contacts->getElements());
    }

    public function testAStaleEtagIsRefused(): void
    {
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $contact = $fakeAdapter->getContact('people/c1', AgentConnectionContactsScope::newInstance());
        self::assertNotNull($contact);
        $contact->etag = 'old';
        $this->expectException(AgentConnectionRefusedException::class);
        $fakeAdapter->updateContact($contact, ['phoneNumbers']);
    }

    public function testTheMergePlanKeepsBothAddressesAndNamesTheLoss(): void
    {
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $survivor = $fakeAdapter->getContact('people/c1', AgentConnectionContactsScope::newInstance());
        $donor = $fakeAdapter->getContact('people/c2', AgentConnectionContactsScope::newInstance());
        $mergePlan = $this->getContactMergesService()->buildMergePlan($survivor, $donor);
        self::assertSame(['contactGroups/private'], $mergePlan->labelsToAdd);
        self::assertStringContainsString('Anna K.', implode(' ', $mergePlan->lostLines));
        self::assertStringContainsString('donor is deleted', $mergePlan->describeForApproval());
    }

    public function testAValueTheMergeAddsKeepsTheDonorsType(): void
    {
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $survivor = $fakeAdapter->getContact('people/c1', AgentConnectionContactsScope::newInstance());
        $donor = $fakeAdapter->getContact('people/c2', AgentConnectionContactsScope::newInstance());
        $mergePlan = $this->getContactMergesService()->buildMergePlan($survivor, $donor);
        self::assertSame(['+49 30 1234'], $mergePlan->survivor->phoneNumbers);
        self::assertSame(['mobile'], $mergePlan->survivor->phoneNumberTypes, 'the donor\'s number arrives with its type');
    }

    public function testAMergeWithAnOtherContactIsRefused(): void
    {
        $other = AgentConnectionContact::newInstance();
        $other->contactId = 'otherContacts/o1';
        $other->source = AgentConnectionContact::SOURCE_OTHER_CONTACTS;
        $survivor = AgentConnectionContact::newInstance();
        $survivor->contactId = 'people/c1';
        $this->expectException(AgentConnectionRefusedException::class);
        $this->getContactMergesService()->buildMergePlan($survivor, $other);
    }

    public function testAMergeRefusesADonorChangedSinceThePlan(): void
    {
        $agentConnectionOperation = $this->buildPlannedMerge();
        FakeAgentConnectionAdapter::seed($this->buildWorld('e1', 'e2-changed'));

        $this->expectException(AgentConnectionRefusedException::class);
        $this->getContactMergesService()->executeMerge($agentConnectionOperation, new FakeAgentConnectionAdapter());
    }

    public function testAMergeRefusesASurvivorChangedSinceThePlanEvenWithoutFieldChanges(): void
    {
        $agentConnectionOperation = $this->buildPlannedMerge();
        $agentConnectionOperation->stepArguments->fieldNames = [];
        FakeAgentConnectionAdapter::seed($this->buildWorld('e1-changed', 'e2'));

        $this->expectException(AgentConnectionRefusedException::class);
        $this->getContactMergesService()->executeMerge($agentConnectionOperation, new FakeAgentConnectionAdapter());
    }

    public function testAHalfDoneMergeRunsAgainToItsEnd(): void
    {
        $agentConnectionOperation = $this->buildPlannedMerge();
        $fakeAdapter = new FakeAgentConnectionAdapter();
        // a first run that updated the survivor and stopped before the donor's delete
        $fakeAdapter->updateContact($agentConnectionOperation->stepArguments->contact, ['phoneNumbers']);

        $sendResult = $this->getContactMergesService()->executeMerge($agentConnectionOperation, $fakeAdapter);
        self::assertSame('people/c1', $sendResult->externalId);
        self::assertNull($fakeAdapter->getContact('people/c2', AgentConnectionContactsScope::newInstance()), 'the donor is deleted on the second run');
        self::assertSame('people/c1', $this->getContactMergesService()->executeMerge($agentConnectionOperation, $fakeAdapter)->externalId, 'a donor already gone is a finished merge');
    }

    public function testTheFakeAdapterReadsTheNewFieldsFromItsFixture(): void
    {
        $contact = (new FakeAgentConnectionAdapter())->getContact('people/c1', AgentConnectionContactsScope::newInstance());
        self::assertSame(['Hauptstraße 1, 10115 Berlin'], $contact?->addresses);
        self::assertSame('1980-04-17', $contact->birthday);
        self::assertSame(['https://example.org'], $contact->websites);
        self::assertSame('https://contacts.example/person/c1', $contact->webLink);
        $other = (new FakeAgentConnectionAdapter())->getContact('people/c2', AgentConnectionContactsScope::newInstance());
        self::assertSame([], $other?->addresses);
        self::assertNull($other->birthday);
    }

    public function testTheFakeAdapterCountsTheMembersOfEachLabel(): void
    {
        $world = $this->buildWorld('e1', 'e2');
        $world['contactGroups'][] = ['groupId' => 'contactGroups/customers', 'name' => 'Customers'];
        $world['contactGroups'][] = ['groupId' => 'contactGroups/archive', 'name' => 'Archive', 'memberCount' => 40];
        $world['contacts'][] = ['contactId' => 'people/c3', 'name' => 'Carla Customer', 'labels' => ['contactGroups/customers', 'contactGroups/partners'], 'source' => 'CONTACTS'];
        $world['contacts'][] = ['contactId' => 'people/c4', 'name' => 'Conrad Customer', 'labels' => ['contactGroups/customers'], 'source' => 'CONTACTS'];
        FakeAgentConnectionAdapter::seed($world);

        $memberCountsByName = [];
        foreach ((new FakeAgentConnectionAdapter())->listContactGroups(AgentConnectionContactsScope::newInstance())->getElements() as $contactGroup) {
            $memberCountsByName[$contactGroup->name] = $contactGroup->memberCount;
        }

        self::assertSame(['Partners' => 2, 'Private' => 1, 'Customers' => 2, 'Archive' => 40], $memberCountsByName, 'counted from the contacts\' labels; a larger count of the fixture stays');
        self::assertCount(2, (new FakeAgentConnectionAdapter())->listContactGroupMembers('contactGroups/customers', 10, AgentConnectionContactsScope::newInstance())->getElements(), 'the count matches the members listed');
    }

    public function testTheGoogleMappingReadsAddressesBirthdayWebsitesAndTheOwnPage(): void
    {
        if (!class_exists(\Google\Client::class)) {
            self::markTestSkipped('needs google/apiclient, which the package only suggests');
        }
        self::assertStringContainsString('addresses,birthdays,urls', GoogleAgentConnectionAdapter::CONTACT_READ_MASK);
        $person = new GooglePeopleService\Person();
        $person->setResourceName('people/c4821');
        $name = new GooglePeopleService\Name();
        $name->setDisplayName('Marco Schulz');
        $person->setNames([$name]);
        $formattedAddress = new GooglePeopleService\Address();
        $formattedAddress->setFormattedValue("Mühlenweg 3\n34117 Kassel\nGermany");
        $partsAddress = new GooglePeopleService\Address();
        $partsAddress->setStreetAddress('Am Hafen 5');
        $partsAddress->setPostalCode('20457');
        $partsAddress->setCity('Hamburg');
        $person->setAddresses([$formattedAddress, $partsAddress, new GooglePeopleService\Address()]);
        $birthdayDate = new GooglePeopleService\Date();
        $birthdayDate->setMonth(4);
        $birthdayDate->setDay(7);
        $birthday = new GooglePeopleService\Birthday();
        $birthday->setDate($birthdayDate);
        $person->setBirthdays([$birthday]);
        $url = new GooglePeopleService\Url();
        $url->setValue('https://mill.example');
        $person->setUrls([$url, new GooglePeopleService\Url()]);

        $googleAdapter = new PersonMappingGoogleAgentConnectionAdapter();
        $contact = $googleAdapter->mapPerson($person, AgentConnectionContact::SOURCE_CONTACTS);
        self::assertSame(['Mühlenweg 3, 34117 Kassel, Germany', 'Am Hafen 5, 20457 Hamburg'], $contact?->addresses);
        self::assertSame('--04-07', $contact->birthday, 'a birthday without a year');
        self::assertSame(['https://mill.example'], $contact->websites);
        self::assertSame('https://contacts.google.com/person/c4821', $contact->webLink);

        $birthdayDate->setYear(1975);
        self::assertSame('1975-04-07', $googleAdapter->mapPerson($person, AgentConnectionContact::SOURCE_CONTACTS)?->birthday);
        self::assertNull($googleAdapter->mapPerson($person, AgentConnectionContact::SOURCE_DIRECTORY)?->webLink, 'the directory has no page of the person');
        $person->setResourceName('otherContacts/c99');
        self::assertNull($googleAdapter->mapPerson($person, AgentConnectionContact::SOURCE_OTHER_CONTACTS)?->webLink, 'other contacts have no page');
    }

    public function testTheGoogleMappingReadsTheTypeOfEachValueAndWritesItBack(): void
    {
        if (!class_exists(\Google\Client::class)) {
            self::markTestSkipped('needs google/apiclient, which the package only suggests');
        }
        $person = new GooglePeopleService\Person();
        $person->setResourceName('people/c4821');
        $workAddress = new GooglePeopleService\EmailAddress();
        $workAddress->setValue('marco@mill.example');
        $workAddress->setType('work');
        $untypedAddress = new GooglePeopleService\EmailAddress();
        $untypedAddress->setValue('marco@home.example');
        $emptyAddress = new GooglePeopleService\EmailAddress();
        $emptyAddress->setType('home');
        $person->setEmailAddresses([$workAddress, $emptyAddress, $untypedAddress]);
        $ownLabelNumber = new GooglePeopleService\PhoneNumber();
        $ownLabelNumber->setValue('+49 561 700 21 30');
        $ownLabelNumber->setFormattedType('Warehouse');
        $person->setPhoneNumbers([$ownLabelNumber]);
        $homeAddress = new GooglePeopleService\Address();
        $homeAddress->setFormattedValue('Mühlenweg 3, 34117 Kassel');
        $homeAddress->setType('home');
        $person->setAddresses([$homeAddress]);

        $googleAdapter = new PersonMappingGoogleAgentConnectionAdapter();
        $contact = $googleAdapter->mapPerson($person, AgentConnectionContact::SOURCE_CONTACTS);
        self::assertSame(['marco@mill.example', 'marco@home.example'], $contact?->emailAddresses);
        self::assertSame(['work', ''], $contact->emailAddressTypes, 'a type stays at the index of its value; a value without one has none');
        self::assertSame(['Warehouse'], $contact->phoneNumberTypes, 'without a type the formatted type (the owner\'s own label)');
        self::assertSame(['home'], $contact->addressTypes);

        $untypedPerson = new GooglePeopleService\Person();
        $untypedPerson->setEmailAddresses([$untypedAddress]);
        self::assertSame([], $googleAdapter->mapPerson($untypedPerson, AgentConnectionContact::SOURCE_CONTACTS)?->emailAddressTypes, 'no types at all: an empty list');

        $writtenPerson = $googleAdapter->buildPerson($contact);
        self::assertSame(['work', null], array_map(static fn(GooglePeopleService\EmailAddress $emailAddress): ?string => $emailAddress->getType(), $writtenPerson->getEmailAddresses()));
        self::assertSame('Warehouse', $writtenPerson->getPhoneNumbers()[0]->getType(), 'a write keeps the owner\'s label');
    }

    public function testATypedListKeepsTheTypeOfAValueThatStays(): void
    {
        $contact = (new FakeAgentConnectionAdapter())->getContact('people/c2', AgentConnectionContactsScope::newInstance());
        self::assertSame(['mobile'], $contact?->phoneNumberTypes, 'the fake reads the types from its fixture');
        $contact->replaceTypedValues('phoneNumbers', ['+49 30 999', '+49 (30) 12-34']);
        self::assertSame(['+49 30 999', '+49 (30) 12-34'], $contact->phoneNumbers);
        self::assertSame(['', 'mobile'], $contact->phoneNumberTypes, 'the same number written another way keeps its type; a new one has none');
        self::assertSame('mobile', $contact->findTypeOfValue('phoneNumbers', '+493012 34'));

        $survivor = AgentConnectionContact::newInstance();
        $survivor->emailAddresses = ['a@example.org'];
        $survivor->replaceTypedValues('emailAddresses', ['A@example.org', 'anna@example.org'], $contact);
        self::assertSame(['', 'home'], $survivor->emailAddressTypes, 'a type from the second source (the donor)');
        $survivor->replaceTypedValues('emailAddresses', ['new@example.org']);
        self::assertSame([], $survivor->emailAddressTypes, 'no type left: an empty list');
    }

    public function testEveryReadToolShowsOneSnapshotPerCall(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $callProvenance = new AgentToolCallProvenance(conversationId: 50);
        $searchRequest = new AgentConnectionContactsSearchRequestDto();
        $searchRequest->connection = 'Anna (Google)';
        $searchRequest->query = 'anna';

        $searchResponse = $contactsPackage->findContacts($searchRequest, $callProvenance);
        $contactsPackage->findContacts($searchRequest, $callProvenance);
        self::assertStringContainsString('ContactsList widget', (string)$searchResponse->note);
        $writtenWidgets = $contactsPackage->recordingOperationsService->writtenWidgets;
        self::assertCount(1, $writtenWidgets, 'the same search twice in one owner message: one widget');
        self::assertInstanceOf(ContactsListConversationWidget::class, $writtenWidgets[0]);
        self::assertSame(['people/c1', 'people/c2'], $writtenWidgets[0]->getContactIds());
        self::assertSame(12, $writtenWidgets[0]->connectionId);
        self::assertSame('anna', $writtenWidgets[0]->query);
        self::assertNotNull($writtenWidgets[0]->readAt);

        $searchRequest->query = 'otto';
        $contactsPackage->findContacts($searchRequest, $callProvenance);
        self::assertCount(2, $contactsPackage->recordingOperationsService->writtenWidgets, 'another search: its own widget');

        $getRequest = new AgentConnectionContactGetRequestDto();
        $getRequest->contactId = 'people/c1';
        $getResponse = $contactsPackage->getContact($getRequest, $callProvenance);
        self::assertStringContainsString('ContactCard', (string)$getResponse->note);
        $contactCardWidget = $contactsPackage->recordingOperationsService->writtenWidgets[2];
        self::assertInstanceOf(ContactCardConversationWidget::class, $contactCardWidget);
        self::assertSame('people/c1', $contactCardWidget->contact['contactId']);
        self::assertSame(['Partners'], $contactCardWidget->contact['groups'], 'the labels by name');
        self::assertSame('1980-04-17', $contactCardWidget->contact['birthday']);

        $membersRequest = new AgentConnectionContactGroupMembersRequestDto();
        $membersRequest->groupId = 'contactGroups/private';
        $contactsPackage->listContactGroupMembers($membersRequest, $callProvenance);
        $labelWidget = $contactsPackage->recordingOperationsService->writtenWidgets[3];
        self::assertInstanceOf(ContactsListConversationWidget::class, $labelWidget);
        self::assertSame('Private', $labelWidget->groupName);
        self::assertSame(['people/c2'], $labelWidget->getContactIds());
        self::assertCount(4, $contactsPackage->recordingOperationsService->writtenWidgets);
    }

    public function testARunWithoutTheOwnerShowsNoSnapshot(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $contactsPackage->recordingOperationsService->isUnattended = true;
        $callProvenance = new AgentToolCallProvenance(conversationId: 50);
        $searchRequest = new AgentConnectionContactsSearchRequestDto();
        $searchRequest->connection = 'Anna (Google)';
        $searchResponse = $contactsPackage->findContacts($searchRequest, $callProvenance);
        $getRequest = new AgentConnectionContactGetRequestDto();
        $getRequest->contactId = 'people/c1';
        $contactsPackage->getContact($getRequest, $callProvenance);
        self::assertSame([], $contactsPackage->recordingOperationsService->writtenWidgets);
        self::assertStringNotContainsString('widget', (string)$searchResponse->note, 'nothing is shown, so the note says nothing about a widget');
        self::assertSame(RecordingContactsMCPPackage::SHARED_EMAIL_NOTE, $searchResponse->note, 'two names on one e-mail: different people, a question');
        self::assertCount(3, $searchResponse->contacts?->getElements() ?? [], 'the read itself is unchanged');
    }

    public function testASearchOverEveryConnectionNamesTheConnectionPerRow(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $officeConnection = RecordingContactsMCPPackage::buildConnection(15, 'Office', 'office@example.org');
        $contactsPackage->usableConnections->add($officeConnection);
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_CONTACTS;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_READ;
        $contactsPackage->inMemoryConnectionsService->permissions->add($agentConnectionPermission);
        $searchRequest = new AgentConnectionContactsSearchRequestDto();
        $searchRequest->query = 'dora';
        $searchResponse = $contactsPackage->findContacts($searchRequest, new AgentToolCallProvenance(conversationId: 50));
        self::assertSame('Anna (Google) / DIRECTORY', $searchResponse->contacts?->first()?->source, 'the model reads connection and source in one');
        $contactsListWidget = $contactsPackage->recordingOperationsService->writtenWidgets[0] ?? null;
        self::assertInstanceOf(ContactsListConversationWidget::class, $contactsListWidget);
        self::assertNull($contactsListWidget->connectionId, 'a list over several connections has no connection head');
        self::assertSame(
            [['contactId' => 'people/d1', 'name' => 'Dora Directory', 'primaryEmail' => 'dora@example.org', 'source' => 'DIRECTORY', 'connection' => 'Anna (Google)'], ['contactId' => 'people/d1', 'name' => 'Dora Directory', 'primaryEmail' => 'dora@example.org', 'source' => 'DIRECTORY', 'connection' => 'Office']],
            $contactsListWidget->contacts
        );
    }

    public function testOnePersonInTwoConnectionsIsListedDefaultFirstAndNamedAsOnePerson(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $officeConnection = RecordingContactsMCPPackage::buildConnection(15, 'Office', 'office@example.org');
        $contactsPackage->inMemoryConnectionsService->ownerMainConnectionIds[] = 15;
        $contactsPackage->usableConnections->add($officeConnection);
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_CONTACTS;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_READ;
        $contactsPackage->inMemoryConnectionsService->permissions->add($agentConnectionPermission);
        $searchRequest = new AgentConnectionContactsSearchRequestDto();
        $searchRequest->query = 'dora';

        $searchResponse = $contactsPackage->findContacts($searchRequest, new AgentToolCallProvenance(conversationId: 50));

        $sources = [];
        foreach ($searchResponse->contacts?->getElements() ?? [] as $contact) {
            $sources[] = $contact->source;
        }
        self::assertSame(['Office / DIRECTORY', 'Anna (Google) / DIRECTORY'], $sources, 'the default connection first: its hit is the one to use');
        self::assertSame('Dora Directory (Anna (Google) / DIRECTORY)', $searchResponse->contacts?->first()?->sameEmailAs);
        self::assertSame('Dora Directory (Anna (Google) / DIRECTORY)', $searchResponse->contacts?->first()?->samePersonAs, 'the same e-mail and the same name');
        self::assertStringContainsString(RecordingContactsMCPPackage::SAME_PERSON_NOTE, (string)$searchResponse->note, 'one person: never a question which one');
        self::assertStringNotContainsString(RecordingContactsMCPPackage::SHARED_EMAIL_NOTE, (string)$searchResponse->note, 'no one to choose between');
        self::assertStringContainsString('hits linked by samePersonAs are one person', (string)$searchResponse->note);
    }

    public function testTwoNamesOnOneAddressStayTwoPeopleAndTheOwnerIsAsked(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['contacts' => [
            ['contactId' => 'people/s1', 'name' => 'Anna Schmidt', 'emailAddresses' => ['info@schmidt.example'], 'source' => 'CONTACTS'],
            ['contactId' => 'people/s2', 'name' => 'Peter Schmidt', 'emailAddresses' => ['Info@Schmidt.example', 'peter@schmidt.example'], 'source' => 'CONTACTS'],
            ['contactId' => 'people/s3', 'name' => '', 'emailAddresses' => ['info@schmidt.example'], 'source' => 'CONTACTS'],
        ]]);
        $contactsPackage = new RecordingContactsMCPPackage();
        $searchRequest = new AgentConnectionContactsSearchRequestDto();
        $searchRequest->connection = 'Anna (Google)';
        $searchRequest->query = 'info';

        $searchResponse = $contactsPackage->findContacts($searchRequest, new AgentToolCallProvenance(conversationId: 50));

        $contacts = $searchResponse->contacts?->getElements() ?? [];
        self::assertCount(3, $contacts);
        self::assertSame('Peter Schmidt (CONTACTS),  (CONTACTS)', $contacts[0]->sameEmailAs, 'the shared address stays a hint');
        foreach ($contacts as $contact) {
            self::assertNull($contact->samePersonAs, 'other names, or no name: never one person');
        }
        self::assertStringContainsString(RecordingContactsMCPPackage::SHARED_EMAIL_NOTE, (string)$searchResponse->note, 'the owner is asked which one');
        self::assertStringNotContainsString(RecordingContactsMCPPackage::SAME_PERSON_NOTE, (string)$searchResponse->note);
    }

    public function testOneNameWrittenTwoWaysIsOnePersonWithoutAQuestion(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['contacts' => [
            ['contactId' => 'people/w1', 'name' => 'Jürgen  Weiß', 'emailAddresses' => ['jw@example.org'], 'source' => 'CONTACTS'],
            ['contactId' => 'people/w2', 'name' => ' jurgen weiss', 'emailAddresses' => ['JW@example.org'], 'source' => 'DIRECTORY'],
        ]]);
        $contactsPackage = new RecordingContactsMCPPackage();
        $searchRequest = new AgentConnectionContactsSearchRequestDto();
        $searchRequest->connection = 'Anna (Google)';
        $searchRequest->query = 'jw';

        $searchResponse = $contactsPackage->findContacts($searchRequest, new AgentToolCallProvenance(conversationId: 50));

        self::assertSame(' jurgen weiss (DIRECTORY)', $searchResponse->contacts?->first()?->samePersonAs, 'case, accents and whitespace folded');
        self::assertStringContainsString(RecordingContactsMCPPackage::SAME_PERSON_NOTE, (string)$searchResponse->note, 'one person: no question');
        self::assertStringNotContainsString(RecordingContactsMCPPackage::SHARED_EMAIL_NOTE, (string)$searchResponse->note);
    }

    public function testDifferentPeopleGetNoSamePersonNote(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $searchRequest = new AgentConnectionContactsSearchRequestDto();
        $searchRequest->query = 'otto';

        $searchResponse = $contactsPackage->findContacts($searchRequest, new AgentToolCallProvenance(conversationId: 50));

        self::assertStringNotContainsString(RecordingContactsMCPPackage::SAME_PERSON_NOTE, (string)$searchResponse->note);
    }

    public function testEachWriteToolHandsItsProposalAndTheGateBindsIt(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $callProvenance = new AgentToolCallProvenance(conversationId: 50);
        $recordingOperationsService = $contactsPackage->recordingOperationsService;

        $createRequest = new AgentConnectionContactCreateRequestDto();
        $createRequest->name = 'Petra Vogel';
        $createRequest->emailAddresses = ['p.vogel@example.org'];
        $createRequest->labels = ['contactGroups/partners'];
        $createRequest->reason = "  Met her at the\n fair;  she asked for an offer.  ";
        $contactsPackage->createContact($createRequest, $callProvenance);
        $createProposal = $recordingOperationsService->lastOutwardOperation()?->stepProposalWidget;
        self::assertInstanceOf(ContactChangeProposalConversationWidget::class, $createProposal);
        self::assertSame('CREATE', $createProposal->changeKind);
        self::assertSame(['Partners'], $createProposal->contact['groups']);
        self::assertSame('Met her at the fair; she asked for an offer.', $createProposal->reason, 'one plain line');
        self::assertSame('Anna (Google)', $createProposal->connection, 'the account the step runs through');
        self::assertSame('GOOGLE', $createProposal->provider);

        $typedUpdateRequest = new AgentConnectionContactUpdateRequestDto();
        $typedUpdateRequest->contactId = 'people/c2';
        $typedUpdateRequest->etag = 'e2';
        $typedUpdateRequest->phoneNumbers = ['+49 30 1234', '+49 30 777'];
        $contactsPackage->updateContact($typedUpdateRequest, $callProvenance);
        $typedUpdateOperation = $recordingOperationsService->lastOutwardOperation();
        self::assertSame(['mobile', ''], $typedUpdateOperation?->stepArguments->contact?->phoneNumberTypes, 'the number that stays keeps its type in the write');
        self::assertSame(
            ['field' => 'phoneNumbers', 'before' => '+49 30 1234', 'after' => '+49 30 1234, +49 30 777', 'beforeValues' => ['+49 30 1234'], 'beforeTypes' => ['mobile'], 'afterValues' => ['+49 30 1234', '+49 30 777'], 'afterTypes' => ['mobile', '']],
            $typedUpdateOperation->stepProposalWidget?->changes[0]
        );
        self::assertNull($typedUpdateOperation->stepProposalWidget->reason, 'no reason given: none shown');

        $updateRequest = new AgentConnectionContactUpdateRequestDto();
        $updateRequest->contactId = 'people/c1';
        $updateRequest->etag = 'e1';
        $updateRequest->phoneNumbers = ['+49 30 999'];
        $updateRequest->jobTitle = 'Owner';
        $contactsPackage->updateContact($updateRequest, $callProvenance);
        $updateProposal = $recordingOperationsService->lastOutwardOperation()?->stepProposalWidget;
        self::assertSame('UPDATE', $updateProposal?->changeKind);
        self::assertSame([
            ['field' => 'phoneNumbers', 'before' => '', 'after' => '+49 30 999'],
            ['field' => 'jobTitle', 'before' => '', 'after' => 'Owner'],
        ], $updateProposal->changes);

        $deleteRequest = new AgentConnectionContactDeleteRequestDto();
        $deleteRequest->contactId = 'people/c2';
        $contactsPackage->deleteContact($deleteRequest, $callProvenance);
        $deleteProposal = $recordingOperationsService->lastOutwardOperation()?->stepProposalWidget;
        self::assertSame('DELETE', $deleteProposal?->changeKind);
        self::assertSame('Anna K.', $deleteProposal->contactName);

        $mergeRequest = new AgentConnectionContactMergeRequestDto();
        $mergeRequest->survivorContactId = 'people/c1';
        $mergeRequest->donorContactId = 'people/c2';
        $contactsPackage->mergeContacts($mergeRequest, $callProvenance);
        $mergeProposal = $recordingOperationsService->lastOutwardOperation()?->stepProposalWidget;
        self::assertSame('MERGE', $mergeProposal?->changeKind);
        self::assertSame('Anna K.', $mergeProposal->donor['name']);
        self::assertSame(['mobile'], $mergeProposal->donor['phoneNumberTypes'], 'a side shows the type of its values');
        self::assertSame([['field' => 'phoneNumbers', 'value' => '+49 30 1234'], ['field' => 'groups', 'value' => 'Private']], $mergeProposal->survivor['gains']);
        self::assertSame([['field' => 'name', 'value' => 'Anna K.']], $mergeProposal->losses);

        $linkRequest = new AgentConnectionContactGroupMembersChangeRequestDto();
        $linkRequest->groupId = 'contactGroups/partners';
        $linkRequest->addContactIds = ['people/c2', 'people/gone'];
        $contactsPackage->changeContactGroupMembers($linkRequest, $callProvenance);
        $linkProposal = $recordingOperationsService->lastOutwardOperation()?->stepProposalWidget;
        self::assertSame('LINK', $linkProposal?->changeKind);
        self::assertSame(['groupId' => 'contactGroups/partners', 'name' => 'Partners', 'isNew' => false], $linkProposal->group);
        self::assertSame([['contactId' => 'people/c2', 'name' => 'Anna K.'], ['contactId' => 'people/gone', 'name' => 'people/gone']], $linkProposal->addContacts);

        $unlinkRequest = new AgentConnectionContactGroupMembersChangeRequestDto();
        $unlinkRequest->groupId = 'contactGroups/partners';
        $unlinkRequest->removeContactIds = ['people/c1'];
        $contactsPackage->changeContactGroupMembers($unlinkRequest, $callProvenance);
        self::assertSame('UNLINK', $recordingOperationsService->lastOutwardOperation()?->stepProposalWidget?->changeKind);

        self::assertSame([], $recordingOperationsService->writtenWidgets, 'a tool never writes its proposal itself');
        self::assertNull($updateProposal->stepConfirmationId, 'the tool hands it unbound');

        // the gate's consent step stores the step and writes the proposal bound to it
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = 77;
        $agentStepConfirmation->contentHash = 'hash-77';
        $boundWidget = (new AgentStepConfirmationsService())->buildStepWidget($agentStepConfirmation, (new OwnerConsentRequest())->withStepProposalWidget($updateProposal));
        self::assertInstanceOf(ContactChangeProposalConversationWidget::class, $boundWidget);
        self::assertSame(77, $boundWidget->stepConfirmationId);
        self::assertSame('hash-77', $boundWidget->contentHash);
        self::assertSame($updateProposal->changes, $boundWidget->changes);
    }

    public function testAnUpdateWithoutAnEtagIsBoundToTheReadOfThisCall(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $callProvenance = new AgentToolCallProvenance(conversationId: 50);
        $updateRequest = new AgentConnectionContactUpdateRequestDto();
        $updateRequest->contactId = 'people/c1';
        $updateRequest->jobTitle = 'Owner';

        $contactsPackage->updateContact($updateRequest, $callProvenance);

        $updateOperation = $contactsPackage->recordingOperationsService->lastOutwardOperation();
        self::assertSame('e1', $updateOperation?->stepArguments->contact?->etag, 'the step (its hash and the If-Match) carries the etag of the read the owner sees as before');
        self::assertSame('UPDATE', $updateOperation->stepProposalWidget?->changeKind, 'a step with its proposal is stored');

        // a change in the address book after that read still refuses the step when it runs
        FakeAgentConnectionAdapter::seed($this->buildWorld('e9', 'e2'));
        try {
            (new FakeAgentConnectionAdapter())->updateContact($updateOperation->stepArguments->contact, ['organizations']);
            self::fail('a contact changed after the read must refuse the approved step');
        } catch (AgentConnectionRefusedException $changedMeanwhile) {
            self::assertStringContainsString('changed since it was read', $changedMeanwhile->getMessage());
        }
    }

    public function testAnUpdateWithAStaleEtagIsRefusedBeforeAStepIsStored(): void
    {
        $contactsPackage = new RecordingContactsMCPPackage();
        $updateRequest = new AgentConnectionContactUpdateRequestDto();
        $updateRequest->contactId = 'people/c1';
        $updateRequest->etag = 'e0';
        $updateRequest->jobTitle = 'Owner';

        try {
            $contactsPackage->updateContact($updateRequest, new AgentToolCallProvenance(conversationId: 50));
            self::fail('a stale etag must be refused');
        } catch (AgentConnectionRefusedException $staleEtag) {
            self::assertSame(RecordingContactsMCPPackage::CONTACT_CHANGED_SINCE_READ, $staleEtag->getMessage());
        }
        self::assertNull($contactsPackage->recordingOperationsService->lastOutwardOperation(), 'no step');
    }

    public function testAnUpdateOfAContactWhoseReadCarriesNoEtagNamesGetContact(): void
    {
        $world = $this->buildWorld('', 'e2');
        $world['contacts'][0]['etag'] = null;
        FakeAgentConnectionAdapter::seed($world);
        $contactsPackage = new RecordingContactsMCPPackage();
        $updateRequest = new AgentConnectionContactUpdateRequestDto();
        $updateRequest->contactId = 'people/c1';
        $updateRequest->jobTitle = 'Owner';

        try {
            $contactsPackage->updateContact($updateRequest, new AgentToolCallProvenance(conversationId: 50));
            self::fail('no etag anywhere must be refused');
        } catch (AgentConnectionRefusedException $etagMissing) {
            self::assertSame(RecordingContactsMCPPackage::CONTACT_ETAG_MISSING, $etagMissing->getMessage());
            self::assertStringContainsString('call getContact first', $etagMissing->getMessage());
        }
    }

    public function testTheMergeLossesFollowTheRulesOfThePlan(): void
    {
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $survivor = $fakeAdapter->getContact('people/c1', AgentConnectionContactsScope::newInstance());
        $donor = $fakeAdapter->getContact('people/c2', AgentConnectionContactsScope::newInstance());
        $donor->organization = 'Other GmbH';
        $donor->hasPhoto = true;
        $survivor->hasPhoto = true;
        $mergesService = $this->getContactMergesService();
        $mergePlan = $mergesService->buildMergePlan($survivor, $donor);
        $losses = $mergesService->findMergeLosses($survivor, $donor);
        self::assertSame(['name', 'organization', 'photo'], array_column($losses, 'field'));
        self::assertCount(count($mergePlan->lostLines), $losses, 'one loss per lost line of the plan');
        self::assertSame('Other GmbH', $losses[1]['value']);
        self::assertSame([['field' => 'phoneNumbers', 'value' => '+49 30 1234'], ['field' => 'groups', 'value' => 'contactGroups/private']], $mergesService->findMergeGains($survivor, $mergePlan), 'a label without a known name is named by its id');
    }

    protected function buildPlannedMerge(): AgentConnectionOperation
    {
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $survivor = $fakeAdapter->getContact('people/c1', AgentConnectionContactsScope::newInstance());
        $donor = $fakeAdapter->getContact('people/c2', AgentConnectionContactsScope::newInstance());
        $mergePlan = $this->getContactMergesService()->buildMergePlan($survivor, $donor);
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 9;
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_CONTACTS, AgentConnectionAction::OPERATION_MERGE, 'mergeContacts', 1, null);
        $agentConnectionOperation->stepArguments->contact = $mergePlan->survivor;
        $agentConnectionOperation->stepArguments->contactId = $mergePlan->donorContactId;
        $agentConnectionOperation->stepArguments->donorEtag = $mergePlan->donorEtag;
        $agentConnectionOperation->stepArguments->fieldNames = $mergePlan->fieldNames;
        $agentConnectionOperation->stepArguments->labelsToAdd = $mergePlan->labelsToAdd;
        return $agentConnectionOperation;
    }

    protected function getContactMergesService(): AgentConnectionContactMergesService
    {
        /** @var AgentConnectionContactMergesService $agentConnectionContactMergesService */
        $agentConnectionContactMergesService = DDDService::instance()->getService(AgentConnectionContactMergesService::class);
        return $agentConnectionContactMergesService;
    }
}
