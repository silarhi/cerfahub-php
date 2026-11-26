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

use Psr\Http\Message\ResponseInterface;
use Silarhi\CerfaHub\Exception\ApiException;
use Silarhi\CerfaHub\Exception\AuthenticationException;
use Silarhi\CerfaHub\Exception\TransportException;

/**
 * @internal
 */
final readonly class Http
{
    public function __construct(
        private Transport $transport,
        private TokenProvider $tokens,
    ) {
    }

    /**
     * @param array<string, string> $headers
     *
     * @throws ApiException
     * @throws TransportException
     */
    public function send(string $method, string $path, array $headers = [], ?string $body = null, bool $authenticated = true): ResponseInterface
    {
        if (!$authenticated) {
            return $this->transport->send($method, $path, $headers, $body);
        }

        $token = $this->tokens->token();
        try {
            return $this->transport->send($method, $path, ['Authorization' => 'Bearer ' . $token] + $headers, $body);
        } catch (AuthenticationException $exception) {
            if (401 !== $exception->getStatus()) {
                throw $exception;
            }
        }

        $this->tokens->invalidate();

        return $this->transport->send($method, $path, ['Authorization' => 'Bearer ' . $this->tokens->token()] + $headers, $body);
    }

    /**
     * @param array<string, string> $headers
     */
    public function json(string $method, string $path, array $headers = [], ?string $body = null, bool $authenticated = true): mixed
    {
        $response = $this->send($method, $path, ['Accept' => 'application/json'] + $headers, $body, $authenticated);

        return json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
    }
}
