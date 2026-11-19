<?php
declare(strict_types=1);

namespace App\Http;

use Phalcon\Http\Response;
use Phalcon\Http\ResponseInterface;

final class JsonResponse extends Response
{
    public function setJsonContent(
        $content,
        int $jsonOptions = 0,
        int $depth = 512
    ): ResponseInterface {
        return parent::setJsonContent(
            $content,
            $jsonOptions | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            $depth
        );
    }
}
