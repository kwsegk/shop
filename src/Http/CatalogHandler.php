<?php
declare(strict_types=1);

namespace App\Http;

use App\Query\CatalogQuery;
use InvalidArgumentException;
use Phalcon\Http\Request;
use Phalcon\Http\ResponseInterface;

final class CatalogHandler
{
    public function __construct(
        private readonly CatalogQuery $catalog,
        private readonly Request $request,
        private readonly ResponseInterface $response,
    ) {}

    public function products(): ResponseInterface
    {
        $page = $this->positiveIntQuery('page', 1, 100_000);
        $limit = $this->positiveIntQuery('limit', 20, 100);
        $category = $this->request->getQuery('category');
        if ($category !== null && (!is_string($category) || $category === '')) {
            throw new InvalidArgumentException('category должна быть непустой строкой');
        }

        return $this->response->setJsonContent([
            'page' => $page,
            'limit' => $limit,
            'items' => $this->catalog->products($limit, ($page - 1) * $limit, $category),
        ]);
    }

    public function categories(): ResponseInterface
    {
        return $this->response->setJsonContent($this->catalog->categories());
    }

    private function positiveIntQuery(string $name, int $default, int $max): int
    {
        $raw = $this->request->getQuery($name);
        if ($raw === null) {
            return $default;
        }

        $value = filter_var($raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $max],
        ]);
        if ($value === false) {
            throw new InvalidArgumentException("$name должно быть целым числом от 1 до $max");
        }

        return $value;
    }
}
