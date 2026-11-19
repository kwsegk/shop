<?php
declare(strict_types=1);

namespace App\http;

use Phalcon\Di\Injectable;

final class CategoriesHandler extends Injectable
{
    public function index()
    {
        $catalog = $this->di->get('catalogQuery');
        return $this->response->setJsonContent($catalog->categories());
    }
}
