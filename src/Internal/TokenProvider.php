<?php

declare(strict_types=1);

/*
 * This file is part of the CerfaHub PHP SDK.
 *
 * (c) SILARHI <dev@silarhi.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Silarhi\CerfaHub\Internal;

use Closure;

use function is_array;
use function is_int;
use function is_string;

use Psr\SimpleCache\CacheInterface;
use Silarhi\CerfaHub\Exception\UnexpectedResponseException;

/**
 * @internal
 */
final class TokenProvider
{
    private const MARGIN = 60;

    /** @var array{token: string, expiresAt: int}|null */
    private ?array $token = null;
    private readonly string $cacheKey;
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly ?CacheInterface $cache = null,
        ?Closure $clock = null,
    ) {
        $this->cacheKey = 'cerfahub_token_' . hash('sha256', $transport->baseUrl . "\0" . $clientId);
        $this->clock = $clock ?? time(...);
    }

    public function token(): string
    {
        $now = ($this->clock)();
        $this->token ??= $this->cached();
        if (null === $this->token || $this->token['expiresAt'] <= $now) {
            $this->token = $this->request($now);
        }

        return $this->token['token'];
    }

    public function invalidate(): void
    {
        $this->token = null;
        $this->cache?->delete($this->cacheKey);
    }

    /**
     * @return array{token: string, expiresAt: int}|null
     */
    private function cached(): ?array
    {
        $cached = $this->cache?->get($this->cacheKey);

        return is_array($cached) && is_string($cached['token'] ?? null) && is_int($cached['expiresAt'] ?? null) ? ['token' => $cached['token'], 'expiresAt' => $cached['expiresAt']] : null;
    }

    /**
     * @return array{token: string, expiresAt: int}
     */
    private function request(int $now): array
    {
        $response = $this->transport->send('POST', '/oauth/token', ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'], http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]));
        $body = Json::decode((string) $response->getBody());
        if (!is_array($body) || !is_string($body['access_token'] ?? null) || !is_int($body['expires_in'] ?? null)) {
            throw new UnexpectedResponseException('The token endpoint answered without access_token or expires_in');
        }

        $lifetime = max(0, $body['expires_in'] - self::MARGIN);
        $token = ['token' => $body['access_token'], 'expiresAt' => $now + $lifetime];
        $this->cache?->set($this->cacheKey, $token, $lifetime);

        return $token;
    }
}
