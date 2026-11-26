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

namespace Silarhi\CerfaHub\Exception;

use function is_array;
use function is_string;

use JsonException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Silarhi\CerfaHub\Internal\Json;

class ApiException extends RuntimeException implements CerfaHubException
{
    /**
     * @param array<string, mixed> $problem
     */
    final public function __construct(
        string $message,
        private readonly int $status,
        private readonly ?string $title = null,
        private readonly ?string $detail = null,
        private readonly ?string $requestId = null,
        private readonly array $problem = [],
        private readonly ?ResponseInterface $response = null,
    ) {
        parent::__construct($message, $status);
    }

    public static function fromResponse(ResponseInterface $response): self
    {
        $status = $response->getStatusCode();
        $problem = self::decode((string) $response->getBody());
        $title = self::string($problem, 'title') ?? self::string($problem, 'error');
        $detail = self::string($problem, 'detail') ?? self::string($problem, 'error_description');
        $requestId = $response->getHeaderLine('X-Request-Id');
        $class = match ($status) {
            401, 403 => AuthenticationException::class,
            402 => PaymentRequiredException::class,
            404 => NotFoundException::class,
            409 => NotAvailableException::class,
            410 => GoneException::class,
            422 => ValidationException::class,
            429 => RateLimitException::class,
            default => self::class,
        };

        return new $class($detail ?? $title ?? 'HTTP ' . $status, $status, $title, $detail, '' === $requestId ? null : $requestId, $problem, $response);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getDetail(): ?string
    {
        return $this->detail;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getProblem(): array
    {
        return $this->problem;
    }

    protected function getResponse(): ?ResponseInterface
    {
        return $this->response;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $body): array
    {
        try {
            $decoded = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) && !array_is_list($decoded) ? Json::object($decoded) : [];
    }

    /**
     * @param array<string, mixed> $problem
     */
    private static function string(array $problem, string $key): ?string
    {
        return isset($problem[$key]) && is_string($problem[$key]) && '' !== $problem[$key] ? $problem[$key] : null;
    }
}
