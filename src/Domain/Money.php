<?php
declare(strict_types=1);
/*
 *
 *
 * */
namespace App\Domain;

use App\Domain\Exception\CurrencyMismatchException;
use InvalidArgumentException;

final class Money
{
    public function __construct(
        public readonly int $amount,
        public readonly Currency $currency,
    ) {
        if ($amount < 0) {
            throw new InvalidArgumentException("Сумма не может быть отрицательной: $amount");
        }
    }

    public static function of(string $value, Currency $currency): self
    {
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException("Неверная сумма: $value");
        }

        $parts = explode('.', $value);
        $rub = (int)$parts[0];

        $kop = 0;
        if (isset($parts[1])) {
            $kop = (int)str_pad($parts[1], 2, '0');
        }

        return new self($rub * 100 + $kop, $currency);
    }

    public function add(Money $other): self
    {
        $this->assertSameCurrency($other);
        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(Money $other): self{
        $this->assertSameCurrency($other);
        return new self($this->amount - $other->amount, $this->currency);
    }

    public function multiply(int $times): self
    {
        return new self($this->amount * $times, $this->currency);
    }

    public function equals(Money $other): bool
    {
        return $this->amount === $other->amount
            && $this->currency === $other->currency;
    }

    public function format(): string
    {
        $rub = intdiv($this->amount, 100);
        $kop = $this->amount % 100;
        return sprintf('%d.%02d %s', $rub, $kop, $this->currency->symbol());
    }

    private function assertSameCurrency(Money $other): void
    {
        if ($this->currency !== $other->currency) {
            throw CurrencyMismatchException::between($this->currency, $other->currency);
        }
    }

    public function isGreaterThan(Money $other): bool {
        $this->assertSameCurrency($other);
        return $this->amount > $other->amount;
    }

    public static function zero(Currency $currency): self{
        return new self(0, $currency);
    }

}