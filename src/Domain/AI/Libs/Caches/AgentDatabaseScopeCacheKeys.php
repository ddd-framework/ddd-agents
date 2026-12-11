<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Caches;

use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;

/**
 * Separates the tenants of a process that switches database scopes
 * ({@see EntityManagerFactory::setActiveScope()}) in the shared caches: every cache key, lock key and counter key whose
 * content comes from the database (an id of an account, a space, a conversation, a connection, a call, or a value read
 * from a table) carries the part of the active scope. Ids repeat across tenant databases, so the id alone never
 * separates two tenants. Tenants are separated by their keys, never by clearing a cache.
 *
 * Without an active scope the part is empty and every key stays byte-identical. With one it is
 * `scope-<16 hex of the scope's sha1>.` (hex only: the shared caches reserve characters such as `@` and `|`). The
 * part names the scope without its generation: a generation is the same tenant database (a credential rotation, a
 * move), so its cached values stay valid and two generations of one tenant still share a lock — as Core's named
 * database locks do (`MariaDbLockService::buildScopedServerLockName()`).
 *
 * Content-addressed keys (a sha256 of bytes), configuration and code keys, random ids, provider-issued ids and
 * platform-wide keys stay as they are.
 *
 * A static library, not a service: a key builder calls it on every read and write.
 */
class AgentDatabaseScopeCacheKeys
{
    /** @var string The start of the scope part of a key */
    public const string SCOPE_KEY_PART_PREFIX = 'scope-';

    /** @var string The end of the scope part of a key */
    public const string SCOPE_KEY_PART_SEPARATOR = '.';

    /** @var int The hex characters of the scope's sha1 the part carries */
    public const int SCOPE_HASH_LENGTH = 16;

    /** The scope part of a key: `''` without an active database scope, else `scope-<16 hex>.` */
    public static function buildScopeKeyPart(): string
    {
        $activeScope = EntityManagerFactory::getActiveScope();
        if ($activeScope === null) {
            return '';
        }
        return static::SCOPE_KEY_PART_PREFIX . substr(sha1($activeScope), 0, static::SCOPE_HASH_LENGTH) . static::SCOPE_KEY_PART_SEPARATOR;
    }

    /** A key of database content in the active scope: the key itself without a scope, else the scope part in front of it */
    public static function buildScopedKey(string $key): string
    {
        return static::buildScopeKeyPart() . $key;
    }
}
