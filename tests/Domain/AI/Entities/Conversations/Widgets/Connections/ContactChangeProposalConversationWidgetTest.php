<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactChangeProposalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The proposal of each contact write: the kinds it declares, the fields per kind (a new contact, before and after per
 * changed field, the person deleted, both sides of a merge with gains and losses, the people of a label change), the
 * binding fields first once bound, and the caps.
 */
class ContactChangeProposalConversationWidgetTest extends UnitTestCase
{
    public function testItDeclaresEveryKindOfContactWrite(): void
    {
        self::assertSame(['CREATE', 'UPDATE', 'DELETE', 'MERGE', 'LINK', 'UNLINK'], ContactChangeProposalConversationWidget::CHANGE_KINDS);
        self::assertTrue(ContactChangeProposalConversationWidget::forDelete($this->buildContact())->hasKnownChangeKind());
    }

    public function testAnUpdateNamesEachChangedFieldBeforeAndAfter(): void
    {
        $currentContact = $this->buildContact();
        $changedContact = clone $currentContact;
        $changedContact->phoneNumbers = ['+49 561 700 21 45'];
        $changedContact->jobTitle = 'Head of sales';
        $proposalWidget = ContactChangeProposalConversationWidget::forUpdate($currentContact, $changedContact, ['phoneNumbers', 'organizations']);
        $proposalWidget->bindToStep(5530, 'hash-5530');
        $fields = self::fieldsOf($proposalWidget);
        self::assertSame(['stepConfirmationId', 'contentHash', 'changeKind', 'contactName', 'contactId', 'changes', 'readAt'], array_keys($fields));
        self::assertSame('UPDATE', $fields['changeKind']);
        self::assertSame([
            ['field' => 'phoneNumbers', 'before' => '+49 561 700 21 30, +49 171 555 01 23', 'after' => '+49 561 700 21 45'],
            ['field' => 'jobTitle', 'before' => 'Sales', 'after' => 'Head of sales'],
        ], $fields['changes'], 'an organization change names only the part that changed');
    }

    public function testACreateAndADeleteCarryThePerson(): void
    {
        $newContact = AgentConnectionContact::newInstance();
        $newContact->name = 'Petra Vogel';
        $newContact->organization = 'Hotel Lindenhof';
        $newContact->emailAddresses = ['p.vogel@lindenhof.example'];
        $newContact->labels = ['contactGroups/key'];
        $createFields = self::fieldsOf(ContactChangeProposalConversationWidget::forCreate($newContact, ['contactGroups/key' => 'Key accounts']));
        self::assertSame('CREATE', $createFields['changeKind']);
        self::assertArrayNotHasKey('contactId', $createFields, 'a new contact has no id yet');
        self::assertArrayNotHasKey('readAt', $createFields, 'nothing was read for a new contact');
        self::assertSame(['name' => 'Petra Vogel', 'emailAddresses' => ['p.vogel@lindenhof.example'], 'organization' => 'Hotel Lindenhof', 'groups' => ['Key accounts'], 'source' => 'CONTACTS', 'hasPhoto' => false], $createFields['contact']);

        $deleteFields = self::fieldsOf(ContactChangeProposalConversationWidget::forDelete($this->buildContact()));
        self::assertSame('DELETE', $deleteFields['changeKind']);
        self::assertSame('people/c4821', $deleteFields['contactId']);
        self::assertSame(['marco@mill.example'], $deleteFields['contact']['emailAddresses']);
    }

    public function testAMergeShowsBothSidesWithGainsAndLosses(): void
    {
        $donor = AgentConnectionContact::newInstance();
        $donor->contactId = 'people/c2';
        $donor->name = 'Mill orders';
        $donor->emailAddresses = ['orders@mill.example'];
        $proposalWidget = ContactChangeProposalConversationWidget::forMerge(
            $this->buildContact(),
            $donor,
            [['field' => 'emailAddresses', 'value' => 'orders@mill.example']],
            [['field' => 'name', 'value' => 'Mill orders']]
        );
        $fields = self::fieldsOf($proposalWidget);
        self::assertSame('MERGE', $fields['changeKind']);
        self::assertSame(['contactId' => 'people/c2', 'name' => 'Mill orders', 'emailAddresses' => ['orders@mill.example']], $fields['donor']);
        self::assertSame('people/c4821', $fields['survivor']['contactId']);
        self::assertSame([['field' => 'emailAddresses', 'value' => 'orders@mill.example']], $fields['survivor']['gains']);
        self::assertSame([['field' => 'name', 'value' => 'Mill orders']], $fields['losses']);
    }

