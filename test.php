<?php

use App\Domain\Currency;
use App\Domain\Money;

include __DIR__ . '/vendor/autoload.php';

    $obj = new Money(1000, Currency::USD);
    echo $obj->currency->name;
    echo "\n";
    echo $obj->currency->value;