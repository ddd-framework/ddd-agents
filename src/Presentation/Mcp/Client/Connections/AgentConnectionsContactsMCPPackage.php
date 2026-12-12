<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionToolOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPRequiresAccountRights;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactGroups;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContacts;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactsScope;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionSnapshotConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactCardConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactChangeProposalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContactsListConversationWidget;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolNotParallelSafe;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolReturnsUntrustedContent;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionContactLinksService;
use DDD\Domain\AI\Services\Connections\AgentConnectionContactMergesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactCreateRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactDeleteRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactGetRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactGroupMembersChangeRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactGroupMembersRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactGroupsRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactMergeRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactsSearchRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionContactUpdateRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionResultMcpResponseDto;
use Normalizer;
use Throwable;

/**
 * Contacts through connections (skill `Agent.Connections.Contacts`, package id `agent.connections.contacts`): My
 * Contacts, Other contacts and the directory of every usable connection, within the reach's sources and label
 * allowlist (boundaries CONTACT_SOURCE, CONTACT_LABEL of the connection and the release, fail closed). Reads live,
 * every write through the gate with its own yes: create, update (etag-bound), labels, merge (one plan), delete. Equal
 * e-mail is a hint, never an identity: nothing is merged unless the owner asks for exactly that merge.
 */
#[MCPRequiresAccountRights(AgentConnectionsAccountRights::USE_AGENT_CONNECTIONS)]
class AgentConnectionsContactsMCPPackage extends AgentConnectionsBaseMCPPackage
{
    public const string CAPABILITY = AgentConnectionPermission::CAPABILITY_CONTACTS;

    public static ?string $name = 'agent.connections.contacts';

    public static ?string $description = 'Contacts of connected accounts (own contacts, other contacts, the directory): find people, read one, labels; create, change, label, merge or delete with approval.';

    /** @var string Appended to a read whose people the owner sees as a list ({@see ContactsListConversationWidget}) */
    public const string CONTACTS_LIST_SHOWN = 'The owner sees these people as a list (ContactsList widget): write one short line about them, do not list them again; with several different people ask which one is meant (hits linked by samePersonAs are one person; hits that only share an e-mail are different people).';

    /**
     * @var string Appended to a search whose hits share an e-mail AND the name ({@see markSameEmail()}): those hits are
     *     the same person in several address books (or twice in one), never a choice to put to the owner
     */
    public const string SAME_PERSON_NOTE = 'Hits linked by samePersonAs (the same e-mail address and the same name) are ONE person found in several address books: never ask which of them is meant. Use the first of them (listed first: the main or default connection) for getContact and as the recipient, and name another one only where its fields differ (another phone, organization or address).';

    /**
     * @var string Appended to a search with hits that share an e-mail under different names, or without a name on one
     *     side ({@see markSameEmail()}): different people behind one address (`info@…`), a choice for the owner
     */
    public const string SHARED_EMAIL_NOTE = 'Hits that share an e-mail but not the name (sameEmailAs without samePersonAs, e.g. two people on one info@ address) are DIFFERENT people: ask the owner which one is meant; never guess a recipient.';

    /** @var string An update whose contact carries no etag (neither passed nor in the current read) */
    public const string CONTACT_ETAG_MISSING = 'The contact\'s etag could not be read: call getContact first and pass its etag to updateContact. No step was stored.';

    /** @var string An update whose passed etag is not the contact's current one */
    public const string CONTACT_CHANGED_SINCE_READ = 'The contact changed since it was read: read it again (getContact), show the new difference and ask again. No blind retry. No step was stored.';

    /** @var string Appended to a read whose person the owner sees ({@see ContactCardConversationWidget}) */
    public const string CONTACT_CARD_SHOWN = 'The owner sees this person as a widget (ContactCard): write one short line, do not repeat its fields.';

