<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactsListConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The block `findContacts` and `listContactGroupMembers` write: one row per person with its first e-mail and number,
 * at most 25 rows (more is only noted), the connection per row when the list spans several connections, and matching
 * fields that keep a search and a label list apart.
 */
class ContactsListConversationWidgetTest extends UnitTestCase
{
    public function testARowCarriesTheFirstValuesAndTheSource(): void
    {
        $contactsListWidget = ContactsListConversationWidget::forSearch('mill');
        $contact = $this->buildContact('people/c1', 'Marco Schulz');
        $contact->emailAddresses = ['', 'marco@mill.example', 'orders@mill.example'];
        $contact->phoneNumbers = ['+49 171 555 01 23'];
        $contact->organization = 'Mill Nordhessen';
        self::assertTrue($contactsListWidget->addContact($contact));
        $otherContact = $this->buildContact('otherContacts/o9', 'Mill orders');
        $otherContact->source = AgentConnectionContact::SOURCE_OTHER_CONTACTS;
        $contactsListWidget->addContact($otherContact, 'Office');
        $fields = self::fieldsOf($contactsListWidget);
        self::assertSame(['query', 'contacts', 'hasMore'], array_keys($fields), 'no connection head, no label, no "as of" before it is stamped');
        self::assertSame([
            'contactId' => 'people/c1',
            'name' => 'Marco Schulz',
            'primaryEmail' => 'marco@mill.example',
            'primaryPhone' => '+49 171 555 01 23',
            'organization' => 'Mill Nordhessen',
            'source' => 'CONTACTS',
            'details' => ['emailAddresses' => ['marco@mill.example', 'orders@mill.example'], 'phoneNumbers' => ['+49 171 555 01 23']],
        ], $fields['contacts'][0], 'a second e-mail is more than the row shows: the details carry it');
        self::assertSame(['contactId' => 'otherContacts/o9', 'name' => 'Mill orders', 'source' => 'OTHER_CONTACTS', 'connection' => 'Office'], $fields['contacts'][1]);
        self::assertFalse($fields['hasMore']);
    }

    public function testARowCarriesTheTypesAndTheDetailsOfTheReadForTheExpand(): void
    {
        $contactsListWidget = ContactsListConversationWidget::forSearch('mill');
        $contact = $this->buildContact('people/c1', 'Marco Schulz');
        $contact->emailAddresses = ['marco@mill.example'];
        $contact->emailAddressTypes = ['work'];
        $contact->phoneNumbers = ['+49 171 555 01 23', '+49 561 700 21 30'];
        $contact->phoneNumberTypes = ['mobile', ''];
        $contact->jobTitle = 'Head of sales';
        $contact->addresses = ['Mühlenweg 3, 34117 Kassel'];
        $contact->notes = str_repeat('n', 400);
        $contact->labels = ['contactGroups/suppliers'];
        $contactsListWidget->addContact($contact);
        $plainContact = $this->buildContact('people/c2', 'Sabine Krüger');
        $plainContact->emailAddresses = ['s.krueger@mill.example'];
        $contactsListWidget->addContact($plainContact);
        $rows = self::fieldsOf($contactsListWidget)['contacts'];
        self::assertSame('work', $rows[0]['primaryEmailType']);
        self::assertSame('mobile', $rows[0]['primaryPhoneType']);
        self::assertSame(['emailAddresses', 'emailAddressTypes', 'phoneNumbers', 'phoneNumberTypes', 'jobTitle', 'addresses', 'notes'], array_keys($rows[0]['details']), 'the card body the read returned, without labels (their names need a read)');
        self::assertSame(['mobile', ''], $rows[0]['details']['phoneNumberTypes']);
        self::assertSame(ContactsListConversationWidget::MAX_ROW_NOTES_CHARACTERS, mb_strlen($rows[0]['details']['notes']));
        self::assertArrayNotHasKey('details', $rows[1], 'nothing beyond the row: no details, no expand');
        self::assertArrayNotHasKey('primaryEmailType', $rows[1]);
    }

