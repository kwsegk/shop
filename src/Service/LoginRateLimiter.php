<?php
declare(strict_types=1);

namespace App\Service;

use PDO;

final class LoginRateLimiter
{
    private const WINDOW_SECONDS = 60;
    private const LIMIT = 5;

    public function __construct(private PDO $db) {}

    public function consume(string $address): int
    {
        $now = time();
        $window = $now - $now % self::WINDOW_SECONDS;
        $key = hash('sha256', $address);

        $this->db->prepare('DELETE FROM login_attempts WHERE window_start < ? LIMIT 100')
            ->execute([$window - 2 * self::WINDOW_SECONDS]);
        $this->db->prepare('INSERT INTO login_attempts (client_key, window_start, attempts) VALUES (?, ?, 0)
            ON DUPLICATE KEY UPDATE attempts = attempts')->execute([$key, $window]);

        $claim = $this->db->prepare('UPDATE login_attempts SET attempts = attempts + 1
            WHERE client_key = ? AND window_start = ? AND attempts < ?');
        $claim->execute([$key, $window, self::LIMIT]);

        return $claim->rowCount() === 1 ? 0 : $window + self::WINDOW_SECONDS - $now;
    }
}
