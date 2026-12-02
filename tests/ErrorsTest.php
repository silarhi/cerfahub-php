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
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Silarhi\CerfaHub\Exception\ApiException;
use Silarhi\CerfaHub\Exception\AuthenticationException;
use Silarhi\CerfaHub\Exception\CerfaHubException;
use Silarhi\CerfaHub\Exception\GoneException;
use Silarhi\CerfaHub\Exception\NotAvailableException;
use Silarhi\CerfaHub\Exception\NotFoundException;
use Silarhi\CerfaHub\Exception\PaymentRequiredException;
use Silarhi\CerfaHub\Exception\RateLimitException;
use Silarhi\CerfaHub\Exception\UnexpectedResponseException;
use Silarhi\CerfaHub\Exception\ValidationException;
use Silarhi\CerfaHub\Tests\Support\MockHttp;
use Silarhi\CerfaHub\Violation;

final class ErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{int, class-string<ApiException>}>
     */
    public static function statuses(): iterable
    {
        yield '400' => [400, ApiException::class];
        yield '402' => [402, PaymentRequiredException::class];
        yield '403' => [403, AuthenticationException::class];
        yield '404' => [404, NotFoundException::class];
        yield '406' => [406, ApiException::class];
        yield '409' => [409, NotAvailableException::class];
        yield '410' => [410, GoneException::class];
        yield '413' => [413, ApiException::class];
        yield '422' => [422, ValidationException::class];
        yield '429' => [429, RateLimitException::class];
        yield '500' => [500, ApiException::class];
    }

    /**
     * @param class-string<ApiException> $class
     */
    #[DataProvider('statuses')]
    public function testEachStatusHasItsException(int $status, string $class): void
    {
        $exception = $this->call(MockHttp::json($status, ['title' => 'An error occurred', 'detail' => 'Something', 'status' => $status], ['X-Request-Id' => '0193-abc']));

        self::assertSame($class, $exception::class);
        self::assertSame($status, $exception->getStatus());
        self::assertSame('An error occurred', $exception->getTitle());
        self::assertSame('Something', $exception->getDetail());
        self::assertSame('Something', $exception->getMessage());
        self::assertSame('0193-abc', $exception->getRequestId());
    }

    public function testTheViolationsOfA422(): void
    {
        $exception = $this->call(MockHttp::json(422, [
            'type' => '/validation_errors/x',
            'title' => 'An error occurred',
            'status' => 422,
            'detail' => '/vendeur/nom: The data (integer) must match the type: string',
            'violations' => [['propertyPath' => '/vendeur/nom', 'message' => 'The data (integer) must match the type: string', 'code' => null]],
        ]));

        self::assertInstanceOf(ValidationException::class, $exception);
        self::assertEquals([new Violation('/vendeur/nom', 'The data (integer) must match the type: string', null)], $exception->violations());
    }

    public function testRetryAfterReadsItsHeaderThenTheRateLimitReset(): void
    {
        $retryAfter = $this->call(MockHttp::json(429, [], ['Retry-After' => '6', 'RateLimit-Reset' => '4']));
        $reset = $this->call(MockHttp::json(429, [], ['RateLimit-Reset' => '4']));
        $none = $this->call(MockHttp::json(429, []));

        self::assertInstanceOf(RateLimitException::class, $retryAfter);
        self::assertInstanceOf(RateLimitException::class, $reset);
        self::assertInstanceOf(RateLimitException::class, $none);
        self::assertSame(6, $retryAfter->getRetryAfter());
        self::assertSame(4, $reset->getRetryAfter());
        self::assertNull($none->getRetryAfter());
    }

    public function testABodyThatIsNotJson(): void
    {
        $exception = $this->call(new Response(413, ['Content-Type' => 'text/plain'], 'Request Entity Too Large'));

        self::assertSame(ApiException::class, $exception::class);
        self::assertSame(413, $exception->getStatus());
        self::assertSame([], $exception->getProblem());
        self::assertSame('HTTP 413', $exception->getMessage());
    }

    public function testASuccessThatIsNotJsonIsAnUnexpectedResponse(): void
    {
        $mock = new MockClient();
        $mock->addResponse(new Response(200, ['Content-Type' => 'text/html'], '<html>Portail captif</html>'));

        try {
            MockHttp::client($mock)->cerfa('15776');
            self::fail('No exception');
        } catch (CerfaHubException $exception) {
            self::assertInstanceOf(UnexpectedResponseException::class, $exception);
        }
    }

    public function testAJsonAnswerThatIsNotAnObjectIsAnUnexpectedResponse(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::json(200, 'not an object'));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('not an object');

        MockHttp::client($mock)->cerfa('15776');
    }

    public function testAJsonAnswerThatIsNotAListIsAnUnexpectedResponse(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::json(200, ['numero' => '15776']));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('not a list');

        MockHttp::client($mock)->cerfas();
    }

    public function testATokenAnswerWithoutTokenIsAnUnexpectedResponse(): void
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::json(200, ['token_type' => 'Bearer']));

        $this->expectException(UnexpectedResponseException::class);

        MockHttp::client($mock)->versions('15776');
    }

    private function call(ResponseInterface $response): ApiException
    {
        $mock = new MockClient();
        $mock->addResponse($response);

        try {
            MockHttp::client($mock)->cerfa('15776');
        } catch (ApiException $exception) {
            return $exception;
        }

        self::fail('No exception');
    }
}
