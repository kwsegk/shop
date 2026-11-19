<?php
declare(strict_types=1);

namespace App\Http;

use Phalcon\Http\Request;
use stdClass;

final class JsonBody
{
    public static function read(Request $request): array
    {
        $decoded = json_decode($request->getRawBody(), false, 512, JSON_THROW_ON_ERROR);

        if (!$decoded instanceof stdClass) {
            throw new HttpException(422, 'Ожидается JSON-объект');
        }

        return json_decode($request->getRawBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
