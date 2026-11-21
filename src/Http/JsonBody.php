<?php
declare(strict_types=1);

namespace App\Http;

use Phalcon\Http\Request;
use stdClass;

final class JsonBody
{
    public static function read(Request $request): array
    {
        $contentType = strtolower(trim(explode(';', $request->getContentType() ?? '', 2)[0]));
        if ($contentType !== 'application/json') {
            throw new HttpException(415, 'Ожидается Content-Type application/json');
        }

        $decoded = json_decode($request->getRawBody(), false, 512, JSON_THROW_ON_ERROR);

        if (!$decoded instanceof stdClass) {
            throw new HttpException(422, 'Ожидается JSON-объект');
        }

        return (array) $decoded;
    }
}
