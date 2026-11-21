<?php
declare(strict_types=1);

namespace App\Query;

use App\Domain\Currency;
use App\Domain\Money;
use PDO;

final class PdoCatalogQuery implements CatalogQuery
{
    public function __construct(private PDO $pdo)
    {
    }

    public function products(
        int $limit,
        int $offset,
        ?string $categorySlug = null
    ): array {
        $sql = "
            SELECT
                p.sku,
                p.name,
                p.price_amount,
                p.currency,
                p.stock,
                c.name AS category
            FROM products p
            LEFT JOIN categories c
                ON c.id = p.category_id
            WHERE p.status = 'active'
        ";

        if ($categorySlug !== null) {
            $sql .= " AND c.slug = :category";
        }

        $sql .= " ORDER BY p.id LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);

        if ($categorySlug !== null) {
            $stmt->bindValue(
                ':category',
                $categorySlug,
                PDO::PARAM_STR
            );
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        $items = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $price = new Money((int) $row['price_amount'], Currency::from($row['currency']));
            $items[] = [
                'sku' => $row['sku'],
                'name' => $row['name'],
                'price' => $price->decimal(),
                'currency' => $row['currency'],
                'stock' => (int) $row['stock'],
                'category' => $row['category'],
            ];
        }

        return $items;
    }

    public function categories(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, name, slug
             FROM categories
             ORDER BY id'
        );

        return array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'slug' => $row['slug'],
            ],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }
}
