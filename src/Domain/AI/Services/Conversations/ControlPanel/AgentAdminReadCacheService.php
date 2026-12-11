<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The short-lived cache of the assembled answers of the admin reads (statistics, spaces, budgets, quality figures,
 * inspection metrics, the skill catalog): a screen that asks again within the lifetime gets the stored answer instead
 * of the aggregates.
 *
 * A key names the read, a format version, and every input the answer depends on ({@see self::buildCacheKey()}); an
 * answer is never invalidated, it expires. The cache is fail-open: a cache that cannot be reached is logged once per
 * process and the read runs as if nothing were stored.
 */
class AgentAdminReadCacheService extends Service
{
    /** @var string The prefix of every key */
    public const string CACHE_KEY_PREFIX = 'agent.adminRead.';

    /** @var string Raised by hand when the form of a cached answer changes: answers stored by older code are not read */
    public const string FORMAT_VERSION = '1';

    /** @var int The seconds an assembled figure answer is served from the cache */
    public const int FIGURES_TTL_SECONDS = 90;

    /** @var int The seconds a resolved population scope is reused */
    public const int POPULATION_SCOPE_TTL_SECONDS = 90;

    /** @var int The seconds a built catalog is served from the cache */
    public const int CATALOG_TTL_SECONDS = 300;

    /** @var bool Whether a failure of the cache was logged in this process */
    protected bool $isCacheFailureLogged = false;

    /**
     * The key of one cached answer: the read, the format version and a hash over the inputs. Pure.
     *
     * The inputs are normalised before they are hashed: a map is sorted by its keys (so the order the caller names
     * them in does not matter), a boolean and a null are written as text (so `false`, `0` and a missing value stay
     * three keys). Two reads share a key exactly when their names and all their inputs are equal.
     *
     * @param string $readName the name of the read (`controlPanel.statistics`)
     * @param array<string, mixed> $inputs every input the answer depends on: scalars, nulls, lists and maps of them
     * @return string
     */
    public static function buildCacheKey(string $readName, array $inputs): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey(static::CACHE_KEY_PREFIX . static::FORMAT_VERSION . '.' . preg_replace('/[^A-Za-z0-9.]+/', '-', $readName)
            . '.' . sha1((string)json_encode(static::normalizeCacheKeyInput($inputs))));
    }

    /**
     * The cached answer of a key, or null on a miss (also when the cache cannot be reached).
     *
     * @param string $cacheKey
     * @return mixed
     */
    public function read(string $cacheKey): mixed
    {
        try {
            $cachedValue = $this->getCache()->get($cacheKey);
        } catch (Throwable $cacheError) {
            $this->logCacheFailureOnce($cacheError);
            return null;
        }
        // the framework's cache answers a miss with false
        return $cachedValue === false ? null : $cachedValue;
    }

    /**
     * Stores an answer under a key. A value of null or false is not stored (a read could not tell it from a miss).
     *
     * @param string $cacheKey
     * @param mixed $value
     * @param int $ttlSeconds
     * @return void
     */
    public function write(string $cacheKey, mixed $value, int $ttlSeconds = self::FIGURES_TTL_SECONDS): void
    {
        if ($value === null || $value === false || $ttlSeconds < 1) {
            return;
        }
        try {
            $this->getCache()->set($cacheKey, $value, $ttlSeconds);
        } catch (Throwable $cacheError) {
            $this->logCacheFailureOnce($cacheError);
        }
    }

    /**
     * One input of a key in its normal form.
     *
     * @param mixed $input
     * @return mixed
     */
    protected static function normalizeCacheKeyInput(mixed $input): mixed
    {
        if (is_array($input)) {
            if (!array_is_list($input)) {
                ksort($input);
            }
            foreach ($input as $inputKey => $inputValue) {
                $input[$inputKey] = static::normalizeCacheKeyInput($inputValue);
            }
            return $input;
        }
        if ($input === null) {
            return 'null:';
        }
        if (is_bool($input)) {
            return $input ? 'bool:1' : 'bool:0';
        }
        return is_scalar($input) ? gettype($input) . ':' . $input : 'object:' . sha1(serialize($input));
    }

    /**
     * The cache group the answers are stored in: the application's default group, shared by its processes.
     *
     * @return Cache
     */
    protected function getCache(): Cache
    {
        return Cache::instance();
    }

    /**
     * @param Throwable $cacheError
     * @return void
     */
    protected function logCacheFailureOnce(Throwable $cacheError): void
    {
        if ($this->isCacheFailureLogged) {
            return;
        }
        $this->isCacheFailureLogged = true;
        DDDService::instance()->getLogger()->warning('AgentAdminReadCacheService: the cache could not be used, the admin reads run uncached: ' . $cacheError->getMessage());
    }
}