    public function testRowsSharingAnEmailNameEachOtherWithinTheList(): void
    {
        $contactsListWidget = ContactsListConversationWidget::forSearch('anna');
        $anna = $this->buildContact('people/c1', 'Anna Kaltofen');
        $anna->emailAddresses = ['anna@example.org', 'kaltofen@example.org'];
        $contactsListWidget->addContact($anna, 'Anna (Google)');
        $annaShort = $this->buildContact('people/c2', 'Anna K.');
        $annaShort->emailAddresses = ['Anna@Example.org'];
        $contactsListWidget->addContact($annaShort, 'Anna (Google)');
        $annaOffice = $this->buildContact('people/c9', 'Anna Kaltofen');
        $annaOffice->emailAddresses = ['kaltofen@example.org'];
        $contactsListWidget->addContact($annaOffice, 'Office');
        $otto = $this->buildContact('people/c3', 'Otto');
        $otto->emailAddresses = ['otto@example.net'];
        $contactsListWidget->addContact($otto, 'Anna (Google)');
        $rows = self::fieldsOf($contactsListWidget)['contacts'];
        self::assertSame(['Anna K.', 'Anna Kaltofen (Office)'], $rows[0]['sameEmailAs'], 'compared without case; another connection is named');
        self::assertSame(['Anna Kaltofen'], $rows[1]['sameEmailAs']);
        self::assertSame(['Anna Kaltofen (Anna (Google))'], $rows[2]['sameEmailAs']);
        self::assertArrayNotHasKey('sameEmailAs', $rows[3]);
        self::assertArrayNotHasKey('sameEmailAs', $contactsListWidget->contacts[0], 'computed when written, never stored on the row');
    }

    public function testPastTheCapTheListOnlyNotesMore(): void
    {
        $contactsListWidget = ContactsListConversationWidget::forSearch('a');
        foreach (range(1, ContactsListConversationWidget::MAX_CONTACTS + 3) as $contactNumber) {
            $contactsListWidget->addContact($this->buildContact('people/c' . $contactNumber, 'Person ' . $contactNumber));
        }
        self::assertCount(ContactsListConversationWidget::MAX_CONTACTS, $contactsListWidget->contacts);
        self::assertTrue($contactsListWidget->hasMore);
        self::assertSame('people/c25', $contactsListWidget->getContactIds()[24]);
    }

    public function testASearchAndALabelListNeverMatchEachOther(): void
    {
        $searchWidget = ContactsListConversationWidget::forSearch('');
        $labelWidget = ContactsListConversationWidget::forGroup('contactGroups/suppliers', ' Suppliers ');
        self::assertSame(['connectionId' => '', 'query' => '', 'groupId' => ''], $searchWidget->buildMatchingFields());
        self::assertSame(['connectionId' => '', 'query' => '', 'groupId' => 'contactGroups/suppliers'], $labelWidget->buildMatchingFields());
        self::assertSame('Suppliers', $labelWidget->groupName);
        self::assertNull(ContactsListConversationWidget::forGroup('contactGroups/x', '  ')->groupName);
        $labelFields = self::fieldsOf($labelWidget);
        self::assertSame(['groupId', 'groupName', 'contacts', 'hasMore'], array_keys($labelFields));
    }

    protected function buildContact(string $contactId, string $name): AgentConnectionContact
    {
        $contact = AgentConnectionContact::newInstance();
        $contact->contactId = $contactId;
        $contact->name = $name;
        return $contact;
    }

    /** @return array<string, mixed> */
    protected static function fieldsOf(ContactsListConversationWidget $contactsListWidget): array
    {
        $fields = WidgetBlocks::fromMarkdown($contactsListWidget->buildWidgetBlock())->findFirstBlockOfTypes(ContactsListConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        unset($fields['type']);
        return $fields;
    }
}
