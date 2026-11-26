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

namespace Silarhi\CerfaHub;

use Closure;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\SimpleCache\CacheInterface;
use Silarhi\CerfaHub\Exception\ApiException;
use Silarhi\CerfaHub\Exception\TransportException;
use Silarhi\CerfaHub\Internal\Http;
use Silarhi\CerfaHub\Internal\TokenProvider;
use Silarhi\CerfaHub\Internal\Transport;

final readonly class Client
{
    public const VERSION = '1.0.0';

    private Http $http;

    /**
     * @param (Closure(): int)|null $clock
     */
    public function __construct(
        string $clientId,
        string $clientSecret,
        string $baseUrl = 'https://cerfahub.fr',
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?CacheInterface $cache = null,
        ?Closure $clock = null,
    ) {
        $transport = new Transport(
            $httpClient ?? Psr18ClientDiscovery::find(),
            $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory(),
            $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory(),
            $baseUrl,
        );
        $this->http = new Http($transport, new TokenProvider($transport, $clientId, $clientSecret, $cache, $clock));
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws ApiException
     * @throws TransportException
     */
    public function versions(string $numero): array
    {
        /* @var list<array<string, mixed>> */
        return $this->http->json('GET', '/api/cerfa/' . rawurlencode($numero) . '/versions');
    }
}
