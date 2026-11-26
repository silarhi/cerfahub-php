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

final class RateLimitException extends ApiException
{
    public function getRetryAfter(): ?int
    {
        foreach (['Retry-After', 'RateLimit-Reset'] as $header) {
            $value = $this->getResponse()?->getHeaderLine($header) ?? '';
            if (ctype_digit($value)) {
                return (int) $value;
            }
        }

        return null;
    }
}
