<?php
declare(strict_types=1);
namespace App\Domain;

use App\Domain\Exception\CurrencyMismatchException;
use InvalidArgumentException;

final class Money
{
    public const MAX_AMOUNT = 4_294_967_295;

    public function __construct(
        public readonly int $amount,
        public readonly Currency $currency,
    ) {
        if ($amount < 0) {
            throw new InvalidArgumentException("Сумма не может быть отрицательной: $amount");
        }
        if ($amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('Сумма превышает допустимый предел');
        }
    }

    public static function of(string $value, Currency $currency): self
    {
        if (!preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $value, $parts)) {
            throw new InvalidArgumentException('Неверный формат суммы');
        }

        $amount = ltrim($parts[1] . str_pad($parts[2] ?? '', 2, '0'), '0');
        $max = (string) self::MAX_AMOUNT;
        if (strlen($amount) > strlen($max) || (strlen($amount) === strlen($max) && strcmp($amount, $max) > 0)) {
            throw new InvalidArgumentException('Сумма превышает допустимый предел');
        }

        return new self((int) $amount, $currency);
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
        if ($times < 0 || ($this->amount > 0 && $times > intdiv(self::MAX_AMOUNT, $this->amount))) {
            throw new InvalidArgumentException('Результат умножения выходит за допустимый предел');
        }

        return new self($this->amount * $times, $this->currency);
    }

    public function equals(Money $other): bool
    {
        return $this->amount === $other->amount
            && $this->currency === $other->currency;
    }

    public function format(): string
    {
        return $this->decimal() . ' ' . $this->currency->symbol();
    }

    public function decimal(): string
    {
        return sprintf('%d.%02d', intdiv($this->amount, 100), $this->amount % 100);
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
