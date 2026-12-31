<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model;

use Magento\Framework\App\CacheInterface;

/**
 * Counts failed requests per bucket in the Magento cache.
 *
 * Used to slow down token guessing on the webhook endpoint; with Redis or Valkey
 * as cache backend the count is shared by every web node.
 *
 * @since 1.1.0
 */
class RateLimiter
{
    /**
     * Prefix of the cache keys used by the limiter.
     */
    private const KEY_PREFIX = 'mobipaid_rl_';

    /**
     * Magento cache.
     *
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * Create the limiter.
     *
     * The default cache frontend is used, which stays available
     * even when individual cache types are disabled.
     *
     * @param CacheInterface $cache Magento cache.
     * @return void
     */
    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    /**
     * Tell whether a bucket has reached its failure limit.
     *
     * Requests in a limited bucket must be refused
     * until the window expires.
     *
     * @param string $bucket Bucket name, for example webhook:<ip>.
     * @param int $maxFailures Failures allowed per window.
     * @return bool True when the request must be refused.
     */
    public function isLimited(string $bucket, int $maxFailures): bool
    {
        return $this->count($bucket) >= $maxFailures;
    }

    /**
     * Record one failure for a bucket.
     *
     * The window restarts with each failure, so a client that keeps
     * failing stays blocked.
     *
     * @param string $bucket Bucket name, for example webhook:<ip>.
     * @param int $windowSeconds Window length in seconds.
     * @return void
     */
    public function recordFailure(string $bucket, int $windowSeconds): void
    {
        $this->cache->save((string)($this->count($bucket) + 1), $this->key($bucket), [], $windowSeconds);
    }

    /**
     * Read the failure count of a bucket.
     *
     * A missing or corrupt cache entry
     * counts as zero failures.
     *
     * @param string $bucket Bucket name.
     * @return int Failure count.
     */
    private function count(string $bucket): int
    {
        return (int)$this->cache->load($this->key($bucket));
    }

    /**
     * Build the cache key of a bucket.
     *
     * The bucket name is hashed, so any input gives
     * a short key with safe characters.
     *
     * @param string $bucket Bucket name.
     * @return string Cache key.
     */
    private function key(string $bucket): string
    {
        return self::KEY_PREFIX . hash('sha256', $bucket);
    }
}
