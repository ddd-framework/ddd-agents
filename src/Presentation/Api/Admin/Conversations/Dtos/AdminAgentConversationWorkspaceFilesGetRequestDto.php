<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The files of an inspected conversation for the tab "Arbeitsbereich": round filter, filters of the board, a page.
 */
class AdminAgentConversationWorkspaceFilesGetRequestDto extends AdminAgentConversationGetRequestDto
{
    /** @var int|null Only the files of this round (turn number, from 1) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $turnNumber = null;

    /** @var string|null Comma-separated change types (`DOWNLOADED,ADDED`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $changeTypes = null;

    /** @var string|null Comma-separated drive states (`RELEASED,PENDING_SCAN,BLOCKED,QUARANTINED,UNKNOWN`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $states = null;

    /** @var bool|null Only files a chat post carried */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?bool $onlyPosted = null;

    /** @var bool|null Only files a widget of the conversation shows */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?bool $onlyShown = null;

    /** @var int|null Only the files one background job stored */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $agentBackgroundJobId = null;

    /** @var string|null Only the files of one step (`m<messageId>.call`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $stepId = null;

    /** @var int|null The most files of the page (default 200, at most 500) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $limit = null;

    /** @var int|null The files to skip */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $offset = null;
}