    public function testALabelChangeNamesItsPeopleUpToTheCap(): void
    {
        $proposalWidget = ContactChangeProposalConversationWidget::forGroupMembers('LINK', 'contactGroups/suppliers', 'Suppliers', false);
        foreach (range(1, ContactChangeProposalConversationWidget::MAX_MEMBERS + 2) as $contactNumber) {
            $proposalWidget->addMember(true, 'people/c' . $contactNumber, 'Person ' . $contactNumber);
        }
        $proposalWidget->addMember(false, 'people/x1', '');
        $fields = self::fieldsOf($proposalWidget->bindToApprovalRequest(9, 'hash-9'));
        self::assertSame(['contentHash', 'approvalRequestId', 'changeKind', 'group', 'addContacts', 'removeContacts', 'unnamedMemberCount'], array_keys($fields));
        self::assertSame(['groupId' => 'contactGroups/suppliers', 'name' => 'Suppliers', 'isNew' => false], $fields['group']);
        self::assertCount(ContactChangeProposalConversationWidget::MAX_MEMBERS, $fields['addContacts']);
        self::assertSame(2, $fields['unnamedMemberCount']);
        self::assertSame([['contactId' => 'people/x1', 'name' => 'people/x1']], $fields['removeContacts'], 'a person without a name is named by its id');

        $newLabelFields = self::fieldsOf(ContactChangeProposalConversationWidget::forGroupMembers('LINK', null, 'Fairs 2027', true));
        self::assertSame(['name' => 'Fairs 2027', 'isNew' => true], $newLabelFields['group']);
        self::assertSame('UNLINK', self::fieldsOf(ContactChangeProposalConversationWidget::forGroupMembers('UNLINK', 'contactGroups/x', 'X', false))['changeKind']);
    }

    public function testTheProposalNamesItsConnectionAndTheAgentsReason(): void
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 12;
        $agentConnection->displayName = 'Anna (Google)';
        $agentConnection->externalAddress = 'anna@example.org';
        $agentConnection->provider = 'GOOGLE';
        $proposalWidget = ContactChangeProposalConversationWidget::forDelete($this->buildContact())
            ->applyConnection($agentConnection)
            ->withReason("Left the company;\n\tthe owner said so.  " . str_repeat('x', 300));
        $fields = self::fieldsOf($proposalWidget->bindToStep(5530, 'hash-5530'));
        self::assertSame(['stepConfirmationId', 'contentHash', 'changeKind', 'connection', 'connectionAddress', 'provider', 'contactName', 'contactId', 'reason', 'contact', 'readAt'], array_keys($fields));
        self::assertSame('Anna (Google)', $fields['connection']);
        self::assertSame('anna@example.org', $fields['connectionAddress']);
        self::assertSame('GOOGLE', $fields['provider']);
        self::assertStringStartsWith('Left the company; the owner said so. xxx', $fields['reason']);
        self::assertSame(ContactChangeProposalConversationWidget::MAX_REASON_CHARACTERS, mb_strlen($fields['reason']));
        self::assertNull(ContactChangeProposalConversationWidget::forDelete($this->buildContact())->withReason(" \n ")->reason);
    }

    public function testAnUpdateOfATypedListShowsTheTypesOnBothSides(): void
    {
        $currentContact = $this->buildContact();
        $currentContact->phoneNumberTypes = ['work', 'mobile'];
        $changedContact = clone $currentContact;
        $changedContact->replaceTypedValues('phoneNumbers', ['+49 171 555 01 23', '+49 561 700 99']);
        $proposalWidget = ContactChangeProposalConversationWidget::forUpdate($currentContact, $changedContact, ['phoneNumbers']);
        self::assertSame([
            'field' => 'phoneNumbers',
            'before' => '+49 561 700 21 30, +49 171 555 01 23',
            'after' => '+49 171 555 01 23, +49 561 700 99',
            'beforeValues' => ['+49 561 700 21 30', '+49 171 555 01 23'],
            'beforeTypes' => ['work', 'mobile'],
            'afterValues' => ['+49 171 555 01 23', '+49 561 700 99'],
            'afterTypes' => ['mobile', ''],
        ], $proposalWidget->changes[0]);
        $untypedProposal = ContactChangeProposalConversationWidget::forUpdate($this->buildContact(), $changedContact->replaceTypedValues('phoneNumbers', ['+49 30 1']), ['phoneNumbers']);
        self::assertSame(['field', 'before', 'after'], array_keys($untypedProposal->changes[0]), 'no type on either side: the text alone');
    }

    protected function buildContact(): AgentConnectionContact
    {
        $contact = AgentConnectionContact::newInstance();
        $contact->contactId = 'people/c4821';
        $contact->etag = 'e1';
        $contact->name = 'Marco Schulz';
        $contact->emailAddresses = ['marco@mill.example'];
        $contact->phoneNumbers = ['+49 561 700 21 30', '+49 171 555 01 23'];
        $contact->organization = 'Mill Nordhessen';
        $contact->jobTitle = 'Sales';
        return $contact;
    }

    /** @return array<string, mixed> */
    protected static function fieldsOf(ContactChangeProposalConversationWidget $proposalWidget): array
    {
        $fields = WidgetBlocks::fromMarkdown($proposalWidget->buildWidgetBlock())->findFirstBlockOfTypes(ContactChangeProposalConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        unset($fields['type']);
        return $fields;
    }
}
