<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use ArrayObject;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactGroups;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContacts;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactsScope;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;

/**
 * A provider double that stands for a REAL account (it is no FAKE adapter): every write is counted in `$writeCalls`
 * (shared by the copies {@see forConnection()} makes) and answered without a provider; reads answer empty.
 */
class RecordingRealProviderAgentConnectionAdapter extends AgentConnectionAdapter implements ContactsAgentConnectionAdapter, MailAgentConnectionAdapter
{
    public const string PROVIDER = 'GOOGLE';

    /** @var ArrayObject<int, string> the write calls, `CAPABILITY:OPERATION` in order */
    public ArrayObject $writeCalls;

    public function __construct()
    {
        $this->writeCalls = new ArrayObject();
    }

    public function getCapabilities(): array
    {
        return [AgentConnectionPermission::CAPABILITY_CONTACTS, AgentConnectionPermission::CAPABILITY_MAIL];
    }

    public function searchContacts(string $query, int $maximumResults, ?AgentConnectionContactsScope $contactsScope = null): AgentConnectionContacts
    {
        return new AgentConnectionContacts();
    }

    public function findContactsByDomainOrOrganization(string $term, int $maximumResults, AgentConnectionContactsScope $contactsScope): AgentConnectionContacts
    {
        return new AgentConnectionContacts();
    }

    public function getContact(string $contactId, AgentConnectionContactsScope $contactsScope): ?AgentConnectionContact
    {
        return null;
    }

    public function listContactGroups(AgentConnectionContactsScope $contactsScope): AgentConnectionContactGroups
    {
        return new AgentConnectionContactGroups();
    }

    public function listContactGroupMembers(string $groupId, int $maximumResults, AgentConnectionContactsScope $contactsScope): AgentConnectionContacts
    {
        return new AgentConnectionContacts();
    }

    public function createContact(AgentConnectionContact $contact): AgentConnectionSendResult
    {
        return $this->recordWrite('CONTACTS:CREATE');
    }

    public function updateContact(AgentConnectionContact $contact, array $fieldNames): AgentConnectionSendResult
    {
        return $this->recordWrite('CONTACTS:UPDATE');
    }

    public function changeContactGroupMembers(?string $groupId, ?string $newGroupName, array $addContactIds, array $removeContactIds): AgentConnectionSendResult
    {
        return $this->recordWrite('CONTACTS:LINK');
    }

    public function deleteContact(string $contactId): AgentConnectionSendResult
    {
        return $this->recordWrite('CONTACTS:DELETE');
    }

    public function moveContactPhoto(string $donorContactId, string $survivorContactId): bool
    {
        $this->recordWrite('CONTACTS:PHOTO');
        return true;
    }

    public function searchMail(string $query, int $maximumResults): AgentConnectionMailMessages
    {
        return new AgentConnectionMailMessages();
    }

    public function readMailThread(string $threadId): AgentConnectionMailMessages
    {
        return new AgentConnectionMailMessages();
    }

    public function readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent
    {
        return null;
    }

    public function createMailDraft(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        return $this->recordWrite('MAIL:DRAFT');
    }

    public function sendMail(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        return $this->recordWrite('MAIL:SEND');
    }

    protected function recordWrite(string $stepKey): AgentConnectionSendResult
    {
        $this->writeCalls->append($stepKey);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = 'real-' . count($this->writeCalls);
        return $sendResult;
    }
}
