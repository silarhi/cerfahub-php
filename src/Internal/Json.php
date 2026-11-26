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

use function is_array;

use JsonException;
use Silarhi\CerfaHub\Exception\UnexpectedResponseException;

/**
 * @internal
 */
final class Json
{
    public static function decode(string $body): mixed
    {
        try {
            return json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedResponseException('The API answered something that is not JSON', 0, $exception);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function object(mixed $value): array
    {
        if (!is_array($value)) {
            throw new UnexpectedResponseException('The API answered a JSON value that is not an object');
        }

        $object = [];
        foreach ($value as $key => $item) {
            $object[(string) $key] = $item;
        }

        return $object;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function list(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new UnexpectedResponseException('The API answered a JSON value that is not a list');
        }

        return array_map(self::object(...), $value);
    }
}
