<?php

declare(strict_types=1);

namespace bitpvp\inkpm\utils;

use inkphp\contracts\LoggerInterface;
use pmmp\thread\ThreadSafe;
use pocketmine\thread\log\ThreadSafeLogger;

final class LoggerConnector extends ThreadSafe implements LoggerInterface {

    public function __construct(
        private ThreadSafeLogger $inner,
    ){}

    public function debug(string $message): void {
        $this->inner->debug($message);
    }

    public function error(string $message): void {
        $this->inner->error($message);
    }
}
