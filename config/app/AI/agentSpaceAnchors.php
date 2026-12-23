<?php

declare(strict_types=1);

/**
 * The anchored agent spaces — read by
 * {@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService} as `Config::get('AI.agentSpaceAnchors')`
 * ({@see \DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchorsConfiguration}). Every kind is opt-in and off
 * by default; an application switches a kind on in its own `config/app/AI/agentSpaceAnchors.php` (a missing key keeps
 * its default) and creates the table `AgentSpaceAnchors` from its schema diff (`app:entity:show-sql AgentSpaceAnchor`).
 *
 * - `shared`: the ONE shared space of an audience (e.g. the internal admins). Its members read its conversations;
 *   `audienceKey` names the audience (letters, digits, `_`, `-`, `.`; at most 64), `name` / `icon` are what the chip
 *   and the model read (`icon`: a package icon name of the web client, `AGENTS_ICON_NAMES`). Who belongs to the audience: the host hook
 *   `AgentSpaceAnchorsService::isAccountMemberOfSharedAudience()`.
 * - `personal`: one private space per account (who may have one: `isAccountAllowedToUsePersonalSpace()`).
 *   `besideApplicationSpaces`: the application anchors its spaces on an entity of its own (a project, a location) and
 *   offers the personal space beside them. A start without a key then stays in the application's own space (never the
 *   personal one), a conversation of the personal space may carry a WORKING CONTEXT (one of the application's spaces
 *   the owner looks at: `AIConversation::$workingContextAgentSpaceId`, checked through
 *   `AgentSpacesService::requireAgentSpaceUsableByAccount()` at every use), and a conversation moves from an
 *   application space into the personal space (never back). Default false: the behaviour of a host without own spaces.
 * - `shared.besideApplicationSpaces`: the same for the shared kind (team spaces per customer beside the application's
 *   own spaces): a start without a key stays in the application's own space, a conversation of a shared space may
 *   carry a working context (checked for the writing member), a conversation moves between an application space and a
 *   shared space only with the owner's confirmation. Which shared spaces an account belongs to: the host hook
 *   `AgentSpaceAnchorsService::findSharedAudienceKeysOfAccount()` (default: `audienceKey` for a member of it).
 *
 * Switched on without the table, nothing fails with a database error: a start without a named space runs at account
 * level as before (one warning per process and minute), a start or a move that names a space answers
 * `403 feature_not_available`, and a shared space without its anchor is refused by the space rules (it has no owner).
 * With the table present, the conversations of an anchored space whose kind is switched off are refused (never moved
 * to account level); an own space without an anchor keeps working as before.
 */
return [
    'shared' => [
        'enabled' => false,
        'audienceKey' => 'INTERNAL_ADMINS',
        'name' => 'Admin team',
        'icon' => 'business',
        'besideApplicationSpaces' => false,
    ],
    'personal' => [
        'enabled' => false,
        'name' => 'Personal space',
        'icon' => 'user',
        'besideApplicationSpaces' => false,
    ],
];
