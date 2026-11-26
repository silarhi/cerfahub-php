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

use function is_string;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\SimpleCache\CacheInterface;
use Silarhi\CerfaHub\Exception\ApiException;
use Silarhi\CerfaHub\Exception\TransportException;
use Silarhi\CerfaHub\Internal\Http;
use Silarhi\CerfaHub\Internal\Json;
use Silarhi\CerfaHub\Internal\TokenProvider;
use Silarhi\CerfaHub\Internal\Transport;
use stdClass;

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
    public function cerfas(): array
    {
        return Json::list($this->http->json('GET', '/api/cerfa', authenticated: false));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ApiException
     * @throws TransportException
     */
    public function cerfa(string $numero, string $version = 'latest'): array
    {
        return Json::object($this->http->json('GET', $this->path($numero, $version), authenticated: false));
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws ApiException
     * @throws TransportException
     */
    public function versions(string $numero): array
    {
        return Json::list($this->http->json('GET', '/api/cerfa/' . rawurlencode($numero) . '/versions'));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ApiException
     * @throws TransportException
     */
    public function schema(string $numero, string $version = 'latest'): array
    {
        return Json::object($this->http->json('GET', $this->path($numero, $version) . '/schema'));
    }

    /**
     * @param array<array-key, mixed>|object $data
     *
     * @return array{valid: bool, cerfa: string, version: string}
     *
     * @throws ApiException
     * @throws TransportException
     */
    public function validate(string $numero, string $version, array|object $data): array
    {
        $answer = Json::object($this->http->json('POST', $this->path($numero, $version) . '/validate', ['Content-Type' => 'application/json'], $this->encode($data)));

        return [
            'valid' => true === ($answer['valid'] ?? null),
            'cerfa' => is_string($answer['cerfa'] ?? null) ? $answer['cerfa'] : '',
            'version' => is_string($answer['version'] ?? null) ? $answer['version'] : '',
        ];
    }

    /**
     * @param array<array-key, mixed>|object $data
     *
     * @throws ApiException
     * @throws TransportException
     */
    public function generate(string $numero, string $version, array|object $data, bool $storeDocument = true): GeneratedPdf
    {
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/pdf, application/problem+json'];
        if (!$storeDocument) {
            $headers['X-Store-Document'] = 'false';
        }

        return GeneratedPdf::fromResponse($this->http->send('POST', $this->path($numero, $version) . '/generate', $headers, $this->encode($data)));
    }

    /**
     * @param array<array-key, mixed>|object $data
     */
    private function encode(array|object $data): string
    {
        return json_encode([] === $data ? new stdClass() : $data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    private function path(string $numero, string $version): string
    {
        return '/api/cerfa/' . rawurlencode($numero) . '/' . rawurlencode($version);
    }
}
