<?php
declare(strict_types=1);
/*
 *
 *
 * */
namespace App\Domain;
enum Currency: string {
    case BYN = 'BYN';
    case USD = 'USD';

    public function symbol(): string {
        return match ($this) {
            Currency::BYN => 'Br',
            Currency::USD => '$',
        };
    }
}
