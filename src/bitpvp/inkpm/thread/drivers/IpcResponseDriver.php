<?php

declare(strict_types=1);

namespace bitpvp\inkpm\thread\drivers;

use bitpvp\inkpm\thread\stack\InkQueryResponse;
use pmmp\thread\ThreadSafe;
use pmmp\thread\ThreadSafeArray;

class IpcResponseDriver extends ThreadSafe {

    /** @var ThreadSafeArray<int, InkQueryResponse> */
    private ThreadSafeArray $buffer;

    public function __construct(?ThreadSafeArray $buffer = null) {
        $this->buffer = $buffer ?? new ThreadSafeArray();
    }

    public function write(InkQueryResponse $response): void {
        $this->synchronized(function (InkQueryResponse $response): void {
            $this->buffer[] = $response;
        }, $response);
    }

    public function read(): ?InkQueryResponse {
        return $this->synchronized(function(): ?InkQueryResponse {
            return $this->buffer->shift();
        });
    }
}
