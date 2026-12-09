<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AgentConnectionMailComposeRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;
    /** @var string[] */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $to = [];
    /** @var string[] */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $cc = [];
    /** @var string[] */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $bcc = [];
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $subject = '';
    /** @var string Plain text */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $bodyText = '';
    /** @var string|null Reply into this thread */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $threadId = null;
    /** @var string|null The Message-ID header of the mail answered */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $inReplyToInternetMessageId = null;
    /**
     * @var string[] Files to attach (by default at most 10, 25 MB together): a drive path, `drivespaces/<name>/…`, `drive/<id>`, a
     *     `chatfile/…`, an attachment's `fileReference` (`mail/…`) or any file reference the file tools print
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $files = [];
    /** @var string|null Forward this mail (its `messageId` from readMailThread): quoted below, its attachments attached */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $forwardOfMessageId = null;
    /** @var string|null The thread of the forwarded mail (its `threadId`); omitted = the message id */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $forwardOfThreadId = null;
    /** @var bool Forward without the original attachments */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $withoutOriginalAttachments = false;
    /** @var string|null Send as this address of the connection (a send-as alias); omitted = the connection's address */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $fromAddress = null;
    /** @var bool Leave the signature out of this mail */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $withoutSignature = false;
}
