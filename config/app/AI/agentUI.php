<?php

declare(strict_types=1);

/**
 * The client channel of `Agent.UI` — read as `Config::get('AI.agentUI')` by
 * {@see \DDD\Domain\AI\Services\ClientTools\AgentUIClientToolRequestTypeProviderService} and
 * {@see \DDD\Presentation\Mcp\Client\Agents\AgentUIMCPPackage}. An application replaces this file whole with its own
 * `config/app/AI/agentUI.php`; a missing key keeps its default.
 *
 * - `windowModeRequests`: whether the server may ask the client to change the view mode of the agent window
 *   (`SET_WINDOW_MODE`, the tool `setAgentWindowMode`). Off by default: the client steps the window aside on its own
 *   before it opens a screen, marks elements or takes a picture.
 * - `maxOpenScreenPerUserTurn`: how many screens `openScreen` opens for one message of the user (default 1). A further
 *   call is refused with a sentence, so the agent never walks the user through a chain of screens on its own.
 * - `screenActionRequests`: whether the server may ask the client to act on the open screen (`ACT_ON_SCREEN`, the
 *   tool `actOnScreen` of {@see \DDD\Presentation\Mcp\Client\Agents\AgentUIActionsMCPPackage}): set the screen's URL
 *   filters, sort a table, open a row, switch a tab, press a button the screen declares for the agent with the effect
 *   `view`. Off by default: switch it on once the client runs an actor (`ScreenAdapters.actions` of the npm package)
 *   and the screens declare their elements (`data-agent-action`). Nothing here saves, deletes or sends.
 * - `maxScreenActionsPerUserTurn`: how many actions `actOnScreen` carries out for one message of the user (default
 *   3: e.g. filter, sort, open a row). A further call is refused with a sentence.
 * - `maxScreenFilters` (default 6, at most 20: what the web client applies): the filters one `openScreen` or
 *   `actOnScreen` call sets.
 * - `clientToolAnswerMaxCharacters` (default 24,000): the longest answer text a client posts to a client tool request.
 *   The package's web client sends at most 24,000 characters: a lower value refuses its longer answers.
 * - `screenPictureMaxBytes` (default 614,400) and `screenPictureMaxPixels` (default 4,000,000): the largest screen
 *   picture a client sends; at most the tool picture decoder's 5 MB and 20 MP. The web client's largest preset stays
 *   below the defaults.
 * - `screenRoutes`: the host's table of screens for the state note of `Agent.UI`
 *   ({@see \DDD\Domain\AI\Services\ClientTools\AgentUIScreenCatalogService}): one row per screen with `routePattern`
 *   (`/orders/{orderId}`, without the base path; a segment in braces matches a numeric id), `areaKey` (the key the
 *   client's screen targets use), `screenName` (the navigation's name) and, for a record screen, `entityKind` and
 *   `idParameterName`. The longest matching pattern wins; an unlisted route is named by itself. Empty by default.
 * - `screenRecordEntityClasses`: record kind => entity class of the record screens; the record is read with the
 *   caller's rights and described by its `name` (else `title`). Empty by default.
 * These are read per key as settings (`Config::getSetting()`): a host file without them keeps the defaults.
 */
return [
    'windowModeRequests' => false,
    'maxOpenScreenPerUserTurn' => 1,
    'screenActionRequests' => false,
    'maxScreenActionsPerUserTurn' => 3,
    'maxScreenFilters' => 6,
    'clientToolAnswerMaxCharacters' => 24_000,
    'screenPictureMaxBytes' => 614_400,
    'screenPictureMaxPixels' => 4_000_000,
    'screenRoutes' => [],
    'screenRecordEntityClasses' => [],
];
