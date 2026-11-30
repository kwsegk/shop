<?php
declare(strict_types=1);

$file = getenv('SHOP_DAEMON_HEALTH_FILE');
exit($file && is_file($file) && time() - filemtime($file) < 30 ? 0 : 1);
