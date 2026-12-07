<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactCardConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The block `getContact` writes for the owner: the connection chip, the person cut to the widget's limits (lists,
 * notes), labels by name without the ones every own contact carries, nothing empty, and the "as of" time last.
 */
class ContactCardConversationWidgetTest extends UnitTestCase
{
    public function testTheCardCarriesThePersonWithTheConnectionAndTheReadTime(): void
    {
        $contactCardWidget = ContactCardConversationWidget::forContact($this->buildConnection(), $this->buildContact(), [
            'contactGroups/suppliers' => 'Suppliers',
            'contactGroups/myContacts' => 'My Contacts',
        ]);
        $fields = self::fieldsOf($contactCardWidget);
        self::assertSame(['connectionId', 'connection', 'connectionAddress', 'provider', 'contact', 'readAt'], array_keys($fields));
        self::assertSame(12, $fields['connectionId']);
        self::assertSame('Anna (Google)', $fields['connection']);
        self::assertSame('GOOGLE', $fields['provider']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $fields['readAt']);
        self::assertSame([
            'contactId' => 'people/c4821',
            'name' => 'Marco Schulz',
            'emailAddresses' => ['marco@mill.example', 'orders@mill.example'],
            'phoneNumbers' => ['+49 561 700 21 30'],
            'organization' => 'Mill Nordhessen',
            'jobTitle' => 'Head of sales',
            'addresses' => ['Mühlenweg 3, 34117 Kassel, Germany'],
            'birthday' => '--04-17',
            'websites' => ['https://mill.example'],
            'notes' => 'Delivers on Tuesdays.',
            'groups' => ['Suppliers'],
            'source' => 'CONTACTS',
            'webLink' => 'https://contacts.google.com/person/c4821',
            'hasPhoto' => true,
        ], $fields['contact']);
    }

    public function testListsAndNotesAreCutAndEmptyValuesLeftOut(): void
    {
        $contact = AgentConnectionContact::newInstance();
        $contact->contactId = 'people/d1';
        $contact->name = 'Dora Directory';
        $contact->source = AgentConnectionContact::SOURCE_DIRECTORY;
        $contact->emailAddresses = array_map(static fn(int $number): string => "dora$number@example.org", range(1, 14));
        $contact->notes = str_repeat('n', 1500);
        $contact->websites = ['', '  '];
        $contact->labels = ['contactGroups/unknown'];
        $contactFields = ContactCardConversationWidget::buildContactFields($contact);
        self::assertCount(ContactCardConversationWidget::MAX_VALUES_PER_FIELD, $contactFields['emailAddresses']);
        self::assertSame(ContactCardConversationWidget::MAX_NOTES_CHARACTERS, mb_strlen($contactFields['notes']));
        self::assertArrayNotHasKey('websites', $contactFields, 'blank values are no website');
        self::assertArrayNotHasKey('groups', $contactFields, 'a label without a known name is left out');
        self::assertArrayNotHasKey('webLink', $contactFields);
        self::assertFalse($contactFields['hasPhoto']);
    }

    public function testTheBlockRestoresTheWidget(): void
    {
        $contactCardWidget = ContactCardConversationWidget::forContact($this->buildConnection(), $this->buildContact());
        $widgetBlock = WidgetBlocks::fromMarkdown($contactCardWidget->buildWidgetBlock())->findFirstBlockOfTypes(ContactCardConversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        $restoredWidget = ContactCardConversationWidget::fromWidgetBlock($widgetBlock);
        self::assertSame($contactCardWidget->contact, $restoredWidget->contact);
        self::assertSame(12, $restoredWidget->connectionId);
        self::assertTrue(ContactCardConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
    }

    public function testEachValueCarriesItsTypeByIndex(): void
    {
        $contact = $this->buildContact();
        $contact->emailAddresses = ['', 'marco@mill.example', 'marco@home.example'];
        $contact->emailAddressTypes = ['work', 'work', 'home'];
        $contact->phoneNumberTypes = ['mobile'];
        $contact->addressTypes = [];
        $contactFields = ContactCardConversationWidget::buildContactFields($contact);
        self::assertSame(['contactId', 'name', 'emailAddresses', 'emailAddressTypes', 'phoneNumbers', 'phoneNumberTypes', 'organization', 'jobTitle', 'addresses', 'birthday', 'websites', 'notes', 'source', 'webLink', 'hasPhoto'], array_keys($contactFields));
        self::assertSame(['marco@mill.example', 'marco@home.example'], $contactFields['emailAddresses']);
        self::assertSame(['work', 'home'], $contactFields['emailAddressTypes'], 'a blank value is left out with its type');
        self::assertSame(['mobile'], $contactFields['phoneNumberTypes']);
        self::assertArrayNotHasKey('addressTypes', $contactFields, 'no type on any address: no list');
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 12;
        $agentConnection->displayName = 'Anna (Google)';
        $agentConnection->externalAddress = 'anna@example.org';
        $agentConnection->provider = 'GOOGLE';
        return $agentConnection;
    }

    protected function buildContact(): AgentConnectionContact
    {
        $contact = AgentConnectionContact::newInstance();
        $contact->contactId = 'people/c4821';
        $contact->name = 'Marco Schulz';
        $contact->emailAddresses = ['marco@mill.example', 'orders@mill.example'];
        $contact->phoneNumbers = ['+49 561 700 21 30'];
        $contact->organization = 'Mill Nordhessen';
        $contact->jobTitle = 'Head of sales';
        $contact->addresses = ['Mühlenweg 3, 34117 Kassel, Germany'];
        $contact->birthday = '--04-17';
        $contact->websites = ['https://mill.example'];
        $contact->notes = '  Delivers on Tuesdays. ';
        $contact->labels = ['contactGroups/myContacts', 'contactGroups/suppliers'];
        $contact->webLink = 'https://contacts.google.com/person/c4821';
        $contact->hasPhoto = true;
        return $contact;
    }

    /** @return array<string, mixed> */
    protected static function fieldsOf(ContactCardConversationWidget $contactCardWidget): array
    {
        $fields = WidgetBlocks::fromMarkdown($contactCardWidget->buildWidgetBlock())->findFirstBlockOfTypes(ContactCardConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        unset($fields['type']);
        return $fields;
    }
}
