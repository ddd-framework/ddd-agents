<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\WebSearch\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The pages to read as markdown on a host's page route: `url` (what the web research client sends) or `urls` (a list;
 * the answer is then `pages` instead of `page`). A URL is foreign input: only Core's guarded fetch ever requests it.
 */
class WebPageMarkdownRouteRequestDto extends RequestDto
{
    /** @var string|null One address to read */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $url = null;

    /** @var string[]|null Several addresses to read; the answer is then `pages` instead of `page` */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $urls = null;
}
