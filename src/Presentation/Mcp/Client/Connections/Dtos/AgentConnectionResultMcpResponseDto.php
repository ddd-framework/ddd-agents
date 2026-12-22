<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriods;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvents;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitations;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendars;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactGroups;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContacts;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFileContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The result of a connection tool. `note` states what happened (part of the result); guidance for the model (what the
 * owner sees, how to use a field) goes into the platform note ({@see addPlatformNoteLine()}), which the injection
 * screening never reads: our own instructions to the model inside a screened result read as "an instruction aimed at
 * an AI" and got whole mail results removed.
 */
class AgentConnectionResultMcpResponseDto extends RestResponseDto implements MCPToolResponsePlatformNoteProvider
{
    /** @var string The connection used (its name) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $connection = '';

    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $connectionId = 0;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionMailMessages $mailMessages = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionCalendars $calendars = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionCalendarEvents $calendarEvents = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionBusyPeriods $busyPeriods = null;

    /** @var AgentConnectionCalendarInvitations|null The open invitations (listCalendarInvitations) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionCalendarInvitations $calendarInvitations = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionContacts $contacts = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionContact $contact = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionContactGroups $contactGroups = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionFiles $files = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionFileContent $fileContent = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionChatMessages $chatMessages = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionSendResult $sendResult = null;

    /** @var string|null What happened, for the model */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $note = null;

    /** @var string[] Guidance for the model, kept out of the result ({@see buildPlatformNoteForModel()}) */
    protected array $platformNoteLines = [];

    /** Adds one line of guidance for the model to the platform note (not to the result) */
    public function addPlatformNoteLine(string $platformNoteLine): void
    {
        if (trim($platformNoteLine) !== '' && !in_array($platformNoteLine, $this->platformNoteLines, true)) {
            $this->platformNoteLines[] = $platformNoteLine;
        }
    }

    public function buildPlatformNoteForModel(): ?string
    {
        return $this->platformNoteLines !== [] ? implode("\n", $this->platformNoteLines) : null;
    }
}