    /**
     * Finds people. Without `connection` every usable contacts connection is searched (the main or default connection
     * first); each hit's `source` names its connection and source. Hits sharing an e-mail carry `sameEmailAs`; those that
     * also share the name carry `samePersonAs`: one person in several address books, so use the first of them and never
     * ask which one. Hits that share only the e-mail are different people: ask. Name search is by
     * prefix (name, e-mail, phone, organization); for "everyone @example.org" or "everyone at Example" set
     * `domainOrOrganization`. Several different people: ask the owner which one; never guess a recipient.
     *
     * @example {"query": "Anna Schmidt"}
     * @example {"query": "example.org", "domainOrOrganization": true}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_SEARCH)]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolReturnsUntrustedContent('contact fields and notes are written by others')]
    #[MCPToolSummary('Find people in the contacts of one or all usable connections (prefix search, or e-mail domain / organization).')]
    #[MCPToolNotParallelSafe(MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION, 'writes the contact list widget')]
    public function findContacts(AgentConnectionContactsSearchRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $maximumResults = max(1, min(30, $requestDto->maximumResults));
        $readKind = $requestDto->domainOrOrganization ? AgentConnectionContactsReadCall::KIND_DOMAIN : AgentConnectionContactsReadCall::KIND_SEARCH;
        $contactsListWidget = ContactsListConversationWidget::forSearch($requestDto->query);
        if ($requestDto->connection !== null && trim($requestDto->connection) !== '') {
            $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
            $responseDto = $this->newResponse($agentConnection);
            $responseDto->contacts = $this->readContacts($agentConnection, $callProvenance, $readKind, $requestDto->query, $maximumResults);
            $this->markSameEmail($responseDto->contacts);
            $sameEmailNotes = $this->buildSameEmailNotes($responseDto->contacts);
            $responseDto->note = $sameEmailNotes !== [] ? implode(' ', $sameEmailNotes) : null;
            $contactsListWidget->applyConnection($agentConnection);
            $this->addContactsToList($contactsListWidget, $responseDto->contacts, null, $maximumResults);
            $this->showReadWidget($callProvenance, $responseDto, $contactsListWidget, $contactsListWidget->buildMatchingFields(), static::CONTACTS_LIST_SHOWN);
            return $responseDto;
        }
        $responseDto = new AgentConnectionResultMcpResponseDto();
        $responseDto->connection = 'all';
        $responseDto->contacts = AgentConnectionContacts::newInstance();
        $failures = [];
        $searchedConnectionCount = 0;
        foreach ($this->findConnectionsMainFirst($callProvenance)->getElements() as $agentConnection) {
            if ($this->getAgentConnectionsService()->getEffectiveLevel($agentConnection, static::CAPABILITY, $this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance)) === AgentConnectionPermission::LEVEL_OFF) {
                continue;
            }
            try {
                $foundContacts = $this->readContacts($agentConnection, $callProvenance, $readKind, $requestDto->query, $maximumResults);
            } catch (Throwable $searchFailure) {
                // one connection never blocks the others; the answer names it (an expired one says so)
                $failures[] = $agentConnection->getLabel() . ': ' . mb_substr($searchFailure->getMessage(), 0, 150);
                continue;
            }
            $searchedConnectionCount++;
            // the widget's rows name their connection beside the bare source; the model's rows carry both in `source`
            $this->addContactsToList($contactsListWidget, $foundContacts, $agentConnection->getLabel(), $maximumResults);
            foreach ($foundContacts->getElements() as $contact) {
                $contact->source = $agentConnection->getLabel() . ' / ' . $contact->source;
                $responseDto->contacts->add($contact);
            }
        }
        $this->markSameEmail($responseDto->contacts);
        $noteParts = $failures !== [] ? ['Not searched: ' . implode('; ', $failures)] : [];
        array_push($noteParts, ...$this->buildSameEmailNotes($responseDto->contacts));
        $responseDto->note = $noteParts !== [] ? implode(' ', $noteParts) : null;
        if ($searchedConnectionCount === 0) {
            return $responseDto;
        }
        $this->showReadWidget($callProvenance, $responseDto, $contactsListWidget, $contactsListWidget->buildMatchingFields(), static::CONTACTS_LIST_SHOWN);
        return $responseDto;
    }

    /**
     * Reads one person with its labels, its etag (needed by updateContact) and the application's records linked to it.
     *
     * @example {"connection": "Team contacts", "contactId": "people/c123"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_READ)]
    #[MCPToolEffect(MCPToolEffect::READ, resultIsReusedWithinTurn: false)]
    #[MCPToolReturnsUntrustedContent('contact fields and notes are written by others')]
    #[MCPToolSummary('Read one person of a contacts connection with labels, etag and linked records.')]
    #[MCPToolNotParallelSafe(MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION, 'writes the contact card widget')]
    public function getContact(AgentConnectionContactGetRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $responseDto = $this->newResponse($agentConnection);
        $contact = $this->readOne($agentConnection, $callProvenance, $requestDto->contactId, 'getContact');
        if ($contact === null) {
            $responseDto->note = 'Unavailable: the person is gone, moved, or outside what this connection may show.';
            return $responseDto;
        }
        /** @var AgentConnectionContactLinksService $agentConnectionContactLinksService */
        $agentConnectionContactLinksService = DDDService::instance()->getService(AgentConnectionContactLinksService::class);
        $contact->hostLinks = $agentConnectionContactLinksService->findHostLinksOfPerson($agentConnection, $contact, $this->findActingAccountId($callProvenance));
        $responseDto->contact = $contact;
        if (!$this->getOperationsService()->isCallUnattended($callProvenance)) {
            // the labels by name: one read of the labels, only for the owner's widget
            $groupNamesById = $contact->labels !== [] ? $this->findGroupNamesById($agentConnection, $callProvenance, 'getContact') : [];
            $contactCardWidget = ContactCardConversationWidget::forContact($agentConnection, $contact, $groupNamesById);
            $this->showReadWidget($callProvenance, $responseDto, $contactCardWidget, ['connectionId' => (int)$agentConnection->id, 'contactId' => $contact->contactId], static::CONTACT_CARD_SHOWN);
        }
        return $responseDto;
    }

    /**
     * Lists the labels (contact groups) of My Contacts this connection may show.
     *
     * @example {"connection": "Team contacts"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_LIST)]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolSummary('List the labels of a contacts connection.')]
    public function listContactGroups(AgentConnectionContactGroupsRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $responseDto = $this->newResponse($agentConnection);
        $contactGroups = $this->getOperationsService()->runRead(
            $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_LIST, 'listContactGroups', $callProvenance),
            new AgentConnectionContactsReadCall($this->getContactsAdapter($agentConnection), $this->buildContactsScope($agentConnection, $callProvenance), AgentConnectionContactsReadCall::KIND_GROUPS)
        );
        $responseDto->contactGroups = $contactGroups instanceof AgentConnectionContactGroups ? $contactGroups : AgentConnectionContactGroups::newInstance();
        return $responseDto;
    }

    /**
     * Lists the members of one allowed label.
     *
     * @example {"connection": "Team contacts", "groupId": "contactGroups/abc"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_LIST)]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolReturnsUntrustedContent('contact fields and notes are written by others')]
    #[MCPToolSummary('List the members of a label of a contacts connection.')]
    #[MCPToolNotParallelSafe(MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION, 'writes the contact list widget')]
    public function listContactGroupMembers(AgentConnectionContactGroupMembersRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $responseDto = $this->newResponse($agentConnection);
        $maximumResults = max(1, min(200, $requestDto->maximumResults));
        $responseDto->contacts = $this->readContacts($agentConnection, $callProvenance, AgentConnectionContactsReadCall::KIND_GROUP_MEMBERS, $requestDto->groupId, $maximumResults, 'listContactGroupMembers');
        if (!$this->getOperationsService()->isCallUnattended($callProvenance)) {
            $groupNamesById = $this->findGroupNamesById($agentConnection, $callProvenance, 'listContactGroupMembers');
            $contactsListWidget = ContactsListConversationWidget::forGroup($requestDto->groupId, $groupNamesById[$requestDto->groupId] ?? null);
            $contactsListWidget->applyConnection($agentConnection);
            $this->addContactsToList($contactsListWidget, $responseDto->contacts, null, $maximumResults);
            $this->showReadWidget($callProvenance, $responseDto, $contactsListWidget, $contactsListWidget->buildMatchingFields(), static::CONTACTS_LIST_SHOWN);
        }
        return $responseDto;
    }

    /**
     * CREATES a contact in My Contacts (optionally in labels), or copies a person of Other contacts there
     * (`copyFromContactId`). Show the owner the fields and get a yes first.
     *
     * @example {"name": "Anna Schmidt", "emailAddresses": ["anna@example.org"], "organization": "Example GmbH"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_CREATE)]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, isOutwardAction: true)]
    #[MCPToolSummary('Create a contact (or copy one from Other contacts) in a connected account; needs the owner\'s yes.')]
    public function createContact(AgentConnectionContactCreateRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $this->requireLabelsAllowed($agentConnection, $callProvenance, $requestDto->labels);
        $contact = AgentConnectionContact::newInstance();
        $contact->contactId = (string)($requestDto->copyFromContactId ?? '');
        $contact->name = $requestDto->name;
        $contact->emailAddresses = array_values($requestDto->emailAddresses);
        $contact->phoneNumbers = array_values($requestDto->phoneNumbers);
        $contact->organization = $requestDto->organization;
        $contact->jobTitle = $requestDto->jobTitle;
        $contact->notes = $requestDto->notes;
        $contact->labels = array_values($requestDto->labels);
        $agentConnectionOperation = $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_CREATE, 'createContact', $callProvenance);
        $agentConnectionOperation->approvalSummary = ($contact->contactId !== '' ? 'Copy contact ' : 'Create contact ') . $contact->name;
        $agentConnectionOperation->approvalContent = $contact->describeForApproval();
        $agentConnectionOperation->stepArguments->contact = $contact;
        $groupNamesById = $contact->labels !== [] ? $this->findGroupNamesById($agentConnection, $callProvenance, 'createContact') : [];
        $agentConnectionOperation->stepProposalWidget = ContactChangeProposalConversationWidget::forCreate($contact, $groupNamesById)
            ->applyConnection($agentConnection)
            ->withReason($requestDto->reason);
        $responseDto = $this->newResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = $this->buildOwnerRequestOutcomeNote($agentConnectionOperation) ?? 'Contact created.';
        $this->addAccountUsedNote($responseDto, $agentConnectionOperation);
        return $responseDto;
    }

    /**
     * CHANGES fields of a person of My Contacts, bound to the etag of your getContact read (omitted: the contact is
     * read now and the change is bound to that read): show the owner before and after and get a yes. A refusal "changed
     * since it was read" means: getContact again, show the new difference, ask again — never retry blindly. Pass only
     * the changed fields; a list field is the complete new list.
     *
     * @example {"contactId": "people/c123", "etag": "%EgUBAi43PRoEAQIFByIM", "phoneNumbers": ["+49 30 1234567"]}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_UPDATE)]
    #[MCPToolEffect(MCPToolEffect::WRITE, isOutwardAction: true)]
    #[MCPToolSummary('Change fields of a contact (etag-bound); needs the owner\'s yes to the before/after.')]
    public function updateContact(AgentConnectionContactUpdateRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $currentContact = $this->readOne($agentConnection, $callProvenance, $requestDto->contactId, 'updateContact');
        if ($currentContact === null || !$currentContact->isWritable()) {
            throw new AgentConnectionRefusedException('Only a person of My Contacts this connection may show can be changed.');
        }
        $changedContact = clone $currentContact;
        $changedContact->etag = $this->resolveEtagOfContactUpdate($requestDto->etag, $currentContact);
        $fieldNames = [];
        if ($requestDto->name !== null) {
            $changedContact->name = $requestDto->name;
            $fieldNames[] = 'names';
        }
        if ($requestDto->emailAddresses !== null) {
            // a value the person keeps keeps its type (work, home …); a new one has none
            $changedContact->replaceTypedValues('emailAddresses', array_values($requestDto->emailAddresses));
            $fieldNames[] = 'emailAddresses';
        }
        if ($requestDto->phoneNumbers !== null) {
            $changedContact->replaceTypedValues('phoneNumbers', array_values($requestDto->phoneNumbers));
            $fieldNames[] = 'phoneNumbers';
        }
        if ($requestDto->organization !== null || $requestDto->jobTitle !== null) {
            $changedContact->organization = $requestDto->organization ?? $currentContact->organization;
            $changedContact->jobTitle = $requestDto->jobTitle ?? $currentContact->jobTitle;
            $fieldNames[] = 'organizations';
        }
        if ($requestDto->notes !== null) {
            $changedContact->notes = $requestDto->notes;
            $fieldNames[] = 'biographies';
        }
        if ($fieldNames === []) {
            throw new AgentConnectionRefusedException('Name at least one changed field.');
        }
        $agentConnectionOperation = $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_UPDATE, 'updateContact', $callProvenance);
        $agentConnectionOperation->approvalSummary = 'Change contact ' . $currentContact->name;
        $agentConnectionOperation->approvalContent = "Before:\n" . $currentContact->describeForApproval() . "\n\nAfter:\n" . $changedContact->describeForApproval();
        $agentConnectionOperation->stepArguments->contact = $changedContact;
        $agentConnectionOperation->stepArguments->fieldNames = array_values($fieldNames);
        $agentConnectionOperation->stepProposalWidget = ContactChangeProposalConversationWidget::forUpdate($currentContact, $changedContact, $fieldNames)
            ->applyConnection($agentConnection)
            ->withReason($requestDto->reason);
        $responseDto = $this->newResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = 'Contact changed.';
        return $responseDto;
    }

    /**
     * ADDS and REMOVES people of one allowed label, or creates a label (`newGroupName`). One yes per batch.
     *
     * @example {"groupId": "contactGroups/abc", "addContactIds": ["people/c1", "people/c2"]}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_LINK)]
    #[MCPToolEffect(MCPToolEffect::WRITE, isOutwardAction: true)]
    #[MCPToolSummary('Add/remove people of a label or create a label; needs the owner\'s yes.')]
    public function changeContactGroupMembers(AgentConnectionContactGroupMembersChangeRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $isNewGroup = $requestDto->newGroupName !== null && trim($requestDto->newGroupName) !== '';
        if (!$isNewGroup) {
            $this->requireLabelsAllowed($agentConnection, $callProvenance, [(string)$requestDto->groupId]);
        } elseif ($this->buildContactsScope($agentConnection, $callProvenance)->hasLabelAllowlist()) {
            throw new AgentConnectionRefusedException('This connection is limited to released labels; a new label is created by its owner.');
        }
        $operation = $requestDto->addContactIds !== [] || $isNewGroup ? AgentConnectionAction::OPERATION_LINK : AgentConnectionAction::OPERATION_UNLINK;
        $agentConnectionOperation = $this->createOperation($agentConnection, $operation, 'changeContactGroupMembers', $callProvenance);
        $labelName = $isNewGroup ? 'new label "' . trim((string)$requestDto->newGroupName) . '"' : 'label ' . $requestDto->groupId;
        $agentConnectionOperation->approvalSummary = 'Change members of ' . $labelName;
        $agentConnectionOperation->approvalContent = implode("\n", array_filter([
            'Label: ' . $labelName,
            $requestDto->addContactIds !== [] ? 'Add: ' . implode(', ', $requestDto->addContactIds) : null,
            $requestDto->removeContactIds !== [] ? 'Remove: ' . implode(', ', $requestDto->removeContactIds) : null,
        ]));
        $agentConnectionOperation->stepArguments->groupId = $requestDto->groupId;
        $agentConnectionOperation->stepArguments->newGroupName = $requestDto->newGroupName;
        $agentConnectionOperation->stepArguments->addContactIds = array_values($requestDto->addContactIds);
        $agentConnectionOperation->stepArguments->removeContactIds = array_values($requestDto->removeContactIds);
        $agentConnectionOperation->stepProposalWidget = $this->buildGroupMembersProposal($agentConnection, $callProvenance, $operation, $requestDto, $isNewGroup)
            ->applyConnection($agentConnection)
            ->withReason($requestDto->reason);
        $responseDto = $this->newResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = 'Label members changed.';
        return $responseDto;
    }

    /**
     * MERGES the donor into the survivor (both in My Contacts of this connection) under ONE yes to the shown plan: the
     * survivor gets every donor field, the donor's labels, its photo when the survivor has none and the linked records,
     * then the donor is deleted. The plan names what is lost. Other contacts and the directory are refused.
     *
     * @example {"survivorContactId": "people/c1", "donorContactId": "people/c2"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_MERGE)]
    #[MCPToolEffect(MCPToolEffect::DELETE, isOutwardAction: true)]
    #[MCPToolSummary('Merge two contacts into one under one approval of the plan (the donor is deleted).')]
    public function mergeContacts(AgentConnectionContactMergeRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $survivor = $this->readOne($agentConnection, $callProvenance, $requestDto->survivorContactId, 'mergeContacts');
        $donor = $this->readOne($agentConnection, $callProvenance, $requestDto->donorContactId, 'mergeContacts');
        if ($survivor === null || $donor === null) {
            throw new AgentConnectionRefusedException('Both people must be readable in this connection.');
        }
        /** @var AgentConnectionContactMergesService $agentConnectionContactMergesService */
        $agentConnectionContactMergesService = DDDService::instance()->getService(AgentConnectionContactMergesService::class);
        $mergePlan = $agentConnectionContactMergesService->buildMergePlan($survivor, $donor);
        $agentConnectionOperation = $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_MERGE, 'mergeContacts', $callProvenance);
        $agentConnectionOperation->approvalSummary = 'Merge contact ' . $donor->name . ' into ' . $survivor->name;
        $agentConnectionOperation->approvalContent = $mergePlan->describeForApproval();
        $agentConnectionOperation->stepArguments->contact = $mergePlan->survivor;
        $agentConnectionOperation->stepArguments->contactId = $mergePlan->donorContactId;
        $agentConnectionOperation->stepArguments->donorEtag = $mergePlan->donorEtag;
        $agentConnectionOperation->stepArguments->fieldNames = array_values($mergePlan->fieldNames);
        $agentConnectionOperation->stepArguments->labelsToAdd = array_values($mergePlan->labelsToAdd);
        $groupNamesById = $mergePlan->labelsToAdd !== [] ? $this->findGroupNamesById($agentConnection, $callProvenance, 'mergeContacts') : [];
        $agentConnectionOperation->stepProposalWidget = ContactChangeProposalConversationWidget::forMerge(
            $survivor,
            $donor,
            $agentConnectionContactMergesService->findMergeGains($survivor, $mergePlan, $groupNamesById),
            $agentConnectionContactMergesService->findMergeLosses($survivor, $donor)
        )->applyConnection($agentConnection)->withReason($requestDto->reason);
        $responseDto = $this->newResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = 'Contacts merged; the donor was deleted.';
        return $responseDto;
    }

    /**
     * DELETES one person of My Contacts. Its own yes, never in a batch.
     *
     * @example {"contactId": "people/c123"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_DELETE)]
    #[MCPToolEffect(MCPToolEffect::DELETE, isOutwardAction: true)]
    #[MCPToolSummary('Delete one contact; needs its own yes.')]
    public function deleteContact(AgentConnectionContactDeleteRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $contact = $this->readOne($agentConnection, $callProvenance, $requestDto->contactId, 'deleteContact');
        if ($contact === null || !$contact->isWritable()) {
            throw new AgentConnectionRefusedException('Only a person of My Contacts this connection may show can be deleted.');
        }
        $agentConnectionOperation = $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_DELETE, 'deleteContact', $callProvenance);
        $agentConnectionOperation->approvalSummary = 'Delete contact ' . $contact->name;
        $agentConnectionOperation->approvalContent = $contact->describeForApproval();
        $agentConnectionOperation->stepArguments->contactId = $contact->contactId;
        $agentConnectionOperation->stepProposalWidget = ContactChangeProposalConversationWidget::forDelete($contact)
            ->applyConnection($agentConnection)
            ->withReason($requestDto->reason);
        $responseDto = $this->newResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = 'Contact deleted.';
        return $responseDto;
    }

    /**
     * The reach of the acting account on this connection as a contacts scope: sources and labels of the connection and
     * of the release, intersected; an empty intersection allows nothing (fail closed).
     */
    protected function buildContactsScope(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance): AgentConnectionContactsScope
    {
        $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount($agentConnection, $this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance), static::CAPABILITY);
        if ($agentConnectionAccess === null) {
            // the space and level gates first: a shared space refuses with its reason and the owner's button
            $this->requireConnectionGatesBeforeBoundary($agentConnection, $callProvenance);
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" is not usable here.");
        }
        return AgentConnectionContactsScope::fromBoundaryValues(
            $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionContactsScope::BOUNDARY_SOURCE),
            $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionContactsScope::BOUNDARY_LABEL)
        );
    }

    protected function readContacts(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $readKind, string $argument, int $maximumResults, string $toolName = 'findContacts'): AgentConnectionContacts
    {
        $operation = $readKind === AgentConnectionContactsReadCall::KIND_GROUP_MEMBERS ? AgentConnectionAction::OPERATION_LIST : AgentConnectionAction::OPERATION_SEARCH;
        $contacts = $this->getOperationsService()->runRead(
            $this->createOperation($agentConnection, $operation, $toolName, $callProvenance),
            new AgentConnectionContactsReadCall($this->getContactsAdapter($agentConnection), $this->buildContactsScope($agentConnection, $callProvenance), $readKind, $argument, $maximumResults)
        );
        return $contacts instanceof AgentConnectionContacts ? $contacts : AgentConnectionContacts::newInstance();
    }

    /**
     * The etag an update is bound to: the one the model passed from its getContact read, or — when it passed none — the
     * etag of the read this call just made through the gate under the same rights (`readOne()`), so the stored step, its
     * content hash and the provider's If-Match all carry the state the owner sees as "before" and a change made
     * meanwhile still refuses the step. A passed etag that differs from the current read is refused now, before a step
     * is stored that could only fail; a contact whose read carries no etag needs the model's own.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function resolveEtagOfContactUpdate(?string $requestedEtag, AgentConnectionContact $currentContact): string
    {
        $requestedEtag = $requestedEtag !== null ? trim($requestedEtag) : '';
        $currentEtag = $currentContact->etag !== null ? trim($currentContact->etag) : '';
        if ($requestedEtag === '' && $currentEtag === '') {
            throw new AgentConnectionRefusedException(static::CONTACT_ETAG_MISSING);
        }
        if ($requestedEtag !== '' && $currentEtag !== '' && $requestedEtag !== $currentEtag) {
            throw new AgentConnectionRefusedException(static::CONTACT_CHANGED_SINCE_READ);
        }
        return $requestedEtag !== '' ? $requestedEtag : $currentEtag;
    }

    protected function readOne(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $contactId, string $toolName): ?AgentConnectionContact
    {
        $contact = $this->getOperationsService()->runRead(
            $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_READ, $toolName, $callProvenance),
            new AgentConnectionContactsReadCall($this->getContactsAdapter($agentConnection), $this->buildContactsScope($agentConnection, $callProvenance), AgentConnectionContactsReadCall::KIND_GET, $contactId)
        );
        return $contact instanceof AgentConnectionContact ? $contact : null;
    }

    /** @param string[] $groupIds */
    protected function requireLabelsAllowed(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, array $groupIds): void
    {
        $contactsScope = $this->buildContactsScope($agentConnection, $callProvenance);
        foreach ($groupIds as $groupId) {
            if ($groupId === '' || !$contactsScope->isLabelAllowed($groupId)) {
                throw new AgentConnectionRefusedException('The label "' . $groupId . '" is not released for this connection.');
            }
        }
    }

    protected function getContactsAdapter(AgentConnection $agentConnection): ContactsAgentConnectionAdapter
    {
        /** @var ContactsAgentConnectionAdapter $contactsAdapter */
        $contactsAdapter = $this->getCapabilityAdapter($agentConnection, ContactsAgentConnectionAdapter::class);
        return $contactsAdapter;
    }

    /**
     * The proposal of a label change: the label by name (new, or read once), and the people added and removed by name
     * (each read through the gate; one that cannot be read is named by its id). Past
     * {@see ContactChangeProposalConversationWidget::MAX_MEMBERS} per direction the people are only counted, unread.
     */
    protected function buildGroupMembersProposal(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $operation, AgentConnectionContactGroupMembersChangeRequestDto $requestDto, bool $isNewGroup): ContactChangeProposalConversationWidget
    {
        $groupId = (string)($requestDto->groupId ?? '');
        $groupName = $isNewGroup ? trim((string)$requestDto->newGroupName) : ($this->findGroupNamesById($agentConnection, $callProvenance, 'changeContactGroupMembers')[$groupId] ?? $groupId);
        $proposalWidget = ContactChangeProposalConversationWidget::forGroupMembers(
            $operation === AgentConnectionAction::OPERATION_UNLINK ? ContactChangeProposalConversationWidget::CHANGE_KIND_UNLINK : ContactChangeProposalConversationWidget::CHANGE_KIND_LINK,
            $isNewGroup ? null : $groupId,
            $groupName,
            $isNewGroup
        );
        $this->addMembersToProposal($proposalWidget, $agentConnection, $callProvenance, true, $requestDto->addContactIds);
        $this->addMembersToProposal($proposalWidget, $agentConnection, $callProvenance, false, $requestDto->removeContactIds);
        return $proposalWidget->stampReadAt();
    }

    /**
     * Names the people of one direction of a label change; only the first
     * {@see ContactChangeProposalConversationWidget::MAX_MEMBERS} are read, the rest are counted.
     *
     * @param string[] $contactIds
     */
    protected function addMembersToProposal(ContactChangeProposalConversationWidget $proposalWidget, AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, bool $isAdded, array $contactIds): void
    {
        foreach (array_values($contactIds) as $memberIndex => $contactId) {
            $memberName = $memberIndex < ContactChangeProposalConversationWidget::MAX_MEMBERS ? $this->findContactName($agentConnection, $callProvenance, (string)$contactId) : '';
            $proposalWidget->addMember($isAdded, (string)$contactId, $memberName);
        }
    }

    /** The name of one person for a proposal, read through the gate; '' when it cannot be read */
    protected function findContactName(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $contactId): string
    {
        try {
            return $this->readOne($agentConnection, $callProvenance, $contactId, 'changeContactGroupMembers')?->name ?? '';
        } catch (AgentRunClaimLostException $runClaimLost) {
            throw $runClaimLost;
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * The display names of the labels this connection may show, by resource name: one read of the labels (audited
     * as a list), for a widget only. A failed read names no label.
     *
     * @return array<string, string>
     */
    protected function findGroupNamesById(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $toolName): array
    {
        try {
            $contactGroups = $this->getOperationsService()->runRead(
                $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_LIST, $toolName, $callProvenance),
                new AgentConnectionContactsReadCall($this->getContactsAdapter($agentConnection), $this->buildContactsScope($agentConnection, $callProvenance), AgentConnectionContactsReadCall::KIND_GROUPS)
            );
        } catch (AgentRunClaimLostException $runClaimLost) {
            throw $runClaimLost;
        } catch (Throwable) {
            return [];
        }
        $groupNamesById = [];
        foreach ($contactGroups instanceof AgentConnectionContactGroups ? $contactGroups->getElements() : [] as $contactGroup) {
            $groupNamesById[$contactGroup->groupId] = $contactGroup->name;
        }
        return $groupNamesById;
    }

    /**
     * Adds the people of one read to the owner's list; a read that returned as many people as asked for may have more.
     *
     * @param string|null $connectionName the connection of each row, for a list over several connections
     */
    protected function addContactsToList(ContactsListConversationWidget $contactsListWidget, AgentConnectionContacts $contacts, ?string $connectionName, int $maximumResults): void
    {
        foreach ($contacts->getElements() as $contact) {
            $contactsListWidget->addContact($contact, $connectionName);
        }
        if ($contacts->count() >= $maximumResults) {
            $contactsListWidget->hasMore = true;
        }
    }

    /**
     * Writes what a read found as the owner's snapshot widget: only in an attended call, once per owner message and
     * `$matchingFields` ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService::appendWidgetOncePerOwnerMessage()}).
     * A written widget is invisible to the model: the note tells it. A failed write never fails the read.
     *
     * @param array<string, int|string> $matchingFields
     */
    protected function showReadWidget(AgentToolCallProvenance $callProvenance, AgentConnectionResultMcpResponseDto $responseDto, ConnectionSnapshotConversationWidget $snapshotWidget, array $matchingFields, string $shownNote): bool
    {
        $operationsService = $this->getOperationsService();
        if ($operationsService->isCallUnattended($callProvenance)) {
            return false;
        }
        try {
            if ($snapshotWidget->readAt === null) {
                $snapshotWidget->stampReadAt();
            }
            $isShown = $operationsService->appendWidgetOncePerOwnerMessage($callProvenance, $snapshotWidget, $matchingFields);
        } catch (AgentRunClaimLostException $runClaimLost) {
            throw $runClaimLost;
        } catch (Throwable) {
            return false;
        }
        if ($isShown) {
            $responseDto->note = $responseDto->note !== null && $responseDto->note !== '' ? $responseDto->note . ' ' . $shownNote : $shownNote;
        }
        return $isShown;
    }

    /**
     * The usable connections, the one a call without `connection` would use first (the space's main connection, else the
     * default one), so the first hit of one person found in several address books is that connection's; otherwise in
     * the order of {@see findUsableConnections()}
     */
    protected function findConnectionsMainFirst(AgentToolCallProvenance $callProvenance): AgentConnections
    {
        $usableConnections = $this->findUsableConnections($callProvenance);
        try {
            $mainConnection = $this->getAgentConnectionsService()->resolveConnectionForCapability($usableConnections, static::CAPABILITY, null, AgentConnectionReach::ofCall($callProvenance)->agentSpaceId);
        } catch (AgentConnectionRefusedException) {
            // no capability or several without a main or default one: the order stays
            return $usableConnections;
        }
        $orderedConnections = AgentConnections::newInstance();
        $orderedConnections->add($mainConnection);
        foreach ($usableConnections->getElements() as $agentConnection) {
            if ($agentConnection !== $mainConnection) {
                $orderedConnections->add($agentConnection);
            }
        }
        return $orderedConnections;
    }

    /**
     * The notes a search's e-mail links need: {@see SAME_PERSON_NOTE} when hits are one person (`samePersonAs`),
     * {@see SHARED_EMAIL_NOTE} when hits share an e-mail under different names (`sameEmailAs` naming someone who is not
     * in `samePersonAs`); none without links
     *
     * @return string[]
     */
    protected function buildSameEmailNotes(AgentConnectionContacts $contacts): array
    {
        $hasSamePersonHits = false;
        $hasSharedEmailHits = false;
        foreach ($contacts->getElements() as $contact) {
            if ($contact->samePersonAs !== null) {
                $hasSamePersonHits = true;
            }
            if ($contact->sameEmailAs !== null && $contact->sameEmailAs !== $contact->samePersonAs) {
                $hasSharedEmailHits = true;
            }
        }
        $notes = [];
        if ($hasSamePersonHits) {
            $notes[] = static::SAME_PERSON_NOTE;
        }
        if ($hasSharedEmailHits) {
            $notes[] = static::SHARED_EMAIL_NOTE;
        }
        return $notes;
    }

    /**
     * Hits that share an e-mail get `sameEmailAs` (the other hits' names, a hint); those whose folded names also agree
     * ({@see foldContactName()}) get `samePersonAs` as well: one person. A hit without a name is never one person with
     * another. The records are never merged.
     */
    protected function markSameEmail(AgentConnectionContacts $contacts): void
    {
        $hitsByEmail = [];
        foreach ($contacts->getElements() as $contact) {
            foreach ($contact->emailAddresses as $emailAddress) {
                $hitsByEmail[mb_strtolower(trim($emailAddress))][] = $contact;
            }
        }
        foreach ($contacts->getElements() as $contact) {
            $ownLabel = $contact->name . ' (' . $contact->source . ')';
            $ownFoldedName = $this->foldContactName($contact->name);
            $sharingLabels = [];
            $samePersonLabels = [];
            foreach ($contact->emailAddresses as $emailAddress) {
                foreach ($hitsByEmail[mb_strtolower(trim($emailAddress))] ?? [] as $otherContact) {
                    $otherLabel = $otherContact->name . ' (' . $otherContact->source . ')';
                    if ($otherContact === $contact || $otherLabel === $ownLabel) {
                        continue;
                    }
                    $sharingLabels[$otherLabel] = true;
                    if ($ownFoldedName !== '' && $ownFoldedName === $this->foldContactName($otherContact->name)) {
                        $samePersonLabels[$otherLabel] = true;
                    }
                }
            }
            $contact->sameEmailAs = $sharingLabels !== [] ? implode(', ', array_keys($sharingLabels)) : null;
            $contact->samePersonAs = $samePersonLabels !== [] ? implode(', ', array_keys($samePersonLabels)) : null;
        }
    }

    /** A display name compared without case, accents and repeated or outer whitespace; '' for none */
    protected function foldContactName(?string $name): string
    {
        $foldedName = mb_strtolower(trim((string)$name));
        if ($foldedName === '') {
            return '';
        }
        if (class_exists(Normalizer::class)) {
            $decomposedName = Normalizer::normalize($foldedName, Normalizer::FORM_D);
            if (is_string($decomposedName)) {
                $foldedName = (string)preg_replace('/\p{Mn}+/u', '', $decomposedName);
            }
        }
        $foldedName = str_replace('ß', 'ss', $foldedName);
        return (string)preg_replace('/\s+/u', ' ', $foldedName);
    }
}
