<?php

declare(strict_types=1);

namespace CloudPrint\Internal;

use Closure;
use CloudPrint\AccessToken;
use CloudPrint\Exception\InvalidResponse;
use Psr\SimpleCache\CacheInterface;

/** @internal */
final class Tokens
{
    private const REFRESH_MARGIN = 30;

    private ?AccessToken $current = null;
    private bool $refreshRequired = false;

    /**
     * @param Closure(): AccessToken $issue
     * @param list<string>|null $requested
     */
    public function __construct(
        private readonly Closure $issue,
        private readonly ?CacheInterface $cache,
        private readonly string $cacheKey,
        private readonly ?string $installationId = null,
        private readonly ?array $requested = null,
    ) {
    }

    public function get(): AccessToken
    {
        $threshold = time() + self::REFRESH_MARGIN;
        if ($this->current !== null && $this->current->expiresAt > $threshold) {
            return $this->current;
        }

        $token = $this->refreshRequired ? null : $this->cached();
        if ($token !== null && $token->expiresAt > $threshold) {
            $this->current = $token;

            return $token;
        }

        $token = ($this->issue)();
        if (!$this->acceptsPermissions($token)) {
            throw new InvalidResponse('CloudPrint returned invalid access token permissions.');
        }
        $ttl = $token->expiresAt - time() - self::REFRESH_MARGIN;
        if ($ttl > 0) {
            $this->cache?->set($this->cacheKey, $token, $ttl);
        }

        $this->current = $token;
        $this->refreshRequired = false;

        return $token;
    }

    public function invalidate(AccessToken $rejected): void
    {
        if ($this->current !== $rejected) {
            return;
        }
        $this->current = null;

        // A different worker may already have renewed this token.
        $cached = $this->cached();
        if ($cached !== null && $cached->value() !== $rejected->value()) {
            $this->current = $cached;
            return;
        }

        // A cache backend can return false on delete or serve a stale replica.
        $this->refreshRequired = true;
        if ($cached !== null) {
            $this->cache?->delete($this->cacheKey);
        }
    }

    private function cached(): ?AccessToken
    {
        $token = $this->cache?->get($this->cacheKey);

        if (!$token instanceof AccessToken || $token->installationId !== $this->installationId) {
            return null;
        }

        return BearerToken::isValid($token->value()) && $this->acceptsPermissions($token) ? $token : null;
    }

    private function acceptsPermissions(AccessToken $token): bool
    {
        $granted = $token->permissions;
        if ($granted === [] || in_array('', $granted, true) || array_unique($granted) !== $granted) {
            return false;
        }

        return $this->requested === null
            || (count($granted) === count($this->requested) && array_diff($granted, $this->requested) === []);
    }

    /** @return array<string, bool> */
    public function __debugInfo(): array
    {
        return ['cached' => $this->current !== null];
    }
}
