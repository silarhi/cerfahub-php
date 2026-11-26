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

namespace Silarhi\CerfaHub\Tests\Support;

use Closure;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\SimpleCache\CacheInterface;
use Silarhi\CerfaHub\Client;

final class MockHttp
{
    /**
     * @param array<string, string> $headers
     */
    public static function json(int $status, mixed $body, array $headers = []): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, \JSON_THROW_ON_ERROR));
    }

    public static function token(string $token = 'token-1', int $expiresIn = 3600): ResponseInterface
    {
        return self::json(200, ['token_type' => 'Bearer', 'expires_in' => $expiresIn, 'access_token' => $token]);
    }

    public static function client(MockClient $mock, ?CacheInterface $cache = null, string $clientId = 'id', string $baseUrl = 'https://cerfahub.fr', ?Closure $clock = null): Client
    {
        $factory = new Psr17Factory();

        return new Client($clientId, 'secret', $baseUrl, $mock, $factory, $factory, $cache, $clock);
    }
}
