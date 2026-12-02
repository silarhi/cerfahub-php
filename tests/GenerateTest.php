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
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Silarhi\CerfaHub\Exception\ValidationException;
use Silarhi\CerfaHub\Tests\Support\MockHttp;

final class GenerateTest extends TestCase
{
    public function testGenerateReturnsThePdf(): void
    {
        $mock = $this->mock(new Response(200, ['Content-Type' => 'application/pdf', 'X-Document-Id' => '0193-doc', 'X-Request-Id' => '0193-req'], '%PDF-1.7 bytes'));

        $pdf = MockHttp::client($mock)->generate('15776', '02', ['vendeur' => ['nom' => 'MARTIN Jean-Pierre'], 'cession' => ['lieu' => "L'Isle-Jourdain"]]);

        $request = $mock->getRequests()[1];
        self::assertSame('POST https://cerfahub.fr/api/cerfa/15776/02/generate', $request->getMethod() . ' ' . $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('application/pdf, application/problem+json', $request->getHeaderLine('Accept'));
        self::assertSame('{"vendeur":{"nom":"MARTIN Jean-Pierre"},"cession":{"lieu":"L\'Isle-Jourdain"}}', (string) $request->getBody());
        self::assertFalse($request->hasHeader('X-Store-Document'));
        self::assertSame('%PDF-1.7 bytes', $pdf->content);
        self::assertSame('0193-doc', $pdf->documentId);
        self::assertSame('0193-req', $pdf->requestId);
        self::assertNull($pdf->deprecation);
        self::assertNull($pdf->sunset);
    }

    public function testStoreDocumentFalseSendsTheHeader(): void
    {
        $mock = $this->mock(new Response(200, ['Content-Type' => 'application/pdf'], '%PDF'));

        $pdf = MockHttp::client($mock)->generate('15776', '02', ['a' => 1], storeDocument: false);

        self::assertSame('false', $mock->getRequests()[1]->getHeaderLine('X-Store-Document'));
        self::assertNull($pdf->documentId);
    }

    public function testTheLifecycleHeaders(): void
    {
        $mock = $this->mock(new Response(200, ['Deprecation' => '@1798761600', 'Sunset' => 'Wed, 30 Jun 2027 22:00:00 GMT'], '%PDF'));

        $pdf = MockHttp::client($mock)->generate('15776', '02', ['a' => 1]);

        self::assertSame('2027-01-01T00:00:00+00:00', $pdf->deprecation?->format(\DATE_ATOM));
        self::assertSame('2027-06-30T22:00:00+00:00', $pdf->sunset?->format(\DATE_ATOM));
    }

    public function testAnEmptyPayloadIsSentAsAnObject(): void
    {
        $mock = $this->mock(new Response(200, [], '%PDF'));

        MockHttp::client($mock)->generate('15776', '02', []);

        self::assertSame('{}', (string) $mock->getRequests()[1]->getBody());
    }

    public function testValidateReturnsTheAnswer(): void
    {
        $mock = $this->mock(MockHttp::json(200, ['valid' => true, 'cerfa' => '15776*02', 'version' => '02']));

        self::assertSame(['valid' => true, 'cerfa' => '15776*02', 'version' => '02'], MockHttp::client($mock)->validate('15776', 'latest', []));
        $request = $mock->getRequests()[1];
        self::assertSame('POST https://cerfahub.fr/api/cerfa/15776/latest/validate', $request->getMethod() . ' ' . $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('{}', (string) $request->getBody());
    }

    public function testAnInvalidPayloadIsAValidationException(): void
    {
        $mock = $this->mock(MockHttp::json(422, ['status' => 422, 'violations' => [['propertyPath' => '/vendeur', 'message' => 'The required properties (nom) are missing', 'code' => 'required']]]));

        $this->expectException(ValidationException::class);

        MockHttp::client($mock)->validate('15776', '02', ['vendeur' => []]);
    }

    public function testSaveWritesTheFile(): void
    {
        $mock = $this->mock(new Response(200, [], '%PDF-1.7 bytes'));
        $path = sys_get_temp_dir() . '/cerfahub-' . bin2hex(random_bytes(4)) . '.pdf';

        MockHttp::client($mock)->generate('15776', '02', ['a' => 1])->save($path);

        self::assertSame('%PDF-1.7 bytes', file_get_contents($path));
        unlink($path);
    }

    public function testSaveThrowsWhenTheFileCannotBeWritten(): void
    {
        $mock = $this->mock(new Response(200, [], '%PDF'));
        $pdf = MockHttp::client($mock)->generate('15776', '02', ['a' => 1]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Could not write the PDF to /nonexistent/cerfa.pdf: file_put_contents(/nonexistent/cerfa.pdf): Failed to open stream');

        $pdf->save('/nonexistent/cerfa.pdf');
    }

    private function mock(ResponseInterface $response): MockClient
    {
        $mock = new MockClient();
        $mock->addResponse(MockHttp::token());
        $mock->addResponse($response);

        return $mock;
    }
}
