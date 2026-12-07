<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos\Connections;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The connections a `ConnectionStatus` widget of the conversation names, read live for the viewer.
 */
class AIConversationConnectionsGetRequestDto extends RequestDto
{
    /** @var int The maximum number of connections one read returns */
    public const int MAX_CONNECTION_IDS = 20;

    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string|null The connection ids, comma separated (at most 20); a connection the viewer does not reach is left out */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $connectionIds = null;

    /** @return int[] The named connection ids, each once, at most {@see MAX_CONNECTION_IDS} */
    public function getConnectionIdList(): array
    {
        $connectionIdList = [];
        foreach (explode(',', (string)$this->connectionIds) as $connectionIdPart) {
            $connectionIdPart = trim($connectionIdPart);
            if ($connectionIdPart !== '' && ctype_digit($connectionIdPart)) {
                $connectionIdList[(int)$connectionIdPart] = (int)$connectionIdPart;
            }
        }
        return array_slice(array_values($connectionIdList), 0, self::MAX_CONNECTION_IDS);
    }
}
