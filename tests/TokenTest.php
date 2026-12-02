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

namespace Silarhi\CerfaHub\Tests;

use Http\Client\Exception\NetworkException;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\TestCase;
use Silarhi\CerfaHub\Client;
use Silarhi\CerfaHub\Exception\AuthenticationException;
use Silarhi\CerfaHub\Exception\TransportException;
use Silarhi\CerfaHub\Tests\Support\MockHttp;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;

final class TokenTest extends TestCase
{
    public function testTheFirstCallAsksATokenWithTheClientCredentials(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token());
        $mock->addResponse(MockHttp::json(200, []));

        MockHttp::client($mock)->versions('15776');

        $token = $mock->getRequests()[0];
        self::assertSame('POST', $token->getMethod());
        self::assertSame('https://cerfahub.fr/oauth/token', (string) $token->getUri());
        self::assertSame('application/x-www-form-urlencoded', $token->getHeaderLine('Content-Type'));
        self::assertSame('grant_type=client_credentials&client_id=id&client_secret=secret', (string) $token->getBody());
        self::assertSame('Bearer token-1', $mock->getRequests()[1]->getHeaderLine('Authorization'));
    }

    public function testTheTokenIsReusedUntilAMinuteBeforeItExpires(): void
    {
        $now = 1_000_000;
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token('token-1', 3600));
        $mock->addResponse(MockHttp::json(200, []));
        $mock->addResponse(MockHttp::json(200, []));
        $mock->addResponse(MockHttp::json(200, []));
        $mock->addResponse(MockHttp::token('token-2', 3600));
        $mock->addResponse(MockHttp::json(200, []));
        $client = MockHttp::client($mock, clock: static function () use (&$now): int {
            return $now;
        });

        $client->versions('15776');
        $client->versions('15776');
        $now += 3539;
        $client->versions('15776');
        ++$now;
        $client->versions('15776');

        $requests = $mock->getRequests();
        self::assertCount(6, $requests);
        self::assertSame('Bearer token-1', $requests[3]->getHeaderLine('Authorization'));
        self::assertSame('https://cerfahub.fr/oauth/token', (string) $requests[4]->getUri());
        self::assertSame('Bearer token-2', $requests[5]->getHeaderLine('Authorization'));
    }

    public function testAGivenCacheKeepsTheTokenAcrossClients(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token());
        $mock->addResponse(MockHttp::json(200, []));
        $mock->addResponse(MockHttp::json(200, []));

        MockHttp::client($mock, $cache)->versions('15776');
        MockHttp::client($mock, $cache)->versions('15776');

        self::assertCount(3, $mock->getRequests());
        self::assertSame('Bearer token-1', $mock->getRequests()[2]->getHeaderLine('Authorization'));
    }

    public function testTheCacheKeyDependsOnTheClientIdAndTheBaseUrl(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $mock = new MockClient();
        foreach (['token-1', 'token-2', 'token-3'] as $token) {
            $mock->addResponse(MockHttp::token($token));
            $mock->addResponse(MockHttp::json(200, []));
        }

        MockHttp::client($mock, $cache)->versions('15776');
        MockHttp::client($mock, $cache, 'other-id')->versions('15776');
        MockHttp::client($mock, $cache, baseUrl: 'https://staging.cerfahub.fr')->versions('15776');

        $requests = $mock->getRequests();
        self::assertCount(6, $requests);
        self::assertSame('Bearer token-2', $requests[3]->getHeaderLine('Authorization'));
        self::assertSame('https://staging.cerfahub.fr/oauth/token', (string) $requests[4]->getUri());
        self::assertSame('Bearer token-3', $requests[5]->getHeaderLine('Authorization'));
    }

    public function testTheCacheKeyFitsWhatPsr16Guarantees(): void
    {
        $cache = new Psr16Cache($adapter = new ArrayAdapter());
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token());
        $mock->addResponse(MockHttp::json(200, []));

        MockHttp::client($mock, $cache)->versions('15776');

        $keys = array_keys($adapter->getValues());
        self::assertCount(1, $keys);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_.]{1,64}$/', $keys[0]);
    }

    public function testAWrongSecretIsAnAuthenticationException(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::json(401, ['error' => 'invalid_client', 'error_description' => 'Client authentication failed', 'message' => 'Client authentication failed']));

        try {
            MockHttp::client($mock)->versions('15776');
            self::fail('No exception');
        } catch (AuthenticationException $exception) {
            self::assertSame(401, $exception->getStatus());
            self::assertSame('Client authentication failed', $exception->getDetail());
            self::assertCount(1, $mock->getRequests());
        }
    }

    public function testA401AsksANewTokenAndReplaysOnce(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token('token-1'));
        $mock->addResponse(MockHttp::json(401, ['title' => 'Unauthorized', 'status' => 401]));
        $mock->addResponse(MockHttp::token('token-2'));
        $mock->addResponse(MockHttp::json(200, [['version' => '02']]));

        self::assertSame([['version' => '02']], MockHttp::client($mock)->versions('15776'));
        self::assertSame('Bearer token-2', $mock->getRequests()[3]->getHeaderLine('Authorization'));
    }

    public function testASecond401IsAnAuthenticationException(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token('token-1'));
        $mock->addResponse(MockHttp::json(401, ['title' => 'Unauthorized', 'status' => 401]));
        $mock->addResponse(MockHttp::token('token-2'));
        $mock->addResponse(MockHttp::json(401, ['title' => 'Unauthorized', 'status' => 401]));

        try {
            MockHttp::client($mock)->versions('15776');
            self::fail('No exception');
        } catch (AuthenticationException $exception) {
            self::assertSame(401, $exception->getStatus());
            self::assertCount(4, $mock->getRequests());
        }
    }

    public function testA403KeepsTheTokenAndIsAnAuthenticationException(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token());
        $mock->addResponse(MockHttp::json(403, ['title' => 'Forbidden', 'status' => 403]));

        try {
            MockHttp::client($mock)->versions('15776');
            self::fail('No exception');
        } catch (AuthenticationException $exception) {
            self::assertSame(403, $exception->getStatus());
            self::assertCount(2, $mock->getRequests());
        }
    }

    public function testANetworkFailureIsATransportException(): void
    {
        $mock = new MockClient();
        $mock->addException(new NetworkException('Connection refused', new Request('POST', 'https://cerfahub.fr/oauth/token')));

        $this->expectException(TransportException::class);

        MockHttp::client($mock)->versions('15776');
    }

    public function testEachCallSendsTheUserAgent(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token());
        $mock->addResponse(MockHttp::json(200, []));

        MockHttp::client($mock)->versions('15776');

        foreach ($mock->getRequests() as $request) {
            self::assertSame('cerfahub-php/' . Client::VERSION, $request->getHeaderLine('User-Agent'));
        }
        self::assertSame('1.0.0', Client::VERSION);
    }
}
