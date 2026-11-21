<?php
declare(strict_types=1);

namespace App\Query;

use App\Domain\ProductStatus;
use App\Domain\Currency;
use App\Domain\Money;
use App\Models\CategoryRecord;
use App\Models\ProductRecord;
use App\Query\CatalogQuery;
use Phalcon\Mvc\Model\ManagerInterface;

class OrmCatalogQuery implements CatalogQuery
{

    public function __construct(
        private ManagerInterface $modelsManager,
    ){}
    public function products(int $limit, int $offset, ?string $categorySlug = null): array
    {
        $builder = $this->modelsManager->createBuilder();

        $builder->columns([
            'sku'=>'p.sku',
            'name'=>'p.name',
            'price'=>'p.price_amount',
            'currency' => 'p.currency',
            'stock'=>'p.stock',
            'category'=>'c.name',
        ])->from([
            'p' => ProductRecord::class,
        ])->leftJoin(
            CategoryRecord::class,
            'c.id = p.category_id',
            'c')->where(
                'p.status = :status:',
            [
                'status' => ProductStatus::Active->value,
            ]
        )->orderBy(
            'p.id ASC',
        )->limit($limit, $offset);

        if ($categorySlug !== null) {
            $builder->andWhere('c.slug = :categorySlug:',[
                'categorySlug' => $categorySlug,
            ]);
        }
        $records = $builder->getQuery()->execute();

        $items = [];

        foreach ($records as $record) {
            $price = new Money((int) $record->price, Currency::from($record->currency));
            $items[] = [
                'sku' => $record->sku,
                'name' => $record->name,
                'price' => $price->decimal(),
                'currency' => $record->currency,
                'stock' => (int) $record->stock,
                'category' => $record->category,
            ];
        }

        return $items;
    }

    public function categories(): array
    {
        $records = CategoryRecord::find([
            'order'=>'id ASC',
        ]);
        $arr = [];
        foreach ($records as $record) {
            $arr[] = [
                'id' => (int) $record->id,
                'name' => $record->name,
                'slug' => $record->slug,
            ];
        }
        return $arr;
    }
}
