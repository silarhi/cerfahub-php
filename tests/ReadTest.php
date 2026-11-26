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

use Http\Mock\Client as MockClient;
use PHPUnit\Framework\TestCase;
use Silarhi\CerfaHub\Tests\Support\MockHttp;

final class ReadTest extends TestCase
{
    public function testTheListIsPublic(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::json(200, [['numero' => '15776']]));

        self::assertSame([['numero' => '15776']], MockHttp::client($mock)->cerfas());
        $request = $mock->getRequests()[0];
        self::assertSame('GET https://cerfahub.fr/api/cerfa', $request->getMethod() . ' ' . $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertFalse($request->hasHeader('Authorization'));
    }

    public function testACerfaIsPublic(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::json(200, ['numero' => '15776', 'version' => '02']));

        self::assertSame(['numero' => '15776', 'version' => '02'], MockHttp::client($mock)->cerfa('15776'));
        self::assertSame('https://cerfahub.fr/api/cerfa/15776/latest', (string) $mock->getRequests()[0]->getUri());
        self::assertFalse($mock->getRequests()[0]->hasHeader('Authorization'));
    }

    public function testTheVersionsAndTheSchemaAreAuthenticated(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token());
        $mock->addResponse(MockHttp::json(200, [['version' => '02']]));
        $mock->addResponse(MockHttp::json(200, ['type' => 'object']));
        $client = MockHttp::client($mock);

        self::assertSame([['version' => '02']], $client->versions('15776'));
        self::assertSame(['type' => 'object'], $client->schema('15776', '02'));

        [, $versions, $schema] = $mock->getRequests();
        self::assertSame('https://cerfahub.fr/api/cerfa/15776/versions', (string) $versions->getUri());
        self::assertSame('https://cerfahub.fr/api/cerfa/15776/02/schema', (string) $schema->getUri());
        self::assertSame('Bearer token-1', $schema->getHeaderLine('Authorization'));
        self::assertSame('application/json', $schema->getHeaderLine('Accept'));
    }

    public function testTheSegmentsAreEncoded(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::json(200, []));

        MockHttp::client($mock)->cerfa('15776/../x', 'la test');

        self::assertSame('/api/cerfa/15776%2F..%2Fx/la%20test', $mock->getRequests()[0]->getUri()->getPath());
    }
}
