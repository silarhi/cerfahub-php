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

use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function sprintf;

final readonly class GeneratedPdf
{
    public function __construct(
        public string $content,
        public ?string $documentId = null,
        public ?string $requestId = null,
        public ?DateTimeImmutable $deprecation = null,
        public ?DateTimeImmutable $sunset = null,
    ) {
    }

    /**
     * @internal
     */
    public static function fromResponse(ResponseInterface $response): self
    {
        $deprecation = $response->getHeaderLine('Deprecation');
        $sunset = DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $response->getHeaderLine('Sunset'), new DateTimeZone('UTC'));

        return new self(
            (string) $response->getBody(),
            self::header($response, 'X-Document-Id'),
            self::header($response, 'X-Request-Id'),
            1 === preg_match('/^@-?\d+$/', $deprecation) ? new DateTimeImmutable($deprecation) : null,
            false === $sunset ? null : $sunset,
        );
    }

    public function save(string $path): void
    {
        if (false === @file_put_contents($path, $this->content)) {
            throw new RuntimeException(sprintf('Could not write the PDF to %s: %s', $path, error_get_last()['message'] ?? 'unknown error'));
        }
    }

    private static function header(ResponseInterface $response, string $name): ?string
    {
        $value = $response->getHeaderLine($name);

        return '' === $value ? null : $value;
    }
}
