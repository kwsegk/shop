<?php
declare(strict_types=1);

namespace App\Query;

interface CatalogQuery
{
    public function products(
        int $limit,
        int $offset,
        ?string $categorySlug = null
    ): array;

    public function categories(): array;
}
