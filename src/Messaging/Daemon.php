<?php
declare(strict_types=1);

namespace App\Messaging;

use Closure;
use Throwable;

final class Daemon
{
    private bool $stopping = false;
    private ?string $healthFile;

    public function __construct()
    {
        $this->healthFile = getenv('SHOP_DAEMON_HEALTH_FILE') ?: null;
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, $this->stop(...));
        pcntl_signal(SIGINT, $this->stop(...));
    }

    private function stop(): void
    {
        $this->stopping = true;
    }

    public function active(): bool
    {
        return !$this->stopping;
    }

    public function ready(): void
    {
        if ($this->healthFile !== null) {
            touch($this->healthFile);
        }
    }

    public function run(string $name, Closure $work): int
    {
        if ($this->healthFile !== null && is_file($this->healthFile)) {
            unlink($this->healthFile);
        }

        try {
            $work();
            Log::write("$name.stopped");
            return 0;
        } catch (Throwable $error) {
            Log::write("$name.error", [
                'error' => $error::class, 'detail' => Failure::detail($error),
                'file' => basename($error->getFile()), 'line' => $error->getLine(),
            ]);
            return 1;
        } finally {
            if ($this->healthFile !== null && is_file($this->healthFile)) {
                unlink($this->healthFile);
            }
        }
    }
}
