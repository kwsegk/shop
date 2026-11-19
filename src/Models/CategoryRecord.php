<?php
declare(strict_types=1);

namespace App\Models;

use Phalcon\Mvc\Model;

class CategoryRecord extends Model
{
    public ?int $id = null;
    public string $name;
    public string $slug;

    public function initialize():void
    {
        $this->setSource('categories');
        $this->setConnectionService('ormDb');

        $this->hasMany(
            'id',
            ProductRecord::class,
            'category_id',
            ['alias' => 'Products']
        );
    }

}