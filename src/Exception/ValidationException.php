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

use Silarhi\CerfaHub\Violation;

final class ValidationException extends ApiException
{
    /**
     * @return list<Violation>
     */
    public function violations(): array
    {
        $violations = [];
        foreach ((array) ($this->getProblem()['violations'] ?? []) as $violation) {
            if (is_array($violation)) {
                $violations[] = new Violation(
                    is_string($violation['propertyPath'] ?? null) ? $violation['propertyPath'] : '',
                    is_string($violation['message'] ?? null) ? $violation['message'] : '',
                    is_string($violation['code'] ?? null) ? $violation['code'] : null,
                );
            }
        }

        return $violations;
    }
}
