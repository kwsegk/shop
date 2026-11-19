<?php
declare(strict_types=1);
namespace Tests;

use App\Domain\Currency;
use App\Domain\Exception\CurrencyMismatchException;
use App\Domain\Exception\ShopException;
use App\Domain\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase {

    public static function conversions():array{
        return [
            'строка с рублями и копейками' => ['19.99',1999],
            'неполная строка' => ['19.5',1950],
            'строка без копеек' => ['19',1900],
            'строка без рублей' => ['0.05',5],
            'нулевая строка' => ['0',0],
        ];
    }

    public static function incorrectStrings():array{
        return [
            'строка с запятой' => ['19,99'],
            'строка с отрицательным числом' => ['-5'],
            'строка с бОльшим числом копеек' => ['19.999'],
            'строка с буквами' => ['abc'],
            'пустая строка' => [''],
        ];
    }

    #[DataProvider('conversions')]
    public function testOfParseString(string $input, int $expectedKopecks): void
    {
        $m = Money::of($input, Currency::BYN);

        $this->assertSame($expectedKopecks, $m->amount);
    }

    public function testAddSumsAmounts(): void
    {
        $first = new Money(1000, Currency::BYN);
        $second = new Money(550, Currency::BYN);
        $res = $first->add($second);
        $this->assertSame(1550,$res->amount );
    }

    public function testNegativeAmountRejected():void
    {
        $temp = -1;
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs("Сумма не может быть отрицательной: $temp");
        new Money($temp, Currency::BYN);
    }

    public function testSumOfDifferentCurrencyRejected():void
    {
        $first = new Money(1000, Currency::BYN);
        $second = new Money(1000, Currency::USD);
        $this->expectException(CurrencyMismatchException::class);
        $this->expectExceptionMessageIs('Нельзя смешивать валюты: BYN и USD');
        $first->add($second);
    }

    public function testExpectShopException():void
    {
        $first = new Money(1000, Currency::BYN);
        $second = new Money(1000, Currency::USD);
        $this->expectException(ShopException::class);
        $first->add($second);
    }

    #[DataProvider('incorrectStrings')]
    public function testParseInvalidStrings(string $input): void {
        $this->expectException(InvalidArgumentException::class);

        Money::of($input, Currency::BYN);
    }
}